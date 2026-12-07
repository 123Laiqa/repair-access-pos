<?php
namespace App\Http\Controllers;
use App\Models\RaShop;
use App\Services\RaRepairStatusTemplate;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class RaRepairEmailController extends Controller {
 private function scope(Request $request) {
  $u=$request->user();
  abort_unless($u && $u->ra_shop_id && $u->ra_status==='active' && !$u->trashed() && in_array($u->ra_role,['owner','manager'],true),403);
  $shop=(int)$u->ra_shop_id;
  abort_unless(RaShop::whereKey($shop)->where('status','approved')->exists(),403);
  $branches=DB::table('ra_branches')->where('ra_shop_id',$shop)->where('is_active',1);
  if($u->ra_role!=='owner') $branches->whereIn('id',DB::table('ra_branch_user')->where('ra_shop_id',$shop)->where('user_id',$u->id)->select('ra_branch_id'));
  return [$u,$shop,$branches->pluck('id')->map(fn($id)=>(int)$id)->all()];
 }
 public function index(Request $request) {
  [$u,$shop,$branches]=$this->scope($request);
  $repairs=DB::table('ra_repairs as r')->join('ra_customers as c',function($j) use ($shop){$j->on('c.id','=','r.ra_customer_id')->where('c.ra_shop_id','=',$shop);})
   ->leftJoin('ra_repair_email_preferences as p','p.ra_repair_id','=','r.id')
   ->where('r.ra_shop_id',$shop)->whereIn('r.ra_branch_id',$branches)
   ->orderByDesc('r.id')->limit(150)->select('r.id','r.slug','r.device_brand','r.device_model','r.status','c.id as email_customer_id','c.name as customer_name','c.email as customer_email','p.enabled as email_enabled','p.recipient_email as opted_email')->get();
  $history=DB::table('ra_repair_email_outbox')->where('ra_shop_id',$shop)->whereIn('ra_branch_id',$branches)
   ->orderByDesc('id')->limit(50)->get(['ra_repair_id','ra_repair_event_id','status','attempts','sent_at','created_at']);
  $mailer=(string)config('mail.default','log');
  $statusTemplate=RaRepairStatusTemplate::current($shop);
  return view('ra.repair-email',compact('repairs','history','mailer','statusTemplate'));
 }
 public function save(Request $request) {
  [$u,$shop,$branches]=$this->scope($request);
  if ($request->input('action') === 'save_template') {
   abort_unless($u->ra_role === 'owner',403);
   $input=$request->validate([
    'enabled'=>['required','boolean'], 'revision'=>['required','integer','min:0','max:2147483646'],
    'subject_prefix'=>['nullable','string','max:70','not_regex:/[[:cntrl:]<>]/u'],
    'message'=>['nullable','string','max:700','not_regex:/[<>\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u'],
   ]);
   RaRepairStatusTemplate::save($shop,$input);
   return redirect()->route('ra.repair_email.index')->with('success','Shop repair email settings saved.');
  }
  $v=$request->validate(['repair_id'=>'required|integer','action'=>'required|in:enable,disable','consent'=>'sometimes|accepted']);
  $repair=DB::table('ra_repairs as r')->join('ra_customers as c',function($j)use($shop){$j->on('c.id','=','r.ra_customer_id')->where('c.ra_shop_id','=',$shop);})
   ->where('r.id',(int)$v['repair_id'])->where('r.ra_shop_id',$shop)->whereIn('r.ra_branch_id',$branches)
   ->first(['r.id','r.ra_branch_id','r.ra_customer_id','c.email']);
  abort_unless($repair,404);
  if($v['action']==='enable') {
   abort_unless(!empty($v['consent']),422,'Record customer email consent first.');
   $email=trim((string)$repair->email); abort_unless(filter_var($email,FILTER_VALIDATE_EMAIL),422,'Customer needs a valid email address.');
   DB::transaction(function()use($u,$shop,$repair,$email){
    $existing=DB::table('ra_repair_email_preferences')->where('ra_repair_id',$repair->id)->lockForUpdate()->first();
    $last=(int)(DB::table('ra_repair_events')->where('ra_repair_id',$repair->id)->max('id')??0);
    $row=['ra_shop_id'=>$shop,'ra_branch_id'=>$repair->ra_branch_id,'ra_customer_id'=>$repair->ra_customer_id,
      'recipient_email'=>$email,'enabled'=>true,'last_event_id'=>$last,'consent_at'=>now(),'consent_recorded_by'=>$u->id,'updated_at'=>now()];
    if($existing) DB::table('ra_repair_email_preferences')->where('id',$existing->id)->update($row);
    else DB::table('ra_repair_email_preferences')->insert(array_merge($row,['ra_repair_id'=>$repair->id,'created_at'=>now()]));
   });
  } else {
   DB::table('ra_repair_email_preferences')->where('ra_repair_id',$repair->id)->where('ra_shop_id',$shop)->update(['enabled'=>false,'updated_at'=>now()]);
   // Cancel pending emails on consent withdrawal. In-flight sending cannot be recalled.
   DB::table('ra_repair_email_outbox')->where('ra_repair_id',$repair->id)->where('ra_shop_id',$shop)->whereNull('booking_customer_id')->where('status','pending')->update(['status'=>'cancelled','updated_at'=>now()]);
  }
  return redirect()->route('ra.repair_email.index')->with('success',$v['action']==='enable'?'Email updates enabled for future status changes only.':'Email updates disabled; pending emails cancelled.');
 }
}
