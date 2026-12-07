<?php
namespace App\Http\Controllers;

use App\Models\{RaBranch,RaShop};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Manual-recorded financial workflows. NEVER transfers funds or confirms bank settlement. */
class RaFinancialController extends Controller
{
 private function scope(Request $r,array $roles=['owner','manager']): int {
  $u=$r->user(); abort_unless($u && $u->ra_shop_id && $u->ra_status==='active' && !$u->trashed() && in_array($u->ra_role,$roles,true),403);
  abort_unless(RaShop::whereKey($u->ra_shop_id)->where('status','approved')->exists(),403);
  return (int)$u->ra_shop_id;
 }
 private function branch(Request $r,int $shop,int $branch): void {
  $q=RaBranch::whereKey($branch)->where('ra_shop_id',$shop)->where('is_active',true);
  if($r->user()->ra_role!=='owner')$q->whereHas('employees',fn($x)=>$x->where('users.id',$r->user()->id));
  abort_unless($q->exists(),403,'Branch not assigned or inactive.');
 }
 private function audit(Request $r,int $shop,string $action,array $details): void {
  DB::table('ra_audit_logs')->insert(['actor_id'=>$r->user()->id,'ra_shop_id'=>$shop,'action'=>$action,'details'=>json_encode($details),'created_at'=>now(),'updated_at'=>now()]);
 }
 public function dashboard(Request $r) {
  $shop=$this->scope($r,['owner','manager','cashier']);
  $q=RaBranch::where('ra_shop_id',$shop)->where('is_active',true);
  if($r->user()->ra_role!=='owner')$q->whereHas('employees',fn($x)=>$x->where('users.id',$r->user()->id));
  $ids=$q->pluck('id')->all();
  // FINANCIAL RETURN UI MARIADB FIX
  $completedSales = DB::table('ra_sales')
      ->where('ra_shop_id', $shop)
      ->whereIn('ra_branch_id', $ids)
      ->where('status', 'completed')
      ->orderByDesc('id')
      ->limit(50)
      ->get();

  // RECEIPT SEARCH R1
  $receipt = trim((string)$r->query('receipt',''));
  if ($receipt !== '') {
      if (!preg_match('/^(?:#?RA-)?([0-9]{1,12})$/i', $receipt, $match)) {
          return redirect()->route('ra.financial')
              ->withErrors(['receipt'=>'Enter a valid receipt number, e.g. RA-000001.']);
      }
      $saleId = (int)$match[1];
      $found = DB::table('ra_sales')
          ->where('id',$saleId)
          ->where('ra_shop_id',$shop)
          ->whereIn('ra_branch_id',$ids)
          ->where('status','completed')
          ->first();

      if (!$found) {
          return redirect()->route('ra.financial')
              ->withErrors(['receipt'=>'Receipt not found in your accessible completed sales.']);
      }
      $completedSales = collect([$found]);
  }

  // RETURN POLICY DASHBOARD R1
  $returnPolicy = DB::table('ra_return_policies')
      ->where('ra_shop_id', $shop)->first();

  return view('ra.operations.financial',[
   // FINANCIAL OPERATIONAL FORMS R17
   // R22: cap displayed refund requests to the remaining approved-return balance.
   'financialRefundBalances'=>DB::table('ra_sale_returns as t')
       ->join('ra_sale_return_lines as l','l.ra_sale_return_id','=','t.id')
       ->where('t.ra_shop_id',$shop)
       ->whereIn('t.ra_branch_id',$ids)
       ->where('t.status','approved')
       ->select('t.id')
       ->selectRaw('SUM(l.amount_pence) as gross_pence')
       ->groupBy('t.id')
       ->pluck('gross_pence','t.id'),
   'financialRefundReserved'=>DB::table('ra_sale_refunds')
       ->where('ra_shop_id',$shop)
       ->whereIn('ra_branch_id',$ids)
       ->whereIn('status',['pending','completed'])
       ->select('ra_sale_return_id')
       ->selectRaw('SUM(amount_pence) as reserved_pence')
       ->groupBy('ra_sale_return_id')
       ->pluck('reserved_pence','ra_sale_return_id'),
   'financialBranches'=>$q->get(),
   'financialReturnLines'=>DB::table('ra_sale_return_lines as l')
       ->join('ra_sale_returns as t','t.id','=','l.ra_sale_return_id')
       ->join('ra_sale_lines as s','s.id','=','l.ra_sale_line_id')
       ->where('t.ra_shop_id',$shop)
       ->whereIn('t.ra_branch_id',$ids)
       ->where('t.status','approved')
       ->select('l.id','l.ra_sale_return_id','l.quantity','s.product_name')
       ->orderByDesc('l.id')->limit(100)->get(),
   'financialInspectedLineIds'=>DB::table('ra_return_inspections')
       ->where('ra_shop_id',$shop)->pluck('ra_sale_return_line_id')->all(),
   'returnPolicy'=>$returnPolicy,
   'canEditReturnPolicy'=>$r->user()->ra_role==='owner',

   'canApproveReturns'=>in_array($r->user()->ra_role,['owner','manager'],true),
   'completedSales'=>$completedSales,
   // RETURN REMAINING QTY R1
   'returnedQuantities'=>DB::table('ra_sale_return_lines as l')
       ->join('ra_sale_returns as r','r.id','=','l.ra_sale_return_id')
       ->where('r.ra_shop_id',$shop)
       ->whereIn('r.ra_branch_id',$ids)
       ->whereIn('r.status',['pending','approved','completed'])
       ->whereIn('r.ra_sale_id',$completedSales->pluck('id')->all())
       ->select('l.ra_sale_line_id')
       ->selectRaw('SUM(l.quantity) as returned_qty')
       ->groupBy('l.ra_sale_line_id')
       ->pluck('returned_qty','ra_sale_line_id'),
   'saleItems'=>DB::table('ra_sale_lines')
       ->whereIn('ra_sale_id',$completedSales->pluck('id')->all())
       ->select('id','ra_sale_id','product_name','quantity','line_pence')
       ->get()
       ->groupBy('ra_sale_id'),
   'returns'=>DB::table('ra_sale_returns')->where('ra_shop_id',$shop)->whereIn('ra_branch_id',$ids)->latest('id')->limit(50)->get(),
   'refunds'=>DB::table('ra_sale_refunds')->where('ra_shop_id',$shop)->whereIn('ra_branch_id',$ids)->latest('id')->limit(50)->get(),
   'credits'=>DB::table('ra_credit_notes')->where('ra_shop_id',$shop)->whereIn('ra_branch_id',$ids)->latest('id')->limit(50)->get(),
   'openCashSessions'=>DB::table('ra_cash_sessions')->where('ra_shop_id',$shop)->whereIn('ra_branch_id',$ids)->where('status','open')->orderByDesc('id')->get(),
   'sessions'=>DB::table('ra_cash_sessions')->where('ra_shop_id',$shop)->whereIn('ra_branch_id',$ids)->latest('id')->limit(50)->get(),
  ]);
 }

