<?php
namespace App\Http\Controllers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
/** W95 internal review evidence only: cannot certify PAID/settled or unlock handover. */
final class RaW95RepairReceiptReviewController extends Controller {
 /** W100: fail-closed source-evidence gate; internal evidence only, not customer digital signature. */
 private function requireCurrentQuoteEvidence(object $r):void {
  abort_unless(Schema::hasTable('ra_repair_quote_decision_evidence'),409,'W99 quote evidence schema unavailable');
  // Latest decision, including a pending/declined one, supersedes an older approval.
  $latest=DB::table('ra_repair_quote_decision_evidence')
   ->where('ra_shop_id',$r->ra_shop_id)->where('ra_branch_id',$r->ra_branch_id)
   ->where('ra_repair_id',$r->id)->where('ra_customer_id',$r->ra_customer_id)
   ->orderByDesc('id')->first();
  abort_unless($latest && $latest->decision==='approved' && $latest->status==='confirmed_evidence'
   && (int)$latest->quote_snapshot_pence===(int)$r->quote_pence
   && $latest->currency==='GBP' && $latest->reviewed_by!==null
   && (int)$latest->recorded_by!==(int)$latest->reviewed_by,409,
   'Current quote needs independently reviewed W99 customer-approval evidence');
 }

 private function scoped(Request $req,int $id):object {
  $u=$req->user();abort_unless($u && $u->ra_shop_id && $u->ra_status==='active' && !$u->trashed() && in_array($u->ra_role,['owner','manager','cashier'],true),403);
  $shop=(int)$u->ra_shop_id;
  abort_unless(\App\Support\RaShopFeatures::allows($shop,'retail-repairs'),403);
  abort_unless(DB::table('ra_shops')->where('id',$shop)->where('status','approved')->exists(),403);
  $r=DB::table('ra_repairs')->where('id',$id)->where('ra_shop_id',$shop)->first();abort_unless($r,404);
  $branch=(int)$r->ra_branch_id;
  abort_unless(DB::table('ra_branches')->where('id',$branch)->where('ra_shop_id',$shop)->where('is_active',1)->exists(),403);
  if($u->ra_role!=='owner')abort_unless(DB::table('ra_branch_user')->where('ra_shop_id',$shop)->where('ra_branch_id',$branch)->where('user_id',$u->id)->exists(),403);
  abort_unless(DB::table('ra_customers')->where('id',$r->ra_customer_id)->where('ra_shop_id',$shop)->exists(),409);
  return $r;
 }
 private function present(object $repair):array {
  $ready=Schema::hasTable('ra_repair_invoice_drafts')&&Schema::hasTable('ra_repair_charge_authorizations')&&Schema::hasTable('ra_repair_receipt_reviews');
  if(!$ready)return [false,null,null,collect(),0,0];
  $draft=DB::table('ra_repair_invoice_drafts')->where('ra_shop_id',$repair->ra_shop_id)->where('ra_branch_id',$repair->ra_branch_id)->where('ra_repair_id',$repair->id)->first();
  $auth=$draft?DB::table('ra_repair_charge_authorizations')->where('ra_shop_id',$repair->ra_shop_id)->where('ra_repair_id',$repair->id)->where('ra_repair_invoice_draft_id',$draft->id)->first():null;
  $rows=$auth?DB::table('ra_repair_receipt_reviews')->where('ra_shop_id',$repair->ra_shop_id)->where('ra_branch_id',$repair->ra_branch_id)->where('ra_repair_id',$repair->id)->where('ra_repair_charge_authorization_id',$auth->id)->orderBy('id')->get():collect();
  $verified=(int)$rows->where('status','verified_evidence')->sum('amount_pence');
  $pending=(int)$rows->where('status','pending_review')->sum('amount_pence');
  return [$ready,$draft,$auth,$rows,$verified,$pending];
 }
 private function owner(Request $request):void{abort_unless($request->user() && $request->user()->ra_role==='owner',403);}
 private function ready():void{abort_unless(Schema::hasTable('ra_repair_invoice_drafts')&&Schema::hasTable('ra_repair_charge_authorizations')&&Schema::hasTable('ra_repair_receipt_reviews'),503,'W94/W95 targeted MySQL migrations pending');}
 private function noSaleLink(int $id,int $shop):void{
  abort_if(Schema::hasTable('ra_repair_sale_links')&&DB::table('ra_repair_sale_links')->where('ra_shop_id',$shop)->where('ra_repair_id',$id)->exists(),409,'W89 sale linked: manual repair receipt review blocked against possible double-charging');
 }
 public function show(Request $request,int $id){$repair=$this->scoped($request,$id);[$ready,$draft,$authorization,$entries,$verified,$pending]=$this->present($repair);return view('ra.operations.w95_repair_receipt_review',compact('repair','ready','draft','authorization','entries','verified','pending'));}
 public function authorizeCharge(Request $request,int $id){
  $this->owner($request);$repair=$this->scoped($request,$id);$this->ready();$this->noSaleLink($id,(int)$repair->ra_shop_id);
  $request->validate(['ack'=>['required','accepted']]);$u=$request->user();
  DB::transaction(function()use($repair,$u){
   $r=DB::table('ra_repairs')->where('id',$repair->id)->where('ra_shop_id',$repair->ra_shop_id)->lockForUpdate()->first();abort_unless($r && (int)$r->ra_branch_id===(int)$repair->ra_branch_id && (int)$r->ra_customer_id===(int)$repair->ra_customer_id,409);
   $this->requireCurrentQuoteEvidence($r);
   $d=DB::table('ra_repair_invoice_drafts')->where('ra_shop_id',$r->ra_shop_id)->where('ra_branch_id',$r->ra_branch_id)->where('ra_repair_id',$r->id)->first();abort_unless($d,409,'Genuine W94 draft required');
   abort_unless($d->status==='draft_unapproved' && $d->currency==='GBP' && (int)$d->quote_snapshot_pence>0 && (int)$d->quote_snapshot_pence===(int)$r->quote_pence,409,'Draft is not in sync with current quote');
   abort_unless((int)$d->created_by!==(int)$u->id,403,'A different owner must authorize this charge.');
   abort_if(DB::table('ra_repair_charge_authorizations')->where('ra_repair_id',$r->id)->exists(),409,'Charge authorization already exists');
   $this->noSaleLink((int)$r->id,(int)$r->ra_shop_id);
   DB::table('ra_repair_charge_authorizations')->insert(['ra_shop_id'=>$r->ra_shop_id,'ra_branch_id'=>$r->ra_branch_id,'ra_repair_id'=>$r->id,'ra_repair_invoice_draft_id'=>$d->id,'authorized_by'=>$u->id,'authorized_at'=>now(),'created_at'=>now(),'updated_at'=>now()]);
  },3);
  return redirect()->route('ra.w95.receipt_review.show',$id)->with('success','Charge authorized. An owner can now issue the invoice.');
 }
 public function record(Request $request,int $id){
  $repair=$this->scoped($request,$id);
  abort_unless($request->user()->ra_role==='owner' || config('ra_financial.actions_enabled',false),403);
  $this->ready();$this->noSaleLink($id,(int)$repair->ra_shop_id);
  $v=$request->validate(['amount_pence'=>['required','integer','min:1','max:1000000000'],'payment_method'=>['required','in:cash,card,bank_transfer,other'],'evidence_reference'=>['required','string','min:5','max:160'],'ack'=>['required','accepted']]);
  $u=$request->user();$reference=trim($v['evidence_reference']);abort_unless(strlen($reference)>=5,422);
  DB::transaction(function()use($repair,$u,$v,$reference){
   $r=DB::table('ra_repairs')->where('id',$repair->id)->where('ra_shop_id',$repair->ra_shop_id)->lockForUpdate()->first();abort_unless($r && (int)$r->ra_branch_id===(int)$repair->ra_branch_id && (int)$r->ra_customer_id===(int)$repair->ra_customer_id,409);
   $this->requireCurrentQuoteEvidence($r);
   $d=DB::table('ra_repair_invoice_drafts')->where('ra_branch_id',$r->ra_branch_id)->where('ra_customer_id',$r->ra_customer_id)->where('ra_shop_id',$r->ra_shop_id)->where('ra_repair_id',$r->id)->first();abort_unless($d && $d->status==='draft_unapproved' && $d->currency==='GBP' && (int)$d->quote_snapshot_pence===(int)$r->quote_pence,409,'Draft and current quote must match');
   $a=DB::table('ra_repair_charge_authorizations')->where('ra_branch_id',$r->ra_branch_id)->where('ra_shop_id',$r->ra_shop_id)->where('ra_repair_id',$r->id)->where('ra_repair_invoice_draft_id',$d->id)->first();abort_unless($a,409,'Independent charge authorization missing');
   $this->noSaleLink((int)$r->id,(int)$r->ra_shop_id);
   $total=(int)DB::table('ra_repair_receipt_reviews')->where('ra_repair_id',$r->id)->whereIn('status',['pending_review','verified_evidence'])->sum('amount_pence');
   abort_if($total+(int)$v['amount_pence']>(int)$d->quote_snapshot_pence,409,'Receipt evidence would exceed approved quote');
   abort_if(DB::table('ra_repair_receipt_reviews')->where('ra_shop_id',$r->ra_shop_id)->where('evidence_reference',$reference)->exists(),409,'Evidence reference already used at this shop');
   DB::table('ra_repair_receipt_reviews')->insert(['ra_shop_id'=>$r->ra_shop_id,'ra_branch_id'=>$r->ra_branch_id,'ra_repair_id'=>$r->id,'ra_repair_charge_authorization_id'=>$a->id,'recorded_by'=>$u->id,'amount_pence'=>(int)$v['amount_pence'],'payment_method'=>$v['payment_method'],'evidence_reference'=>$reference,'status'=>'pending_review','created_at'=>now(),'updated_at'=>now()]);
  },3);
  return redirect()->route('ra.w95.receipt_review.show',$id)->with('success','Receipt evidence PENDING REVIEW, not confirmed payment or handover.');
 }
 public function review(Request $request,int $id,int $entry){
  $this->owner($request);$repair=$this->scoped($request,$id);$this->ready();$this->noSaleLink($id,(int)$repair->ra_shop_id);
  $v=$request->validate(['decision'=>['required','in:verify,reject'],'ack'=>['required','accepted'],'review_decision_note'=>['nullable','string','max:255']]);$u=$request->user();
  DB::transaction(function()use($repair,$u,$entry,$v){
   $r=DB::table('ra_repairs')->where('id',$repair->id)->where('ra_shop_id',$repair->ra_shop_id)->lockForUpdate()->first();abort_unless($r,404);
   $payment=DB::table('ra_repair_receipt_reviews')->where('id',$entry)->where('ra_shop_id',$r->ra_shop_id)->where('ra_branch_id',$r->ra_branch_id)->where('ra_repair_id',$r->id)->lockForUpdate()->first();abort_unless($payment,404);
   abort_unless($payment->status==='pending_review',409,'Receipt is already reviewed');
   abort_unless((int)$payment->recorded_by!==(int)$u->id,403,'A different owner must review this receipt.');
   $d=DB::table('ra_repair_invoice_drafts')->where('ra_repair_id',$r->id)->where('ra_shop_id',$r->ra_shop_id)->first();abort_unless($d && $d->currency==='GBP' && (int)$d->quote_snapshot_pence===(int)$r->quote_pence,409,'Repair quote has changed');
   $a=DB::table('ra_repair_charge_authorizations')->where('id',$payment->ra_repair_charge_authorization_id)->where('ra_shop_id',$r->ra_shop_id)->where('ra_repair_id',$r->id)->where('ra_repair_invoice_draft_id',$d->id)->first();abort_unless($a,409,'Charge authorization mismatch');
   $this->noSaleLink((int)$r->id,(int)$r->ra_shop_id);
   $verified=(int)DB::table('ra_repair_receipt_reviews')->where('ra_repair_id',$r->id)->where('status','verified_evidence')->sum('amount_pence');
   if($v['decision']==='verify')$this->requireCurrentQuoteEvidence($r);
   if($v['decision']==='verify')abort_if($verified+(int)$payment->amount_pence>(int)$d->quote_snapshot_pence,409,'Receipt would exceed quote');
   DB::table('ra_repair_receipt_reviews')->where('id',$entry)->where('status','pending_review')->update(['status'=>$v['decision']==='verify'?'verified_evidence':'rejected','reviewed_by'=>$u->id,'reviewed_at'=>now(),'review_decision_note'=>$v['review_decision_note']??null,'updated_at'=>now()]);
  },3);
  return redirect()->route('ra.w95.receipt_review.show',$id)->with('success','Owner review recorded. Verified receipt evidence is available for invoice allocation.');
 }
}
