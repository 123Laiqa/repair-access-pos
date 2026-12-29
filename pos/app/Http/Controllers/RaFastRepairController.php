<?php

namespace App\Http\Controllers;

use App\Services\RaCounterBookingEmail;
use App\Support\RaCounterBookingAccess;
use App\Services\RaCustomerRecords;
use App\Models\{RaBranch, RaShop};
use App\Services\Marketing\Screens\JobChannels;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use App\Support\RaRepairServiceIdentity as Identity;
use Illuminate\Validation\ValidationException;

/** Fast booking: service search, one-step custom service, branch service modes and repair intake. */
class RaFastRepairController extends Controller
{
    private const MODES = ['shop_drop_off', 'postal_repair', 'collect_my_device', 'fix_at_my_address'];
    private const NAMES = [
        'shop_drop_off' => 'Shop Drop Off',
        'postal_repair' => 'Postal Repair',
        'collect_my_device' => 'Collect My Device',
        'fix_at_my_address' => 'Fix At My Address',
    ];

    private function shop(Request $request, array $roles): int
    {
        $user=$request->user();
        abort_unless($user && $user->ra_shop_id && $user->ra_status === 'active' &&
            !$user->trashed() && in_array($user->ra_role,$roles,true),403);
        abort_unless(RaShop::whereKey($user->ra_shop_id)->where('status','approved')->exists(),403);
        return (int)$user->ra_shop_id;
    }

    private function allowedBranches(Request $request, array $roles)
    {
        $shop=$this->shop($request,$roles);
        $q=RaBranch::query()->where('ra_shop_id',$shop)->where('is_active',true);
        if($request->user()->ra_role !== 'owner') {
            $q->whereHas('employees',fn($sub)=>$sub->where('users.id',$request->user()->id)
                ->where('ra_branch_user.ra_shop_id',$shop));
        }
        return $q->orderBy('name')->get();
    }

    private function branch(Request $request, int $id, array $roles): RaBranch
    {
        $branch=$this->allowedBranches($request,$roles)->firstWhere('id',$id);
        abort_unless($branch,403,'This branch is not assigned to your account.');
        return $branch;
    }

    private function money(string $amount): int
    {
        if(!preg_match('/^\d{1,8}(?:\.\d{1,2})?$/D',$amount)) {
            throw ValidationException::withMessages(['price'=>'Enter a valid GBP amount.']);
        }
        [$a,$b]=array_pad(explode('.',$amount),2,'');
        return ((int)$a*100)+(int)str_pad($b,2,'0');
    }

    private function key(string $text): string
    {
        $text=mb_strtolower(trim($text));
        return (string)preg_replace('/\s+/u',' ', $text);
    }

    private function audit(Request $request, int $shop, string $action, array $extra=[]): void
    {
        DB::table('ra_audit_logs')->insert([
            'actor_id'=>$request->user()->id,'ra_shop_id'=>$shop,'action'=>$action,
            'details'=>json_encode($extra),'created_at'=>now(),'updated_at'=>now(),
        ]);
    }

