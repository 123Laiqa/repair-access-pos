<?php
namespace App\Http\Controllers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** W108: physical recipient identification evidence and two-person review.
 * This NEVER writes payment/QC/handover status or overrides W84 HTTP 423.
 * Avoid storing identity-document numbers/images; staff inspect evidence offline.
 */
final class RaW108CollectionIdentityController extends Controller {
 private function scoped(Request $request,int $id): object {
  $user=$request->user();
  abort_unless($user && $user->ra_shop_id && $user->ra_status==='active' && !$user->trashed() && in_array($user->ra_role,['owner','manager'],true),403);
  $shop=(int)$user->ra_shop_id;
  abort_unless(DB::table('ra_shops')->where('id',$shop)->where('status','approved')->exists(),403);
  $repair=DB::table('ra_repairs')->where('id',$id)->where('ra_shop_id',$shop)->first();
  abort_unless($repair,404);
  $branch=(int)$repair->ra_branch_id;
  abort_unless(DB::table('ra_branches')->where('id',$branch)->where('ra_shop_id',$shop)->where('is_active',1)->exists(),403);
  if($user->ra_role==='manager')abort_unless(DB::table('ra_branch_user')->where('ra_shop_id',$shop)->where('ra_branch_id',$branch)->where('user_id',$user->id)->exists(),403);
  return $repair;
 }
 private function ready():bool {return Schema::hasTable('ra_repair_collection_identity_checks');}
 public function show(Request $request,int $id) {
  $repair=$this->scoped($request,$id);$ready=$this->ready();
  $entries=$ready?DB::table('ra_repair_collection_identity_checks')->where('ra_shop_id',$repair->ra_shop_id)->where('ra_branch_id',$repair->ra_branch_id)->where('ra_repair_id',$id)->orderByDesc('id')->limit(30)->get():collect();
  return view('ra.operations.w108_collection_identity',compact('repair','ready','entries'));
 }
 public function record(Request $request,int $id) {
  $repair=$this->scoped($request,$id);abort_unless($this->ready(),503,'W108 migration pending');
  $data=$request->validate([
   'recipient_name'=>['required','string','min:2','max:160'],
   'recipient_relation'=>['required','in:customer,authorized_representative'],
   'verification_method'=>['required','in:in_person_known,photo_id_inspected,authorization_letter'],
   'evidence_reference'=>['required','string','min:5','max:160'],
   'notes'=>['required','string','min:8','max:2000'],'ack'=>['required','accepted']
  ]);
  $reference=trim($data['evidence_reference']);abort_unless(strlen($reference)>=5,422);
  DB::transaction(function()use($repair,$request,$data,$reference){
   $r=DB::table('ra_repairs')->where('id',$repair->id)->where('ra_shop_id',$repair->ra_shop_id)->lockForUpdate()->first();
   abort_unless($r && (int)$r->ra_branch_id===(int)$repair->ra_branch_id && (int)$r->ra_customer_id===(int)$repair->ra_customer_id,409,'Repair relationship changed');
   abort_unless(in_array($r->status,['completed','ready_for_collection'],true),409,'Recipient check only allowed when repair is ready');
   $base=DB::table('ra_repair_collection_identity_checks')->where('ra_shop_id',$r->ra_shop_id)->where('ra_branch_id',$r->ra_branch_id)->where('ra_repair_id',$r->id);
   $latest=(clone $base)->orderByDesc('id')->first();
   abort_if($latest && in_array($latest->status,['pending_review','verified'],true),409,'Identity case already pending or independently verified');
   abort_if(DB::table('ra_repair_collection_identity_checks')->where('ra_shop_id',$r->ra_shop_id)->where('evidence_reference',$reference)->exists(),409,'Shop evidence reference already used');
   DB::table('ra_repair_collection_identity_checks')->insert([
    'ra_shop_id'=>$r->ra_shop_id,'ra_branch_id'=>$r->ra_branch_id,'ra_repair_id'=>$r->id,'recorded_by'=>$request->user()->id,
    'recipient_name'=>trim($data['recipient_name']),'recipient_relation'=>$data['recipient_relation'],
    'verification_method'=>$data['verification_method'],'evidence_reference'=>$reference,'notes'=>trim($data['notes']),
    'status'=>'pending_review','created_at'=>now(),'updated_at'=>now()
   ]);
  },3);
  return redirect()->route('ra.w108.identity.show',$id)->with('success','Recipient verification recorded for independent review. Handover remains LOCKED.');
 }
 public function review(Request $request,int $id,int $entry) {
  $repair=$this->scoped($request,$id);abort_unless($this->ready(),503);
  $data=$request->validate(['decision'=>['required','in:verify,reject'],'decision_note'=>['required','string','min:5','max:500'],'ack'=>['required','accepted']]);
  DB::transaction(function()use($repair,$request,$entry,$data){
   $r=DB::table('ra_repairs')->where('id',$repair->id)->where('ra_shop_id',$repair->ra_shop_id)->lockForUpdate()->first();
   abort_unless($r && (int)$r->ra_branch_id===(int)$repair->ra_branch_id,409);
   $row=DB::table('ra_repair_collection_identity_checks')->where('id',$entry)->where('ra_shop_id',$r->ra_shop_id)->where('ra_branch_id',$r->ra_branch_id)->where('ra_repair_id',$r->id)->lockForUpdate()->first();
   abort_unless($row,404);abort_unless($row->status==='pending_review',409,'Decision already recorded');
   abort_unless((int)$row->recorded_by!==(int)$request->user()->id,403,'Independent second staff reviewer required');
   abort_unless(in_array($r->status,['completed','ready_for_collection'],true),409,'Repair state no longer eligible');
   DB::table('ra_repair_collection_identity_checks')->where('id',$row->id)->where('status','pending_review')->update([
    'status'=>$data['decision']==='verify'?'verified':'rejected','decision_note'=>trim($data['decision_note']),
    'reviewed_by'=>$request->user()->id,'reviewed_at'=>now(),'updated_at'=>now()
   ]);
  },3);
  return redirect()->route('ra.w108.identity.show',$id)->with('success','Independent identity review recorded. This does NOT certify payment or release device; W84 remains locked.');
 }
}
