<?php
namespace App\Http\Controllers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Audited invoice-to-W95-evidence allocation. Not bank/PSP reconciliation, not a payment clearance. */
final class RaW110RepairInvoiceAllocationController extends Controller {
 private function scope(Request $req,int $id):object {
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
 private function ready():bool {return Schema::hasTable('ra_repair_invoice_allocations') && Schema::hasTable('ra_repair_issued_invoices') && Schema::hasTable('ra_repair_receipt_reviews') && Schema::hasTable('ra_repair_receipt_reversal_evidence');}
 private function owner(Request $req):void {abort_unless($req->user() && $req->user()->ra_role==='owner',403);}
 private function invoice(object $r):?object {return DB::table('ra_repair_issued_invoices')->where('ra_shop_id',$r->ra_shop_id)->where('ra_branch_id',$r->ra_branch_id)->where('ra_repair_id',$r->id)->where('ra_customer_id',$r->ra_customer_id)->first();}
 private function noPosSale(object $r):void {abort_if(Schema::hasTable('ra_repair_sale_links') && DB::table('ra_repair_sale_links')->where('ra_shop_id',$r->ra_shop_id)->where('ra_repair_id',$r->id)->exists(),409,'Existing POS sale link requires separate reconciliation; no double allocation');}
 private function reversalState(object $r,int $receiptId):string {
  $rows=DB::table('ra_repair_receipt_reversal_evidence')->where('ra_shop_id',$r->ra_shop_id)->where('ra_branch_id',$r->ra_branch_id)->where('ra_repair_id',$r->id)->where('ra_repair_receipt_review_id',$receiptId)->get();
  if($rows->contains(fn($x)=>in_array($x->status,['pending_review','reviewed_reversal_evidence'],true)))return 'blocked';
  if($rows->contains(fn($x)=>!in_array($x->status,['rejected'],true)))return 'blocked';
  return 'clear';
 }
 public function show(Request $req,int $id) {
  $repair=$this->scope($req,$id);$ready=$this->ready();$invoice=null;$receipts=collect();$entries=collect();$verified=0;$pending=0;$blocked=false;
  if($ready){
   $invoice=$this->invoice($repair);
   if($invoice){
    $receipts=DB::table('ra_repair_receipt_reviews')->where('ra_shop_id',$repair->ra_shop_id)->where('ra_branch_id',$repair->ra_branch_id)->where('ra_repair_id',$repair->id)->where('ra_repair_charge_authorization_id',$invoice->ra_repair_charge_authorization_id)->where('status','verified_evidence')->orderBy('id')->get();
    $entries=DB::table('ra_repair_invoice_allocations')->where('ra_shop_id',$repair->ra_shop_id)->where('ra_branch_id',$repair->ra_branch_id)->where('ra_repair_id',$repair->id)->where('ra_repair_issued_invoice_id',$invoice->id)->orderBy('id')->get();
    $verified=(int)$entries->where('status','reviewed_evidence')->sum('amount_pence');$pending=(int)$entries->where('status','pending_review')->sum('amount_pence');
    foreach($entries as $a){if($a->status==='reviewed_evidence' && $this->reversalState($repair,(int)$a->ra_repair_receipt_review_id)!=='clear')$blocked=true;}
   }
  }
  return view('ra.operations.w110_invoice_allocations',compact('repair','ready','invoice','receipts','entries','verified','pending','blocked'));
 }
 public function allocate(Request $req,int $id) {
  $r=$this->scope($req,$id);
  abort_unless($req->user()->ra_role==='owner' || config('ra_financial.actions_enabled',false),403);
  abort_unless($this->ready(),503,'W110 migration pending');
  $v=$req->validate(['receipt_id'=>['required','integer','min:1'],'evidence_note'=>['required','string','min:12','max:500'],'ack'=>['required','accepted']]);
  DB::transaction(function()use($req,$r,$v){
   $locked=DB::table('ra_repairs')->where('id',$r->id)->where('ra_shop_id',$r->ra_shop_id)->lockForUpdate()->first();abort_unless($locked && (int)$locked->ra_branch_id===(int)$r->ra_branch_id && (int)$locked->ra_customer_id===(int)$r->ra_customer_id,409);
   $this->noPosSale($locked);
   $i=$this->invoice($locked);abort_unless($i && $i->status==='issued' && $i->currency==='GBP' && (int)$i->gross_pence>0,409,'A genuine W109 issued invoice is required');
   $receipt=DB::table('ra_repair_receipt_reviews')->where('id',$v['receipt_id'])->where('ra_shop_id',$r->ra_shop_id)->where('ra_branch_id',$r->ra_branch_id)->where('ra_repair_id',$r->id)->where('ra_repair_charge_authorization_id',$i->ra_repair_charge_authorization_id)->lockForUpdate()->first();
   abort_unless($receipt && $receipt->status==='verified_evidence' && $receipt->reviewed_by!==null && (int)$receipt->recorded_by!==(int)$receipt->reviewed_by && (int)$receipt->amount_pence>0,409,'Independent W95 verified receipt evidence required');
   abort_unless($this->reversalState($locked,(int)$receipt->id)==='clear',409,'Reversal evidence exists: reconciliation required');
   abort_if(DB::table('ra_repair_invoice_allocations')->where('ra_repair_receipt_review_id',$receipt->id)->exists(),409,'This receipt already has an allocation request');
   $existing=(int)DB::table('ra_repair_invoice_allocations')->where('ra_repair_issued_invoice_id',$i->id)->whereIn('status',['pending_review','reviewed_evidence'])->sum('amount_pence');
   abort_if($existing+(int)$receipt->amount_pence>(int)$i->gross_pence,409,'Receipt allocation would exceed issued invoice amount');
   DB::table('ra_repair_invoice_allocations')->insert(['ra_shop_id'=>$r->ra_shop_id,'ra_branch_id'=>$r->ra_branch_id,'ra_repair_id'=>$r->id,'ra_repair_issued_invoice_id'=>$i->id,'ra_repair_receipt_review_id'=>$receipt->id,'allocated_by'=>$req->user()->id,'amount_pence'=>$receipt->amount_pence,'status'=>'pending_review','evidence_note'=>trim($v['evidence_note']),'created_at'=>now(),'updated_at'=>now()]);
  },3);
  return redirect()->route('ra.w110.allocations.show',$id)->with('success','Allocation requested for independent review. NOT a payment settlement.');
 }
 public function review(Request $req,int $id,int $entry) {
  $this->owner($req);$r=$this->scope($req,$id);abort_unless($this->ready(),503);
  $v=$req->validate(['decision'=>['required','in:accept,reject'],'review_note'=>['required','string','min:10','max:500'],'ack'=>['required','accepted']]);
  DB::transaction(function()use($req,$r,$entry,$v){
   $locked=DB::table('ra_repairs')->where('id',$r->id)->where('ra_shop_id',$r->ra_shop_id)->lockForUpdate()->first();abort_unless($locked,404);
   $i=$this->invoice($locked);abort_unless($i && $i->status==='issued',409);
   $row=DB::table('ra_repair_invoice_allocations')->where('id',$entry)->where('ra_shop_id',$r->ra_shop_id)->where('ra_branch_id',$r->ra_branch_id)->where('ra_repair_id',$r->id)->where('ra_repair_issued_invoice_id',$i->id)->lockForUpdate()->first();abort_unless($row,404);
   abort_unless($row->status==='pending_review',409,'Allocation already reviewed');
   abort_unless((int)$row->allocated_by!==(int)$req->user()->id,403,'The owner reviewing an allocation must be different from the staff member who requested it.');
   if($v['decision']==='accept'){
    $this->noPosSale($locked);
    $receipt=DB::table('ra_repair_receipt_reviews')->where('id',$row->ra_repair_receipt_review_id)->where('ra_shop_id',$r->ra_shop_id)->where('ra_branch_id',$r->ra_branch_id)->where('ra_repair_id',$r->id)->where('ra_repair_charge_authorization_id',$i->ra_repair_charge_authorization_id)->lockForUpdate()->first();
    abort_unless($receipt && $receipt->status==='verified_evidence' && $receipt->reviewed_by!==null && (int)$receipt->recorded_by!==(int)$receipt->reviewed_by && (int)$receipt->amount_pence===(int)$row->amount_pence,409);
    abort_unless($this->reversalState($locked,(int)$receipt->id)==='clear',409,'Reversal evidence requires separate reconciliation');
    $total=(int)DB::table('ra_repair_invoice_allocations')->where('ra_repair_issued_invoice_id',$i->id)->whereIn('status',['pending_review','reviewed_evidence'])->sum('amount_pence');abort_if($total>(int)$i->gross_pence,409,'Over-allocation detected');
   }
   DB::table('ra_repair_invoice_allocations')->where('id',$entry)->where('status','pending_review')->update(['status'=>$v['decision']==='accept'?'reviewed_evidence':'rejected','reviewed_by'=>$req->user()->id,'review_note'=>trim($v['review_note']),'reviewed_at'=>now(),'updated_at'=>now()]);
  },3);
  return redirect()->route('ra.w110.allocations.show',$id)->with('success','Independent allocation review recorded. No bank reconciliation or handover clearance.');
 }
}