    /** Search only this shop's active repair services; longest model prefix resolves the typed model. */
    public function search(Request $request): JsonResponse
    {
        $branches = RaCounterBookingAccess::branches($request);
        abort_unless($request->user()->ra_role === 'owner' || $branches->exists(), 403);
        $shop = (int) $request->user()->ra_shop_id;
        $data=$request->validate(['q'=>'nullable|string|max:220','device_service_id'=>'nullable|integer|min:1']);
        $input=trim($data['q']??'');
        if (!empty($data['device_service_id'])) return $this->searchSelectedDevice($shop,(int)$data['device_service_id'],$input);
        if ($request->filled('together')) return $this->bookedTogether($request,$shop,(int)$request->query('together'));
        if(mb_strlen($input)<2) return response()->json(['model'=>null,'services'=>[]]);
        $q=$this->key($input);
        $active=DB::table('ra_repair_services')->where('ra_shop_id',$shop)->where('is_active',true);
        $brands=(clone $active)->distinct()->pluck('device_brand');
        $prefixes=[$q];
        foreach ($brands as $brand) {
            $brand=Identity::key($brand);
            if ($brand!=='' && str_starts_with($q,$brand.' ')) $prefixes[]=substr($q,strlen($brand)+1);
        }
        $keys=[];
        foreach ($prefixes as $prefix) {
            $key='';
            foreach (explode(' ',$prefix) as $word) {
                $key=trim($key.' '.$word);
                $keys[$key]=true;
            }
        }
        $models=(clone $active)->whereIn('model_key',array_keys($keys))->distinct()
            ->get(['device_id','model_key','device_brand','device_model']);
        $candidates=[]; $longest=0;
        $legacyModels=[];
        foreach ($models as $model) {
            if (!$model->device_id && $this->ambiguousLegacy($shop,$model,$legacyModels)) continue;
            foreach ([$model->model_key,Identity::key($model->device_brand).' '.$model->model_key] as $prefix) {
                $length=mb_strlen($prefix);
                if (($q!==$prefix && !str_starts_with($q,$prefix.' ')) || $length<$longest) continue;
                if ($length>$longest) $candidates=[];
                $identity=$model->device_id?'model:'.$model->device_id:'name:'.Identity::textIdentity($model->device_brand,$model->device_model);
                $candidates[$identity]=$model;
                $longest=$length;
            }
        }
        $fields=['id','device_id','device_brand','device_model','repair_name','price_pence'];
        if ($candidates) {
            $suffix=trim(mb_substr($q,$longest));
            $query=(clone $active)->where(function($query) use($candidates){
                foreach($candidates as $row) {
                    if ($row->device_id) $query->orWhere('device_id',$row->device_id);
                    else $query->orWhere(fn($pair)=>$pair->whereNull('device_id')->where('device_brand',$row->device_brand)->where('model_key',$row->model_key));
                }
            });
            if ($suffix!=='') {
                $aliases=['mic'=>'microphone','batt'=>'battery','charging'=>'charge','display'=>'screen','lcd'=>'screen'];
                $first=explode(' ',$suffix)[0]; $word=$aliases[$first]??$first;
                $query->where(fn($sub)=>$sub->where('repair_key','like',$word.'%')->orWhere('repair_key','like','%'.$suffix.'%'));
            }
            $selected=count($candidates)===1?reset($candidates):null;
            return response()->json(['model'=>$selected?['id'=>$selected->device_id,'brand'=>$selected->device_brand,'name'=>$selected->device_model]:null,
                'services'=>$this->labelModels($shop,$query->orderBy('device_brand')->orderBy('device_id')->orderBy('repair_name')->limit(35)->get($fields)),'suffix'=>$suffix]);
        }
        $aliases=['mic'=>'microphone','batt'=>'battery','charging'=>'charge','display'=>'screen','lcd'=>'screen'];
        [$first,$rest]=array_pad(explode(' ',$q,2),2,'');
        $alias=isset($aliases[$first]) ? trim($aliases[$first].' '.$rest) : null;
        $matches=(clone $active)->where(function($sub)use($q,$input,$alias){
            $sub->where('model_key','like','%'.$q.'%')->orWhere('device_brand','like','%'.$input.'%')
                ->orWhere('repair_key','like','%'.$q.'%')->orWhere('repair_name','like','%'.$input.'%');
            if ($alias!==null) $sub->orWhere('repair_key','like','%'.$alias.'%');
        })
            ->orderBy('device_brand')->orderBy('device_model')->orderBy('repair_name')->limit(35)->get($fields);
        return response()->json(['model'=>null,'services'=>$this->labelModels($shop,$matches)]);
    }

    /** A selected service supplies trusted device context for a short second-repair query. */
    /** Repairs this shop has booked on the same ticket as this one, for the same device, at least twice. */
    private function bookedTogether(Request $request, int $shop, int $service): JsonResponse
    {
        $anchor=DB::table('ra_repair_services')->where('ra_shop_id',$shop)->where('id',$service)->where('is_active',true)->first(['id','device_id','device_brand','device_model','repair_name','price_pence']);
        if (!$anchor) return response()->json(['services'=>[]]);
        $names=DB::table('ra_repair_booking_lines as a')->join('ra_repair_booking_lines as b','b.ra_repair_id','=','a.ra_repair_id')
            ->where('a.ra_shop_id',$shop)->whereIn('a.ra_branch_id',RaCounterBookingAccess::branches($request)->pluck('id'))
            ->where('a.repair_name',$anchor->repair_name)->where('b.repair_name','!=',$anchor->repair_name)
            ->groupBy('b.repair_name')->havingRaw('count(*) >= 2')->orderByRaw('count(*) desc')->orderBy('b.repair_name')->limit(3)->pluck('b.repair_name')->all();
        $rows=DB::table('ra_repair_services')->where('ra_shop_id',$shop)->where('is_active',true)->whereIn('repair_name',$names)
            ->where(fn($q)=>$anchor->device_id ? $q->where('device_id',$anchor->device_id) : $q->whereNull('device_id')->where('model_key',Identity::key($anchor->device_model)))
            ->orderBy('repair_name')->get(['id','device_id','device_brand','device_model','repair_name','price_pence']);
        $same=$this->labelModels($shop,collect([clone $anchor]))->first()?->device_identity;
        return response()->json(['services'=>$this->labelModels($shop,$rows)->filter(fn($r)=>$r->device_identity===$same)->values()]);
    }
    private function searchSelectedDevice(int $shop, int $serviceId, string $input): JsonResponse
    {
        $anchor=DB::table('ra_repair_services')->where('ra_shop_id',$shop)->where('id',$serviceId)->where('is_active',true)->first();
        $cache=[];
        $identity=$anchor ? $this->serviceIdentity($shop,$anchor,$cache) : null;
        if ($identity===null) throw ValidationException::withMessages(['device_service_id'=>'The selected device repair is no longer available. Choose it again.']);
        $deviceId=str_starts_with($identity,'model:') ? (int)substr($identity,6) : null;
        $query=DB::table('ra_repair_services')->where('ra_shop_id',$shop)->where('is_active',true)
            ->where(function($q)use($anchor,$deviceId){
                if ($deviceId) $q->where('device_id',$deviceId)->orWhere(fn($legacy)=>$legacy->whereNull('device_id')->where('model_key',Identity::key($anchor->device_model)));
                else $q->whereNull('device_id')->where('model_key',Identity::key($anchor->device_model));
            });
        $suffix=$this->key($input);
        $prefixes=[Identity::key($anchor->device_brand).' '.Identity::key($anchor->device_model),Identity::key($anchor->device_model)];
        usort($prefixes,fn($a,$b)=>mb_strlen($b)<=>mb_strlen($a));
        foreach ($prefixes as $prefix) if ($suffix===$prefix || str_starts_with($suffix,$prefix.' ')) {
            $suffix=trim(mb_substr($suffix,mb_strlen($prefix))); break;
        }
        if ($suffix!=='') {
            $aliases=['mic'=>'microphone','batt'=>'battery','charging'=>'charge','display'=>'screen','lcd'=>'screen'];
            $first=explode(' ',$suffix)[0]; $word=$aliases[$first]??$first;
            $query->where(fn($q)=>$q->where('repair_key','like',$word.'%')->orWhere('repair_key','like','%'.$suffix.'%'));
        }
        $rows=$this->labelModels($shop,$query->orderBy('repair_name')->get(['id','device_id','device_brand','device_model','repair_name','price_pence']))
            ->filter(fn($row)=>$row->device_identity===$identity)->take(35)->values();
        return response()->json(['model'=>['id'=>$deviceId,'brand'=>$anchor->device_brand,'name'=>$anchor->device_model],
            'device_identity'=>$identity,'services'=>$rows,'suffix'=>$suffix]);
    }

