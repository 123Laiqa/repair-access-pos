<?php
namespace App\Http\Controllers;
use App\Support\RaRepairEvidenceAccess as Access;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
/** Record customer quote decisions and preserve independent Owner review. */
final class RaW99RepairQuoteDecisionController extends Controller {
 private function ready():void{abort_unless(Schema::hasTable('ra_repair_quote_decision_evidence'),503,'W99 schema pending');}
 private function owner(Request $request):void{abort_unless($request->user() && $request->user()->ra_role==='owner',403);}
 public function show(Request $request,int $id){$repair=Access::repair($request,$id);$ready=Schema::hasTable('ra_repair_quote_decision_evidence');$entries=$ready?DB::table('ra_repair_quote_decision_evidence')->where('ra_shop_id',$repair->ra_shop_id)->where('ra_branch_id',$repair->ra_branch_id)->where('ra_repair_id',$repair->id)->orderByDesc('id')->limit(60)->get():collect();$canRecord=Access::canRecord($request->user());return view('ra.operations.w99_repair_quote_decision',compact('repair','ready','entries','canRecord'));}
 public function record(Request $request,int $id){
  $repair=Access::repair($request,$id);abort_unless(Access::canRecord($request->user()),403);$this->ready();
  $v=$request->validate(['decision'=>['required','in:approved,declined'],'channel'=>['required','in:in_person,phone,email,sms,other'],'evidence_reference'=>['required','string','min:5','max:160'],'evidence_note'=>['required','string','min:20','max:2000'],'ack'=>['required','accepted']]);
  $ref=trim($v['evidence_reference']);$u=$request->user();
  DB::transaction(function()use($repair,$v,$ref,$u){
   $r=DB::table('ra_repairs')->where('id',$repair->id)->where('ra_shop_id',$repair->ra_shop_id)->lockForUpdate()->first();abort_unless($r && (int)$r->ra_branch_id===(int)$repair->ra_branch_id && (int)$r->ra_customer_id===(int)$repair->ra_customer_id,409);
   $quote=(int)$r->quote_pence;abort_unless($quote>0 && $quote<=1000000000,409,'Positive quote required');
   abort_if(DB::table('ra_repair_quote_decision_evidence')->where('ra_shop_id',$r->ra_shop_id)->where('evidence_reference',$ref)->exists(),409,'Evidence reference already used');
   abort_if(DB::table('ra_repair_quote_decision_evidence')->where('ra_repair_id',$r->id)->where('quote_snapshot_pence',$quote)->whereIn('status',['pending_review','confirmed_evidence'])->exists(),409,'An active decision evidence already exists for this quote amount');
   DB::table('ra_repair_quote_decision_evidence')->insert(['ra_shop_id'=>$r->ra_shop_id,'ra_branch_id'=>$r->ra_branch_id,'ra_repair_id'=>$r->id,'ra_customer_id'=>$r->ra_customer_id,'recorded_by'=>$u->id,'quote_snapshot_pence'=>$quote,'currency'=>'GBP','decision'=>$v['decision'],'channel'=>$v['channel'],'evidence_reference'=>$ref,'evidence_note'=>$v['evidence_note'],'status'=>'pending_review','created_at'=>now(),'updated_at'=>now()]);
  },3);
  return redirect()->route('ra.w99.quote_decision.show',$id)->with('success','Customer decision EVIDENCE recorded pending independent review. No quote issuance, payment or handover.');
 }
 public function review(Request $request,int $id,int $entry){
  $this->owner($request);$repair=Access::repair($request,$id);$this->ready();
  $v=$request->validate(['decision'=>['required','in:confirm,reject'],'review_note'=>['required','string','min:10','max:500'],'ack'=>['required','accepted']]);$u=$request->user();
  DB::transaction(function()use($repair,$entry,$u,$v){
   $r=DB::table('ra_repairs')->where('id',$repair->id)->where('ra_shop_id',$repair->ra_shop_id)->lockForUpdate()->first();abort_unless($r && (int)$r->ra_branch_id===(int)$repair->ra_branch_id,409);
   $e=DB::table('ra_repair_quote_decision_evidence')->where('id',$entry)->where('ra_shop_id',$r->ra_shop_id)->where('ra_branch_id',$r->ra_branch_id)->where('ra_repair_id',$r->id)->lockForUpdate()->first();abort_unless($e,404);
   abort_unless($e->status==='pending_review',409,'Evidence has already been reviewed');
   abort_unless((int)$e->recorded_by!==(int)$u->id,403,'An Owner other than the recorder must review');
   if($v['decision']==='confirm')abort_unless((int)$e->quote_snapshot_pence===(int)$r->quote_pence,409,'Quote changed since customer decision; new evidence required');
   DB::table('ra_repair_quote_decision_evidence')->where('id',$entry)->where('status','pending_review')->update(['status'=>$v['decision']==='confirm'?'confirmed_evidence':'rejected','reviewed_by'=>$u->id,'review_note'=>$v['review_note'],'reviewed_at'=>now(),'updated_at'=>now()]);
  },3);
  return redirect()->route('ra.w99.quote_decision.show',$id)->with('success','Independent Owner review saved for this customer decision.');
 }
}
