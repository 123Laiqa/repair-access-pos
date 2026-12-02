<?php
namespace App\Http\Controllers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
/** W96: source-evidence review only, NO real refund or transfer and NO settlement/handover clearance. */
final class RaW96RepairReceiptReversalController extends Controller {
 private function scoped(Request $request,int $id):object {
  $u=$request->user();abort_unless($u && $u->ra_shop_id && $u->ra_status==='active' && !$u->trashed() && in_array($u->ra_role,['owner','manager'],true),403);
  $shop=(int)$u->ra_shop_id;abort_unless(DB::table('ra_shops')->where('id',$shop)->where('status','approved')->exists(),403);
  $r=DB::table('ra_repairs')->where('id',$id)->where('ra_shop_id',$shop)->first();abort_unless($r,404);
  abort_unless(DB::table('ra_branches')->where('id',$r->ra_branch_id)->where('ra_shop_id',$shop)->where('is_active',1)->exists(),403);
  if($u->ra_role==='manager')abort_unless(DB::table('ra_branch_user')->where('ra_shop_id',$shop)->where('ra_branch_id',$r->ra_branch_id)->where('user_id',$u->id)->exists(),403);
  abort_unless(DB::table('ra_customers')->where('id',$r->ra_customer_id)->where('ra_shop_id',$shop)->exists(),409);
  return $r;
 }
 private function ready():bool {return Schema::hasTable('ra_repair_receipt_reviews')&&Schema::hasTable('ra_repair_receipt_reversal_evidence');}
 private function owner(Request $r):void {abort_unless($r->user() && $r->user()->ra_role==='owner',403);}
 private function noSale(object $repair):void {abort_if(Schema::hasTable('ra_repair_sale_links')&&DB::table('ra_repair_sale_links')->where('ra_shop_id',$repair->ra_shop_id)->where('ra_repair_id',$repair->id)->exists(),409,'W89 mapped sale: review separately to avoid double-accounting');}
 public function show(Request $request,int $id){
  $repair=$this->scoped($request,$id);$ready=$this->ready();
  $receipts=$ready?DB::table('ra_repair_receipt_reviews')->where('ra_shop_id',$repair->ra_shop_id)->where('ra_branch_id',$repair->ra_branch_id)->where('ra_repair_id',$repair->id)->where('status','verified_evidence')->orderBy('id')->get():collect();
  $reversals=$ready?DB::table('ra_repair_receipt_reversal_evidence')->where('ra_shop_id',$repair->ra_shop_id)->where('ra_branch_id',$repair->ra_branch_id)->where('ra_repair_id',$repair->id)->orderBy('id')->get():collect();
  return view('ra.operations.w96_repair_receipt_reversals',compact('repair','ready','receipts','reversals'));
 }
 public function requestReversal(Request $request,int $id){
  $this->owner($request);$repair=$this->scoped($request,$id);abort_unless($this->ready(),503,'W96 MySQL migration pending');$this->noSale($repair);
  $v=$request->validate(['receipt_id'=>['required','integer','min:1'],'reversal_type'=>['required','in:refund_evidence,chargeback_evidence,correction_evidence'],'evidence_reference'=>['required','string','min:5','max:160'],'reason'=>['required','string','min:20','max:2000'],'ack'=>['required','accepted']]);
  $ref=trim($v['evidence_reference']);abort_unless(mb_strlen($ref)>=5,422);$u=$request->user();
  DB::transaction(function()use($repair,$u,$v,$ref){
   $r=DB::table('ra_repairs')->where('id',$repair->id)->where('ra_shop_id',$repair->ra_shop_id)->lockForUpdate()->first();abort_unless($r && (int)$r->ra_branch_id===(int)$repair->ra_branch_id,409);
   $receipt=DB::table('ra_repair_receipt_reviews')->where('id',$v['receipt_id'])->where('ra_shop_id',$r->ra_shop_id)->where('ra_branch_id',$r->ra_branch_id)->where('ra_repair_id',$r->id)->lockForUpdate()->first();abort_unless($receipt && $receipt->status==='verified_evidence',409,'Only verified W95 receipts may have reversal evidence');
   abort_if(DB::table('ra_repair_receipt_reversal_evidence')->where('ra_repair_receipt_review_id',$receipt->id)->exists(),409,'One reversal case already exists for this receipt; review existing case first');
   $this->noSale($r);
   DB::table('ra_repair_receipt_reversal_evidence')->insert(['ra_shop_id'=>$r->ra_shop_id,'ra_branch_id'=>$r->ra_branch_id,'ra_repair_id'=>$r->id,'ra_repair_receipt_review_id'=>$receipt->id,'requested_by'=>$u->id,'amount_pence'=>$receipt->amount_pence,'reversal_type'=>$v['reversal_type'],'evidence_reference'=>$ref,'reason'=>trim($v['reason']),'status'=>'pending_review','created_at'=>now(),'updated_at'=>now()]);
  },3);
  return redirect()->route('ra.w96.reversals.show',$id)->with('success','Reversal evidence queued for independent review; NO refund issued and NO balance cleared.');
 }
 public function review(Request $request,int $id,int $entry){
  $this->owner($request);$repair=$this->scoped($request,$id);abort_unless($this->ready(),503);$this->noSale($repair);
  $v=$request->validate(['decision'=>['required','in:approve_evidence,reject'],'review_note'=>['required','string','min:15','max:255'],'ack'=>['required','accepted']]);$u=$request->user();
  DB::transaction(function()use($repair,$u,$entry,$v){
   $r=DB::table('ra_repairs')->where('id',$repair->id)->where('ra_shop_id',$repair->ra_shop_id)->lockForUpdate()->first();abort_unless($r,404);
   $row=DB::table('ra_repair_receipt_reversal_evidence')->where('id',$entry)->where('ra_shop_id',$r->ra_shop_id)->where('ra_branch_id',$r->ra_branch_id)->where('ra_repair_id',$r->id)->lockForUpdate()->first();abort_unless($row,404);
   abort_unless($row->status==='pending_review',409,'Already reviewed');abort_unless((int)$row->requested_by!==(int)$u->id,403,'Independent second Owner is required');
   $receipt=DB::table('ra_repair_receipt_reviews')->where('id',$row->ra_repair_receipt_review_id)->where('ra_repair_id',$r->id)->where('ra_shop_id',$r->ra_shop_id)->where('status','verified_evidence')->first();abort_unless($receipt && (int)$receipt->amount_pence===(int)$row->amount_pence,409,'Underlying receipt changed; do not approve');
   $this->noSale($r);
   DB::table('ra_repair_receipt_reversal_evidence')->where('id',$entry)->where('status','pending_review')->update(['status'=>$v['decision']==='approve_evidence'?'reviewed_reversal_evidence':'rejected','reviewed_by'=>$u->id,'review_note'=>$v['review_note'],'reviewed_at'=>now(),'updated_at'=>now()]);
  },3);
  return redirect()->route('ra.w96.reversals.show',$id)->with('success','Independent evidence review saved. NO cash/card refund was executed; no settlement certificate.');
 }
}
