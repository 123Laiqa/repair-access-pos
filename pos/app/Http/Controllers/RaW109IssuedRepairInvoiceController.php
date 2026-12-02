<?php
namespace App\Http\Controllers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** W109: Issued invoice snapshot only. Does not represent a ledger, payment, or handover clearance. */
final class RaW109IssuedRepairInvoiceController extends Controller {
 private function scoped(Request $request,int $id):object {
  $u=$request->user();
  abort_unless($u && $u->ra_shop_id && $u->ra_status==='active' && !$u->trashed() && in_array($u->ra_role,['owner','manager'],true),403);
  $shop=(int)$u->ra_shop_id;
  abort_unless(DB::table('ra_shops')->where('id',$shop)->where('status','approved')->exists(),403);
  $r=DB::table('ra_repairs')->where('id',$id)->where('ra_shop_id',$shop)->first();abort_unless($r,404);
  $branch=(int)$r->ra_branch_id;
  abort_unless(DB::table('ra_branches')->where('id',$branch)->where('ra_shop_id',$shop)->where('is_active',1)->exists(),403);
  if($u->ra_role==='manager')abort_unless(DB::table('ra_branch_user')->where('ra_shop_id',$shop)->where('ra_branch_id',$branch)->where('user_id',$u->id)->exists(),403);
  abort_unless(DB::table('ra_customers')->where('id',$r->ra_customer_id)->where('ra_shop_id',$shop)->exists(),409,'Customer scope mismatch');
  return $r;
 }
 private function ready():bool {
  return Schema::hasTable('ra_repair_issued_invoices') && Schema::hasTable('ra_repair_invoice_drafts') && Schema::hasTable('ra_repair_charge_authorizations') && Schema::hasTable('ra_repair_quote_decision_evidence');
 }
 private function qualification(object $r):array {
  $d=DB::table('ra_repair_invoice_drafts')->where('ra_shop_id',$r->ra_shop_id)->where('ra_branch_id',$r->ra_branch_id)->where('ra_repair_id',$r->id)->first();
  $a=$d?DB::table('ra_repair_charge_authorizations')->where('ra_shop_id',$r->ra_shop_id)->where('ra_branch_id',$r->ra_branch_id)->where('ra_repair_id',$r->id)->where('ra_repair_invoice_draft_id',$d->id)->first():null;
  $q=DB::table('ra_repair_quote_decision_evidence')->where('ra_shop_id',$r->ra_shop_id)->where('ra_branch_id',$r->ra_branch_id)->where('ra_repair_id',$r->id)->where('ra_customer_id',$r->ra_customer_id)->orderByDesc('id')->first();
  $good=$d && $a && $q && $d->status==='draft_unapproved' && $d->currency==='GBP' && $q->currency==='GBP' && $q->decision==='approved' && $q->status==='confirmed_evidence' && $q->reviewed_by!==null && (int)$q->recorded_by!==(int)$q->reviewed_by && (int)$q->quote_snapshot_pence===(int)$r->quote_pence && (int)$d->quote_snapshot_pence===(int)$r->quote_pence && (int)$r->quote_pence>0 && (int)$d->created_by!==(int)$a->authorized_by;
  return [$d,$a,(bool)$good];
 }
 public function show(Request $request,int $id) {
  $repair=$this->scoped($request,$id);$ready=$this->ready();$invoice=null;$eligible=false;
  if($ready){$invoice=DB::table('ra_repair_issued_invoices')->where('ra_shop_id',$repair->ra_shop_id)->where('ra_branch_id',$repair->ra_branch_id)->where('ra_repair_id',$id)->first();if(!$invoice){[,, $eligible]=$this->qualification($repair);}}
  return view('ra.operations.w109_issued_invoice',compact('repair','ready','invoice','eligible'));
 }
 public function issue(Request $request,int $id) {
  $u=$request->user();abort_unless($u && $u->ra_role==='owner',403);
  $repair=$this->scoped($request,$id);abort_unless($this->ready(),503,'W109 schema pending');
  $v=$request->validate([
   'vat_treatment'=>['required','in:standard_20,not_vat_registered'],
   'vat_registration_number'=>['nullable','string','max:32','regex:/^[A-Za-z0-9 ]+$/'],
   'tax_reason'=>['nullable','string','max:240'],
   'ack'=>['required','accepted'],
  ]);
  if($v['vat_treatment']==='standard_20')abort_unless(trim((string)($v['vat_registration_number']??''))!=='',422,'VAT registration number required');
  if($v['vat_treatment']==='not_vat_registered')abort_unless(trim((string)($v['tax_reason']??''))!=='',422,'Reason required for non VAT-registered invoice');
  $invoiceId=DB::transaction(function()use($repair,$u,$v){
   // Shop row serialization prevents duplicate invoice numbers in the same shop.
   $shop=DB::table('ra_shops')->where('id',$repair->ra_shop_id)->lockForUpdate()->first();abort_unless($shop && $shop->status==='approved',403);
   $r=DB::table('ra_repairs')->where('id',$repair->id)->where('ra_shop_id',$repair->ra_shop_id)->lockForUpdate()->first();abort_unless($r && (int)$r->ra_branch_id===(int)$repair->ra_branch_id && (int)$r->ra_customer_id===(int)$repair->ra_customer_id,409);
   abort_if(DB::table('ra_repair_issued_invoices')->where('ra_repair_id',$r->id)->exists(),409,'Invoice already issued');
   abort_if(Schema::hasTable('ra_repair_sale_links')&&DB::table('ra_repair_sale_links')->where('ra_shop_id',$r->ra_shop_id)->where('ra_repair_id',$r->id)->exists(),409,'POS sale already linked: do not double invoice');
   [$d,$a,$eligible]=$this->qualification($r);abort_unless($eligible,409,'Current independent quote approval, draft and charge authorization required');
   $customer=DB::table('ra_customers')->where('id',$r->ra_customer_id)->where('ra_shop_id',$r->ra_shop_id)->first();abort_unless($customer,409);
   $gross=(int)$d->quote_snapshot_pence;abort_unless($gross>0 && $gross<=1000000000,409);
   $vat=$v['vat_treatment']==='standard_20' ? (int)round($gross/6,0,PHP_ROUND_HALF_UP) : 0;
   $net=$gross-$vat;
   $sequence=(int)DB::table('ra_repair_issued_invoices')->where('ra_shop_id',$r->ra_shop_id)->max('invoice_sequence')+1;
   $number='RA-INV-'.(int)$r->ra_shop_id.'-'.str_pad((string)$sequence,6,'0',STR_PAD_LEFT);
   $name=trim((string)($customer->name??$customer->full_name??''));
   if($name==='')$name='Customer #'.(int)$r->ra_customer_id;
   $description=trim((string)($r->device_brand??'').' '.(string)($r->device_model??''));if($description==='')$description='Repair #'.(int)$r->id;
   return DB::table('ra_repair_issued_invoices')->insertGetId([
    'ra_shop_id'=>$r->ra_shop_id,'ra_branch_id'=>$r->ra_branch_id,'ra_repair_id'=>$r->id,'ra_customer_id'=>$r->ra_customer_id,
    'ra_repair_invoice_draft_id'=>$d->id,'ra_repair_charge_authorization_id'=>$a->id,'issued_by'=>$u->id,
    'invoice_sequence'=>$sequence,'invoice_number'=>$number,'gross_pence'=>$gross,'net_pence'=>$net,'vat_pence'=>$vat,
    'vat_treatment'=>$v['vat_treatment'],'vat_registration_number'=>$v['vat_treatment']==='standard_20'?strtoupper(trim((string)$v['vat_registration_number'])):null,
    'tax_reason'=>$v['vat_treatment']==='not_vat_registered'?trim((string)$v['tax_reason']):null,
    'currency'=>'GBP','customer_name_snapshot'=>mb_substr($name,0,160),'repair_description_snapshot'=>mb_substr($description,0,240),
    'status'=>'issued','issued_at'=>now(),'created_at'=>now(),'updated_at'=>now(),
   ]);
  },3);
  return redirect()->route('ra.w109.invoice.show',$id)->with('success','Invoice issued and numbered. Payment still NOT VERIFIED; W84 handover remains HOLD. Invoice #'.$invoiceId);
 }
}
