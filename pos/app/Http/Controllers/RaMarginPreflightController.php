<?php
namespace App\Http\Controllers;

use App\Models\RaShop;
use App\Services\RaMarginResaleEvidence;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/** Read-only suitability audit: NEVER authorizes actual HMRC margin eligibility. */
class RaMarginPreflightController extends Controller
{
    public function index(Request $request)
    {
        $user=$request->user();
        abort_unless($user && $user->ra_shop_id && $user->ra_status==='active' && !$user->trashed() && $user->ra_role==='owner',403);
        $shop=(int)$user->ra_shop_id;
        abort_unless(RaShop::whereKey($shop)->where('status','approved')->exists(),403);
        $data=$request->validate(['branch'=>'nullable|integer|min:1']);
        $branches=DB::table('ra_branches')->where('ra_shop_id',$shop)->whereNull('deleted_at')->orderBy('name')->get(['id','name','is_active']);
        $allowed=$branches->pluck('id')->map(function($id){return (int)$id;})->all();
        $branchId=(int)($data['branch']??(count($allowed)?$allowed[0]:0));
        abort_unless(!$branchId || in_array($branchId,$allowed,true),403);
        $branch=$branches->firstWhere('id',$branchId);
        $config=$branchId?DB::table('ra_branch_tax_settings')->where('ra_shop_id',$shop)->where('ra_branch_id',$branchId)->first():null;
        $shopTax=DB::table('ra_tax_settings')->where('ra_shop_id',$shop)->first();
        $configurationIssues=[];
        if(!$shopTax || $shopTax->vat_registration_status!=='registered') $configurationIssues[]='Shop VAT registration is not recorded as registered.';
        if(!$shopTax || !$shopTax->margin_scheme_enabled) $configurationIssues[]='The shop margin-scheme setting is off.';
        if(!$config || $config->vat_registration_status!=='registered' || $config->tax_treatment!=='margin_preparation') $configurationIssues[]='The branch needs registered VAT status and margin preparation settings.';
        if(!$branch || !$branch->is_active) $configurationIssues[]='The branch is not active for checkout.';
        $entries=collect();
        if($branchId){
            $entries=DB::table('ra_margin_evidence as e')
                ->join('ra_products as p',function($join)use($shop){$join->on('p.id','=','e.ra_product_id')->where('p.ra_shop_id','=',$shop);})
                ->where('e.ra_shop_id',$shop)->where('e.ra_branch_id',$branchId)
                ->select('e.*','p.name as product_name','p.serialized as is_serialized','p.is_active as product_active','p.price_pence as current_sale_pence')
                ->orderByDesc('e.id')->limit(100)->get();
        }
        $rows=$entries->map(function($e)use($shop,$branchId,$configurationIssues){
            $reasons=$configurationIssues;
            $consumed=$e->ra_sale_line_id!==null || DB::table('ra_margin_sale_postings')
                ->where('ra_shop_id',$shop)->where('ra_margin_evidence_id',$e->id)->exists();
            $reviewLabel=match($e->eligibility_status){
                'tax_approved'=>'Owner tax approval recorded',
                'approved_for_review'=>'Evidence review complete; owner tax approval pending',
                'pending_review'=>'Awaiting evidence review',
                'rejected'=>'Evidence rejected',
                default=>'Review state needs checking',
            };
            if($consumed){
                $reviewLabel='Used by an earlier sale';
                $reasons[]='This evidence is preserved with its original sale. A returned device needs a separate resale-evidence version.';
            } elseif($e->eligibility_status!=='tax_approved') {
                $reasons[]=match($e->eligibility_status){
                    'approved_for_review'=>'Record the owner tax approval after checking the acquisition evidence.',
                    'pending_review'=>'Complete the evidence review, then the owner tax approval.',
                    'rejected'=>'The evidence is rejected and cannot be used for a margin sale.',
                    default=>'Review the saved evidence status before checkout.',
                };
            }
            if((int)$e->purchase_pence<1)$reasons[]='A positive acquisition cost is required.';
            if(!$e->serial)$reasons[]='A verified IMEI/serial is required for owner tax approval.';
            if(!$e->is_serialized)$reasons[]='Margin posting supports a single serialized unit.';
            if(!$e->product_active)$reasons[]='The product is not active for checkout.';
            if($e->supplier_type==='other_review')$reasons[]='Supplier eligibility is unresolved.';
            if($e->serial){
                $available=DB::table('ra_serial_units')->where('ra_shop_id',$shop)->where('ra_branch_id',$branchId)
                    ->where('ra_product_id',$e->ra_product_id)->where('serial',$e->serial)->where('status','in_stock')->exists();
                if(!$available)$reasons[]='The IMEI/serial is not currently in stock at this branch.';
            }
            if($e->ra_catalog_buy_intake_id){
                $intake=DB::table('ra_catalog_buy_intakes')->where('id',$e->ra_catalog_buy_intake_id)
                    ->where('ra_shop_id',$shop)->where('ra_branch_id',$branchId)->where('product_id',$e->ra_product_id)->first();
                if(!$intake || (int)$intake->acquisition_pence!==(int)$e->purchase_pence)$reasons[]='The acquisition link is missing or its cost differs.';
            }
            if(!$consumed && $e->serial){
                $service=app(RaMarginResaleEvidence::class);
                if($e->resale_source_evidence_id || $e->resale_return_line_id){
                    try {
                        $context=$service->context($shop,(int)$e->resale_return_line_id,false);
                        $service->assertVersion($e,$context);
                    } catch(ValidationException $error){
                        foreach($error->errors() as $messages) foreach($messages as $message)$reasons[]=$message;
                    } catch(HttpExceptionInterface $error){
                        if(!in_array($error->getStatusCode(),[404,409],true)) throw $error;
                        $reasons[]=$error->getStatusCode()===404
                            ? 'The linked return evidence cannot be found for this shop.'
                            : 'The linked payment or return evidence needs an integrity review before resale.';
                    }
                } elseif($service->hasConsumedHistory($shop,$e->serial)){
                    $reasons[]='This serial has prior margin-sale history. Use its verified return to prepare resale evidence.';
                }
            }
            $stock=(int)DB::table('ra_stocks')->where('ra_shop_id',$shop)->where('ra_branch_id',$branchId)
                ->where('ra_product_id',$e->ra_product_id)->value('quantity');
            $holds=DB::table('ra_stripe_stock_reservations')->where('ra_shop_id',$shop)->where('ra_branch_id',$branchId)
                ->where('ra_product_id',$e->ra_product_id)->where('status','reserved');
            if($stock-(int)(clone $holds)->sum('quantity')<1)$reasons[]='There is no unreserved stock quantity for this product at this branch.';
            if($e->serial && (clone $holds)->where('serial',$e->serial)->exists())$reasons[]='This IMEI/serial is reserved for an online payment.';
            if($e->proposed_sale_pence!==null && (int)$e->proposed_sale_pence!==(int)$e->current_sale_pence)
                $reasons[]='The evidence sale price differs from the current product price. Review it before checkout.';
            // The existing checkout uses current product price when no proposal is saved.
            $previewPrice=(int)($e->proposed_sale_pence??$e->current_sale_pence);
            $margin=max(0,$previewPrice-(int)$e->purchase_pence);
            $vat=intdiv($margin+3,6); // 20% VAT-inclusive margin, rounded to penny.
            return ['e'=>$e,'reasons'=>array_values(array_unique($reasons)),'review_label'=>$reviewLabel,
                'preview_price'=>$previewPrice,'preview_source'=>$e->proposed_sale_pence===null?'Current product price':'Evidence sale price',
                'margin'=>$margin,'vat'=>$vat];
        });
        return view('ra.operations.margin_preflight',compact('branches','branchId','config','shopTax','configurationIssues','rows'));
    }
}
