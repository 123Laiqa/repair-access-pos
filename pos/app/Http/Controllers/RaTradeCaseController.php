<?php
namespace App\Http\Controllers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
class RaTradeCaseController extends Controller {
 private function account(Request $r):object { $u=$r->user();abort_unless($u&&$u->ra_status==='active'&&!$u->trashed(),403);return $u; }
 private function participant(object $u,object $job):bool {
  if(!$u->ra_shop_id || !in_array($u->ra_role,['owner','manager'],true))return false;
  if((int)$job->sender_shop_id===(int)$u->ra_shop_id)return true;
  if($u->ra_role!=='owner')return false;
  return DB::table('ra_trade_provider_applications')->where('id',$job->provider_application_id)->where('ra_shop_id',$u->ra_shop_id)->where('status','approved')->exists();
 }
 private function access(Request $r,int $jobId):array {
  $u=$this->account($r);$job=DB::table('ra_trade_jobs')->where('id',$jobId)->first();abort_unless($job,404);
  abort_unless($this->participant($u,$job),403);return [$u,$job];
 }
 public function index(Request $r,int $jobId){[$u,$job]=$this->access($r,$jobId);$cases=DB::table('ra_trade_cases')->where('job_id',$jobId)->orderByDesc('id')->get();return view('ra.trade.cases',compact('job','cases'));}
 public function store(Request $r,int $jobId){[$u,$job]=$this->access($r,$jobId);
  $d=$r->validate(['type'=>['required',Rule::in(['warranty','dispute','quality'])],'subject'=>'required|string|min:4|max:180','description'=>'required|string|min:10|max:4000']);
  $id=DB::transaction(function()use($jobId,$u,$d){$id=DB::table('ra_trade_cases')->insertGetId(['job_id'=>$jobId,'type'=>$d['type'],'status'=>'open','subject'=>$d['subject'],'description'=>$d['description'],'opened_by'=>$u->id,'updated_by'=>$u->id,'created_at'=>now(),'updated_at'=>now()]);DB::table('ra_trade_case_events')->insert(['case_id'=>$id,'actor_id'=>$u->id,'action'=>'created','to_status'=>'open','note'=>null,'created_at'=>now(),'updated_at'=>now()]);return $id;});
  \App\Services\RaTradeTracking::caseAlert($job,(int)$u->ra_shop_id,'New '.$d['type'].' case on trade job #'.$jobId,'A '.$d['type'].' case was opened on trade job #'.$jobId.': '.$d['subject'].'.');
  return redirect()->route('ra.trade.cases.show',[$jobId,$id])->with('message','Case opened. Trade job status and finance records unchanged.');
 }
 public function show(Request $r,int $jobId,int $caseId){[$u,$job]=$this->access($r,$jobId);$case=DB::table('ra_trade_cases')->where('id',$caseId)->where('job_id',$jobId)->first();abort_unless($case,404);$events=DB::table('ra_trade_case_events')->where('case_id',$caseId)->orderBy('id')->get();return view('ra.trade.case_detail',compact('job','case','events'));}
 public function update(Request $r,int $jobId,int $caseId){[$u,$job]=$this->access($r,$jobId);$d=$r->validate(['status'=>['required',Rule::in(['in_review','resolved','closed'])],'note'=>'required|string|min:3|max:2000']);
  DB::transaction(function()use($u,$jobId,$caseId,$d){$case=DB::table('ra_trade_cases')->where('id',$caseId)->where('job_id',$jobId)->lockForUpdate()->first();abort_unless($case,404);
   $allowed=['open'=>['in_review','resolved'],'in_review'=>['resolved'],'resolved'=>['closed'],'closed'=>[]];abort_unless(in_array($d['status'],$allowed[$case->status]??[],true),409,'Invalid case transition.');
   DB::table('ra_trade_cases')->where('id',$caseId)->update(['status'=>$d['status'],'updated_by'=>$u->id,'resolved_at'=>$d['status']==='resolved'?now():$case->resolved_at,'updated_at'=>now()]);
   DB::table('ra_trade_case_events')->insert(['case_id'=>$caseId,'actor_id'=>$u->id,'action'=>'status_changed','from_status'=>$case->status,'to_status'=>$d['status'],'note'=>$d['note'],'created_at'=>now(),'updated_at'=>now()]);
  },3);\App\Services\RaTradeTracking::caseAlert($job,(int)$u->ra_shop_id,'Case update on trade job #'.$jobId,'A case on trade job #'.$jobId.' is now '.str_replace('_',' ',$d['status']).'.');return back()->with('message','Case status updated; trade job and financial data unchanged.');
 }
}