    private function labelModels(int $shop, $services)
    {
        $types=DB::table('ra_catalog_devices as d')->join('ra_device_types as t',function($j) {
            $j->on('t.id','=','d.device_type_id')->on('t.ra_shop_id','=','d.ra_shop_id');
        })->where('d.ra_shop_id',$shop)->whereIn('d.id',$services->pluck('device_id')->filter())->pluck('t.name','d.id');
        $identities=[];
        return $services->filter(function($row) use ($types,$shop,&$identities) {
            $identity=$this->serviceIdentity($shop,$row,$identities);
            if ($identity===null) return false;
            $row->device_type=$types->get($row->device_id);
            $row->device_identity=$identity;
            return true;
        })->values();
    }

    /** Stable identity for one device, including unambiguous historical service rows. */
    private function serviceIdentity(int $shop, object $service, array &$cache, bool $lock=false): ?string
    {
        $key=$service->device_id ? 'id:'.$service->device_id : 'name:'.Identity::textIdentity($service->device_brand,$service->device_model);
        if (array_key_exists($key,$cache)) return $cache[$key];
        $ids=$service->device_id ? [(int)$service->device_id]
            : Identity::catalogueDeviceIds($shop,$service->device_brand,$service->device_model);
        if (count($ids)>1) return $cache[$key]=null;
        if ($ids) {
            $query=DB::table('ra_catalog_devices')->where('ra_shop_id',$shop)->where('id',$ids[0])->where('active',1);
            if ($lock) $query->lockForUpdate();
            return $cache[$key]=$query->first(['id']) ? 'model:'.$ids[0] : null;
        }
        return $cache[$key]='legacy:'.hash('sha256',Identity::textIdentity($service->device_brand,$service->device_model));
    }

    private function ambiguousLegacy(int $shop, object $row, array &$cache): bool
    {
        $key=Identity::textIdentity($row->device_brand,$row->device_model);
        return $cache[$key]??=count(Identity::catalogueDeviceIds($shop,$row->device_brand,$row->device_model))>1;
    }

