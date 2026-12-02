<?php
namespace App\Http\Controllers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** C11: internal-only corporate follow-ups. No outbound notifications or SLA assertions. */
class RaCorporateFollowupController extends Controller {
 private function shop(Request $r): int {
  $u=$r->user();
  abort_unless($u && $u->ra_status==='active' && !$u->trashed() && in_array($u->ra_role,['owner','manager'],true) && $u->ra_shop_id,403);
  abort_unless(DB::table('ra_shops')->where('id',$u->ra_shop_id)->where('status','approved')->exists(),403);
  abort_unless(Schema::hasTable('ra_corporate_followups') && Schema::hasTable('ra_corporate_batches'),503,'C11 migration pending');
  return (int)$u->ra_shop_id;
 }
 private function batch(int $shop,int $id): object {
  $batch=DB::table('ra_corporate_batches')->where('shop_id',$shop)->where('id',$id)->first();
  abort_unless($batch,404); return $batch;
 }
 public function index(Request $r) {
  $shop=$this->shop($r);
  $d=$r->validate(['status'=>'nullable|in:open,done,all','account_id'=>'nullable|integer|min:1']);
  $status=$d['status']??'open'; $accountId=isset($d['account_id'])?(int)$d['account_id']:null;
  $accounts=DB::table('ra_corporate_accounts')->where('shop_id',$shop)->orderBy('name')->get(['id','name']);
  if($accountId!==null) abort_unless($accounts->contains('id',$accountId),404);
  $q=DB::table('ra_corporate_followups as f')
    ->join('ra_corporate_batches as b',function($j){$j->on('b.id','=','f.batch_id')->on('b.shop_id','=','f.shop_id');})
    ->join('ra_corporate_accounts as a',function($j){$j->on('a.id','=','b.account_id')->on('a.shop_id','=','b.shop_id');})
    ->leftJoin('ra_corporate_devices as d',function($j){$j->on('d.id','=','f.device_id')->on('d.batch_id','=','f.batch_id');})
    ->where('f.shop_id',$shop)->select('f.*','a.name as company_name','d.device_label','b.reference as batch_reference');
  if($status!=='all')$q->where('f.status',$status);
  if($accountId!==null)$q->where('a.id',$accountId);
  $items=$q->orderByRaw('CASE WHEN f.status = ? THEN 0 ELSE 1 END',['open'])
    ->orderByRaw('CASE WHEN f.due_on IS NULL THEN 1 ELSE 0 END')
    ->orderBy('f.due_on')->orderByDesc('f.id')->paginate(40)->withQueryString();
  $batches=DB::table('ra_corporate_batches as b')->join('ra_corporate_accounts as a',function($j){$j->on('a.id','=','b.account_id')->on('a.shop_id','=','b.shop_id');})
    ->where('b.shop_id',$shop)->orderByDesc('b.id')->limit(100)->get(['b.id','b.reference','a.name as company_name']);
  return view('ra.corporate.followups',compact('items','status','accountId','accounts','batches'));
 }
 public function store(Request $r) {
  $shop=$this->shop($r);
  $d=$r->validate(['batch_id'=>'required|integer|min:1','device_id'=>'nullable|integer|min:1',
    'subject'=>'required|string|min:3|max:160','note'=>'nullable|string|max:3000',
    'due_on'=>'nullable|date_format:Y-m-d|after_or_equal:today']);
  $batch=$this->batch($shop,(int)$d['batch_id']);
  if(!empty($d['device_id']))abort_unless(DB::table('ra_corporate_devices')->where('batch_id',$batch->id)->where('id',$d['device_id'])->exists(),422,'Device does not belong to selected batch.');
  DB::table('ra_corporate_followups')->insert(['shop_id'=>$shop,'batch_id'=>$batch->id,
    'device_id'=>$d['device_id']??null,'subject'=>$d['subject'],'note'=>$d['note']??null,
    'due_on'=>$d['due_on']??null,'status'=>'open','created_by'=>$r->user()->id,'created_at'=>now(),'updated_at'=>now()]);
  return redirect()->route('ra.corporate.followups')->with('message','Internal follow-up recorded. No email sent.');
 }
 public function complete(Request $r,int $id) {
  $shop=$this->shop($r); $r->validate(['resolution_note'=>'required|string|min:3|max:1000']);
  DB::transaction(function()use($r,$shop,$id){
   $f=DB::table('ra_corporate_followups')->where('id',$id)->where('shop_id',$shop)->lockForUpdate()->first();abort_unless($f,404);
   abort_unless($f->status==='open',422,'Follow-up already completed.');
   $this->batch($shop,(int)$f->batch_id);
   DB::table('ra_corporate_followups')->where('id',$id)->where('shop_id',$shop)->update([
    'status'=>'done','completed_by'=>$r->user()->id,'completed_at'=>now(),
    'note'=>trim(($f->note ? $f->note."\n\n" : '').'Resolution: '.$r->input('resolution_note')),
    'updated_at'=>now()]);
  });
  return redirect()->route('ra.corporate.followups')->with('message','Follow-up completed and history retained.');
 }
}
