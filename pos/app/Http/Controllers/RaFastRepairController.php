<?php

namespace App\Http\Controllers;

use App\Services\RaCounterBookingEmail;
use App\Models\{RaBranch, RaShop};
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
            $q->whereHas('employees',fn($sub)=>$sub->where('users.id',$request->user()->id));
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
        $shop=$this->shop($request,['owner','manager','cashier']);
        $data=$request->validate(['q'=>'nullable|string|max:220']);
        $input=trim($data['q']??'');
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
        $matches=(clone $active)->where(fn($sub)=>$sub->where('model_key','like','%'.$q.'%')->orWhere('device_brand','like','%'.$input.'%'))
            ->orderBy('device_brand')->orderBy('device_model')->orderBy('repair_name')->limit(35)->get($fields);
        return response()->json(['model'=>null,'services'=>$this->labelModels($shop,$matches)]);
    }

    private function labelModels(int $shop, $services)
    {
        $types=DB::table('ra_catalog_devices as d')->join('ra_device_types as t',function($j) {
            $j->on('t.id','=','d.device_type_id')->on('t.ra_shop_id','=','d.ra_shop_id');
        })->where('d.ra_shop_id',$shop)->whereIn('d.id',$services->pluck('device_id')->filter())->pluck('t.name','d.id');
        $legacyModels=[];
        return $services->filter(function($row) use ($types,$shop,&$legacyModels) {
            if (!$row->device_id && $this->ambiguousLegacy($shop,$row,$legacyModels)) return false;
            $row->device_type=$types->get($row->device_id);
            return true;
        })->values();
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
        return response()->json(['id'=>$id,'device_id'=>$deviceId,'repair_name'=>$data['repair_name'],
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
        $shop=$this->shop($request,['owner','manager','cashier']);
        $branches=$this->allowedBranches($request,['owner','manager','cashier']);
        $customers=DB::table('ra_customers')->where('ra_shop_id',$shop)->orderBy('name')->limit(600)->get();
        $technicians=DB::table('users')->where('ra_shop_id',$shop)->where('ra_role','technician')
            ->where('ra_status','active')->whereNull('deleted_at')->orderBy('name')->get();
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
        $deviceBrands=DB::table('ra_device_brands')->where('ra_shop_id',$shop)->orderBy('name')->get(['id','name','device_type_id']);
        $deviceModels=DB::table('ra_catalog_devices')->where('ra_shop_id',$shop)->where('active',1)
            ->whereNotNull('device_type_id')->whereNotNull('device_brand_id')->orderBy('model')
            ->get(['id','model','brand','device_type_id','device_brand_id']);
        $repairTypes=DB::table('ra_repair_type_names')->orderBy('name')->get(['id','name']);
        $receiptDefault = RaCounterBookingEmail::receiptDefault($shop);
        return view('ra.operations.quick_repair',compact('receiptDefault','branches','customers','technicians','modes','preferences','deviceTypes','deviceBrands','deviceModels','repairTypes')+['names'=>self::NAMES]);
    }

    public function quickCreate(Request $request)
    {
        $shop=$this->shop($request,['owner','manager','cashier']);
        $data=$request->validate([
            'branch_id'=>'required|integer','service_id'=>'required|integer',
            'counter_booking_key'=>'required_if:booking_email_receipt,1|required_if:repair_status_consent,1|nullable|uuid',
            'booking_email_receipt'=>'nullable|boolean','repair_status_consent'=>'nullable|boolean',
            'customer_id'=>'nullable|integer', 'customer_name'=>'nullable|string|max:160',
            'customer_phone'=>'nullable|string|max:40', 'customer_email'=>'nullable|email:rfc|max:254',
            'assigned_to'=>'nullable|integer','fulfilment_mode'=>['required',Rule::in(self::MODES)],
            'imei_serial'=>'nullable|string|max:120','notes'=>'nullable|string|max:3000',
            'repair_price'=>'required|regex:/^\d{1,8}(\.\d{1,2})?$/',
        ]);
        $branch=$this->branch($request,(int)$data['branch_id'],['owner','manager','cashier']);
        $service=DB::table('ra_repair_services')->where('ra_shop_id',$shop)->where('id',$data['service_id'])
            ->where('is_active',true)->first();
        if(!$service)throw ValidationException::withMessages(['service_id'=>'Select a repair service from your shop list.']);
        $legacyModels=[];
        if (!$service->device_id && $this->ambiguousLegacy($shop,$service,$legacyModels))
            throw ValidationException::withMessages(['service_id'=>'Choose a repair linked to a specific device type from the device library.']);
        $customerId=(int)($data['customer_id']??0);
        if($customerId) {
            if(!DB::table('ra_customers')->where('ra_shop_id',$shop)->where('id',$customerId)->exists())
                throw ValidationException::withMessages(['customer_id'=>'Customer is not in your shop.']);
        } else {
            if(!trim((string)($data['customer_name']??'')))
                throw ValidationException::withMessages(['customer_name'=>'Enter customer name or select an existing customer.']);
        }
        $technicianId=(int)($data['assigned_to']??0);
        if($technicianId) {
            $match=DB::table('users as u')->join('ra_branch_user as x','x.user_id','=','u.id')
                ->where('u.ra_shop_id',$shop)->where('u.id',$technicianId)->where('u.ra_role','technician')
                ->where('u.ra_status','active')->whereNull('u.deleted_at')->where('x.ra_shop_id',$shop)
                ->where('x.ra_branch_id',$branch->id)->exists();
            if(!$match)throw ValidationException::withMessages(['assigned_to'=>'This technician is not active in the selected branch.']);
        }
        $ticketId=DB::transaction(function()use($request,$shop,$branch,$data,$service,$customerId,$technicianId){
            $key = $data['counter_booking_key'] ?? null;
            $fingerprint = hash('sha256',json_encode([$request->user()->id,$data],JSON_THROW_ON_ERROR));
            if ($key && ($original=RaCounterBookingEmail::replay($shop,$key,$fingerprint)) !== null) return $original;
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
            if(!$customerId) {
                $customerId=app(\App\Services\RaCustomerRecords::class)->save($request,null,[
                    'name'=>trim($data['customer_name']),'phone'=>$data['customer_phone']??null,
                    'email'=>trim((string)($data['customer_email']??'')) ?: null,
                ])['customer_id'];
            }
            $ticketId=DB::table('ra_repairs')->insertGetId([
                'counter_booking_key'=>$key,'counter_booking_hash'=>$key ? $fingerprint : null,
                'ra_shop_id'=>$shop,'ra_branch_id'=>$branch->id,'ra_customer_id'=>$customerId,
                'ra_repair_service_id'=>$service->id,'created_by'=>$request->user()->id,
                'assigned_to'=>$technicianId?:null,'device_brand'=>$service->device_brand,
                'device_model'=>$service->device_model,'fault'=>$service->repair_name,
                'imei_serial'=>$data['imei_serial']??null,'notes'=>$data['notes']??null,
                'quote_pence'=>$this->money($data['repair_price'])+$method->charge_pence,
                'fulfilment_mode'=>$method->mode,'fulfilment_charge_pence'=>$method->charge_pence,
                'status'=>'pending','created_at'=>now(),'updated_at'=>now(),
            ]);
            $eventId=DB::table('ra_repair_events')->insertGetId(['ra_repair_id'=>$ticketId,'user_id'=>$request->user()->id,
                'old_status'=>null,'new_status'=>'pending','note'=>'Fast counter booking: '.self::NAMES[$method->mode],
                'created_at'=>now(),'updated_at'=>now()]);
            if (!empty($data['booking_email_receipt']) || !empty($data['repair_status_consent'])) {
                $shopName=(string)DB::table('ra_shops')->where('id',$shop)->value('name');
                RaCounterBookingEmail::capture($request,$shop,(int)$branch->id,$customerId,$ticketId,$eventId,$data,$shopName);
            }
            $this->audit($request,$shop,'repair.fast_created',['repair_id'=>$ticketId,'service_id'=>$service->id,
                'method'=>$method->mode,'charge_pence'=>$method->charge_pence]);
            return $ticketId;
        },3);
        return redirect()->route('ra.repairs.show',$ticketId)->with('message','Repair booked. Assign or update the job as needed.');
    }
}