    public function createService(Request $request): JsonResponse
    {
        $shop=$this->shop($request,['owner','manager','cashier']);
        $data=$request->validate([
            'device_brand'=>'nullable|string|max:100','device_model'=>'nullable|string|max:130',
            'repair_name'=>'nullable|string|max:180','price'=>'required|regex:/^\d{1,8}(\.\d{1,2})?$/',
            'device_id'=>'nullable|integer','repair_type_id'=>'nullable|integer',
        ]);
        if(!$request->filled('device_id') && (!$request->filled('device_brand') || !$request->filled('device_model') || !$request->filled('repair_name'))) {
            throw ValidationException::withMessages(['repair_name'=>'Provide a model, brand and repair name.']);
        }
        // The modern form sends IDs; keep legacy text payloads supported for existing clients.
        if($request->filled('device_id') || $request->filled('repair_type_id')) {
            $chosen=$request->validate(['device_id'=>'required|integer','repair_type_id'=>'required|integer']);
            $device=DB::table('ra_catalog_devices')->where('ra_shop_id',$shop)->where('id',$chosen['device_id'])->where('active',1)->first();
            $type=DB::table('ra_repair_type_names')->where('id',$chosen['repair_type_id'])->first();
            if(!$device || !$device->device_type_id || !$device->device_brand_id || !$type) {
                throw ValidationException::withMessages(['device_id'=>'Choose a valid device and repair type.']);
            }
            $data['device_brand']=$device->brand;
            $data['device_model']=$device->model;
            $data['repair_name']=$type->name;
        }
        $model=Identity::key($data['device_model']);$repair=Identity::key($data['repair_name']);
        $deviceId=$data['device_id']??null;
        if (!$deviceId) {
            $ids=Identity::catalogueDeviceIds($shop,$data['device_brand'],$data['device_model']);
            if (count($ids)>1) throw ValidationException::withMessages(['device_id'=>'Choose the device type, brand and model from the device library.']);
            $deviceId=$ids[0]??null;
        }
        $id=DB::transaction(function()use($request,$shop,$data,$model,$repair,$deviceId){
            // Serialize counter creates for legacy text and ID callers, including the no-row case.
            DB::table('ra_shops')->where('id',$shop)->lockForUpdate()->first();
            if ($deviceId!==null) {
                $device=DB::table('ra_catalog_devices')->where('ra_shop_id',$shop)->where('id',$deviceId)->first();
                if (Identity::query($shop,$device,$data['repair_name'])->exists()) throw ValidationException::withMessages(['repair_name'=>'This model already has that repair service.']);
                $id=Identity::save($shop,$device,$data['repair_name'],['price_pence'=>$this->money($data['price']),'is_active'=>true]);
            } else {
                if (Identity::legacy($shop,$data['device_brand'],$data['device_model'],$data['repair_name'])) throw ValidationException::withMessages(['repair_name'=>'This model already has that repair service.']);
                $id=DB::table('ra_repair_services')->insertGetId([
                    'ra_shop_id'=>$shop,'device_brand'=>trim($data['device_brand']),'device_model'=>trim($data['device_model']),
                    'repair_name'=>trim($data['repair_name']),'model_key'=>$model,'repair_key'=>$repair,
                    'price_pence'=>$this->money($data['price']),'is_active'=>true,'created_at'=>now(),'updated_at'=>now(),
                ]);
            }
            $this->audit($request,$shop,'repair.service_created',['service_id'=>$id]);
            return $id;
        },3);
        $identityCache=[];
        $created=DB::table('ra_repair_services')->where('ra_shop_id',$shop)->where('id',$id)->first();
        return response()->json(['id'=>$id,'device_id'=>$deviceId,'device_identity'=>$this->serviceIdentity($shop,$created,$identityCache),'repair_name'=>$data['repair_name'],
            'price_pence'=>$this->money($data['price']),'device_model'=>$data['device_model'],
            'device_brand'=>$data['device_brand']],201);
    }

    public function settings(Request $request)
    {
        $shop=$this->shop($request,['owner','manager']);
        $branches=$this->allowedBranches($request,['owner','manager']);
        $selected=(int)$request->query('branch_id',($branches->first()?->id??0));
        if($selected && !$branches->contains('id',$selected)) abort(403);
        $settings=DB::table('ra_repair_mode_settings')->where('ra_shop_id',$shop)
            ->where('ra_branch_id',$selected)->get()->keyBy('mode');
        if($selected && $settings->isEmpty()) {
            $settings=collect(['shop_drop_off'=>(object)['enabled'=>true,'charge_pence'=>0]]);
        }
        return view('ra.operations.repair_settings',[ 'branches'=>$branches,'selected'=>$selected,
            'settings'=>$settings,'names'=>self::NAMES]);
    }

    public function saveSettings(Request $request)
    {
        $shop=$this->shop($request,['owner','manager']);
        $data=$request->validate(['branch_id'=>'required|integer',
            'enabled'=>'nullable|array','enabled.*'=>'nullable|in:1',
            'charge'=>'required|array','charge.*'=>'required|regex:/^\d{1,8}(\.\d{1,2})?$/']);
        $branch=$this->branch($request,(int)$data['branch_id'],['owner','manager']);
        foreach(self::MODES as $mode) {
            if(!isset($data['charge'][$mode])) throw ValidationException::withMessages(['charge'=>'Set a valid charge for every repair method (use 0.00 for free).']);
        }
        DB::transaction(function()use($request,$shop,$branch,$data){
            foreach(self::MODES as $mode) {
                DB::table('ra_repair_mode_settings')->updateOrInsert(
                    ['ra_shop_id'=>$shop,'ra_branch_id'=>$branch->id,'mode'=>$mode],
                    ['enabled'=>isset($data['enabled'][$mode]),'charge_pence'=>$this->money($data['charge'][$mode]),
                        'created_at'=>now(),'updated_at'=>now()]);
            }
            $this->audit($request,$shop,'repair.methods_updated',['branch_id'=>$branch->id]);
        });
        return redirect()->route('ra.repair.settings',['branch_id'=>$branch->id])->with('message','Repair methods saved for this branch.');
    }

