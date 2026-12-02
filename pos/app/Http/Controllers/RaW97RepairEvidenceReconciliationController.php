<?php
namespace App\Http\Controllers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
/** Source-evidence reconciliation, never external cash/bank settlement, never a handover authorization. */
final class RaW97RepairEvidenceReconciliationController extends Controller {
 public function show(Request $request,int $id){
  $u=$request->user();
  abort_unless($u && $u->ra_shop_id && $u->ra_status==='active' && !$u->trashed() && in_array($u->ra_role,['owner','manager'],true),403);
  $shop=(int)$u->ra_shop_id;
  abort_unless(DB::table('ra_shops')->where('id',$shop)->where('status','approved')->exists(),403);
  $r=DB::table('ra_repairs')->where('id',$id)->where('ra_shop_id',$shop)->first(); abort_unless($r,404);
  $branch=(int)$r->ra_branch_id;
  abort_unless(DB::table('ra_branches')->where('id',$branch)->where('ra_shop_id',$shop)->where('is_active',1)->exists(),403);
  if($u->ra_role==='manager')abort_unless(DB::table('ra_branch_user')->where('ra_shop_id',$shop)->where('ra_branch_id',$branch)->where('user_id',$u->id)->exists(),403);
  abort_unless(DB::table('ra_customers')->where('id',$r->ra_customer_id)->where('ra_shop_id',$shop)->exists(),409);
  $ready=Schema::hasTable('ra_repair_invoice_drafts')&&Schema::hasTable('ra_repair_charge_authorizations')&&Schema::hasTable('ra_repair_receipt_reviews')&&Schema::hasTable('ra_repair_receipt_reversal_evidence');
  $draft=null;$auth=null;$receipts=collect();$reversals=collect();$issues=[];$verified=0;$reviewedReverse=0;$pending=0;$disputed=0;$unmatched=0;
  if(!$ready)$issues[]='SCHEMA_INCOMPLETE: W94-W96 tables have not all been verified.';
  else {
   $draft=DB::table('ra_repair_invoice_drafts')->where('ra_shop_id',$shop)->where('ra_branch_id',$branch)->where('ra_repair_id',$id)->first();
   if(!$draft)$issues[]='NO_INVOICE_DRAFT: no genuine internal quote snapshot.';
   else {
    if($draft->status!=='draft_unapproved'||$draft->currency!=='GBP'||(int)$draft->quote_snapshot_pence<=0|| (int)$draft->quote_snapshot_pence!==(int)$r->quote_pence)$issues[]='DRAFT_OR_QUOTE_CONFLICT: snapshot/status mismatch.';
    $auth=DB::table('ra_repair_charge_authorizations')->where('ra_shop_id',$shop)->where('ra_branch_id',$branch)->where('ra_repair_id',$id)->where('ra_repair_invoice_draft_id',$draft->id)->first();
    if(!$auth)$issues[]='CHARGE_REVIEW_MISSING: no independent internal charge authorization.';
    elseif((int)$auth->authorized_by===(int)$draft->created_by)$issues[]='SEGREGATION_FAILURE: charge creator and authorizer identical.';
   }
   $receipts=DB::table('ra_repair_receipt_reviews')->where('ra_shop_id',$shop)->where('ra_branch_id',$branch)->where('ra_repair_id',$id)->orderBy('id')->get();
   $reversals=DB::table('ra_repair_receipt_reversal_evidence')->where('ra_shop_id',$shop)->where('ra_branch_id',$branch)->where('ra_repair_id',$id)->orderBy('id')->get();
   if(!$receipts->count())$issues[]='NO_RECEIPT_EVIDENCE: no repair-specific receipts recorded.';
   $receiptById=[];
   foreach($receipts as $entry){
    $receiptById[(int)$entry->id]=$entry;
    $a=(int)$entry->amount_pence;
    if($a<=0)$issues[]='INVALID_RECEIPT_AMOUNT: review receipt #'.$entry->id;
    if(!$auth||(int)$entry->ra_repair_charge_authorization_id!==(int)$auth->id)$issues[]='RECEIPT_AUTH_CONFLICT: review receipt #'.$entry->id;
    if($entry->status==='verified_evidence'){
     if(!$entry->reviewed_by||(int)$entry->reviewed_by===(int)$entry->recorded_by)$issues[]='RECEIPT_REVIEW_CONFLICT: review receipt #'.$entry->id;
     $verified+=$a;
    } elseif($entry->status==='pending_review'){$pending+=$a;$issues[]='RECEIPT_PENDING_REVIEW: receipt #'.$entry->id;}
    elseif($entry->status!=='rejected')$issues[]='UNKNOWN_RECEIPT_STATUS: review receipt #'.$entry->id;
   }
   foreach($reversals as $rev){
    $receipt=$receiptById[(int)$rev->ra_repair_receipt_review_id]??null;
    $value=(int)$rev->amount_pence;
    if(!$receipt||$receipt->status!=='verified_evidence'||$value<1||$value!==(int)$receipt->amount_pence){$issues[]='REVERSAL_RECEIPT_CONFLICT: review reversal #'.$rev->id;$unmatched++;continue;}
    if($rev->status==='reviewed_reversal_evidence'){
     if(!$rev->reviewed_by||(int)$rev->reviewed_by===(int)$rev->requested_by){$issues[]='REVERSAL_REVIEW_CONFLICT: review reversal #'.$rev->id;$unmatched++;continue;}
     $reviewedReverse+=$value;
    }elseif($rev->status==='pending_review'){$disputed+=$value;$issues[]='REVERSAL_PENDING_REVIEW: reversal #'.$rev->id;}
    elseif($rev->status!=='rejected')$issues[]='UNKNOWN_REVERSAL_STATUS: reversal #'.$rev->id;
   }
   if($reviewedReverse>$verified)$issues[]='REVERSALS_EXCEED_RECEIPTS';
   if($draft && $verified>(int)$draft->quote_snapshot_pence)$issues[]='EVIDENCE_OVER_QUOTE: reviewed receipt evidence exceeds quote.';
  }
  if(Schema::hasTable('ra_repair_sale_links')&&DB::table('ra_repair_sale_links')->where('ra_shop_id',$shop)->where('ra_repair_id',$id)->exists())$issues[]='EXTERNAL_SALE_MAPPING: do not combine POS product sale money with repair receipt evidence.';
  $net=max(0,$verified-$reviewedReverse);
  $issues[]='BANK_TERMINAL_NOT_RECONCILED: independent cash/acquirer confirmation is absent.';
  $issues[]='REFUNDS_CREDITS_NOT_POSTED: no authoritative money movement/credit posting linked.';
  $issues[]='W84_HANDOVER_POLICY_LOCK: customer release remains blocked.';
  return view('ra.operations.w97_repair_evidence_reconciliation',compact('r','ready','draft','auth','receipts','reversals','issues','verified','reviewedReverse','pending','disputed','net'));
 }
}
