<?php
namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** R1.8: shop-to-shop job workflow; no payment capture or platform commission. */
class RaTradeJobsController extends Controller
{
 private const METHODS=['shop_drop_off','postal_repair','collect_my_device'];
 private function user(Request $r): object {
  $u=$r->user(); abort_unless($u && $u->ra_status==='active' && !$u->trashed(),403);return $u;
 }
 private function isAdmin(object $u): bool {return $u->ra_role==='super_admin';}
 private function senderShop(object $u): int {
  abort_unless(in_array($u->ra_role,['owner','manager'],true) && $u->ra_shop_id,403);
  abort_unless(DB::table('ra_shops')->where('id',$u->ra_shop_id)->where('status','approved')->exists(),403);
  return (int)$u->ra_shop_id;
 }
 /** Invited shops (Trade POS batch 3) book only with their inviting provider, listed in the directory or not. Everyone else: unchanged. */
 private function bookableProvider(int $shop,int $providerId): object {
  $only=\App\Services\RaTradeInvites::repairProviderFor($shop);
  if($only===null)return $this->approvedProvider($providerId);
  abort_unless($only>0 && $only===$providerId,404);
  $a=DB::table('ra_trade_provider_applications as a')->join('ra_shops as s','s.id','=','a.ra_shop_id')
   ->where('a.id',$providerId)->where('a.status','approved')->where('s.status','approved')->select('a.*')->first();
  abort_unless($a,404);return $a;
 }
 private function approvedProvider(int $providerId): object {
  $a=DB::table('ra_trade_provider_applications as a')->join('ra_trade_provider_profiles as p','p.application_id','=','a.id')
   ->leftJoin('ra_shops as s','s.id','=','a.ra_shop_id')->where('a.id',$providerId)->where('a.status','approved')->where('p.is_listed',1)
   ->where(function($q){$q->whereNull('a.ra_shop_id')->orWhere('s.status','approved');})
   ->select('a.*')->first();abort_unless($a,404);return $a;
 }
 private function providerOf(object $u,object $job): bool {
  if($this->isAdmin($u))return false;
  if($u->ra_role!=='owner' || !$u->ra_shop_id)return false;
  $provider=DB::table('ra_trade_provider_applications')->where('id',$job->provider_application_id)->first();
  return $provider && $provider->status==='approved' && (int)$provider->ra_shop_id===(int)$u->ra_shop_id;
 }
 private function access(Request $r,int $id): array {
  $u=$this->user($r);$job=DB::table('ra_trade_jobs')->where('id',$id)->first();abort_unless($job,404);
  $sender=$u->ra_shop_id && (int)$job->sender_shop_id===(int)$u->ra_shop_id && in_array($u->ra_role,['owner','manager'],true);
  $provider=$this->providerOf($u,$job);abort_unless($sender||$provider,403);
  return [$job,(bool)$sender,(bool)$provider];
 }
 private function event(int $id,?int $actor,string $kind,?string $from,string $to,?string $note=null,array $details=[]): void {
  DB::table('ra_trade_job_events')->insert(['job_id'=>$id,'actor_id'=>$actor,'kind'=>$kind,'from_status'=>$from,'to_status'=>$to,'note'=>$note,'details'=>json_encode($details),'created_at'=>now(),'updated_at'=>now()]);
 }
 private function alert(object $j,string $party,string $title,string $message): void {
  $provider=DB::table('ra_trade_provider_applications')->where('id',$j->provider_application_id)->first();
  $shop=$party==='sender'?(int)$j->sender_shop_id:null;
  $app=$party==='provider'?(int)$j->provider_application_id:null;
  DB::table('ra_trade_job_notifications')->insert(['job_id'=>$j->id,'recipient_shop_id'=>$shop,'recipient_provider_application_id'=>$app,'title'=>$title,'message'=>$message,'created_at'=>now()]);
  $email=$party==='provider'?($provider->contact_email??''):
   (string)(DB::table('users')->where('ra_shop_id',$j->sender_shop_id)->where('ra_role','owner')->where('ra_status','active')->value('email')??'');
  if(filter_var($email,FILTER_VALIDATE_EMAIL))DB::table('ra_trade_mail_outbox')->insert(['job_id'=>$j->id,'recipient_email'=>$email,'subject'=>$title,'body'=>$message."\n\nSign in to Repair Access to view the trade job. Do not reply with customer details.",'status'=>'pending','created_at'=>now(),'updated_at'=>now()]);
  // Tracking (flag off by default): also tell the person who sent the job when they are not the owner.
  if($party==='sender'){$full=DB::table('ra_trade_jobs')->where('id',$j->id)->first();$extra=$full?\App\Services\RaTradeTracking::jobCreatorEmail($full):null;
   if($extra && strcasecmp($extra,$email)!==0)DB::table('ra_trade_mail_outbox')->insert(['job_id'=>$j->id,'recipient_email'=>$extra,'subject'=>$title,'body'=>$message."\n\nSign in to Repair Access to view the trade job. Do not reply with customer details.",'status'=>'pending','created_at'=>now(),'updated_at'=>now()]);}
 }
 public function index(Request $r) {
  $u=$this->user($r);$shop=$this->isAdmin($u)?null:$this->senderShop($u);
  $providerIds=$this->isAdmin($u)?[]:DB::table('ra_trade_provider_applications')->where('ra_shop_id',$shop)->where('status','approved')->pluck('id')->all();
  $direction=$r->query('direction','outgoing');if(!in_array($direction,['outgoing','incoming'],true))$direction='outgoing';
  $q=DB::table('ra_trade_jobs as j')->join('ra_trade_provider_applications as a','a.id','=','j.provider_application_id')->select('j.*','a.business_name as provider_name');
  if(!$this->isAdmin($u)){
   if($direction==='outgoing')$q->where('j.sender_shop_id',$shop);
   else $q->whereIn('j.provider_application_id',$providerIds?:[-1]);
  }
  $status=trim((string)$r->query('status',''));if($status!=='')$q->where('j.status',$status);
  $jobs=$q->orderByDesc('j.id')->paginate(20)->withQueryString();
  $notifications=DB::table('ra_trade_job_notifications')->when(!$this->isAdmin($u),function($q)use($shop,$providerIds){$q->where(function($x)use($shop,$providerIds){$x->where('recipient_shop_id',$shop)->orWhereIn('recipient_provider_application_id',$providerIds?:[-1]);});})->whereNull('read_at')->latest('id')->limit(10)->get();
  return view('ra.trade.jobs',compact('jobs','direction','notifications','status'));
 }
 public function create(Request $r,int $providerId){$u=$this->user($r);$shop=$this->senderShop($u);$provider=$this->bookableProvider($shop,$providerId);
  abort_if($provider->ra_shop_id && (int)$provider->ra_shop_id===$shop,422,'Cannot send a trade job to your own shop.');
  $services=DB::table('ra_trade_provider_services')->where('application_id',$providerId)->where('active',1)->orderBy('device_type')->orderBy('repair_name')->get();
  $methods=DB::table('ra_trade_provider_methods')->where('application_id',$providerId)->whereIn('method',self::METHODS)->where('enabled',1)->get();
  return view('ra.trade.book_job',compact('provider','services','methods'));
 }
 public function store(Request $r,int $providerId){$u=$this->user($r);$shop=$this->senderShop($u);\App\Support\TestCopy::stop($shop,'service_id');$provider=$this->bookableProvider($shop,$providerId);
  abort_if($provider->ra_shop_id && (int)$provider->ra_shop_id===$shop,422,'Cannot send a trade job to your own shop.');
  $d=$r->validate(['service_id'=>'required|integer','method'=>['required',Rule::in(self::METHODS)],'customer_reference'=>'nullable|string|max:120','device_issue'=>'nullable|string|max:2000','notes'=>'nullable|string|max:2000']);
  $id=DB::transaction(function()use($u,$d,$providerId,$shop){
   $provider=$this->bookableProvider($shop,$providerId);
   $svc=DB::table('ra_trade_provider_services')->where('id',$d['service_id'])->where('application_id',$providerId)->where('active',1)->lockForUpdate()->first();abort_unless($svc,422,'Selected repair service is unavailable.');
   $method=DB::table('ra_trade_provider_methods')->where('application_id',$providerId)->where('method',$d['method'])->where('enabled',1)->lockForUpdate()->first();abort_unless($method,422,'Selected delivery method is unavailable.');
   $initial=$svc->pricing_type==='fixed'?'awaiting_provider':'awaiting_quote';
   $id=DB::table('ra_trade_jobs')->insertGetId(['sender_shop_id'=>$shop,'provider_application_id'=>$providerId,'service_id'=>$svc->id,'created_by'=>$u->id,'device_type'=>$svc->device_type,'repair_name'=>$svc->repair_name,'pricing_type'=>$svc->pricing_type,'service_price_pence'=>$svc->pricing_type==='fixed'?$svc->price_pence:null,'method'=>$d['method'],'method_charge_pence'=>$method->charge_pence,'status'=>$initial,'customer_reference'=>$d['customer_reference']??null,'device_issue'=>$d['device_issue']??null,'notes'=>$d['notes']??null,'created_at'=>now(),'updated_at'=>now()]);
   $this->event($id,$u->id,'created',null,$initial,'Trade job created; payment not collected.');
   $this->alert((object)['id'=>$id,'provider_application_id'=>$providerId,'sender_shop_id'=>$shop],'provider','New trade job #'.$id,'A sending shop has created trade job #'.$id.'.');
   return $id;
  });return redirect()->route('ra.trade.jobs.show',$id)->with('message','Trade job created; provider notified in-app. Email queued.');
 }
 public function show(Request $r,int $jobId){[$job,$sender,$provider]=$this->access($r,$jobId);
  $events=DB::table('ra_trade_job_events as e')->leftJoin('users as u','u.id','=','e.actor_id')->where('job_id',$jobId)->select('e.*','u.name as actor_name')->orderBy('e.id')->get();
  $shop=DB::table('ra_shops')->where('id',$job->sender_shop_id)->value('name');$business=DB::table('ra_trade_provider_applications')->where('id',$job->provider_application_id)->value('business_name');
  return view('ra.trade.job_detail',compact('job','sender','provider','events','shop','business'));
 }
 public function quote(Request $r,int $jobId){[$job,$sender,$provider]=$this->access($r,$jobId);abort_unless($provider,403);abort_unless($job->pricing_type==='quote' && in_array($job->status,['awaiting_quote','quote_sent','quote_rejected'],true),422);
  $d=$r->validate(['amount'=>'required|numeric|min:0|max:100000|decimal:0,2','note'=>'nullable|string|max:1000']);
  DB::transaction(function()use($r,$job,$d){$row=DB::table('ra_trade_jobs')->where('id',$job->id)->lockForUpdate()->first();abort_unless(in_array($row->status,['awaiting_quote','quote_sent','quote_rejected'],true),409);
   $price=(int)round((float)$d['amount']*100);DB::table('ra_trade_jobs')->where('id',$row->id)->update(['quote_price_pence'=>$price,'quote_offered_at'=>now(),'quote_accepted_at'=>null,'status'=>'quote_sent','last_updated_by'=>$r->user()->id,'updated_at'=>now()]);
   $this->event($row->id,$r->user()->id,'quote',$row->status,'quote_sent',$d['note']??null,['quote_price_pence'=>$price]);$this->alert($row,'sender','Trade quote ready #'.$row->id,'A provider has quoted £'.number_format($price/100,2).' for trade job #'.$row->id.'. Open the job to accept or reject.');
  });return back()->with('message','Quotation sent for sending-shop approval.');
 }
 public function decision(Request $r,int $jobId){[$job,$sender,$provider]=$this->access($r,$jobId);abort_unless($sender,403);abort_unless($job->pricing_type==='quote',422);
  $d=$r->validate(['decision'=>'required|in:accept,reject','note'=>'nullable|string|max:1000','quote_version'=>'required|integer|min:1']);
  DB::transaction(function()use($job,$r,$d){$row=DB::table('ra_trade_jobs')->where('id',$job->id)->lockForUpdate()->first();abort_unless($row->status==='quote_sent',409);
   // Prevent approval of a quotation revised after this decision form was opened.
   $latestQuoteEventId=DB::table('ra_trade_job_events')->where('job_id',$row->id)->where('kind','quote')->max('id');
   abort_unless($latestQuoteEventId && (int)$latestQuoteEventId===(int)$d['quote_version'],409,'Quotation has changed. Reload this page to review the latest price before deciding.');
   $status=$d['decision']==='accept'?'approved':'quote_rejected';DB::table('ra_trade_jobs')->where('id',$job->id)->update(['status'=>$status,'quote_accepted_at'=>$status==='approved'?now():null,'last_updated_by'=>$r->user()->id,'updated_at'=>now()]);
   $this->event($job->id,$r->user()->id,'quote_decision','quote_sent',$status,$d['note']??null);$this->alert($row,'provider','Trade quote '.$d['decision'].'ed #'.$job->id,'The sending shop '.$d['decision'].'ed the quotation for trade job #'.$job->id.'.');
  });return back()->with('message','Quotation decision saved.');
 }
 public function status(Request $r,int $jobId){[$job,$sender,$provider]=$this->access($r,$jobId);abort_unless($provider,403);
  $d=$r->validate(['status'=>'required|in:accepted,diagnosing,in_progress,ready_to_return,completed,cancelled','note'=>'nullable|string|max:1000']);
  $transitions=['awaiting_provider'=>['accepted','cancelled'],'approved'=>['accepted','cancelled'],'accepted'=>['diagnosing','in_progress','cancelled'],'diagnosing'=>['in_progress','cancelled'],'in_progress'=>['ready_to_return'],'ready_to_return'=>['completed']];
  DB::transaction(function()use($job,$r,$d,$transitions){$row=DB::table('ra_trade_jobs')->where('id',$job->id)->lockForUpdate()->first();abort_unless(in_array($d['status'],$transitions[$row->status]??[],true),422,'Invalid trade job transition.');
   DB::table('ra_trade_jobs')->where('id',$job->id)->update(['status'=>$d['status'],'closed_at'=>in_array($d['status'],['completed','cancelled'],true)?now():null,'last_updated_by'=>$r->user()->id,'updated_at'=>now()]);
   $this->event($job->id,$r->user()->id,'status',$row->status,$d['status'],$d['note']??null);$this->alert($row,'sender','Trade job #'.$row->id.' status updated','Your trade job #'.$row->id.' is now '.str_replace('_',' ',$d['status']).'.');
  });return back()->with('message','Trade job status updated.');
 }
 public function note(Request $r,int $jobId){[$job,$sender,$provider]=$this->access($r,$jobId);$d=$r->validate(['note'=>'required|string|min:2|max:1000']);
  DB::transaction(function()use($job,$r,$d,$sender){$this->event($job->id,$r->user()->id,'message',$job->status,$job->status,$d['note']);$this->alert($job,$sender?'provider':'sender','New message for trade job #'.$job->id,'A participant has added a message to trade job #'.$job->id.'.');});return back()->with('message','Message added.');
 }
 public function markRead(Request $r,int $notificationId){$u=$this->user($r);$n=DB::table('ra_trade_job_notifications')->where('id',$notificationId)->first();abort_unless($n,404);
  $job=DB::table('ra_trade_jobs')->where('id',$n->job_id)->first();abort_unless($job,404);
  $allowed=($n->recipient_shop_id && $u->ra_shop_id && (int)$n->recipient_shop_id===(int)$u->ra_shop_id && in_array($u->ra_role,['owner','manager'],true)) || ($n->recipient_provider_application_id && $this->providerOf($u,$job));
  abort_unless($allowed,403);DB::table('ra_trade_job_notifications')->where('id',$notificationId)->update(['read_at'=>now()]);return redirect()->route('ra.trade.jobs.show',$n->job_id);
 }
}