    public function quickPage(Request $request)
    {
        $branches = RaCounterBookingAccess::branches($request)->orderBy('name')->get();
        abort_unless($request->user()->ra_role === 'owner' || $branches->isNotEmpty(), 403);
        $shop = (int) $request->user()->ra_shop_id;
        if ($request->has('customer_search')) {
            $data = $request->validate(['customer_search' => ['required', 'string', 'min:2', 'max:100'], 'branch_id' => ['required', 'integer']]);
            abort_unless($branches->contains('id', (int) $data['branch_id']), 403);
            $term = trim($data['customer_search']);
            if (mb_strlen($term) < 2) return response()->json([])->header('Cache-Control', 'private, no-store');
            $pattern = '%' . strtr($term, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
            $customers = DB::table('ra_customers')->where('ra_shop_id', $shop)
                ->whereNotIn('id', DB::table('ra_counter_walk_in_customers')
                    ->where('ra_shop_id', $shop)->select('ra_customer_id'))
                ->where(function ($query) use ($pattern) {
                    $query->whereRaw("name LIKE ? ESCAPE '!'", [$pattern])
                        ->orWhereRaw("phone LIKE ? ESCAPE '!'", [$pattern])
                        ->orWhereRaw("email LIKE ? ESCAPE '!'", [$pattern]);
                })->orderBy('name')->orderBy('id')->limit(12)->get(['id', 'name', 'phone', 'email']);
            return response()->json($customers)->header('Cache-Control', 'private, no-store');
        }
        $key = \App\Services\RaShopLayouts::for($request->user())['key'];
        $sheet = in_array($key, config('ra_layouts2.gated'), true);
        return view($sheet ? 'ra.layouts2.book_page' : 'ra.operations.quick_repair', $this->bookingData($request, $branches));
    }

    /** Everything a booking screen needs: people, methods, devices and what was typed before a mistake. */
    public function bookingData(Request $request, $branches = null): array
    {
        $shop = (int) $request->user()->ra_shop_id;
        $branches ??= RaCounterBookingAccess::branches($request)->orderBy('name')->get();
        $assignments=DB::table('ra_branch_user')->where('ra_shop_id',$shop)
            ->whereIn('ra_branch_id',$branches->pluck('id'))->get(['user_id','ra_branch_id'])->groupBy('user_id');
        $technicians=DB::table('users')->where('ra_shop_id',$shop)->where('ra_role','technician')
            ->whereIn('id',$assignments->keys())->where('ra_status','active')->whereNull('deleted_at')
            ->orderBy('name')->orderBy('id')->get(['id','name']);
        foreach ($technicians as $technician) {
            $technician->branch_ids=$assignments->get($technician->id,collect())->pluck('ra_branch_id')->map(fn($id)=>(int)$id)->values()->all();
        }
        $modes=DB::table('ra_repair_mode_settings')->where('ra_shop_id',$shop)
            ->whereIn('ra_branch_id',$branches->pluck('id'))->where('enabled',true)->get();
        // Newly created branches have a safe default of drop-off only, until their owner configures methods.
        $configured=DB::table('ra_repair_mode_settings')->where('ra_shop_id',$shop)
            ->whereIn('ra_branch_id',$branches->pluck('id'))->distinct()->pluck('ra_branch_id')->all();
        foreach($branches as $b) if(!in_array($b->id,$configured)) {
            $modes->push((object)['ra_branch_id'=>$b->id,'mode'=>'shop_drop_off','charge_pence'=>0]);
        }
        $preferences=RaCounterSettingsController::preferences($shop);
        $deviceTypes=DB::table('ra_device_types')->where('ra_shop_id',$shop)->orderBy('name')->get(['id','name']);
        $deviceBrands=DB::table('ra_device_brands')->where('ra_shop_id',$shop)->orderByRaw(\App\Support\RaBrandOrder::sql('name'))->orderBy('name')->get(['id','name','device_type_id']);
        $deviceModels=DB::table('ra_catalog_devices')->where('ra_shop_id',$shop)->where('active',1)
            ->whereNotNull('device_type_id')->whereNotNull('device_brand_id')->orderBy('model')
            ->get(['id','model','brand','device_type_id','device_brand_id']);
        $repairTypes=DB::table('ra_repair_type_names')->orderBy('name')->get(['id','name']);
        $receiptDefault = RaCounterBookingEmail::receiptDefault($shop);
        $oldLines=$request->old('services',[]);
        if (!$oldLines && $request->old('service_id')) $oldLines=[['service_id'=>$request->old('service_id'),'repair_price'=>$request->old('repair_price')]];
        $oldLines=is_array($oldLines) ? array_slice($oldLines,0,20) : [];
        $oldIds=array_filter(array_map(fn($line)=>is_array($line) ? (int)($line['service_id']??0) : 0,$oldLines));
        $restored=$this->labelModels($shop,DB::table('ra_repair_services')->where('ra_shop_id',$shop)
            ->where('is_active',true)->whereIn('id',$oldIds)->get(['id','device_id','device_brand','device_model','repair_name','price_pence']))->keyBy('id');
        $restoredServices=[];
        foreach ($oldLines as $line) {
            if (!is_array($line) || !($service=$restored->get((int)($line['service_id']??0)))) continue;
            $price=is_scalar($line['repair_price']??null) ? mb_substr((string)$line['repair_price'],0,48) : number_format($service->price_pence/100,2,'.','');
            $restoredServices[]=array_merge((array)$service,['repair_price'=>$price]);
        }
        // Filled in from the Repair Agent chat: this shop's own repairs at its own prices. Nothing is saved until the person books it.
        $asked=is_string($request->query('add')) ? array_slice(array_filter(array_map('intval',explode(',',$request->query('add')))),0,20) : [];
        if ($asked && !$oldLines) {
            $rows=$this->labelModels($shop,DB::table('ra_repair_services')->where('ra_shop_id',$shop)->where('is_active',true)->whereIn('id',$asked)
                ->orderBy('id')->get(['id','device_id','device_brand','device_model','repair_name','price_pence']));
            foreach ($rows as $row) if ($row->device_identity===$rows->first()->device_identity) $restoredServices[]=(array)$row+['repair_price'=>number_format($row->price_pence/100,2,'.','')];
        }
        $kind=is_string($request->query('repair')) ? $request->query('repair') : '';
        $prefill=['walkIn'=>!$oldLines && $request->boolean('walk_in'),'model'=>(int)$request->integer('model'),
            'repair'=>$kind==='' ? null : $repairTypes->first(fn($t)=>\App\Services\RaLiveChatEva::kinds(\App\Services\RaLiveChatEva::norm($t->name),true)===[$kind])?->id];
        // Words to search for straight away: from the first page's box, or one of its quick buttons.
        $find=is_string($request->query('q')) ? mb_substr(trim($request->query('q')),0,120) : '';
        return compact('restoredServices','receiptDefault','branches','technicians','modes','preferences','deviceTypes','deviceBrands','deviceModels','repairTypes','find','prefill')+['names'=>self::NAMES];
    }

    public function quickCreate(Request $request)
    {
        $branches = RaCounterBookingAccess::branches($request);
        $shop = (int) $request->user()->ra_shop_id;
        $asks = JobChannels::asks($shop);
        $data=$request->validate([
            'branch_id'=>'required|integer','service_id'=>'required_without:services|nullable|integer|min:1',
            'counter_booking_key'=>'required_with:services|required_if:booking_email_receipt,1|required_if:repair_status_consent,1|nullable|uuid',
            'booking_email_receipt'=>'nullable|boolean','repair_status_consent'=>'nullable|boolean',
            'customer_id'=>'nullable|integer', 'customer_name'=>'nullable|string|max:160',
            'customer_phone'=>'nullable|string|max:40', 'customer_email'=>'nullable|email:rfc|max:254',
            'assigned_to'=>'nullable|integer','fulfilment_mode'=>['required',Rule::in(self::MODES)],
            'imei_serial'=>'nullable|string|max:120','notes'=>'nullable|string|max:3000',
            'repair_price'=>'required_without:services|nullable|regex:/^\d{1,8}(\.\d{1,2})?$/',
            'services'=>'nullable|array|min:1|max:20',
            'services.*'=>'required|array:service_id,repair_price',
            'services.*.service_id'=>'required|integer|min:1|distinct',
            'services.*.repair_price'=>'required|string|regex:/^\d{1,8}(\.\d{1,2})?$/',
            'walk_in'=>'nullable|boolean',
            'due_date'=>'nullable|required_with:due_time|date_format:Y-m-d|after_or_equal:today','due_time'=>'nullable|date_format:H:i',
        ] + ($asks ? ['found_by'=>['required_without:found_contact','nullable',Rule::in(array_keys(JobChannels::ANSWERS))],'found_contact'=>'nullable|integer|min:1'] : []),
            ['found_by.required_without'=>'Tap how this customer found you.','due_date.required_with'=>'Choose the day as well as the time.','due_date.after_or_equal'=>'Choose today or a later day.']);
        $branch = $branches->whereKey((int) $data['branch_id'])->first();
        abort_unless($branch, 403, 'This branch is not assigned to your account.');
        $lineInput=isset($data['services']) ? array_values($data['services'])
            : [['service_id'=>$data['service_id'],'repair_price'=>(string)$data['repair_price']]];
        if (empty($data['customer_id']) && empty($data['walk_in']) && !trim((string)($data['customer_name']??''))) {
            throw ValidationException::withMessages(['customer_name'=>'Enter a customer name, or choose Walk-in customer.']);
        }
        try {
        $ticketId=DB::transaction(function()use($request,$shop,$branch,$data,$lineInput){
            // Serializes idempotency, anonymous contact mapping and all counter writes for this shop.
            $currentShop=DB::table('ra_shops')->where('id',$shop)->lockForUpdate()->firstOrFail();
            abort_unless($currentShop->status==='approved',403,'Shop account is not approved.');
            $key = $data['counter_booking_key'] ?? null;
            $fingerprint = hash('sha256',json_encode([$request->user()->id,$data],JSON_THROW_ON_ERROR));
            if ($key && ($original=RaCounterBookingEmail::replay($shop,$key,$fingerprint)) !== null) return $original;
            RaCounterBookingAccess::branch($request, (int) $branch->id);
            $ids=array_map(fn($line)=>(int)$line['service_id'],$lineInput);
            $services=DB::table('ra_repair_services')->where('ra_shop_id',$shop)->where('is_active',true)
                ->whereIn('id',$ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $lines=[]; $identities=[]; $deviceIdentity=null; $repairTotal=0;
            foreach ($lineInput as $position=>$input) {
                $field=isset($data['services']) ? 'services.'.$position.'.service_id' : 'service_id';
                $service=$services->get((int)$input['service_id']);
                $identity=$service ? $this->serviceIdentity($shop,$service,$identities,true) : null;
                if ($identity===null) throw ValidationException::withMessages([$field=>'Choose an active repair for a specific device from your shop.']);
                if ($deviceIdentity!==null && $identity!==$deviceIdentity) throw ValidationException::withMessages(['services'=>'Choose repairs for the same device. Book another device separately.']);
                $deviceIdentity=$identity;
                $pence=$this->money((string)$input['repair_price']);
                $repairTotal+=$pence;
                $lines[]=['service'=>$service,'identity'=>$identity,'price_pence'=>$pence];
            }
            $technicianId=(int)($data['assigned_to']??0);
            if ($technicianId) {
                $match=DB::table('users as u')->join('ra_branch_user as x','x.user_id','=','u.id')
                    ->where('u.ra_shop_id',$shop)->where('u.id',$technicianId)->where('u.ra_role','technician')
                    ->where('u.ra_status','active')->whereNull('u.deleted_at')->where('x.ra_shop_id',$shop)
                    ->where('x.ra_branch_id',$branch->id)->exists();
                if (!$match) throw ValidationException::withMessages(['assigned_to'=>'This technician is not active in the selected branch.']);
            }
            $method=DB::table('ra_repair_mode_settings')->where('ra_shop_id',$shop)
                ->where('ra_branch_id',$branch->id)->where('mode',$data['fulfilment_mode'])
                ->where('enabled',true)->lockForUpdate()->first();
            if(!$method) {
                $configured=DB::table('ra_repair_mode_settings')->where('ra_shop_id',$shop)
                    ->where('ra_branch_id',$branch->id)->exists();
                if(!$configured && $data['fulfilment_mode']==='shop_drop_off') {
                    $method=(object)['mode'=>'shop_drop_off','charge_pence'=>0];
                } else {
                    throw ValidationException::withMessages(['fulfilment_mode'=>'This repair method is disabled for that branch.']);
                }
            }
            $customerId=$this->bookingCustomer($request,$shop,$data);
            $service=$lines[0]['service'];
            $methodCharge=(int)$method->charge_pence;
            if ($methodCharge<0 || $methodCharge>9999999999) throw ValidationException::withMessages(['fulfilment_mode'=>'This repair method charge needs review by the shop owner.']);
            $quote=$repairTotal+$methodCharge;
            $ticketId=DB::table('ra_repairs')->insertGetId([
                'counter_booking_key'=>$key,'counter_booking_hash'=>$key ? $fingerprint : null,
                'ra_shop_id'=>$shop,'ra_branch_id'=>$branch->id,'ra_customer_id'=>$customerId,
                'ra_repair_service_id'=>count($lines)===1 ? $service->id : null,'created_by'=>$request->user()->id,
                'assigned_to'=>$technicianId?:null,'device_brand'=>$service->device_brand,
                'device_model'=>$service->device_model,'fault'=>implode(' + ',array_map(fn($line)=>$line['service']->repair_name,$lines)),
                'imei_serial'=>$data['imei_serial']??null,'notes'=>$data['notes']??null,
                'quote_pence'=>$quote,
                'fulfilment_mode'=>$method->mode,'fulfilment_charge_pence'=>$methodCharge,
                'status'=>'pending','created_at'=>now(),'updated_at'=>now(),
            ]+(!empty($data['due_date']) ? ['due_date'=>$data['due_date'],'due_time'=>$data['due_time']??null] : []));
            foreach ($lines as $position=>$line) {
                $chosen=$line['service'];
                DB::table('ra_repair_booking_lines')->insert([
                    'ra_repair_id'=>$ticketId,'ra_shop_id'=>$shop,'ra_branch_id'=>$branch->id,
                    'ra_repair_service_id'=>$chosen->id,'line_position'=>$position+1,
                    'device_id'=>str_starts_with($line['identity'],'model:') ? (int)substr($line['identity'],6) : null,
                    'device_brand'=>$chosen->device_brand,'device_model'=>$chosen->device_model,
                    'device_identity'=>$line['identity'],'repair_name'=>$chosen->repair_name,'price_pence'=>$line['price_pence'],
                    'created_at'=>now(),'updated_at'=>now(),
                ]);
            }
            $eventId=DB::table('ra_repair_events')->insertGetId(['ra_repair_id'=>$ticketId,'user_id'=>$request->user()->id,
                'old_status'=>null,'new_status'=>'pending','note'=>'Fast counter booking: '.self::NAMES[$method->mode],
                'created_at'=>now(),'updated_at'=>now()]);
            if (!empty($data['booking_email_receipt']) || !empty($data['repair_status_consent'])) {
                $shopName=(string)DB::table('ra_shops')->where('id',$shop)->value('name');
                RaCounterBookingEmail::capture($request,$shop,(int)$branch->id,$customerId,$ticketId,$eventId,$data,$shopName);
            }
            $this->audit($request,$shop,'repair.fast_created',['repair_id'=>$ticketId,'service_id'=>count($lines)===1 ? $service->id : null,
                'service_ids'=>$ids,'line_count'=>count($lines),'quote_pence'=>$quote,
                'method'=>$method->mode,'charge_pence'=>$methodCharge]);
            return $ticketId;
        },3);
        } catch (ValidationException $exception) {
            if ($request->expectsJson() && isset($exception->errors()['duplicate_review'])) {
                return $this->customerMatchResponse($request,$shop,$data);
            }
            throw $exception;
        }
        if ($asks) {
            // The booking is already saved; an answer that can't be stored must never look like a failed booking.
            try { JobChannels::answered($request->user(), (int) $ticketId, $data['found_by'] ?? null, isset($data['found_contact']) ? (int) $data['found_contact'] : null); } catch (ValidationException) {} catch (\Throwable $e) { report($e); }
        }
        if ($request->boolean('marketing_opt_in')) {
            app(RaOperationsController::class)->marketingOptIn($request, $shop, DB::table('ra_repairs')->where('id', $ticketId)->value('ra_customer_id'), 'repair booking', 'repair #'.$ticketId);
        }
        $ticketRoute = route('ra.repairs.show', $ticketId);
        $message = 'Repair booked.';
        if ($request->user()->ra_role === 'technician' && !DB::table('ra_repairs')->where('ra_shop_id', $shop)
            ->where('id', $ticketId)->where('assigned_to', $request->user()->id)->exists()) {
            $ticketRoute = route('ra.fast_repair');
            $message = 'Repair #' . $ticketId . ' booked.';
        }
        if ($request->expectsJson()) {
            if ($request->hasSession()) $request->session()->flash('message', $message);
            return response()->json(['repair_id'=>$ticketId,'redirect_url'=>$ticketRoute],201)
                ->header('Cache-Control','no-store, private');
        }
        return redirect()->to($ticketRoute)->with('message', $message);
    }

    /** Anonymous bookings reuse only an explicit mapping, never a contact guessed by name. */
    private function bookingCustomer(Request $request, int $shop, array $data): int
    {
        $id=(int)($data['customer_id']??0);
        if ($id) {
            $customer=DB::table('ra_customers')->where('ra_shop_id',$shop)->where('id',$id)->lockForUpdate()->first();
            if (!$customer) throw ValidationException::withMessages(['customer_id'=>'Customer is not in your shop.']);
            if (DB::table('ra_counter_walk_in_customers')->where('ra_shop_id',$shop)->where('ra_customer_id',$id)->exists()) {
                throw ValidationException::withMessages(['customer_id'=>'Use the Walk-in option for an anonymous customer, or choose a named contact.']);
            }
            return $id;
        }
        $name=trim((string)($data['customer_name']??''));
        $phone=trim((string)($data['customer_phone']??''));
        $email=trim((string)($data['customer_email']??''));
        $anonymous=!empty($data['walk_in']) && $name==='' && $phone==='' && $email==='';
        if ($anonymous) {
            $mapping=DB::table('ra_counter_walk_in_customers')->where('ra_shop_id',$shop)->lockForUpdate()->first();
            if ($mapping) {
                $contact=DB::table('ra_customers')->where('ra_shop_id',$shop)->where('id',$mapping->ra_customer_id)->lockForUpdate()->first();
                if ($contact && $contact->name==='Walk-in customer'
                    && trim((string)$contact->phone)==='' && trim((string)$contact->email)===''
                    && trim((string)$contact->address)==='' && trim((string)$contact->notes)==='') return (int)$contact->id;
                // A contact edited elsewhere is no longer an anonymous placeholder; leave it untouched.
            }
            $id=app(RaCustomerRecords::class)->createForBooking($request,(int)$data['branch_id'],['name'=>'Walk-in customer'])['customer_id'];
            DB::table('ra_counter_walk_in_customers')->updateOrInsert(['ra_shop_id'=>$shop],
                ['ra_customer_id'=>$id,'created_at'=>now(),'updated_at'=>now()]);
            $this->audit($request,$shop,'counter.walk_in_customer_created',['customer_id'=>$id]);
            return (int)$id;
        }
        return (int)app(RaCustomerRecords::class)->createForBooking($request,(int)$data['branch_id'],[
            'name'=>$name!=='' ? $name : 'Walk-in customer','phone'=>$phone!=='' ? $phone : null,'email'=>$email!=='' ? $email : null,
        ])['customer_id'];
    }

    /** Return explicit choices after the original duplicate guard rolls back the whole booking. */
    private function customerMatchResponse(Request $request, int $shop, array $data): JsonResponse
    {
        $name=trim((string)($data['customer_name']??''));
        if ($name==='' && !empty($data['customer_id'])) $name=(string)DB::table('ra_customers')->where('ra_shop_id',$shop)->where('id',$data['customer_id'])->value('name');
        $matches=app(RaCustomerRecords::class)->matchingForBooking($request,(int)$data['branch_id'],[
            'name'=>$name!=='' ? $name : 'Walk-in customer','phone'=>$data['customer_phone']??null,'email'=>$data['customer_email']??null,
        ]);
        $anonymousId=(int)DB::table('ra_counter_walk_in_customers')->where('ra_shop_id',$shop)->value('ra_customer_id');
        $selectable=array_values(array_filter($matches,static fn($match)=>(int)$match['customer']->id!==$anonymousId));
        $matches=array_map(static fn($match)=>[
            'id'=>(int)$match['customer']->id,'name'=>$match['customer']->name,
            'phone'=>$match['customer']->phone,'email'=>$match['customer']->email,'matched_fields'=>$match['fields'],
        ],array_slice($selectable,0,20));
        $message=$matches ? 'Matching contact details already exist. Choose the correct customer below, or review the details before continuing.'
            : 'These details match the shared Walk-in record. Review the contact in Customers before continuing.';
        return response()->json(['message'=>$message,'errors'=>['customer_id'=>[$message]],
            'customer_matches'=>$matches,'customer_match_count'=>count($selectable)],422)
            ->header('Cache-Control','no-store, private');
    }
}
