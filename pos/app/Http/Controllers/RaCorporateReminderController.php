<?php
namespace App\Http\Controllers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
class RaCorporateReminderController extends Controller {
 private function shop(Request $r): int {
  $u=$r->user();abort_unless($u && $u->ra_status==='active' && !$u->trashed() && in_array($u->ra_role,['owner','manager'],true) && $u->ra_shop_id,403);
  abort_unless(DB::table('ra_shops')->where('id',$u->ra_shop_id)->where('status','approved')->exists(),403);
  abort_unless(Schema::hasTable('ra_corporate_reminder_settings') && Schema::hasTable('ra_corporate_followups'),503);
  return (int)$u->ra_shop_id;
 }
 public function index(Request $r){
  $shop=$this->shop($r);$settings=DB::table('ra_corporate_reminder_settings')->where('shop_id',$shop)->first();$lead=$settings?(int)$settings->lead_days:2;$enabled=$settings?(bool)$settings->enabled:true;
  $today=now()->toDateString();$cutoff=now()->addDays($lead)->toDateString();
  $q=DB::table('ra_corporate_followups as f')->join('ra_corporate_batches as b',function($j){$j->on('b.id','=','f.batch_id')->on('b.shop_id','=','f.shop_id');})
   ->join('ra_corporate_accounts as a',function($j){$j->on('a.id','=','b.account_id')->on('a.shop_id','=','f.shop_id');})
   ->leftJoin('ra_corporate_reminder_acknowledgements as ack',function($j){$j->on('ack.shop_id','=','f.shop_id')->on('ack.followup_id','=','f.id')->on('ack.due_on','=','f.due_on');})
   ->where('f.shop_id',$shop)->where('f.status','open')->whereNotNull('f.due_on')->whereDate('f.due_on','<=',$cutoff)
   ->select('f.id','f.subject','f.due_on','f.batch_id','a.name as company_name','ack.acknowledged_at','ack.acknowledged_by');
  $filter=$r->validate(['visibility'=>'nullable|in:unacknowledged,all']);$visibility=$filter['visibility']??'unacknowledged';if($visibility==='unacknowledged')$q->whereNull('ack.id');
  $items=$enabled?$q->orderBy('f.due_on')->orderBy('f.id')->paginate(40)->withQueryString():null;
  return view('ra.corporate.reminders',compact('items','lead','enabled','today','visibility'));
 }
 public function save(Request $r){$shop=$this->shop($r);$d=$r->validate(['lead_days'=>'required|integer|in:0,1,2,3,5,7,14','enabled'=>'required|boolean']);
  DB::table('ra_corporate_reminder_settings')->updateOrInsert(['shop_id'=>$shop],['lead_days'=>(int)$d['lead_days'],'enabled'=>(bool)$d['enabled'],'updated_by'=>$r->user()->id,'updated_at'=>now()]);
  return redirect()->route('ra.corporate.reminders')->with('message','Internal reminder preferences saved; no messages sent.'); }
 public function acknowledge(Request $r,int $id){$shop=$this->shop($r);DB::transaction(function()use($shop,$id,$r){
  $f=DB::table('ra_corporate_followups as f')->join('ra_corporate_batches as b',function($j){$j->on('b.id','=','f.batch_id')->on('b.shop_id','=','f.shop_id');})
   ->where('f.shop_id',$shop)->where('f.id',$id)->where('f.status','open')->whereNotNull('f.due_on')->select('f.id','f.due_on')->lockForUpdate()->first();abort_unless($f,404);
  $setting=DB::table('ra_corporate_reminder_settings')->where('shop_id',$shop)->first();$lead=$setting?(int)$setting->lead_days:2;abort_unless(!$setting || $setting->enabled,422);
  abort_unless($f->due_on<=now()->addDays($lead)->toDateString(),422,'Reminder is not due.');
  DB::table('ra_corporate_reminder_acknowledgements')->insertOrIgnore(['shop_id'=>$shop,'followup_id'=>$id,'due_on'=>$f->due_on,'acknowledged_by'=>$r->user()->id,'acknowledged_at'=>now(),'created_at'=>now(),'updated_at'=>now()]);
 });return redirect()->route('ra.corporate.reminders')->with('message','Internal reminder acknowledged. Follow-up remains open.'); }
}
