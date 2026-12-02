<?php
namespace App\Http\Controllers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
class RaTradeAdminOversightController extends Controller {
 private function guard(Request $r):void { $u=$r->user(); abort_unless($u && $u->ra_role==='super_admin' && $u->ra_status==='active' && !$u->trashed(),403); }
 public function index(Request $r){$this->guard($r);
  $jobs=DB::table('ra_trade_jobs as j')->join('ra_trade_provider_applications as p','p.id','=','j.provider_application_id')->leftJoin('ra_shops as s','s.id','=','j.sender_shop_id')->select('j.id','j.status','j.repair_name','j.device_type','j.method','j.created_at','p.business_name as provider_name','s.name as sender_name')->orderByDesc('j.id')->paginate(30);
  return view('ra.trade.admin_jobs',compact('jobs'));
 }
 public function show(Request $r,int $jobId){$this->guard($r);
  $job=DB::table('ra_trade_jobs as j')->join('ra_trade_provider_applications as p','p.id','=','j.provider_application_id')->leftJoin('ra_shops as s','s.id','=','j.sender_shop_id')->where('j.id',$jobId)->select('j.*','p.business_name as provider_name','s.name as sender_name')->first();abort_unless($job,404);
  $events=DB::table('ra_trade_job_events')->where('job_id',$jobId)->orderBy('id')->get();
  $cases=DB::table('ra_trade_cases')->where('job_id',$jobId)->orderByDesc('id')->get();
  return view('ra.trade.admin_job_detail',compact('job','events','cases'));
 }
}
