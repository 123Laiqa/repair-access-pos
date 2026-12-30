<?php

namespace App\Http\Controllers;

use App\Http\Middleware\ResolveRegisteredStorefrontDomain;
use App\Models\RaBranch;
use App\Services\ShopRepairQuotations as Quotes;
use App\Services\WebsiteJourneys;
use App\Support\RaShopFeatures;
use App\Support\StorefrontTenant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PhoneSyndicateImport\ShopRepairImport;

final class ShopRepairQuotationController extends Controller
{
    private function shop(Request $request): object
    {
        $user = $request->user();
        abort_unless($user && !$user->trashed() && $user->ra_status === 'active' &&
            in_array($user->ra_role, ['owner','manager'], true), 403);
        $shop = DB::table('ra_shops')->where('id', $user->ra_shop_id)->where('status','approved')->first(['id','name']);
        abort_unless($shop, 403);
        return $shop;
    }

    private function publicShop(): int
    {
        $shop = StorefrontTenant::shop();
        abort_unless(StorefrontTenant::domain() && Quotes::repairWebsiteEnabled($shop), 404);
        return $shop;
    }

    public function manage(Request $r)
    {
        $shop = $this->shop($r);
        $term = $r->validate(['q'=>'nullable|string|max:120'])['q'] ?? '';
        $devices = DB::table('ra_catalog_devices')->where('ra_shop_id', $shop->id)
            ->when($term !== '', fn ($q) => $q->where(fn($s)=>$s->where('model','like',"%$term%")->orWhere('brand','like',"%$term%")))
            ->orderByRaw(\App\Support\RaBrandOrder::sql('brand'))->orderBy('brand')->orderBy('model')->paginate(25,['id','brand','model','active'],'models')->withQueryString();
        $offers = Quotes::offers($shop->id)
            ->when($term !== '', fn ($q) => $q->where(fn ($s)=>$s->where('d.model','like',"%$term%")->orWhere('q.service','like',"%$term%")))
            ->orderByRaw(\App\Support\RaBrandOrder::sql('b.name'))->orderBy('b.name')->orderBy('d.model')->orderBy('q.service')
            ->paginate(25,['q.id','q.service','q.published','q.device_id','b.name as brand','d.model'],'offers')->withQueryString();
        $inbox = DB::table(Quotes::REQUESTS)->where('ra_shop_id',$shop->id)
            ->whereIn('ra_branch_id', RaBranch::availableTo($r->user())->select('id'))
            ->orderByDesc('id')->paginate(15,['id','model','brand','service','customer_name','customer_email','message','created_at'],'enquiries')
            ->withQueryString();
        return view('ra.quote-catalogue.manage', ['shop'=>$shop,'term'=>$term,'devices'=>$devices,
            'offers'=>$offers,'hidden'=>Quotes::hiddenModels($shop->id),'inbox'=>$inbox]);
    }

    private function import(Request $r, bool $apply)
    {
        $shop = $this->shop($r);
        $data = $r->validate(['sheet'=>'required|file|max:8192','publish_new_quotes'=>'sometimes|boolean','publish_fixed'=>'sometimes|boolean',
            'token'=>$apply ? 'required|string|size:64' : 'nullable|string']);
        require_once base_path('tools/shop-import/ShopRepairImport.php');
        $publish = $r->boolean('publish_new_quotes');
        $publishFixed = $r->boolean('publish_fixed');
        try {
            $rows = ShopRepairImport::read($data['sheet']->getRealPath());
            $summary = DB::transaction(function () use ($r,$shop,$apply,$data,$rows,$publish,$publishFixed) {
                if ($apply) {
                    DB::table('ra_shops')->where('id',$shop->id)->lockForUpdate()->firstOrFail();
                }
                $plan = ShopRepairImport::run($rows,'check',(int)$shop->id,$shop->name);
                $fixedIds = $publishFixed ? Quotes::fixedToPublish($shop->id,$rows,$plan) : [];
                $token = hash('sha256', json_encode([$plan['review_token'], (int)$r->user()->id, $publish,$publishFixed,$fixedIds], JSON_THROW_ON_ERROR));
                if (!$apply) {
                    return ['destination'=>$shop->name,'counts'=>$plan['counts'],'review'=>$plan['review'],'token'=>$token,
                        'new_quotes_visible'=>$publish,'publish_checked_fixed'=>$publishFixed,'existing_matching_fixed_to_publish'=>count($fixedIds)];
                }
                if (!hash_equals($token, $data['token'])) {
                    throw new \RuntimeException('The file, publication choice or catalogue changed. Preview again.');
                }
                $result = ShopRepairImport::run($rows,'apply',(int)$shop->id,$shop->name,(int)$r->user()->id,$plan['review_token']);
                $resolved = ShopRepairImport::resolvedQuotes($rows,(int)$shop->id,$shop->name);
                $quotes = Quotes::addResolved($shop->id,$resolved['rows'],$publish);
                $quotes['deferred'] += $resolved['skipped'];
                $fixedPublished = 0;
                if ($publishFixed) {
                    $current = ShopRepairImport::run($rows,'verify',(int)$shop->id,$shop->name);
                    $ids = Quotes::fixedToPublish($shop->id,$rows,$current);
                    foreach (array_chunk($ids, 400) as $group) {
                        $fixedPublished += DB::table('ra_repair_services')->where('ra_shop_id',$shop->id)
                            ->whereIn('id',$group)->where('publish_website',false)->update(['publish_website'=>true,'updated_at'=>now()]);
                    }
                }
                return ['destination'=>$shop->name,'counts'=>$result['counts'],'quotations'=>$quotes,'fixed_published'=>$fixedPublished];
            }, 3);
        } catch (\RuntimeException $e) {
            if ($e instanceof \PDOException || $e instanceof \Illuminate\Database\QueryException) {
                throw $e;
            }
            throw ValidationException::withMessages(['sheet'=>$e->getMessage()]);
        }
        return response()->json($summary);
    }