 // RETURN POLICY SETTINGS R1
 public function saveReturnPolicy(Request $r) {
  $shop=$this->scope($r,['owner']);

  $data=$r->validate([
   'return_days'=>'required|integer|min:0|max:365',
   'receipt_required'=>'required|boolean',
   'condition_check_required'=>'required|boolean',
   'policy_notes'=>'nullable|string|max:3000',
  ]);

  DB::transaction(function()use($r,$shop,$data){
   $values = [
    'return_days'=>$data['return_days'],
    'receipt_required'=>$data['receipt_required'],
    'condition_check_required'=>$data['condition_check_required'],
    'policy_notes'=>$data['policy_notes']??null,
    'updated_at'=>now(),
   ];

   $existing = DB::table('ra_return_policies')
    ->where('ra_shop_id',$shop)
    ->first();

   if ($existing) {
    DB::table('ra_return_policies')
     ->where('ra_shop_id',$shop)
     ->update($values);
   } else {
    $values['ra_shop_id']=$shop;
    $values['created_at']=now();
    DB::table('ra_return_policies')->insert($values);
   }

   $this->audit($r,$shop,'return_policy.updated',[
    'return_days'=>$data['return_days'],
    'receipt_required'=>$data['receipt_required'],
    'condition_check_required'=>$data['condition_check_required'],
   ]);
  },3);

  return redirect()->route('ra.financial')
   ->with('financial_success','Return policy settings saved.');
 }

