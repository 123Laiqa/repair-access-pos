<?php
namespace App\Http\Controllers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Approved physical-workshop trade profile. No trade payments or bookings in R1.7. */
class RaTradeServicesController extends Controller {
 private const METHODS=['shop_drop_off'=>'Shop Drop Off','postal_repair'=>'Postal Repair','collect_my_device'=>'Collect My Device'];
 private function context(Request $r,int $id): object {
  $u=$r->user();abort_unless($u && $u->ra_status==='active' && !$u->trashed(),403);
  $a=DB::table('ra_trade_provider_applications')->where('id',$id)->first();abort_unless($a,404);
  $admin=$u->ra_role==='super_admin';
  if(!$admin){abort_unless($u->ra_role==='owner' && $u->ra_shop_id && (int)$u->ra_shop_id===(int)$a->ra_shop_id,403);abort_unless(DB::table('ra_shops')->where('id',$a->ra_shop_id)->where('status','approved')->exists(),403);}
  abort_unless($a->status==='approved',403);
  return $a;
 }
 private function audit(Request $r,object $a,string $action,array $details=[]): void {DB::table('ra_audit_logs')->insert(['actor_id'=>$r->user()->id,'ra_shop_id'=>$a->ra_shop_id,'action'=>$action,'details'=>json_encode(['application_id'=>$a->id]+$details),'created_at'=>now(),'updated_at'=>now()]);}
 public function manage(Request $r,int $id){$a=$this->context($r,$id);$settings=DB::table('ra_trade_provider_settings')->where('application_id',$id)->first();$methods=DB::table('ra_trade_provider_methods')->where('application_id',$id)->get()->keyBy('method');$services=DB::table('ra_trade_provider_services')->where('application_id',$id)->orderBy('id','desc')->get();$allowed=self::METHODS;return view('ra.trade.services_manage',compact('a','settings','methods','services','allowed'));}
 public function saveSettings(Request $r,int $id){$a=$this->context($r,$id);$data=$r->validate(['turnaround_days'=>'required|integer|min:1|max:120','profile_description'=>'nullable|string|max:1800','methods'=>'required|array','methods.*.enabled'=>'nullable|boolean','methods.*.charge'=>'nullable|numeric|min:0|max:10000|decimal:0,2']);
  $invalid=array_diff(array_keys($data['methods']),array_keys(self::METHODS));if($invalid)throw ValidationException::withMessages(['methods'=>'Unsupported trade delivery method.']);
  DB::transaction(function()use($r,$a,$data){DB::table('ra_trade_provider_settings')->updateOrInsert(['application_id'=>$a->id],['turnaround_days'=>$data['turnaround_days'],'profile_description'=>$data['profile_description']??null,'updated_at'=>now()]);foreach(self::METHODS as $code=>$label){$input=$data['methods'][$code]??[];$enabled=filter_var($input['enabled']??false,FILTER_VALIDATE_BOOLEAN);$charge=(int)round((float)($input['charge']??0)*100);DB::table('ra_trade_provider_methods')->updateOrInsert(['application_id'=>$a->id,'method'=>$code],['enabled'=>$enabled,'charge_pence'=>$charge,'updated_at'=>now()]);}$this->audit($r,$a,'trade.profile_settings_saved');});return back()->with('message','Trade provider profile and delivery methods saved.');}
 public function addService(Request $r,int $id){$a=$this->context($r,$id);$d=$r->validate(['device_type'=>'required|string|max:90','repair_name'=>'required|string|max:160','pricing_type'=>['required',Rule::in(['fixed','quote'])],'price'=>'nullable|numeric|min:0|max:100000|decimal:0,2','turnaround_days'=>'nullable|integer|min:1|max:120']);if($d['pricing_type']==='fixed' && (!isset($d['price'])))throw ValidationException::withMessages(['price'=>'Fixed-price services require a price.']);
  $device=trim($d['device_type']);$repair=trim($d['repair_name']);$exists=DB::table('ra_trade_provider_services')->where('application_id',$id)->whereRaw('LOWER(device_type) = ?', [mb_strtolower($device)])->whereRaw('LOWER(repair_name) = ?', [mb_strtolower($repair)])->exists();if($exists)throw ValidationException::withMessages(['repair_name'=>'This provider already has this device and repair combination.']);
  DB::transaction(function()use($r,$a,$d,$device,$repair){$new=DB::table('ra_trade_provider_services')->insertGetId(['application_id'=>$a->id,'device_type'=>$device,'repair_name'=>$repair,'pricing_type'=>$d['pricing_type'],'price_pence'=>$d['pricing_type']==='fixed'?(int)round((float)$d['price']*100):null,'turnaround_days'=>$d['turnaround_days']??null,'active'=>true,'created_at'=>now(),'updated_at'=>now()]);$this->audit($r,$a,'trade.service_added',['service_id'=>$new]);});return back()->with('message','Trade repair service added.');}
 public function toggleService(Request $r,int $id,int $serviceId){$a=$this->context($r,$id);$d=$r->validate(['active'=>'required|boolean']);$q=DB::table('ra_trade_provider_services')->where('application_id',$id)->where('id',$serviceId);abort_unless($q->exists(),404);DB::transaction(function()use($q,$d,$r,$a,$serviceId){$q->update(['active'=>(bool)$d['active'],'updated_at'=>now()]);$this->audit($r,$a,'trade.service_visibility_changed',['service_id'=>$serviceId,'active'=>(bool)$d['active']]);});return back()->with('message','Service visibility updated.');}
}
