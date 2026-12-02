<?php
namespace App\Http\Controllers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
class RaTradeOpsReportController extends Controller {
 public function index(Request $r){$u=$r->user();abort_unless($u&&$u->ra_status==='active'&&!$u->trashed()&&in_array($u->ra_role,['owner','manager','super_admin'],true),403);
  $admin=$u->ra_role==='super_admin';$shop=(int)$u->ra_shop_id;
  if(!$admin){abort_unless($shop>0,403);$providerIds=DB::table('ra_trade_provider_applications')->where('ra_shop_id',$shop)->where('status','approved')->pluck('id')->all();}
  else $providerIds=[];
  $q=DB::table('ra_trade_jobs');if(!$admin)$q->where(function($x)use($shop,$providerIds){$x->where('sender_shop_id',$shop)->orWhereIn('provider_application_id',$providerIds?:[-1]);});
  $statusCounts=(clone $q)->select('status',DB::raw('COUNT(*) as total'))->groupBy('status')->orderBy('status')->get();
  $total=(clone $q)->count();
  $completed=(clone $q)->where('status','completed')->whereNotNull('closed_at')->selectRaw('COUNT(*) as count, AVG(TIMESTAMPDIFF(HOUR,created_at,closed_at)) as average_hours')->first();
  $cases=DB::table('ra_trade_cases as c')->join('ra_trade_jobs as j','j.id','=','c.job_id');
  if(!$admin)$cases->where(function($x)use($shop,$providerIds){$x->where('j.sender_shop_id',$shop)->orWhereIn('j.provider_application_id',$providerIds?:[-1]);});
  $caseCounts=$cases->select('c.type','c.status',DB::raw('COUNT(*) as total'))->groupBy('c.type','c.status')->orderBy('c.type')->get();
  return view('ra.trade.ops_report',compact('admin','statusCounts','total','completed','caseCounts'));
 }
}
