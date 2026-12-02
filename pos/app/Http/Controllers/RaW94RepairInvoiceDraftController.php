<?php
namespace App\Http\Controllers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/** W94: explicitly created DRAFT invoice snapshot. Not an issued invoice or a payment. */
final class RaW94RepairInvoiceDraftController extends Controller {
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

 private function scoped(Request $req, int $id): object {
  $u=$req->user();
  abort_unless($u && $u->ra_shop_id && $u->ra_status==='active' && !$u->trashed() && in_array($u->ra_role,['owner','manager'],true),403);
  $shop=(int)$u->ra_shop_id;
  abort_unless(DB::table('ra_shops')->where('id',$shop)->where('status','approved')->exists(),403);
  $r=DB::table('ra_repairs')->where('id',$id)->where('ra_shop_id',$shop)->first();abort_unless($r,404);
  $branch=(int)$r->ra_branch_id;
  abort_unless(DB::table('ra_branches')->where('id',$branch)->where('ra_shop_id',$shop)->where('is_active',1)->exists(),403);
  if($u->ra_role==='manager') abort_unless(DB::table('ra_branch_user')->where('ra_shop_id',$shop)->where('ra_branch_id',$branch)->where('user_id',$u->id)->exists(),403);
  abort_unless(DB::table('ra_customers')->where('id',$r->ra_customer_id)->where('ra_shop_id',$shop)->exists(),409,'Repair customer scope mismatch');
  return $r;
 }
 public function show(Request $request,int $id) {
  $repair=$this->scoped($request,$id);
  $ready=Schema::hasTable('ra_repair_invoice_drafts');
  $draft=$ready? DB::table('ra_repair_invoice_drafts')->where('ra_shop_id',$repair->ra_shop_id)->where('ra_branch_id',$repair->ra_branch_id)->where('ra_repair_id',$id)->first() : null;
  return view('ra.operations.w94_repair_invoice_draft',compact('repair','draft','ready'));
 }
 public function store(Request $request,int $id) {
  $u=$request->user();
  // An owner may deliberately create a non-issued draft; no cashier/manager financial write.
  abort_unless($u && $u->ra_role==='owner',403);
  $repair=$this->scoped($request,$id);
  abort_unless(Schema::hasTable('ra_repair_invoice_drafts'),503,'W94 targeted migration pending');
  $request->validate(['ack'=>['required','accepted']]);
  DB::transaction(function()use($repair,$u){
   $locked=DB::table('ra_repairs')->where('id',$repair->id)->where('ra_shop_id',$repair->ra_shop_id)->lockForUpdate()->first();
   abort_unless($locked,404);
   abort_unless((int)$locked->ra_branch_id===(int)$repair->ra_branch_id && (int)$locked->ra_customer_id===(int)$repair->ra_customer_id,409,'Repair scope changed');
   $this->requireCurrentQuoteEvidence($locked);
   $amount=(int)$locked->quote_pence;
   if($amount<=0 || $amount>1000000000) throw ValidationException::withMessages(['ack'=>'Repair quote must be positive and no more than £10,000,000.00.']);
   if(DB::table('ra_repair_invoice_drafts')->where('ra_repair_id',$locked->id)->exists()) throw ValidationException::withMessages(['ack'=>'A draft already exists for this repair; no duplicate created.']);
   DB::table('ra_repair_invoice_drafts')->insert([
    'ra_shop_id'=>$locked->ra_shop_id,'ra_branch_id'=>$locked->ra_branch_id,
    'ra_repair_id'=>$locked->id,'ra_customer_id'=>$locked->ra_customer_id,
    'created_by'=>$u->id,'quote_snapshot_pence'=>$amount,'currency'=>'GBP',
    'status'=>'draft_unapproved','quote_snapshotted_at'=>now(),'created_at'=>now(),'updated_at'=>now()
   ]);
  },3);
  return redirect()->route('ra.w94.repair_invoice_draft.show',$id)->with('success','Unapproved draft created. This is NOT an issued invoice, payment or clearance. Handover remains locked.');
 }
}