 public function rejectReturn(Request $r,int $id) {
  // RETURN REJECTION SECURITY R10
  $shop=$this->scope($r,['owner','manager']);$data=$r->validate(['reason'=>'required|string|min:5|max:500']);
  // RETURN REJECTION REDIRECT R8
  $result = DB::transaction(function()use($r,$shop,$id,$data){
   $saleId=DB::table('ra_sale_returns')
    ->where('id',$id)->where('ra_shop_id',$shop)->value('ra_sale_id');
   abort_unless($saleId,404);

   $sale=DB::table('ra_sales')
    ->where('id',$saleId)->where('ra_shop_id',$shop)
    ->lockForUpdate()->first();
   abort_unless($sale && $sale->status==='completed',409);

   $row=DB::table('ra_sale_returns')
    ->where('id',$id)->where('ra_shop_id',$shop)
    ->lockForUpdate()->first();
   abort_unless($row && (int)$row->ra_sale_id===(int)$sale->id,409);
   abort_unless((int)$row->ra_branch_id===(int)$sale->ra_branch_id,409);
   $this->branch($r,$shop,$row->ra_branch_id);
   abort_unless($row->status==='pending',409,'Only pending returns may be rejected.');
   DB::table('ra_sale_returns')->where('id',$id)->update(['status'=>'rejected','updated_at'=>now()]);
   $this->audit($r,$shop,'sale_return.rejected',['return_id'=>$id,'reason'=>$data['reason']]);
   return ['return_id'=>$id,'status'=>'rejected'];
  },3);

  if ($r->expectsJson()) {
   return response()->json($result);
  }

  return redirect()->route('ra.financial')
   ->with('financial_success', 'Return #'.$id.' rejected successfully.');
 }
 public function completeRefund(Request $r,int $id) {
  // FINANCIAL ROLE SECURITY R16
  $shop=$this->scope($r,['owner','manager']);
  $data=$r->validate(['settlement_reference'=>'required|string|min:5|max:160','settlement_evidence'=>'required|string|min:10|max:2000','confirmed_externally'=>'required|accepted']);
  return response()->json(DB::transaction(function()use($r,$shop,$id,$data){
   $saleId=DB::table('ra_sale_refunds')->where('id',$id)->where('ra_shop_id',$shop)->value('ra_sale_id');abort_unless($saleId,404);
   $sale=DB::table('ra_sales')->where('id',$saleId)->where('ra_shop_id',$shop)->lockForUpdate()->first();abort_unless($sale && $sale->status==='completed',409);
   $refund=DB::table('ra_sale_refunds')->where('id',$id)->where('ra_shop_id',$shop)->lockForUpdate()->first();abort_unless($refund,404);
   $this->branch($r,$shop,$refund->ra_branch_id);

    // FINANCIAL SAFETY HARDENING R12
    abort_unless(
        (int)$refund->ra_sale_id === (int)$sale->id &&
        (int)$refund->ra_branch_id === (int)$sale->ra_branch_id,
        409,
        'Refund sale or branch mismatch.'
    );

    abort_unless(
        (int)$refund->amount_pence > 0,
        409,
        'Refund amount must be positive.'
    );
   if($refund->status==='completed')return ['refund_id'=>$id,'status'=>'completed','replayed'=>true];
   abort_unless($refund->status==='pending' && $refund->ra_sale_return_id,409);
   $return=DB::table('ra_sale_returns')->where('id',$refund->ra_sale_return_id)->where('ra_shop_id',$shop)->lockForUpdate()->first();
   abort_unless($return && $return->status==='approved' && $return->ra_sale_id===$refund->ra_sale_id,409);
   abort_unless(
        (int)$return->ra_branch_id === (int)$refund->ra_branch_id &&
        (int)$return->ra_sale_id === (int)$sale->id,
        409,
        'Return sale or branch mismatch.'
    );

    DB::table('ra_sale_refunds')
        ->where('ra_shop_id',$shop)
        ->where('ra_sale_return_id',$return->id)
        ->orderBy('id')
        ->lockForUpdate()
        ->get();

    $returnTotals=DB::table('ra_sale_return_lines')->where('ra_sale_return_id',$return->id)->selectRaw('SUM(amount_pence) AS gross, SUM(vat_pence) AS vat')->first();
   $gross=(int)$returnTotals->gross;$vat=(int)$returnTotals->vat;abort_unless($gross>0 && $vat<=$gross,409);
   $previous=DB::table('ra_sale_refunds')->where('ra_sale_return_id',$return->id)->where('status','completed')->sum('amount_pence');
   $newTotal=$previous+(int)$refund->amount_pence;abort_unless($newTotal<=$gross,409,'Refund exceeds return value.');
   $creditedVat=DB::table('ra_credit_notes')->where('ra_sale_return_id',$return->id)->sum('vat_pence');
   $targetVat=intdiv($vat*$newTotal,$gross);$newVat=$targetVat-(int)$creditedVat;
   abort_unless($newVat>=0 && $newVat<=(int)$refund->amount_pence,409);
   // FINANCIAL R21 REFUND CONSISTENCY
   abort_unless(!DB::table('ra_credit_notes')->where('ra_sale_refund_id',$id)->exists(),409,'Credit note already exists for this refund.');
   $updated=DB::table('ra_sale_refunds')->where('id',$id)->where('status','pending')->update(['status'=>'completed','completed_by'=>$r->user()->id,'settlement_reference'=>$data['settlement_reference'],'settlement_evidence'=>$data['settlement_evidence'],'completed_at'=>now(),'updated_at'=>now()]);
   abort_unless($updated===1,409,'Refund was changed by another request.');
   $creditId=DB::table('ra_credit_notes')->insertGetId(['ra_shop_id'=>$shop,'ra_branch_id'=>$refund->ra_branch_id,'ra_sale_id'=>$saleId,'ra_sale_return_id'=>$return->id,'ra_sale_refund_id'=>$id,'total_pence'=>$refund->amount_pence,'vat_pence'=>$newVat,'net_pence'=>$refund->amount_pence-$newVat,'issued_at'=>now(),'created_at'=>now(),'updated_at'=>now()]);
   $this->audit($r,$shop,'sale_refund.completed_manually',['refund_id'=>$id,'credit_note_id'=>$creditId,'reference'=>$data['settlement_reference'],'external_confirmation_supplied'=>true]);
   return ['refund_id'=>$id,'status'=>'completed','credit_note_id'=>$creditId,'external_transfer_performed'=>false];
  },3));
 }
 public function inspectReturnLine(Request $r,int $id) {
  // FINANCIAL ROLE SECURITY R16
  $shop=$this->scope($r,['owner','manager']);$data=$r->validate(['disposition'=>'required|in:restock,quarantine,discard','condition'=>'required|in:sealed,good,damaged,faulty','notes'=>'nullable|string|max:1000']);
  return response()->json(DB::transaction(function()use($r,$shop,$id,$data){
   $ref=DB::table('ra_sale_return_lines as l')->join('ra_sale_returns as t','t.id','=','l.ra_sale_return_id')->where('l.id',$id)->where('t.ra_shop_id',$shop)->select('t.ra_sale_id','t.ra_branch_id','t.status','t.id as return_id','l.ra_sale_line_id','l.quantity')->first();abort_unless($ref,404);
   $sale=DB::table('ra_sales')->where('id',$ref->ra_sale_id)->where('ra_shop_id',$shop)->lockForUpdate()->first();abort_unless($sale,409);$this->branch($r,$shop,$ref->ra_branch_id);
   abort_unless($ref->status==='approved',409,'Return must be approved.');
    abort_unless(
        (int)$sale->ra_branch_id === (int)$ref->ra_branch_id &&
        $sale->status === 'completed',
        409,
        'Sale branch or status mismatch.'
    );

   // FINANCIAL INTEGRITY R18
   $lockedReturn=DB::table('ra_sale_returns')
       ->where('id',$ref->return_id)
       ->where('ra_shop_id',$shop)
       ->lockForUpdate()->first();
   abort_unless(
       $lockedReturn &&
       $lockedReturn->status==='approved' &&
       (int)$lockedReturn->ra_sale_id===(int)$sale->id &&
       (int)$lockedReturn->ra_branch_id===(int)$sale->ra_branch_id,
       409,'Return changed or no longer eligible.'
   );
   $existing=DB::table('ra_return_inspections')->where('ra_sale_return_line_id',$id)->lockForUpdate()->first();abort_unless(!$existing,409,'Already inspected.');
   $line=DB::table('ra_sale_lines')->where('id',$ref->ra_sale_line_id)->where('ra_sale_id',$sale->id)->first();abort_unless($line,409);
   if($data['disposition']==='restock') {

    // FINANCIAL SAFETY HARDENING R12
    $conditionCheck=DB::table('ra_return_condition_checks')
        ->where('ra_shop_id',$shop)
        ->where('ra_sale_return_line_id',$id)
        ->first();

    abort_unless(
        $conditionCheck &&
        in_array($conditionCheck->condition,['sealed','good'],true),
        409,
        'A sealed/good pre-approval inspection is required for restocking.'
    );

    abort_unless(
        $conditionCheck->condition === $data['condition'],
        409,
        'Inspection condition mismatch. Restocking blocked.'
    );
    abort_unless(in_array($data['condition'],['sealed','good'],true),422,'Damaged items cannot be restocked.');
    if($line->ra_serial_unit_id){
     abort_unless((int)$ref->quantity===1,409);
     $serial=DB::table('ra_serial_units')->where('id',$line->ra_serial_unit_id)->where('ra_shop_id',$shop)->where('ra_branch_id',$ref->ra_branch_id)->where('ra_sale_id',$sale->id)->lockForUpdate()->first();
     abort_unless($serial && $serial->status==='sold',409,'Serialized unit not eligible for restock.');
     DB::table('ra_serial_units')->where('id',$serial->id)->update(['status'=>'in_stock','ra_sale_id'=>null,'updated_at'=>now()]);
    }
    DB::table('ra_stocks')->insertOrIgnore(['ra_shop_id'=>$shop,'ra_branch_id'=>$ref->ra_branch_id,'ra_product_id'=>$line->ra_product_id,'quantity'=>0,'created_at'=>now(),'updated_at'=>now()]);
    $stock=DB::table('ra_stocks')->where('ra_shop_id',$shop)->where('ra_branch_id',$ref->ra_branch_id)->where('ra_product_id',$line->ra_product_id)->lockForUpdate()->first();abort_unless($stock,409);
    DB::table('ra_stocks')->where('id',$stock->id)->increment('quantity',$ref->quantity,['updated_at'=>now()]);
    DB::table('ra_stock_movements')->insert(['ra_shop_id'=>$shop,'ra_branch_id'=>$ref->ra_branch_id,'ra_product_id'=>$line->ra_product_id,'user_id'=>$r->user()->id,'ra_sale_id'=>$sale->id,'quantity_change'=>$ref->quantity,'reason'=>'sale_return','serial'=>$line->ra_serial_unit_id? $serial->serial:null,'created_at'=>now(),'updated_at'=>now()]);
   }
   DB::table('ra_return_inspections')->insert(['ra_shop_id'=>$shop,'ra_sale_return_line_id'=>$id,'inspected_by'=>$r->user()->id,'disposition'=>$data['disposition'],'condition'=>$data['condition'],'notes'=>$data['notes']??null,'created_at'=>now(),'updated_at'=>now()]);
   DB::table('ra_sale_return_lines')->where('id',$id)->update(['restock'=>$data['disposition']==='restock','condition'=>$data['condition'],'updated_at'=>now()]);
   $this->audit($r,$shop,'sale_return.inspected',['return_line_id'=>$id,'disposition'=>$data['disposition']]);
   return ['return_line_id'=>$id,'disposition'=>$data['disposition']];
  },3));
 }
 public function requestVoid(Request $r,int $id) {
  $shop=$this->scope($r,['owner']);$data=$r->validate(['reason'=>'required|string|min:10|max:1000']);
  return response()->json(DB::transaction(function()use($r,$shop,$id,$data){
   $sale=DB::table('ra_sales')->where('id',$id)->where('ra_shop_id',$shop)->lockForUpdate()->first();abort_unless($sale && $sale->status==='completed',404);$this->branch($r,$shop,$sale->ra_branch_id);
   abort_unless(!DB::table('ra_sale_returns')->where('ra_sale_id',$id)->whereNotIn('status',['rejected'])->exists(),409,'Sale has return activity.');
   abort_unless(!DB::table('ra_sale_refunds')->where('ra_sale_id',$id)->exists(),409,'Sale has refund activity.');
   abort_unless(!DB::table('ra_sale_voids')->where('ra_sale_id',$id)->exists(),409,'Void already requested.');
   $voidId=DB::table('ra_sale_voids')->insertGetId(['ra_shop_id'=>$shop,'ra_sale_id'=>$id,'requested_by'=>$r->user()->id,'status'=>'pending','reason'=>$data['reason'],'created_at'=>now(),'updated_at'=>now()]);
   $this->audit($r,$shop,'sale_void.requested',['sale_id'=>$id,'void_id'=>$voidId]);
   return ['void_id'=>$voidId,'status'=>'pending','sale_unchanged'=>true];
  },3),201);
 }
 public function openCash(Request $r) {
  // FINANCIAL R20 CASH AND RECONCILIATION GUARDS
  $shop=$this->scope($r,['owner','manager']);$d=$r->validate(['branch_id'=>'required|integer|min:1','opening_pence'=>'required|integer|min:0|max:999999999']);$this->branch($r,$shop,$d['branch_id']);
  return response()->json(DB::transaction(function()use($r,$shop,$d){
   $branch=DB::table('ra_branches')->where('id',$d['branch_id'])->where('ra_shop_id',$shop)->lockForUpdate()->first();abort_unless($branch,403);
   // FINANCIAL INTEGRITY R18
   abort_unless((bool)$branch->is_active,403,'Branch inactive.');

   abort_unless(!DB::table('ra_cash_sessions')->where('ra_shop_id',$shop)->where('ra_branch_id',$branch->id)->where('status','open')->exists(),409,'Open session exists.');
   $id=DB::table('ra_cash_sessions')->insertGetId(['ra_shop_id'=>$shop,'ra_branch_id'=>$branch->id,'opened_by'=>$r->user()->id,'status'=>'open','opening_pence'=>$d['opening_pence'],'opened_at'=>now(),'created_at'=>now(),'updated_at'=>now()]);
   $this->audit($r,$shop,'cash_session.opened',['session_id'=>$id]);return ['session_id'=>$id,'status'=>'open'];
  },3),201);
 }
 public function closeCash(Request $r,int $id) {
  $shop=$this->scope($r,['owner','manager']);$d=$r->validate(['counted_pence'=>'required|integer|min:0|max:999999999','notes'=>'nullable|string|max:1000']);
  return response()->json(DB::transaction(function()use($r,$shop,$id,$d){
   $s=DB::table('ra_cash_sessions')->where('id',$id)->where('ra_shop_id',$shop)->lockForUpdate()->first();abort_unless($s,404);$this->branch($r,$shop,$s->ra_branch_id);abort_unless($s->status==='open',409);
   $closingAt=now();
   $saleCash=DB::table('ra_sales')->where('ra_shop_id',$shop)->where('ra_branch_id',$s->ra_branch_id)->where('payment_method','cash')->where('status','completed')->where('created_at','>=',$s->opened_at)->where('created_at','<=',$closingAt)->sum('paid_pence');
   $refundCash=DB::table('ra_sale_refunds')->where('ra_shop_id',$shop)->where('ra_branch_id',$s->ra_branch_id)->where('method','cash')->where('status','completed')->where('completed_at','>=',$s->opened_at)->where('completed_at','<=',$closingAt)->sum('amount_pence');
   $expected=(int)$s->opening_pence+(int)$saleCash-(int)$refundCash;abort_unless($expected>=0,409,'Cash ledger is negative; reconcile before closing.');$variance=(int)$d['counted_pence']-$expected;
   DB::table('ra_cash_sessions')->where('id',$id)->update(['status'=>'closed','closed_by'=>$r->user()->id,'closed_at'=>$closingAt,'expected_pence'=>$expected,'counted_pence'=>$d['counted_pence'],'variance_pence'=>$variance,'closing_notes'=>$d['notes']??null,'updated_at'=>now()]);
   $this->audit($r,$shop,'cash_session.closed',['session_id'=>$id,'expected_pence'=>$expected,'counted_pence'=>$d['counted_pence'],'variance_pence'=>$variance]);
   return ['session_id'=>$id,'status'=>'closed','expected_pence'=>$expected,'variance_pence'=>$variance,'limitations'=>'Recorded cash activity only; excludes unrecorded cash movements.'];
  },3));
 }
 public function reconciliation(Request $r) {
  $shop=$this->scope($r,['owner','manager']);$d=$r->validate(['branch_id'=>'required|integer|min:1','from'=>'required|date','to'=>'required|date|after_or_equal:from']);$this->branch($r,$shop,$d['branch_id']);
  $start=$d['from'].' 00:00:00';$end=$d['to'].' 23:59:59';
  $sales=DB::table('ra_sales')->where('ra_shop_id',$shop)->where('ra_branch_id',$d['branch_id'])->where('status','completed')->whereBetween('created_at',[$start,$end]);
  $refunds=DB::table('ra_sale_refunds')->where('ra_shop_id',$shop)->where('ra_branch_id',$d['branch_id'])->where('status','completed')->whereBetween('completed_at',[$start,$end]);
  $credits=DB::table('ra_credit_notes')->where('ra_shop_id',$shop)->where('ra_branch_id',$d['branch_id'])->whereBetween('issued_at',[$start,$end]);
  return response()->json(['basis'=>'Recorded sales and manually confirmed refunds; not bank settlement verified','sales_pence'=>(int)$sales->sum('paid_pence'),'completed_refunds_pence'=>(int)$refunds->sum('amount_pence'),'credit_notes_pence'=>(int)$credits->sum('total_pence'),'credit_vat_pence'=>(int)$credits->sum('vat_pence')]);
 }
}