    public function preview(Request $r) { return $this->import($r, false); }
    public function apply(Request $r) { return $this->import($r, true); }

    public function addOffer(Request $r)
    {
        $shop = $this->shop($r);
        $d = $r->validate(['device_id'=>'required|integer|min:1','service'=>'required|string|max:160',
            'published'=>'sometimes|boolean','replace_web_fixed'=>'sometimes|boolean']);
        Quotes::manualOffer($shop->id,(int)$d['device_id'],$d['service'],$r->boolean('published'),$r->boolean('replace_web_fixed'));
        return back()->with('message','Quotation service saved.');
    }

    public function removeOffer(Request $r, int $id)
    {
        Quotes::removeUnused($this->shop($r)->id,$id);
        return back()->with('message','Unused quotation service removed.');
    }

    public function offerVisibility(Request $r, int $id)
    {
        $shop = $this->shop($r);
        $r->validate(['published'=>'required|boolean']);
        DB::transaction(function () use ($shop,$id,$r) {
            $offer = DB::table(Quotes::OFFERS)->where('ra_shop_id', $shop->id)->where('id',$id);
            abort_unless((clone $offer)->lockForUpdate()->first(),404);
            $offer->update(['published'=>$r->boolean('published'),'updated_at'=>now()]);
        });
        return back()->with('message','Quotation service visibility saved.');
    }

    public function modelVisibility(Request $r, int $id)
    {
        $shop = $this->shop($r);
        $r->validate(['visible'=>'required|boolean']);
        DB::transaction(function () use ($shop,$id,$r) {
            abort_unless(DB::table('ra_catalog_devices')->where('id',$id)->where('ra_shop_id',$shop->id)->lockForUpdate()->first(),404);
            $key = ['ra_shop_id'=>$shop->id,'device_id'=>$id];
            if ($r->boolean('visible')) {
                DB::table(Quotes::HIDDEN)->where($key)->delete();
            } else {
                DB::table(Quotes::HIDDEN)->insertOrIgnore($key);
            }
        });
        return back()->with('message','Repair website visibility saved.');
    }

    public function catalogue(Request $r)
    {
        $shop = $this->publicShop();
        $filter = $r->validate(['q'=>'nullable|string|max:120','model'=>'nullable|integer|min:1','offer'=>'nullable|integer|min:1']);
        $base = Quotes::publicOffers($shop);
        $models = (clone $base)->when(!empty($filter['q']), fn($q)=>$q->where(fn($s)=>$s->where('d.model','like','%'.$filter['q'].'%')
            ->orWhere('b.name','like','%'.$filter['q'].'%')->orWhere('t.name','like','%'.$filter['q'].'%')
            ->orWhere('q.service','like','%'.$filter['q'].'%')))
            ->select('d.id','t.name as category','b.name as brand','d.model')->distinct()->orderBy('t.name')->orderBy('b.name')->orderBy('d.model')
            ->paginate(30)->withQueryString();
        $services = collect();
        if (!empty($filter['model'])) {
            $services = (clone $base)->where('d.id',$filter['model'])->orderBy('q.service')
                ->get(['q.id','q.service','b.name as brand','d.model']);
            abort_if($services->isEmpty(),404);
        }
        $signedBranch = $r->attributes->get(ResolveRegisteredStorefrontDomain::QUOTE_BRANCH);
        $branches = StorefrontTenant::branches();
        if ($signedBranch !== null) {
            $branches = $branches->where('id', $signedBranch)->values();
        }
        return view('ra.quote-catalogue.public', ['models'=>$models,'services'=>$services,'filter'=>$filter,
            'branches'=>$branches,'signedTestweb'=>$signedBranch !== null,'requestKey'=>(string) Str::uuid(),
            'shopName'=>DB::table('ra_shops')->where('id',$shop)->value('name')]);
    }

    public function receive(Request $r)
    {
        $shop = $this->publicShop();
        $model = null;
        if ($r->query->has('model')) {
            $model = filter_var($r->query('model'), FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
            abort_if($model === false, 404);
        }
        try {
            $data = $r->validate(['branch'=>'required|integer|min:1','offer'=>'required|integer|min:1',
                'name'=>'required|string|min:2|max:120','email'=>'required|email:rfc|max:254',
                'message'=>'nullable|string|max:2000','request_key'=>'required|uuid']);
            $signedBranch = $r->attributes->get(ResolveRegisteredStorefrontDomain::QUOTE_BRANCH);
            abort_if($signedBranch !== null && (int) $data['branch'] !== $signedBranch, 404);
            Quotes::receive($shop, $data + ['model'=>$model], $signedBranch);
        } catch (ValidationException $error) {
            // Forms opened before the update posted to a generic URL. Resolve their selected offer if available.
            if ($model === null) {
                $offer = filter_var($r->input('offer'), FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
                if ($offer !== false) {
                    $model = Quotes::publicOffers($shop)->where('q.id',$offer)->value('q.device_id');
                }
            }
            if ($model !== null) {
                $error->redirectTo(route('storefront.repair-quotes.catalogue',['model'=>(int)$model],false));
            }
            throw $error;
        }
        return redirect()->route('storefront.repair-quotes.catalogue', [], 303)
            ->with('message','Your quotation request has reached the shop. The team can now contact you with a price.');
    }
}
