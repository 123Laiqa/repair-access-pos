<?php
namespace App\Http\Controllers;

use App\Models\{RaBranch,RaShop};
use App\Support\RaReturnsNavigation;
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
  if($r->user()->ra_role!=='owner')$q->whereHas('employees',fn($x)=>$x->where('users.id',$r->user()->id)->where('ra_branch_user.ra_shop_id',$shop));
  abort_unless($q->exists(),403,'Branch not assigned or inactive.');
 }
 private function audit(Request $r,int $shop,string $action,array $details): void {
  DB::table('ra_audit_logs')->insert(['actor_id'=>$r->user()->id,'ra_shop_id'=>$shop,'action'=>$action,'details'=>json_encode($details),'created_at'=>now(),'updated_at'=>now()]);
 }
 public function dashboard(Request $r) {
  $shop=$this->scope($r,['owner','manager','cashier']);
  $branches=RaBranch::where('ra_shop_id',$shop)->where('is_active',true);
  if($r->user()->ra_role!=='owner')$branches->whereHas('employees',fn($q)=>$q->where('users.id',$r->user()->id)->where('ra_branch_user.ra_shop_id',$shop));
  $branches=$branches->get();
  $ids=$branches->pluck('id')->all();
  $pageValidator=\Illuminate\Support\Facades\Validator::make($r->only(['sessions_page','movements_page']),[
   'sessions_page'=>'sometimes|integer|min:1|max:1000000',
   'movements_page'=>'sometimes|integer|min:1|max:1000000',
  ]);
  if($pageValidator->fails()) {
   if($r->expectsJson()) throw new \Illuminate\Validation\ValidationException($pageValidator);
   return redirect()->route('ra.financial')->withErrors($pageValidator);
  }
  $historyQuery=array_map('intval',$pageValidator->validated());
  $sessionsPaginator=DB::table('ra_cash_sessions')->where('ra_shop_id',$shop)->whereIn('ra_branch_id',$ids)
   ->latest('id')->paginate(50,['*'],'sessions_page')->appends($historyQuery);
  $movementsPaginator=DB::table('ra_cash_entries as e')
   ->join('ra_branches as b',function($join) { $join->on('b.id','=','e.ra_branch_id')->on('b.ra_shop_id','=','e.ra_shop_id'); })
   ->leftJoin('users as u',function($join) { $join->on('u.id','=','e.actor_id')->on('u.ra_shop_id','=','e.ra_shop_id'); })
   ->where('e.ra_shop_id',$shop)->whereIn('e.ra_branch_id',$ids)->whereIn('e.type',['cash_in','cash_out'])
   ->select('e.*','b.name as branch_name','u.name as actor_name')->orderByDesc('e.id')
   ->paginate(50,['*'],'movements_page')->appends($historyQuery);
  return response()->view('ra.operations.financial',[
   'financialBranches'=>$branches,
   'canApproveReturns'=>in_array($r->user()->ra_role,['owner','manager'],true),
   'openCashSessions'=>DB::table('ra_cash_sessions')->where('ra_shop_id',$shop)->whereIn('ra_branch_id',$ids)->where('status','open')->orderByDesc('id')->get(),
   'sessions'=>$sessionsPaginator->getCollection(),
   'recentCashMovements'=>$movementsPaginator->getCollection(),
   'sessionsPaginator'=>$sessionsPaginator,
   'movementsPaginator'=>$movementsPaginator,
  ])->header('Cache-Control','private, no-store');
 }

 public function returnsDashboard(Request $r) {
  $shop=$this->scope($r,['owner','manager','cashier']);
  $q=RaBranch::where('ra_shop_id',$shop)->where('is_active',true);
  if($r->user()->ra_role!=='owner')$q->whereHas('employees',fn($x)=>$x->where('users.id',$r->user()->id)->where('ra_branch_user.ra_shop_id',$shop));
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
  $saleId = null;
  $receipt = $r->query('receipt','');
  if (!is_string($receipt) && $receipt !== null) {
      return redirect()->route('ra.returns.index')
          ->withErrors(['receipt'=>'Enter a valid receipt number, e.g. RA-000001.']);
  }
  $receipt = trim($receipt ?? '');
  if ($receipt !== '') {
      if (!preg_match('/^(?:#?RA-)?([0-9]{1,12})$/i', $receipt, $match)) {
          return redirect()->route('ra.returns.index')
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
          return redirect()->route('ra.returns.index')
              ->withErrors(['receipt'=>'Receipt not found in your accessible completed sales.']);
      }
      $completedSales = collect([$found]);
  }

  $pageValidator = \Illuminate\Support\Facades\Validator::make(
      $r->only(RaReturnsNavigation::PAGES), RaReturnsNavigation::pageRules());
  if ($pageValidator->fails()) {
      return redirect()->route('ra.returns.index', $saleId ? ['receipt'=>RaReturnsNavigation::receipt($saleId)] : [])
          ->withErrors($pageValidator);
  }
  $returnNavigationQuery = array_map('intval', $pageValidator->validated());
  if ($saleId) $returnNavigationQuery['receipt'] = RaReturnsNavigation::receipt($saleId);
  $paginate = function ($query, string $pageName) use ($returnNavigationQuery) {
      return $query->paginate(50, ['*'], $pageName)->appends($returnNavigationQuery);
  };

  // RETURN POLICY DASHBOARD R1
  $returnPolicy = DB::table('ra_return_policies')
      ->where('ra_shop_id', $shop)->first();

  $returnsQuery=DB::table('ra_sale_returns')->where('ra_shop_id',$shop)->whereIn('ra_branch_id',$ids)
    ->when($saleId,fn($query)=>$query->where('ra_sale_id',$saleId));
  $refundsQuery=DB::table('ra_sale_refunds')->where('ra_shop_id',$shop)->whereIn('ra_branch_id',$ids)
    ->when($saleId,fn($query)=>$query->where('ra_sale_id',$saleId));
  $returnsPaginator=$paginate((clone $returnsQuery)->latest('id'),'returns_page');
  $returns=$returnsPaginator->getCollection();
  $raFees=\App\Services\Till\RaTillCare::fees($shop,$returns->pluck('id'));
  $refundsPaginator=$paginate((clone $refundsQuery)->latest('id'),'refunds_page');
  $refunds=$refundsPaginator->getCollection();
  $accountReturnSummaries=[]; $accountSummaries=[];
  $accountSaleIds=DB::table('ra_retail_payment_accounts')->where('ra_shop_id',$shop)->whereIn('ra_branch_id',$ids)
    ->whereIn('ra_sale_id',$returns->pluck('ra_sale_id')->merge($refunds->pluck('ra_sale_id'))->unique())
    ->pluck('ra_sale_id')->all();
  foreach($accountSaleIds as $accountSaleId) {
   $accountSummaries[$accountSaleId]=app(\App\Services\RaRetailTenderService::class)->current($shop,(int)$accountSaleId);
  }
  foreach($returns as $accountReturn) {
   if(!isset($accountSummaries[$accountReturn->ra_sale_id])) continue;
   $summary=$accountSummaries[$accountReturn->ra_sale_id];
   $credit=$summary['credits']->firstWhere('ra_sale_return_id',$accountReturn->id);
   $reserved=$credit ? (int)$summary['refunds']->where('account_credit_id',$credit->id)
     ->whereIn('status',['pending','completed'])->sum('amount_pence') : 0;
   $accountReturnSummaries[$accountReturn->id]=[
     'sale_id'=>(int)$accountReturn->ra_sale_id,'account_credit_id'=>$credit ? (int)$credit->id : null,
     'goods_credit_pence'=>$credit ? (int)$credit->total_pence : 0,
     'available_refund_pence'=>$credit ? min($summary['available_refund_pence'],max(0,(int)$credit->total_pence-$reserved)) : 0,
     'balance_due_pence'=>$summary['balance_due_pence'],'refund_due_pence'=>$summary['refund_due_pence'],
     'pending_refund_pence'=>$summary['pending_refund_pence']];
  }
  $taggedRefundIds=$refunds->filter(fn($refund)=>isset($accountSummaries[$refund->ra_sale_id]))->pluck('id')->all();
  $accountCreditsPaginator=$paginate(DB::table('ra_retail_account_credits')->where('ra_shop_id',$shop)->whereIn('ra_branch_id',$ids)
    ->where('status','issued')->when($saleId,fn($query)=>$query->where('ra_sale_id',$saleId))
    ->latest('id'),'account_credits_page');
  $accountCredits=$accountCreditsPaginator->getCollection();
  $creditsPaginator=$paginate(DB::table('ra_credit_notes')->where('ra_shop_id',$shop)->whereIn('ra_branch_id',$ids)
    ->when($saleId,fn($query)=>$query->where('ra_sale_id',$saleId))->latest('id'),'credits_page');

  $pendingReturnLines=DB::table('ra_sale_return_lines as l')
    ->join('ra_sale_returns as t','t.id','=','l.ra_sale_return_id')
    ->join('ra_sales as original',fn($join)=>$join->on('original.id','=','t.ra_sale_id')
      ->on('original.ra_shop_id','=','t.ra_shop_id')->on('original.ra_branch_id','=','t.ra_branch_id'))
    ->join('ra_sale_lines as sl',fn($join)=>$join->on('sl.id','=','l.ra_sale_line_id')->on('sl.ra_sale_id','=','original.id'))
    ->where('t.ra_shop_id',$shop)->whereIn('t.ra_branch_id',$ids)
    ->whereIn('t.id',$returns->where('status','pending')->pluck('id'))
    ->select('l.id','l.ra_sale_return_id','l.quantity','sl.product_name')->orderBy('l.id')->get();
  $returnConditionChecks=DB::table('ra_return_condition_checks')->where('ra_shop_id',$shop)
    ->whereIn('ra_sale_return_line_id',$pendingReturnLines->pluck('id'))->pluck('condition','ra_sale_return_line_id');
  $dispositionsPaginator=$paginate(DB::table('ra_sale_return_lines as l')
    ->join('ra_sale_returns as t','t.id','=','l.ra_sale_return_id')
    ->join('ra_sales as original',fn($join)=>$join->on('original.id','=','t.ra_sale_id')
      ->on('original.ra_shop_id','=','t.ra_shop_id')->on('original.ra_branch_id','=','t.ra_branch_id'))
    ->join('ra_sale_lines as s',fn($join)=>$join->on('s.id','=','l.ra_sale_line_id')->on('s.ra_sale_id','=','original.id'))
    ->leftJoin('ra_return_condition_checks as condition_check',fn($join)=>$join->on('condition_check.ra_sale_return_line_id','=','l.id')
      ->on('condition_check.ra_shop_id','=','t.ra_shop_id'))
    ->where('t.ra_shop_id',$shop)->whereIn('t.ra_branch_id',$ids)->where('t.status','approved')
    ->when($saleId,fn($query)=>$query->where('t.ra_sale_id',$saleId))
    ->whereNotExists(fn($query)=>$query->selectRaw('1')->from('ra_return_inspections as inspection')
      ->whereColumn('inspection.ra_sale_return_line_id','l.id')->whereColumn('inspection.ra_shop_id','t.ra_shop_id'))
    ->select('l.id','l.ra_sale_return_id','l.quantity','s.product_name','t.ra_sale_id','condition_check.condition as checked_condition')
    ->orderByDesc('l.id'),'dispositions_page');

  // A recorded stock decision is not proof that the inspection evidence agrees.
  // Keep exceptions visible without reopening approval or rewriting issued history.
  $reviewsPaginator=$paginate(DB::table('ra_sale_return_lines as l')
    ->join('ra_sale_returns as t','t.id','=','l.ra_sale_return_id')
    ->join('ra_sales as original',fn($join)=>$join->on('original.id','=','t.ra_sale_id')
      ->on('original.ra_shop_id','=','t.ra_shop_id')->on('original.ra_branch_id','=','t.ra_branch_id'))
    ->join('ra_sale_lines as s',fn($join)=>$join->on('s.id','=','l.ra_sale_line_id')->on('s.ra_sale_id','=','original.id'))
    ->leftJoin('ra_return_condition_checks as condition_check',fn($join)=>$join->on('condition_check.ra_sale_return_line_id','=','l.id')
      ->on('condition_check.ra_shop_id','=','t.ra_shop_id'))
    ->leftJoin('ra_return_inspections as inspection',fn($join)=>$join->on('inspection.ra_sale_return_line_id','=','l.id')
      ->on('inspection.ra_shop_id','=','t.ra_shop_id'))
    ->where('t.ra_shop_id',$shop)->whereIn('t.ra_branch_id',$ids)->whereIn('t.status',['approved','completed'])
    ->when($saleId,fn($query)=>$query->where('t.ra_sale_id',$saleId))
    ->where(function($query) {
      $query->whereNull('condition_check.id')
        ->orWhere(fn($query)=>$query->where('t.status','completed')->whereNull('inspection.id'))
        ->orWhere(function($query) {
          $query->whereNotNull('inspection.id')->where(function($query) {
            // HEX compares exact saved strings on both MariaDB and SQLite,
            // including case, rather than relying on the database collation.
            $query->whereRaw('HEX(inspection.disposition) NOT IN (?, ?, ?)',array_map(fn($value)=>strtoupper(bin2hex($value)),['restock','quarantine','discard']))
              ->orWhereNull('condition_check.condition')->orWhereNull('inspection.condition')->orWhereNull('l.condition')
              ->orWhereRaw('HEX(condition_check.condition) <> HEX(inspection.condition)')
              ->orWhereRaw('HEX(l.condition) <> HEX(inspection.condition)')
              ->orWhereRaw('(HEX(inspection.disposition) = ? AND COALESCE(l.restock, 0) = 0)',[strtoupper(bin2hex('restock'))])
              ->orWhereRaw('(HEX(inspection.disposition) <> ? AND COALESCE(l.restock, 0) <> 0)',[strtoupper(bin2hex('restock'))]);
          });
        });
    })
    ->select('l.id','l.ra_sale_return_id','l.quantity','l.condition as return_condition','l.restock','s.product_name',
      't.ra_sale_id','t.ra_branch_id','t.status as return_status','condition_check.id as condition_check_id',
      'condition_check.condition as checked_condition','inspection.id as inspection_id','inspection.condition as recorded_condition','inspection.disposition')
    ->orderByDesc('l.id'),'reviews_page');
  $reviewsPaginator->getCollection()->each(function($line) {
    $reasons=[];
    if(!$line->condition_check_id) $reasons[]='The inspection before approval is missing.';
    if($line->inspection_id) {
      if(!in_array($line->disposition,['restock','quarantine','discard'],true)) $reasons[]='The saved stock decision is not recognised.';
      if($line->condition_check_id && $line->checked_condition !== $line->recorded_condition)
        $reasons[]='The inspection condition and the stock-decision condition do not match.';
      if($line->return_condition !== $line->recorded_condition)
        $reasons[]='The return-line condition and the stock-decision condition do not match.';
      if((bool)$line->restock !== ($line->disposition==='restock'))
        $reasons[]='The return line and stock decision disagree about restocking.';
    } elseif($line->return_status==='completed') {
      $reasons[]='This completed return has no recorded stock decision.';
    }
    $line->review_reasons=$reasons;
  });
  $returnWorkCounts=[
    'pending_returns'=>(clone $returnsQuery)->where('status','pending')->count(),
    'pending_refunds'=>(clone $refundsQuery)->where('status','pending')->count(),
    'stock_decisions'=>$dispositionsPaginator->total(),
    'review_items'=>$reviewsPaginator->total(),
  ];
  $itemRefundBalances=[];
  foreach($returns->where('status','approved') as $approvedReturn) {
   if(!isset($accountReturnSummaries[$approvedReturn->id]))
    $itemRefundBalances[$approvedReturn->id]=app(\App\Services\RaRefundItemAllocations::class)->describe($approvedReturn);
  }
  $refundItemBreakdowns=DB::table('ra_refund_line_allocations as a')
    ->join('ra_sale_refunds as f',function($join){$join->on('f.id','=','a.ra_sale_refund_id')
      ->on('f.ra_shop_id','=','a.ra_shop_id')->on('f.ra_branch_id','=','a.ra_branch_id')
      ->on('f.ra_sale_id','=','a.ra_sale_id')->on('f.ra_sale_return_id','=','a.ra_sale_return_id');})
    ->join('ra_sales as original',fn($join)=>$join->on('original.id','=','f.ra_sale_id')
      ->on('original.ra_shop_id','=','f.ra_shop_id')->on('original.ra_branch_id','=','f.ra_branch_id'))
    ->join('ra_sale_lines as s',fn($join)=>$join->on('s.id','=','a.ra_sale_line_id')->on('s.ra_sale_id','=','f.ra_sale_id'))
    ->where('f.ra_shop_id',$shop)->whereIn('f.ra_branch_id',$ids)->whereIn('f.id',$refunds->pluck('id'))
    ->select('a.ra_sale_refund_id','a.amount_pence','s.product_name')->orderBy('a.id')->get()->groupBy('ra_sale_refund_id');

  return view('ra.operations.returns',[
   'receiptSaleId'=>$saleId,'returnNavigationQuery'=>$returnNavigationQuery,
   'returnsPaginator'=>$returnsPaginator,'refundsPaginator'=>$refundsPaginator,
   'creditsPaginator'=>$creditsPaginator,'accountCreditsPaginator'=>$accountCreditsPaginator,
   'dispositionsPaginator'=>$dispositionsPaginator,'reviewsPaginator'=>$reviewsPaginator,'returnWorkCounts'=>$returnWorkCounts,
   'pendingReturnLines'=>$pendingReturnLines->groupBy('ra_sale_return_id'),'returnConditionChecks'=>$returnConditionChecks,
   'accountReturnSummaries'=>$accountReturnSummaries,'accountCredits'=>$accountCredits,'accountRefundIds'=>$taggedRefundIds,
   'itemRefundBalances'=>$itemRefundBalances,
   'refundItemBreakdowns'=>$refundItemBreakdowns,
   // FINANCIAL OPERATIONAL FORMS R17
   // R22: cap displayed refund requests to the remaining approved-return balance.
   'financialRefundBalances'=>DB::table('ra_sale_returns as t')
       ->join('ra_sale_return_lines as l','l.ra_sale_return_id','=','t.id')
       ->where('t.ra_shop_id',$shop)
       ->whereIn('t.ra_branch_id',$ids)
       ->whereIn('t.id',$returns->pluck('id'))
       ->where('t.status','approved')
       ->select('t.id')
       ->selectRaw('SUM(l.amount_pence) as gross_pence')
       ->groupBy('t.id')
       ->pluck('gross_pence','t.id')
       ->map(fn($p,$id)=>(int)$p-($raFees[$id]??0)),
   'raFees'=>$raFees,
   'financialRefundReserved'=>DB::table('ra_sale_refunds')
       ->where('ra_shop_id',$shop)
       ->whereIn('ra_branch_id',$ids)
       ->whereIn('ra_sale_return_id',$returns->pluck('id'))
       ->whereIn('status',['pending','completed'])
       ->select('ra_sale_return_id')
       ->selectRaw('SUM(amount_pence) as reserved_pence')
       ->groupBy('ra_sale_return_id')
       ->pluck('reserved_pence','ra_sale_return_id'),
   'financialBranches'=>$q->get(),
   'financialReturnLines'=>$dispositionsPaginator->getCollection(),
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
   'returns'=>$returns,
   'refunds'=>$refunds,
   'credits'=>$creditsPaginator->getCollection(),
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

  return redirect()->route('ra.returns.index')
   ->with('financial_success','Return policy settings saved.');
 }

 public function rejectReturn(Request $r,int $id) {
  // RETURN REJECTION SECURITY R10
  $shop=$this->scope($r,['owner','manager']);$data=$r->validate(['reason'=>'required|string|min:5|max:500']);
  // RETURN REJECTION REDIRECT R8
  $navigationSaleId = 0;
  $result = DB::transaction(function()use($r,$shop,$id,$data,&$navigationSaleId){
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
   $navigationSaleId = (int)$sale->id;
   return ['return_id'=>$id,'status'=>'rejected'];
  },3);

  if ($r->expectsJson()) {
   return response()->json($result);
  }

  return redirect()->route('ra.returns.index', RaReturnsNavigation::continuation($r, $navigationSaleId))
   ->with('financial_success', 'Return #'.$id.' rejected successfully.');
 }
 public function completeRefund(Request $r,int $id) {
  // FINANCIAL ROLE SECURITY R16
  $shop=$this->scope($r,['owner','manager']);
  $data=$r->validate(['settlement_reference'=>'required|string|min:5|max:160','settlement_evidence'=>'required|string|min:10|max:2000','confirmed_externally'=>'required|accepted']);
  $saleId=DB::table('ra_sale_refunds')->where('id',$id)->where('ra_shop_id',$shop)->value('ra_sale_id');abort_unless($saleId,404);
  return response()->json(DB::transaction(function()use($r,$shop,$id,$data,$saleId){
   // Lock before the first consistent read so a waiting transaction sees the
   // preceding completion's credit/VAT totals under InnoDB REPEATABLE READ.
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
   $tenderService=app(\App\Services\RaRetailTenderService::class);
   $accountSummary=$tenderService->current($shop,(int)$sale->id,true);
   if($accountSummary!==null) {
    $accountRefund=$accountSummary['refunds']->firstWhere('id',$refund->id);
    abort_unless($accountRefund,409,'This account refund is missing its original goods credit link.');
    if($refund->status==='completed') return ['refund_id'=>$id,'status'=>'completed',
      'account_credit_id'=>$accountRefund->account_credit_id,'replayed'=>true,'external_transfer_performed'=>false];
    abort_unless($refund->status==='pending',409,'Only a pending refund can be completed.');
    $return=DB::table('ra_sale_returns')->where('id',$refund->ra_sale_return_id)->where('ra_shop_id',$shop)->lockForUpdate()->first();
    abort_unless($return && $return->status==='approved' && (int)$return->ra_sale_id===(int)$sale->id
      && (int)$return->ra_branch_id===(int)$sale->ra_branch_id,409,'The account refund return changed.');
    $updated=DB::table('ra_sale_refunds')->where('id',$id)->where('status','pending')->update([
      'status'=>'completed','completed_by'=>$r->user()->id,'settlement_reference'=>$data['settlement_reference'],
      'settlement_evidence'=>$data['settlement_evidence'],'completed_at'=>now(),'updated_at'=>now()]);
    abort_unless($updated===1,409,'Refund was changed by another request.');
    // The goods credit was issued at approval. Outgoing money must not issue it again.
    $tenderService->current($shop,(int)$sale->id,true);
    \App\Support\RaRetailCashLedger::recordRefund($shop,$id,$r->user()->id);
    app(\App\Services\RaLoyalty::class)->onRefundCompleted($shop, $id, (int) $r->user()->id);
    app(\App\Services\RaStaffCommissions::class)->onRefundCompleted($shop, $id);
    $this->audit($r,$shop,'retail_account.refund_completed_manually',['refund_id'=>$id,
      'account_credit_id'=>$accountRefund->account_credit_id,'reference'=>$data['settlement_reference'],
      'external_confirmation_supplied'=>true,'additional_goods_credit_created'=>false]);
    return ['refund_id'=>$id,'status'=>'completed','account_credit_id'=>$accountRefund->account_credit_id,
      'external_transfer_performed'=>false];
   }
   if($refund->status==='completed') {
    // A completed refund must have exactly one corresponding accounting credit note.
    $noteCount=DB::table('ra_credit_notes')->where('ra_shop_id',$shop)
      ->where('ra_sale_refund_id',$id)->count();
    abort_unless($noteCount===1,409,'Completed refund credit note requires review.');
    if($refund->allocation_request_sha256!==null) {
     $sourceReturn=DB::table('ra_sale_returns')->where('id',$refund->ra_sale_return_id)->where('ra_shop_id',$shop)->first();
     abort_unless($sourceReturn,409,'Completed refund return needs review.');
     app(\App\Services\RaRefundItemAllocations::class)->completed($sourceReturn,$refund);
    }
    return ['refund_id'=>$id,'status'=>'completed','replayed'=>true];
   }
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
   $previous=DB::table('ra_sale_refunds')->where('ra_shop_id',$shop)->where('ra_sale_return_id',$return->id)->where('status','completed')->sum('amount_pence');
   $newTotal=$previous+(int)$refund->amount_pence;abort_unless($newTotal<=$gross,409,'Refund exceeds return value.');
   $creditedVat=DB::table('ra_credit_notes')->where('ra_shop_id',$shop)->where('ra_sale_return_id',$return->id)->sum('vat_pence');
   if($refund->allocation_request_sha256!==null) {
    $newVat=app(\App\Services\RaRefundItemAllocations::class)->finalize($return,$refund);
   } else {
    // Older requests retain their historical total-only treatment; no item split is invented.
    $hasItemRefunds=DB::table('ra_sale_refunds')->where('ra_sale_return_id',$return->id)
      ->whereIn('status',['pending','completed'])->where(fn($query)=>$query->whereNotNull('allocation_request_sha256')
        ->orWhereNotNull('allocation_items_sha256')->orWhereExists(fn($items)=>$items->selectRaw('1')
          ->from('ra_refund_line_allocations')->whereColumn('ra_sale_refund_id','ra_sale_refunds.id')))->exists();
    abort_if($hasItemRefunds && DB::table('ra_sale_return_lines')->where('ra_sale_return_id',$return->id)->count()>1,
      409,'This older request cannot be mixed with item-based refunds. Review its item breakdown before recording completion.');
    $targetVat=\App\Services\RaRefundItemAllocations::proportionalVat($vat,$newTotal,$gross);
    $newVat=$targetVat-(int)$creditedVat;
   }
   abort_unless($newVat>=0 && $newVat<=(int)$refund->amount_pence,409);
   // FINANCIAL R21 REFUND CONSISTENCY
   abort_unless(!DB::table('ra_credit_notes')->where('ra_shop_id',$shop)->where('ra_sale_refund_id',$id)->exists(),409,'Credit note already exists for this refund.');
   $updated=DB::table('ra_sale_refunds')->where('id',$id)->where('status','pending')->update(['status'=>'completed','completed_by'=>$r->user()->id,'settlement_reference'=>$data['settlement_reference'],'settlement_evidence'=>$data['settlement_evidence'],'completed_at'=>now(),'updated_at'=>now()]);
   abort_unless($updated===1,409,'Refund was changed by another request.');
   $creditId=DB::table('ra_credit_notes')->insertGetId(['ra_shop_id'=>$shop,'ra_branch_id'=>$refund->ra_branch_id,'ra_sale_id'=>$saleId,'ra_sale_return_id'=>$return->id,'ra_sale_refund_id'=>$id,'total_pence'=>$refund->amount_pence,'vat_pence'=>$newVat,'net_pence'=>$refund->amount_pence-$newVat,'issued_at'=>now(),'created_at'=>now(),'updated_at'=>now()]);
   \App\Support\RaRetailCashLedger::recordRefund($shop, $id, $r->user()->id);
   app(\App\Services\RaGiftCards::class)->restoreForRefund($shop, $id, (int) $r->user()->id);
   \App\Services\Customers\RaStoreCredit::onRefundCompleted((int) $shop, $id, (int) $r->user()->id);
   app(\App\Services\RaLoyalty::class)->onRefundCompleted($shop, $id, (int) $r->user()->id);
   app(\App\Services\RaStaffCommissions::class)->onRefundCompleted($shop, $id);
   app(\App\Services\RaRetailDocuments::class)->recordCredit($shop,$creditId);
   \App\Services\StorefrontRefundNotice::queue((int) $shop, (int) $creditId);
   $this->audit($r,$shop,'sale_refund.completed_manually',['refund_id'=>$id,'credit_note_id'=>$creditId,'reference'=>$data['settlement_reference'],'external_confirmation_supplied'=>true]);
   return ['refund_id'=>$id,'status'=>'completed','credit_note_id'=>$creditId,'external_transfer_performed'=>false];
  },3));
 }
 public function inspectReturnLine(Request $r,int $id) {
  // FINANCIAL ROLE SECURITY R16
  $shop=$this->scope($r,['owner','manager']);$data=$r->validate(['disposition'=>'required|in:restock,quarantine,discard','condition'=>'required|in:sealed,good,damaged,faulty','notes'=>'nullable|string|max:1000']);
  $ref=DB::table('ra_sale_return_lines as l')->join('ra_sale_returns as t','t.id','=','l.ra_sale_return_id')
   ->join('ra_sale_lines as sl',fn($join)=>$join->on('sl.id','=','l.ra_sale_line_id')->on('sl.ra_sale_id','=','t.ra_sale_id'))
   ->where('l.id',$id)->where('t.ra_shop_id',$shop)->select('t.ra_sale_id','t.ra_branch_id','t.id as return_id','l.ra_sale_line_id','l.quantity','sl.ra_product_id')->first();abort_unless($ref,404);
  return response()->json(DB::transaction(function()use($r,$shop,$id,$data,$ref){
   // Checkout and margin resale also lock the product before stock or serials.
   // This prevents a restock holding a serial while checkout holds its stock row.
   $product=DB::table('ra_products')->where('ra_shop_id',$shop)->where('id',$ref->ra_product_id)->lockForUpdate()->first();
   abort_unless($product,409,'The original product is unavailable.');
   $sale=DB::table('ra_sales')->where('id',$ref->ra_sale_id)->where('ra_shop_id',$shop)->lockForUpdate()->first();abort_unless($sale,409);$this->branch($r,$shop,$ref->ra_branch_id);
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
   abort_if($data['disposition']==='restock' && str_starts_with((string)$product->sku,'RA-TILL-'),422,'This line is not a stock item, so there is nothing to put back. Choose Discard.');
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
     abort_if(\App\Services\RaDamagedStock::holdsSerial($shop,$serial->serial),409,'This unit is on the damaged stock list, so it cannot go back on sale.');
     DB::table('ra_serial_units')->where('id',$serial->id)->update(['status'=>'in_stock','ra_sale_id'=>null,'updated_at'=>now()]);
    }
    DB::table('ra_stocks')->insertOrIgnore(['ra_shop_id'=>$shop,'ra_branch_id'=>$ref->ra_branch_id,'ra_product_id'=>$line->ra_product_id,'quantity'=>0,'created_at'=>now(),'updated_at'=>now()]);
    $stock=DB::table('ra_stocks')->where('ra_shop_id',$shop)->where('ra_branch_id',$ref->ra_branch_id)->where('ra_product_id',$line->ra_product_id)->lockForUpdate()->first();abort_unless($stock,409);
    DB::table('ra_stocks')->where('id',$stock->id)->increment('quantity',$ref->quantity,['updated_at'=>now()]);
    DB::table('ra_stock_movements')->insert(['ra_shop_id'=>$shop,'ra_branch_id'=>$ref->ra_branch_id,'ra_product_id'=>$line->ra_product_id,'user_id'=>$r->user()->id,'ra_sale_id'=>$sale->id,'quantity_change'=>$ref->quantity,'reason'=>'sale_return','serial'=>$line->ra_serial_unit_id? $serial->serial:null,'created_at'=>now(),'updated_at'=>now()]);
   }
   DB::table('ra_return_inspections')->insert(['ra_shop_id'=>$shop,'ra_sale_return_line_id'=>$id,'inspected_by'=>$r->user()->id,'disposition'=>$data['disposition'],'condition'=>$data['condition'],'notes'=>$data['notes']??null,'created_at'=>now(),'updated_at'=>now()]);
   DB::table('ra_sale_return_lines')->where('id',$id)->update(['restock'=>$data['disposition']==='restock','condition'=>$data['condition'],'updated_at'=>now()]);
   if($data['disposition']!=='restock')app(\App\Services\RaDamagedStock::class)->fromReturn($r->user(),$shop,$id,(int)$ref->ra_branch_id,(int)$sale->id,$line,(int)$ref->quantity,$data['condition'],$data['notes']??null);
   $this->audit($r,$shop,'sale_return.inspected',['return_line_id'=>$id,'disposition'=>$data['disposition']]);
   return ['return_line_id'=>$id,'disposition'=>$data['disposition']];
  },3));
 }
 public function requestVoid(Request $r,int $id) {
  $shop=$this->scope($r,['owner']);$data=$r->validate(['reason'=>'required|string|min:10|max:1000']);
  return response()->json(DB::transaction(function()use($r,$shop,$id,$data){
   $sale=DB::table('ra_sales')->where('id',$id)->where('ra_shop_id',$shop)->lockForUpdate()->first();abort_unless($sale && $sale->status==='completed',404);$this->branch($r,$shop,$sale->ra_branch_id);
   abort_unless($sale->payment_method!=='split_recorded',409,'Use Returns to credit the goods and the payment account to settle money. A void request does not cancel an account balance.');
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
  $shop=$this->scope($r,['owner','manager']);
  \App\Support\RaRetailMoney::penceInput($r,'opening_pence','opening_amount');
  $d=$r->validate(['branch_id'=>'required|integer|min:1','opening_pence'=>'required|integer|min:0|max:999999999']);$this->branch($r,$shop,$d['branch_id']);
  $result=DB::transaction(function()use($r,$shop,$d){
   $branch=\App\Support\RaRetailCashLedger::lockBranch($shop,(int)$d['branch_id']);
   // FINANCIAL INTEGRITY R18
   abort_unless((bool)$branch->is_active && !$branch->deleted_at,403,'Branch inactive.');
   $this->branch($r,$shop,$branch->id);

   abort_unless(!DB::table('ra_cash_sessions')->where('ra_shop_id',$shop)->where('ra_branch_id',$branch->id)->where('status','open')->exists(),409,'Open session exists.');
   $id=DB::table('ra_cash_sessions')->insertGetId(['ra_shop_id'=>$shop,'ra_branch_id'=>$branch->id,'opened_by'=>$r->user()->id,'status'=>'open','ledger_version'=>2,'opening_pence'=>$d['opening_pence'],'opened_at'=>now(),'created_at'=>now(),'updated_at'=>now()]);
   \App\Services\Till\RaTillCare::saveCount($r,$shop,(int)$branch->id,$id,'open',(int)$d['opening_pence']);
   $this->audit($r,$shop,'cash_session.opened',['session_id'=>$id]);return ['session_id'=>$id,'status'=>'open'];
  },3);
  if(!$r->expectsJson()) return redirect()->route('ra.financial')
   ->with('financial_success','Till #'.$result['session_id'].' opened.');
  return response()->json($result,201);
 }
 public function closeCash(Request $r,int $id) {
  $shop=$this->scope($r,['owner','manager']);
  \App\Support\RaRetailMoney::penceInput($r,'counted_pence','counted_amount');
  $d=$r->validate(['counted_pence'=>'required|integer|min:0|max:999999999','notes'=>'nullable|string|max:1000']);
  $reference=DB::table('ra_cash_sessions')->where('id',$id)->where('ra_shop_id',$shop)->first();abort_unless($reference,404);
  $result=DB::transaction(function()use($r,$shop,$id,$d,$reference){
   // The cash mutex precedes every consistent read of session entries.
   $branch=\App\Support\RaRetailCashLedger::lockBranch($shop,(int)$reference->ra_branch_id);
   $this->branch($r,$shop,$branch->id);
   $s=DB::table('ra_cash_sessions')->where('id',$id)->where('ra_shop_id',$shop)->where('ra_branch_id',$branch->id)->lockForUpdate()->first();
   abort_unless($s && $s->status==='open',409,'Cash session is already closed.');
   $closingAt=now();
   $summary=\App\Support\RaRetailCashLedger::summary($s,$closingAt,(int)$d['counted_pence']);
   $summary['closing_notes']=$d['notes']??null;
   $expected=(int)$summary['expected_pence'];abort_unless($expected>=0,409,'Cash ledger is negative; reconcile before closing.');$variance=(int)$summary['variance_pence'];
   // Preserve the original opening instant explicitly: older MariaDB schemas
   // can give the first TIMESTAMP column an implicit ON UPDATE default.
   DB::table('ra_cash_sessions')->where('id',$id)->update(['status'=>'closed','opened_at'=>$s->opened_at,'closed_by'=>$r->user()->id,'closed_at'=>$closingAt,'expected_pence'=>$expected,'counted_pence'=>$d['counted_pence'],'variance_pence'=>$variance,'closing_notes'=>$d['notes']??null,'closing_summary'=>json_encode($summary,JSON_THROW_ON_ERROR),'updated_at'=>now()]);
   \App\Services\Till\RaTillCare::saveCount($r,$shop,(int)$branch->id,$id,'close',(int)$d['counted_pence']);
   $this->audit($r,$shop,'cash_session.closed',['session_id'=>$id,'expected_pence'=>$expected,'counted_pence'=>$d['counted_pence'],'variance_pence'=>$variance]);
   return ['session_id'=>$id,'status'=>'closed','expected_pence'=>$expected,'variance_pence'=>$variance,'report_url'=>route('ra.financial.cash.report',$id),'limitations'=>'Recorded cash activity only; excludes unrecorded cash movements.'];
  },3);
  if(!$r->expectsJson()) return redirect()->route('ra.financial.cash.report',$id)
   ->with('message','Till #'.$id.' closed. The saved closing report is shown below.');
  return response()->json($result);
 }
 public function reconciliation(Request $r) {
  $shop=$this->scope($r,['owner','manager']);
  $d=$r->validate(['branch_id'=>'required|integer|min:1','from'=>'required|date_format:Y-m-d','to'=>'required|date_format:Y-m-d|after_or_equal:from']);
  $this->branch($r,$shop,$d['branch_id']);
  $start=$d['from'].' 00:00:00';$end=$d['to'].' 23:59:59';$branch=(int)$d['branch_id'];
  return DB::transaction(function()use($shop,$d,$start,$end,$branch){
  $sales=DB::table('ra_sales')->where('ra_shop_id',$shop)->where('ra_branch_id',$branch)->where('status','completed')->whereBetween('created_at',[$start,$end]);
  $refunds=DB::table('ra_sale_refunds')->where('ra_shop_id',$shop)->where('ra_branch_id',$branch)->where('status','completed')->whereBetween('completed_at',[$start,$end]);
  $credits=DB::table('ra_credit_notes')->where('ra_shop_id',$shop)->where('ra_branch_id',$branch)->whereBetween('issued_at',[$start,$end]);
  $accountIds=(clone $sales)->where('payment_method','split_recorded')->pluck('id')
    ->merge(DB::table('ra_retail_payment_events')->where('ra_shop_id',$shop)->where('ra_branch_id',$branch)->whereBetween('received_at',[$start,$end])->pluck('ra_sale_id'))
    ->merge(DB::table('ra_retail_account_credits')->where('ra_shop_id',$shop)->where('ra_branch_id',$branch)->whereBetween('issued_at',[$start,$end])->pluck('ra_sale_id'))
    ->merge(DB::table('ra_retail_payment_accounts')->where('ra_shop_id',$shop)->where('ra_branch_id',$branch)->whereIn('ra_sale_id',(clone $refunds)->pluck('ra_sale_id'))->pluck('ra_sale_id'))->unique();
  $accountPayments=$accountCredits=$accountVat=0;
  foreach($accountIds as $saleId) {
   $summary=app(\App\Services\RaRetailTenderService::class)->current($shop,(int)$saleId);
   abort_unless($summary && (int)$summary['account']->ra_branch_id===$branch,409,'A payment account has inconsistent report scope.');
   foreach($summary['events'] as $event) if($event->received_at >= $start && $event->received_at <= $end) $accountPayments+=(int)$event->applied_pence;
   foreach($summary['credits'] as $credit) if($credit->issued_at >= $start && $credit->issued_at <= $end) {
    $accountCredits+=(int)$credit->total_pence; $accountVat+=(int)$credit->vat_pence;
   }
  }
  $legacyPayments=(int)(clone $sales)->where('payment_method','!=','split_recorded')->whereNotExists(fn($q)=>$q->selectRaw('1')
    ->from('ra_retail_payment_accounts as a')->whereColumn('a.ra_sale_id','ra_sales.id'))->sum('paid_pence');
  $received=$legacyPayments+$accountPayments;$outgoing=(int)$refunds->sum('amount_pence');
  $goodsCredits=(int)$credits->sum('total_pence')+$accountCredits;$invoiceGross=(int)$sales->sum('total_pence');
  return response()->json([
   'basis'=>'Invoice gross by sale date; recorded payments by receipt date; goods credits by issue date; refunds by completion date. No bank settlement verification.',
   'sales_pence'=>$received,'recorded_payments_pence'=>$received,'invoice_gross_pence'=>$invoiceGross,
   'completed_refunds_pence'=>$outgoing,'credit_notes_pence'=>$goodsCredits,
   'account_credit_notes_pence'=>$accountCredits,'credit_vat_pence'=>(int)$credits->sum('vat_pence')+$accountVat,
   'net_goods_pence'=>$invoiceGross-$goodsCredits,'net_recorded_receipts_pence'=>$received-$outgoing]);
  });
 }
}
