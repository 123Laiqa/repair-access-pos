<?php
namespace App\Http\Controllers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
class RaCorporateOperationsReportController extends Controller {
 private function shop(Request $r): int {
  $u=$r->user();
  abort_unless($u && $u->ra_status==='active' && !$u->trashed() && in_array($u->ra_role,['owner','manager'],true) && $u->ra_shop_id,403);
  abort_unless(DB::table('ra_shops')->where('id',$u->ra_shop_id)->where('status','approved')->exists(),403);
  foreach(['ra_corporate_accounts','ra_corporate_batches','ra_corporate_devices','ra_corporate_events','ra_corporate_followups'] as $table) abort_unless(Schema::hasTable($table),503,'Corporate module dependency missing');
  return (int)$u->ra_shop_id;
 }
 private function filters(Request $r,int $shop): array {
  $d=$r->validate(['account_id'=>'nullable|integer|min:1','from'=>'nullable|date_format:Y-m-d','to'=>'nullable|date_format:Y-m-d|after_or_equal:from']);
  $id=isset($d['account_id'])?(int)$d['account_id']:null;
  if($id!==null) abort_unless(DB::table('ra_corporate_accounts')->where('shop_id',$shop)->where('id',$id)->exists(),404);
  return [$id,$d['from']??null,$d['to']??null];
 }
 private function batches(int $shop,?int $accountId) {
  $q=DB::table('ra_corporate_batches')->where('shop_id',$shop);
  if($accountId!==null)$q->where('account_id',$accountId);
  return $q;
 }
 private function events(int $shop,?int $accountId,?string $from,?string $to) {
  $q=DB::table('ra_corporate_events as e')->join('ra_corporate_batches as b','b.id','=','e.batch_id')
   ->join('ra_corporate_accounts as a',function($j){$j->on('a.id','=','b.account_id')->on('a.shop_id','=','b.shop_id');})
   ->where('b.shop_id',$shop)->select('e.id','e.created_at','e.kind','e.old_status','e.new_status','e.note','e.batch_id','e.device_id','a.name as company_name','b.reference as batch_reference');
  if($accountId!==null)$q->where('a.id',$accountId);
  if($from)$q->whereDate('e.created_at','>=',$from);
  if($to)$q->whereDate('e.created_at','<=',$to);
  return $q;
 }
 public function index(Request $r) {
  $shop=$this->shop($r);[$accountId,$from,$to]=$this->filters($r,$shop);
  $accounts=DB::table('ra_corporate_accounts')->where('shop_id',$shop)->orderBy('name')->get(['id','name']);
  $batchIds=$this->batches($shop,$accountId)->select('id');
  $accountCount=$accountId===null?$accounts->count():1;
  $batchCount=$this->batches($shop,$accountId)->count();
  $deviceCounts=DB::table('ra_corporate_devices as d')->whereIn('d.batch_id',$batchIds)->select('d.status',DB::raw('count(*) as total'))->groupBy('d.status')->orderBy('d.status')->get();
  $followups=DB::table('ra_corporate_followups as f')->where('f.shop_id',$shop)->whereIn('f.batch_id',$this->batches($shop,$accountId)->select('id'))
   ->selectRaw('COUNT(*) as total, SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as open_count, SUM(CASE WHEN status = ? AND due_on < ? THEN 1 ELSE 0 END) as overdue_count',['open','open',now()->toDateString()])->first();
  $events=$this->events($shop,$accountId,$from,$to)->orderByDesc('e.created_at')->orderByDesc('e.id')->paginate(50)->withQueryString();
  return view('ra.corporate.operations_report',compact('accounts','accountId','from','to','accountCount','batchCount','deviceCounts','followups','events'));
 }
 public function export(Request $r){
  $shop=$this->shop($r);[$accountId,$from,$to]=$this->filters($r,$shop);
  $query=$this->events($shop,$accountId,$from,$to)->orderBy('e.id');
  return response()->streamDownload(function() use ($query){
   $f=fopen('php://output','w');fputcsv($f,['Event ID','Timestamp','Company','Batch ID','Batch reference','Device ID','Event','Old status','New status','Note']);
   foreach($query->cursor() as $e){ fputcsv($f,[$e->id,$e->created_at,$e->company_name,$e->batch_id,$e->batch_reference,$e->device_id,$e->kind,$e->old_status,$e->new_status,$e->note]); }
   fclose($f);
  },'corporate-activity-'.now()->format('Ymd-His').'.csv',['Content-Type'=>'text/csv; charset=UTF-8','Cache-Control'=>'no-store']);
 }
}
