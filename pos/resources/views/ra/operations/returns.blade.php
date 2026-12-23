@extends('ra.layout')
@section('title','Returns & Refunds')
@section('topbar','Returns & Refunds')
@section('content')
@include('ra.operations.partials.retail_nav',['active'=>'returns'])
<div id="ra-returns-page">
@php
    $raBranchNames = $financialBranches->pluck('name', 'id');
    $matchingSale = $receiptSaleId ? $completedSales->firstWhere('id', $receiptSaleId) : null;
    $hasReturnableItems = $matchingSale && $saleItems->get($matchingSale->id,collect())->contains(
        fn($line)=>(int)$line->quantity > (int)$returnedQuantities->get($line->id,0));
    $hasPendingApproval = $returns->where('status','pending')->isNotEmpty();
    $hasPendingRefund = $refunds->where('status','pending')->isNotEmpty();
    $hasRefundBalance = $returns->where('status','approved')->contains(function ($item) use ($accountReturnSummaries, $financialRefundBalances, $financialRefundReserved) {
        return isset($accountReturnSummaries[$item->id])
            ? $accountReturnSummaries[$item->id]['available_refund_pence'] > 0
            : (int)($financialRefundBalances[$item->id] ?? 0) > (int)($financialRefundReserved[$item->id] ?? 0);
    });
@endphp
@php
    $simpler = \App\Support\RaSimpler::on();
    $queues = $simpler && !$matchingSale; // no receipt yet: everyone's waiting work is kept apart from this customer's return
    $raRefundMethods = ['cash' => 'Cash', 'card_recorded' => 'Card (externally processed)', 'bank_transfer_recorded' => 'Bank transfer (externally processed)'];
@endphp
<div class="pagehead">
  <div><div class="eyebrow">Point of sale</div><h1>Returns & refunds</h1><p class="sub">{{ $simpler ? 'Find the receipt, choose the item, check it, then record what happened.' : 'Start with the receipt. Then inspect, approve and record the next action.' }}</p></div>
</div>
<p class="retail-intro">This page records returns and refunds. It does not send money to the customer.</p>
{{-- RA_RETURNS_FINAL_SEPARATION --}}
<style>
#ra-financial-actions{border:1px solid #dbe5f0;border-radius:14px;padding:22px;background:#fff}
#ra-financial-actions .ra-empty-note{color:#64748b;background:#f8fafc;border:1px solid #e2e8f0;padding:12px;border-radius:9px;font-size:13px}
#ra-financial-actions .ra-action-intro{color:#64748b;margin:5px 0 18px;font-size:13px}
#ra-financial-actions h3{font-size:15px;font-weight:700;color:#172b4d;margin:24px 0 12px;padding-top:16px;border-top:1px solid #e8edf4}
#ra-financial-actions h3:first-of-type{margin-top:10px;border-top:0;padding-top:0}
#ra-financial-actions .r17-form{border:1px solid #e3eaf2;border-radius:12px;padding:16px 18px;margin:12px 0 18px;background:#f8fafc;display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px 16px}
#ra-financial-actions .r17-form>p,#ra-financial-actions .r17-form>label:has(input[type=checkbox]){grid-column:1/-1;margin:0}
#ra-financial-actions .r17-form>label{font-size:12px;font-weight:600;color:#334155;align-self:end}
#ra-financial-actions .r17-form>input,#ra-financial-actions .r17-form>select,#ra-financial-actions .r17-form>textarea{grid-column:1/-1;width:100%;box-sizing:border-box;border:1px solid #cbd5e1;background:#fff;border-radius:8px;padding:10px 12px;min-height:39px;font-size:13px;color:#0f172a}
#ra-financial-actions .r17-form>input[type=hidden]{display:none}
#ra-financial-actions .r17-form>button{grid-column:1/-1;justify-self:start;background:#1676df;color:#fff;border:0;border-radius:8px;padding:11px 18px;font-weight:700;cursor:pointer;font-size:13px}
#ra-financial-actions .r17-form>button:disabled{opacity:.55;cursor:wait}
#ra-financial-actions .ra-action-feedback{padding:13px 15px;border-radius:9px;margin:12px 0;font-weight:600;font-size:13px}
#ra-financial-actions .ra-good{background:#edf9f2;color:#166534;border:1px solid #b9e5c9}
#ra-financial-actions .ra-bad{background:#fff1f2;color:#9f1239;border:1px solid #fecdd3}
@media(max-width:650px){#ra-financial-actions{padding:14px}#ra-financial-actions .r17-form{grid-template-columns:1fr;padding:12px}}
</style>
{{-- FINANCIAL RETURN FORM R2 --}}
@if(session('financial_success'))
<div class="notice">{{ session('financial_success') }}</div>
@endif

@if($errors->any())
<div class="notice error" role="alert">
 <strong>Please correct the following:</strong>
 <ul>
 @foreach($errors->all() as $error)
 <li>{{ $error }}</li>
 @endforeach
 </ul>
</div>
@endif


<style>
/* RETURN POLICY CHECKBOX STYLE R2 */
.ra-return-policy-card label:has(input[type="checkbox"]) {
    display: inline-flex !important;
    align-items: center !important;
    gap: 9px !important;
    cursor: pointer;
    font-size: 14px;
}
.ra-return-policy-card input[type="checkbox"] {
    appearance: auto !important;
    -webkit-appearance: checkbox !important;
    display: inline-block !important;
    width: 16px !important;
    height: 16px !important;
    min-width: 16px !important;
    min-height: 16px !important;
    max-width: 16px !important;
    max-height: 16px !important;
    margin: 0 !important;
    padding: 0 !important;
    vertical-align: middle !important;
    transform: none !important;
    flex: 0 0 16px !important;
}
.ra-return-policy-card input[type="hidden"] {
    display: none !important;
}
.ra-return-policy-card button[type="submit"] {
    background: #2785ed;
    color: white;
    border: 0;
    border-radius: 7px;
    padding: 10px 16px;
    font-weight: 600;
    cursor: pointer;
}
</style>
<section class="card" id="ra-return-workspace" aria-labelledby="raReceiptHeading">
 <h2 id="raReceiptHeading">Find a receipt</h2>
 <form method="GET" action="{{ route('ra.returns.index') }}">
  <label for="raReceiptNumber">Receipt number</label>
  <div class="retail-actions">
   <input id="raReceiptNumber" name="receipt" type="text"
    value="{{ $receiptSaleId ? \App\Support\RaReturnsNavigation::receipt($receiptSaleId) : '' }}"
    placeholder="e.g. RA-000001" maxlength="20" style="padding:11px;max-width:320px;width:100%" required>
   <button type="submit" class="btn">Find Receipt</button>
   <a href="{{ route('ra.returns.index') }}" class="btn soft">Clear</a>
  </div>
 </form>
 @if($matchingSale)
 <div class="retail-next-step">
  <h2 @if($simpler) role="status" @endif>Receipt {{ \App\Support\RaReturnsNavigation::receipt($receiptSaleId) }}</h2>
  <p>{{ $raBranchNames->get($matchingSale->ra_branch_id) }} · Original sale £{{ number_format($matchingSale->total_pence/100,2) }} · {{ $returnsPaginator->total() }} return records</p>
  <p class="retail-muted">Everything below is for this receipt. Approval, the stock decision and the money refund are separate records.</p>
  <div class="retail-actions"><a href="{{ route('ra.sales.show',$receiptSaleId) }}">View original receipt</a><a href="{{ route('ra.returns.index') }}">Show all accessible receipts</a></div>
 </div>
 @elseif($simpler)
 @if($receiptSaleId)<p class="retail-warning" role="alert">No completed sale with that receipt number in your branches. Check the number and try again.</p>@endif
 <p class="retail-muted">The number is on the receipt, for example RA-000001.</p>
 @else
 <p class="retail-muted">Enter a receipt to work on one customer's return. Without a receipt filter, the queues below cover your accessible branches.</p>
 @endif
@if(!$simpler)
 <ol class="retail-step-list" aria-label="Return workflow">
  <li>Find the sale</li><li>Inspect and approve</li><li>Record stock and money actions</li>
 </ol>
 <div class="retail-stats" aria-label="Outstanding return work">
  <div class="retail-stat"><span>Return requests awaiting approval</span><strong>{{ $returnWorkCounts['pending_returns'] }}</strong>@if($canApproveReturns)<a href="#ra-return-approvals">Review requests</a>@else<span>Owner or manager action</span>@endif</div>
  <div class="retail-stat"><span>Stock decisions still to record</span><strong>{{ $returnWorkCounts['stock_decisions'] }}</strong>@if($canApproveReturns && config('ra_financial.actions_enabled',false))<a href="#ra-return-dispositions">Review stock decisions</a>@else<span>Owner or manager action</span>@endif</div>
  <div class="retail-stat"><span>Items needing review</span><strong>{{ $returnWorkCounts['review_items'] }}</strong><a href="#ra-return-review">Review saved evidence</a></div>
 </div>
 <p class="retail-muted">{{ $returnWorkCounts['pending_refunds'] }} refund requests are awaiting a completion or cancellation record. A stock decision count of zero does not mean a return is ready for a replacement.</p>
 @if($receiptSaleId && $returnWorkCounts['review_items'] > 0)
 <div class="retail-warning"><strong>Some item records need review.</strong><p>Open Items needing review below. The saved inspection and stock decision may be incomplete or disagree. This page will not change the original records.</p><a href="#ra-return-review">See what needs attention</a></div>
 @endif
@endif
</section>

@if($queues)
<details class="retail-details" id="ra-return-queues" @if(request()->query() || $errors->any() || session('financial_success') || session('message')) open @endif>
<summary>Work waiting in your branches · {{ $returnWorkCounts['pending_returns'] + $returnWorkCounts['pending_refunds'] + $returnWorkCounts['stock_decisions'] + $returnWorkCounts['review_items'] }}</summary>
@endif
<details class="retail-details" id="ra-return-review" @if($reviewsPaginator->total() > 0 || request()->has('reviews_page')) open @endif>
 <summary>Items needing review · {{ $reviewsPaginator->total() }}</summary>
 <p class="retail-muted">These approved or completed returns have missing or conflicting inspection evidence. They are separate from items waiting for their first stock decision.</p>
 @if($reviewsPaginator->total() > 0)
 <p><strong>Owner or manager review is needed.</strong> Compare the original inspection and stock records. A missing inspection cannot be added after approval here, and a recorded stock decision cannot be overwritten. Replacement checks remain in place.</p>
 @endif
 @include('ra.operations.partials.returns_pagination',['paginator'=>$reviewsPaginator,'label'=>'Items needing review','anchor'=>'ra-return-review'])
 @forelse($reviewsPaginator as $reviewLine)
 <article class="retail-warning" data-return-review="{{ $reviewLine->id }}">
  <h3>{{ $reviewLine->product_name }} · Qty {{ $reviewLine->quantity }}</h3>
  <p>Return #{{ $reviewLine->ra_sale_return_id }} · {{ \App\Support\RaReturnsNavigation::receipt($reviewLine->ra_sale_id) }} · {{ $raBranchNames->get($reviewLine->ra_branch_id) }}</p>
  <ul>@foreach($reviewLine->review_reasons as $reviewReason)<li>{{ $reviewReason }}</li>@endforeach</ul>
  <details class="retail-details"><summary>Saved item details</summary><p class="tiny">Before approval: {{ $reviewLine->checked_condition ? ucfirst($reviewLine->checked_condition) : 'Not recorded' }}.
   Stock decision: {{ $reviewLine->inspection_id ? ucfirst($reviewLine->disposition).' / '.ucfirst($reviewLine->recorded_condition ?? '') : 'Not recorded' }}.
   Return line: {{ $reviewLine->return_condition ? ucfirst($reviewLine->return_condition) : 'No condition recorded' }} / {{ $reviewLine->restock ? 'restock' : 'not restocked' }}.</p></details>
  <a href="{{ route('ra.returns.index',['receipt'=>\App\Support\RaReturnsNavigation::receipt($reviewLine->ra_sale_id)]) }}#ra-return-review">Open this receipt's return work</a>
 </article>
 @empty
 <p class="retail-empty">No inspection-evidence exceptions on this page. Other return, refund and replacement checks still apply.</p>
 @endforelse
</details>

@if($matchingSale)
<details class="retail-details" id="ra-new-return" @if($returnsPaginator->total() === 0 || $errors->hasAny(['sale_id','reason','reason_category','receipt_verified','items','items.*'])) open @endif>
 <summary>Start a return for this receipt</summary>
 <p class="retail-muted">Choose only the items and quantities the customer is returning. Existing requests stay in the work sections below.</p>
@if($hasReturnableItems)
<form method="POST" action="{{ route('ra.returns.store') }}" id="raReturnForm">
 @csrf
 <input type="hidden" name="return_to_receipt" value="1">
 <input type="hidden" name="return_receipt_id" value="{{ $receiptSaleId }}">

 <label for="raReturnSale">Completed sale</label>
 <select name="sale_id" id="raReturnSale" required
 style="display:block;width:100%;max-width:600px;padding:11px;margin:8px 0 18px">
 <option value="">Select completed sale</option>
 @if($matchingSale)
 <option value="{{ $matchingSale->id }}" selected>
  #RA-{{ str_pad($matchingSale->id,6,'0',STR_PAD_LEFT) }}
  — £{{ number_format($matchingSale->total_pence/100,2) }}
 </option>
 @endif
 </select>

 @foreach($completedSales as $sale)
 <div class="ra-return-sale-items"
 data-sale="{{ $sale->id }}" hidden>
 @php
  $policyDays = (int) ($returnPolicy->return_days ?? 14);
  $saleAgeDays = (int) \Illuminate\Support\Carbon::parse($sale->created_at)
      ->startOfDay()->diffInDays(now()->startOfDay());
 @endphp
 @if($saleAgeDays > $policyDays)
 <p style="padding:12px;background:#fff7ed;border:1px solid #fed7aa;border-radius:8px">
  <strong>Manual review required:</strong>
  This sale is {{ $saleAgeDays }} days old and exceeds the
  {{ $policyDays }}-day return period.
  A Manager/Owner must document an exception before approval.
 </p>
 @else
 <p style="padding:10px;background:#f0fdf4;border-radius:8px">
  Purchase is within the {{ $policyDays }}-day return period.
  Approval is still required.
 </p>
 @endif
 <div class="table-wrap">
 <table>
 <thead>
 <tr>
 <th>Product</th>
 <th>Sold Qty</th><th>Already Returned</th><th>Available to Return</th>
 <th>Amount</th>
 <th>Return Qty</th>
 </tr>
 </thead>
 <tbody>
 @foreach($saleItems->get($sale->id,collect()) as $line)
 <tr>
 <td>{{ $line->product_name }}</td>
 @php
 $alreadyReturned = (int)($returnedQuantities->get($line->id,0));
 $availableToReturn = max(0,(int)$line->quantity-$alreadyReturned);
@endphp
<td>{{ $line->quantity }}</td>
<td>{{ $alreadyReturned }}</td>
<td>{{ $availableToReturn }}</td>
 <td>£{{ number_format($line->line_pence/100,2) }}</td>
 <td>
 <input type="number"
 class="ra-return-quantity"
 aria-label="Return quantity for {{ $line->product_name }}"
 data-line="{{ $line->id }}"
 min="0"
 max="{{ $availableToReturn }}" @disabled($availableToReturn === 0)
 step="1"
 value="0"
 style="width:90px;padding:8px">
 </td>
 </tr>
 @endforeach
 </tbody>
 </table>
 </div>
 </div>
 @endforeach

 {{-- RETURN REQUEST FORM R4 --}}
 <label for="raReturnCategory"><strong>Return reason category</strong></label>
 <select name="reason_category" id="raReturnCategory" required
 style="display:block;width:100%;max-width:650px;padding:11px;margin:8px 0 15px">
  <option value="">Select a reason</option>
  <option value="faulty">Faulty Product</option>
  <option value="damaged">Damaged Item</option>
  <option value="unwanted">Unwanted Item</option>
  <option value="wrong_item">Wrong Item</option>
  <option value="other">Other</option>
 </select>

 <label for="raReturnReason"><strong>Return details</strong></label>
 <textarea name="reason" id="raReturnReason"
 required minlength="5" maxlength="470"
 placeholder="Describe why the customer is returning this item."
 rows="3"
 style="display:block;width:100%;max-width:650px;padding:11px;margin:8px 0 18px"></textarea>

 @if($returnPolicy->receipt_required ?? true)
 <label style="display:flex;align-items:center;gap:10px;margin:12px 0">
  <input type="checkbox" name="receipt_verified" value="1" required
   style="appearance:auto!important;width:16px!important;height:16px!important;min-width:16px!important;min-height:16px!important;margin:0!important;padding:0!important">
  Customer receipt physically verified against the selected sale
 </label>
 @endif

 <p class="sub" style="margin:12px 0">
  <strong>Shop return period:</strong>
  {{ $returnPolicy->return_days ?? 14 }} days.
  Outside-policy returns require documented Manager/Owner review.
  Faulty-item claims must be assessed under applicable consumer rights.
 </p>

 <div id="raReturnHiddenItems"></div>

 <button class="btn" type="submit">
 Submit Return Request
 </button>
 </form>
 @else
 <p class="retail-empty">All items on this receipt already have a return request. Continue the existing return below.</p>
 @endif
</details>
@endif

@if($canApproveReturns)
<details class="retail-details" id="ra-return-approvals" @if($hasPendingApproval || request()->has('returns_page')) open @endif>
 <summary>Inspect and approve return requests · {{ $returnWorkCounts['pending_returns'] }} waiting</summary>
 <p class="sub">Approval does not automatically send money or restock inventory.</p>
 @include('ra.operations.partials.returns_pagination',['paginator'=>$returnsPaginator,'label'=>'Return records','anchor'=>'ra-return-approvals'])

 @forelse($returns->where('status','pending') as $item)
 <div style="padding:14px 0;border-bottom:1px solid #ddd">
 <strong>Return #{{ $item->id }}</strong>
 — Sale #RA-{{ str_pad($item->ra_sale_id,6,'0',STR_PAD_LEFT) }}
 <p>{{ $item->reason }}</p>

 {{-- RETURN CONDITION INSPECTION R9 --}}
 @php
 $pendingLines = $pendingReturnLines->get($item->id,collect());
 $conditionChecks = $returnConditionChecks->only($pendingLines->pluck('id')->all());
 @endphp

 <div style="margin:12px 0;padding:12px;background:#f8fafc;border-radius:8px">
  <strong>Product Condition Inspection</strong>

  @foreach($pendingLines as $pendingLine)
   <div style="padding:10px 0;border-bottom:1px solid #ddd">
    <p>
     {{ $pendingLine->product_name }}
     (Qty: {{ $pendingLine->quantity }})
     @if($conditionChecks->has($pendingLine->id))
      — Inspected: {{ ucfirst($conditionChecks->get($pendingLine->id)) }}
     @else
      — Not inspected
     @endif
    </p>

    <form method="POST"
     action="{{ route('ra.returns.condition',$pendingLine->id) }}">
     @csrf
     <input type="hidden" name="return_to_receipt" value="1">
     <input type="hidden" name="return_receipt_id" value="{{ $receiptSaleId }}">
     @foreach(\Illuminate\Support\Arr::except($returnNavigationQuery,['receipt']) as $pageName=>$pageNumber)<input type="hidden" name="{{ $pageName }}" value="{{ $pageNumber }}">@endforeach

     <label for="raCondition{{ $pendingLine->id }}">Product condition</label>
     <select id="raCondition{{ $pendingLine->id }}" name="condition" required style="padding:9px;margin:6px 0">
      <option value="">Select condition</option>
      @foreach(['sealed','good','damaged','faulty'] as $condition)
       <option value="{{ $condition }}"
        @selected($conditionChecks->get($pendingLine->id)===$condition)>
        {{ ucfirst($condition) }}
       </option>
      @endforeach
     </select>

     <label for="raInspectionNotes{{ $pendingLine->id }}">Inspection notes</label>
     <input id="raInspectionNotes{{ $pendingLine->id }}" name="notes" maxlength="1000"
      placeholder="Inspection notes"
      style="padding:9px;max-width:320px;width:100%">

     <button class="btn" type="submit">Save Inspection</button>
    </form>
   </div>
  @endforeach
 </div>


 <form method="POST"
 action="{{ route('ra.returns.approve',$item->id) }}"
 onsubmit="return confirm('Approve this return? No refund or restocking will happen automatically.');">
 @csrf
 <input type="hidden" name="return_to_receipt" value="1">
 <input type="hidden" name="return_receipt_id" value="{{ $receiptSaleId }}">
 @foreach(\Illuminate\Support\Arr::except($returnNavigationQuery,['receipt']) as $pageName=>$pageNumber)<input type="hidden" name="{{ $pageName }}" value="{{ $pageNumber }}">@endforeach
 {{-- RETURN APPROVAL FORM R3 --}}
 <div style="margin:12px 0;">
  <label style="display:flex;align-items:center;gap:10px;font-size:14px;">
   <input type="checkbox" name="condition_verified" value="1"
    style="appearance:auto!important;-webkit-appearance:checkbox!important;width:16px!important;height:16px!important;min-width:16px!important;min-height:16px!important;max-width:16px!important;max-height:16px!important;margin:0!important;padding:0!important;flex:0 0 16px!important;">
   Product condition physically verified
  </label>
 </div>

 <div style="margin:12px 0;">
  <label style="display:block;margin-bottom:6px;" for="exception_{{ $item->id }}">
   Policy exception reason (required if return period has expired)
  </label>
  <textarea id="exception_{{ $item->id }}"
   name="exception_reason"
   maxlength="1000"
   rows="2"
   placeholder="Explain why this return should be approved outside the standard policy."
   style="display:block;width:100%;max-width:600px;padding:10px;border:1px solid #d1d5db;border-radius:8px;"></textarea>
 </div>

 <button class="btn" type="submit">Approve Return</button>
 </form>

 {{-- RETURN REJECTION R7 --}}
 <form method="POST"
  action="{{ route('ra.returns.reject', $item->id) }}"
  style="margin-top:14px"
  onsubmit="return confirm('Reject this return request?');">
  @csrf
  <input type="hidden" name="return_to_receipt" value="1">
  <input type="hidden" name="return_receipt_id" value="{{ $receiptSaleId }}">
  @foreach(\Illuminate\Support\Arr::except($returnNavigationQuery,['receipt']) as $pageName=>$pageNumber)<input type="hidden" name="{{ $pageName }}" value="{{ $pageNumber }}">@endforeach

  <label for="reject_reason_{{ $item->id }}">
   <strong>Rejection reason</strong>
  </label>

  <textarea
   id="reject_reason_{{ $item->id }}"
   name="reason"
   required minlength="5" maxlength="500"
   rows="2"
   placeholder="Explain why this return is being rejected."
   style="display:block;width:100%;max-width:600px;padding:10px;margin:8px 0;border:1px solid #d1d5db;border-radius:8px;"></textarea>

  <button type="submit" class="btn"
   style="background:#b91c1c;color:white">
   Reject Return
  </button>
 </form>
 </div>
 @empty
 <p>No pending returns on this page.</p>
 @endforelse
</details>
@endif

<script>
document.addEventListener('DOMContentLoaded', function () {
 var form = document.getElementById('raReturnForm');
 if (!form) return;

 var sale = document.getElementById('raReturnSale');
 var groups = document.querySelectorAll('.ra-return-sale-items');
 var hidden = document.getElementById('raReturnHiddenItems');

 function update() {
  groups.forEach(function (group) {
   var active = group.dataset.sale === sale.value;
   group.hidden = !active;
   if (!active) {
    group.querySelectorAll('.ra-return-quantity').forEach(function (input) {
     input.value = 0;
    });
   }
  });
 }

 sale.addEventListener('change', update);

 form.addEventListener('submit', function (event) {
  hidden.innerHTML = '';

  var active = Array.from(groups).find(function (group) {
   return group.dataset.sale === sale.value;
  });

  if (!active) {
   event.preventDefault();
   alert('Please select a completed sale.');
   return;
  }

  var selected = Array.from(
   active.querySelectorAll('.ra-return-quantity')
  ).filter(function (input) {
   return Number(input.value) > 0;
  });

  if (!selected.length) {
   event.preventDefault();
   alert('Enter at least one return quantity.');
   return;
  }

  var invalid = selected.some(function (input) {
   var qty = Number(input.value);
   return !Number.isInteger(qty) ||
     qty > Number(input.max);
  });

  if (invalid) {
   event.preventDefault();
   alert('Please enter valid return quantities.');
   return;
  }

  selected.forEach(function (input, index) {
   [
    ['sale_line_id',input.dataset.line],
    ['quantity',input.value]
   ].forEach(function (entry) {
    var field = document.createElement('input');
    field.type = 'hidden';
    field.name = 'items[' + index + '][' + entry[0] + ']';
    field.value = entry[1];
    hidden.appendChild(field);
   });
  });

  if (!confirm('Create this return request?')) {
   event.preventDefault();
  }
 });

 update();
});
</script>

{{-- FINANCIAL OPERATIONAL FORMS R17 --}}
<div class="card" id="ra-financial-actions">
<h2>Record the next action</h2>
@if($simpler)<p class="ra-empty-note">Records the refund only. No money is sent here.</p>@endif
<p class="ra-action-intro">Open the step you need. Stock decisions and refunds are recorded separately.</p>
@if(!config('ra_financial.actions_enabled',false))
<div class="retail-warning">Refund and returned-product actions are currently locked.</div>
@else
@if($canApproveReturns)
<details class="retail-details" id="ra-refund-requests" @if($hasRefundBalance) open @endif>
<summary>Request a money refund</summary>
@include('ra.operations.partials.returns_pagination',['paginator'=>$returnsPaginator,'label'=>'Return records','anchor'=>'ra-refund-requests'])
@php
    $r22HasRefundableReturn = false;
@endphp
@foreach($returns->where('status','approved') as $item)
@php
  $accountReturn = $accountReturnSummaries[$item->id] ?? null;
  $r22Remaining=$accountReturn ? (int)$accountReturn['available_refund_pence']
      : max(0,(int)($financialRefundBalances[$item->id]??0)-(int)($financialRefundReserved[$item->id]??0));
@endphp
@if($accountReturn)
<div class="ra-workflow-hint">
  <strong>Return #{{ $item->id }} — goods credit £{{ number_format($accountReturn['goods_credit_pence']/100,2) }}</strong>
  <p>Current invoice balance due: £{{ number_format($accountReturn['balance_due_pence']/100,2) }}.
  Available money refund for this return: £{{ number_format($r22Remaining/100,2) }}.</p>
  <a href="{{ route('ra.account-credits.show',$accountReturn['account_credit_id']) }}">View goods credit</a>
  · <a href="{{ route('ra.payment-accounts.show',$accountReturn['sale_id']) }}">View current payment account</a>
</div>
@endif
@if($r22Remaining > 0)
@php
    $r22HasRefundableReturn = true;
@endphp
@php
 $refundItems = $accountReturn ? ['items'=>[], 'review'=>null]
     : ($itemRefundBalances[$item->id] ?? ['items'=>[], 'review'=>'The item refund balances need review.']);
@endphp
@if($refundItems['review'])
<p class="retail-warning">Return #{{ $item->id }}: {{ $refundItems['review'] }}</p>
@else
@unless($accountReturn)@include('ra.till-care._fee', ['fee' => (int) ($raFees[$item->id] ?? 0), 'gross' => (int) ($financialRefundBalances[$item->id] ?? 0) + (int) ($raFees[$item->id] ?? 0), 'open' => !(int) ($financialRefundReserved[$item->id] ?? 0)])@endunless
<form class="r17-form{{ $accountReturn ? '' : ' ra-item-refund' }}" method="POST" action="{{ route('ra.financial.refund.request',$item->id) }}">
@csrf
<p>Return #{{ $item->id }} — Receipt #RA-{{ str_pad($item->ra_sale_id,6,'0',STR_PAD_LEFT) }} — Available £{{ number_format($r22Remaining/100,2) }}</p>
@if($accountReturn)
<p class="tiny">This request records money returned against the goods credit already issued. It will not issue another goods credit. Pending requests already reserve their refund amounts.</p>
@else
<p class="tiny">Enter the refund for each item. Use 0.00 for items not included in this refund. Pending requests already reserve their item amounts.</p>
@foreach($refundItems['items'] as $index => $refundItem)
<input type="hidden" name="allocations[{{ $index }}][return_line_id]" value="{{ $refundItem['id'] }}">
<label for="raRefundItem{{ $refundItem['id'] }}">{{ $refundItem['name'] }} · {{ $refundItem['sku'] }} — {{ $refundItem['quantity'] }} returned · Available £{{ number_format($refundItem['remaining_pence']/100,2) }}</label>
<input id="raRefundItem{{ $refundItem['id'] }}" data-refund-line type="number" name="allocations[{{ $index }}][amount]" min="0" max="{{ number_format($refundItem['remaining_pence']/100,2,'.','') }}" step="0.01" inputmode="decimal" value="0.00" required>
@endforeach
<button class="btn soft" type="button" data-refund-full>Use all available item balances</button>
@endif
<label for="raRefundMethod{{ $item->id }}">Method</label>
<select id="raRefundMethod{{ $item->id }}" name="method" required>
<option value="cash">Cash</option>
<option value="card_recorded">Card (externally processed)</option>
<option value="bank_transfer_recorded">Bank transfer (externally processed)</option>
@unless($accountReturn)
@php
    $raShop = (int) auth()->user()->ra_shop_id;
    $raCardBack = \Illuminate\Support\Facades\Schema::hasTable('ra_gift_card_entries')
        ? app(\App\Services\RaGiftCards::class)->saleCardPosition($raShop, (int) $item->ra_sale_id)['available_pence'] : 0;
    $raPointsBack = \Illuminate\Support\Facades\Schema::hasTable('ra_loyalty_entries')
        ? app(\App\Services\RaLoyalty::class)->refundablePointsValue($raShop, (int) $item->ra_sale_id) : 0;
@endphp
@if($raCardBack > 0)<option value="gift_card">Back to the gift card used (up to £{{ number_format($raCardBack/100,2) }})</option>@endif
@if(\App\Services\Customers\RaStoreCredit::enabled($raShop) && \Illuminate\Support\Facades\DB::table('ra_sales')->where('id', $item->ra_sale_id)->where('ra_shop_id', $raShop)->value('ra_customer_id'))<option value="store_credit">Store credit for this customer</option>@endif
@if($raPointsBack > 0)<option value="loyalty_points">Back to loyalty points used (up to £{{ number_format($raPointsBack/100,2) }})</option>@endif
@endunless
</select>
<label for="raRefundAmount{{ $item->id }}">Total refund amount (£)</label>
<input id="raRefundAmount{{ $item->id }}" type="number" name="amount" min="0.01" max="{{ number_format($r22Remaining/100, 2, '.', '') }}" step="0.01" inputmode="decimal" placeholder="For example, 10.00" required>
<label for="raRefundReference{{ $item->id }}">Reference (optional)</label>
<input id="raRefundReference{{ $item->id }}" name="reference" maxlength="120">
<input type="hidden" name="idempotency_key" class="r17-uuid" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
<button type="submit">Create Refund Request</button>
</form>
@endif
@endif
@endforeach
@if(!$r22HasRefundableReturn)<p class="ra-empty-note">No approved returns on this page have an available refund balance.</p>@endif

</details>

<details class="retail-details" id="ra-refund-management" @if($hasPendingRefund || request()->has('refunds_page')) open @endif>
<summary>Record or cancel a pending refund · {{ $returnWorkCounts['pending_refunds'] }} waiting</summary>
@include('ra.operations.partials.returns_pagination',['paginator'=>$refundsPaginator,'label'=>'Refund records','anchor'=>'ra-refund-management'])
@if($refunds->where('status','pending')->isEmpty())<p class="ra-empty-note">No pending refund requests on this page.</p>@endif
@foreach($refunds->where('status','pending') as $refund)
<p>Refund #{{ $refund->id }} — £{{ number_format($refund->amount_pence/100,2) }} — {{ $raRefundMethods[$refund->method] ?? $refund->method }}</p>
@if(in_array((int)$refund->id,$accountRefundIds ?? [],true))
<p class="tiny">Money refund against an existing goods credit. <a href="{{ route('ra.payment-accounts.show',$refund->ra_sale_id) }}">View payment account and credit documents</a>.</p>
@elseif(($refundItemBreakdowns[$refund->id] ?? collect())->isNotEmpty())
<ul>@foreach($refundItemBreakdowns[$refund->id] as $refundItem)<li>{{ $refundItem->product_name }} — £{{ number_format($refundItem->amount_pence/100,2) }}</li>@endforeach</ul>
@else
<p class="tiny">This older request has no saved item breakdown. Its refund confirmation may need a VAT credit review.</p>
@endif
<form class="r17-form" method="POST" action="{{ route('ra.financial.refund.complete',$refund->id) }}">
@csrf
<label for="raSettlementReference{{ $refund->id }}">External settlement reference</label>
<input id="raSettlementReference{{ $refund->id }}" name="settlement_reference" minlength="5" maxlength="160" required>
<label for="raSettlementEvidence{{ $refund->id }}">Settlement evidence / cash handover confirmation</label>
<textarea id="raSettlementEvidence{{ $refund->id }}" name="settlement_evidence" minlength="10" maxlength="2000" required></textarea>
<label><input type="checkbox" name="confirmed_externally" value="1" required> I confirm money has already been returned to the customer</label>
<button type="submit">Record Completed Refund</button>
</form>
<form class="r17-form" method="POST" action="{{ route('ra.financial.refund.cancel',$refund->id) }}">
@csrf
<label for="raRefundCancelReason{{ $refund->id }}">Cancellation reason</label>
<input id="raRefundCancelReason{{ $refund->id }}" name="reason" minlength="5" maxlength="500" required>
<button type="submit">Cancel Pending Refund</button>
</form>
@endforeach

</details>

<details class="retail-details" id="ra-return-dispositions" @if($dispositionsPaginator->total() > 0 || request()->has('dispositions_page')) open @endif>
<summary>Record a stock decision · {{ $dispositionsPaginator->total() }} waiting</summary>
<p class="ra-action-intro">Choose quarantine, discard or restock for each item after inspection. This list contains only items with no saved stock decision.</p>
@include('ra.operations.partials.returns_pagination',['paginator'=>$dispositionsPaginator,'label'=>'Stock decisions still to record','anchor'=>'ra-return-dispositions'])
@if($financialReturnLines->isEmpty())<p class="ra-empty-note">No stock decisions waiting on this page. Check Items needing review for missing or conflicting evidence.</p>@endif
@foreach($financialReturnLines as $line)
<form class="r17-form" method="POST" action="{{ route('ra.financial.disposition',$line->id) }}">
@csrf
<p>Return #{{ $line->ra_sale_return_id }} — {{ $line->product_name }} (Qty {{ $line->quantity }}) · <a href="{{ route('ra.returns.index',['receipt'=>\App\Support\RaReturnsNavigation::receipt($line->ra_sale_id)]) }}#ra-return-dispositions">{{ \App\Support\RaReturnsNavigation::receipt($line->ra_sale_id) }}</a></p>
<p class="tiny">Inspection before approval: {{ $line->checked_condition ? ucfirst($line->checked_condition) : 'Not recorded' }}. Record the actual condition; a different condition will need review before a replacement.</p>
<label for="raDisposition{{ $line->id }}">Action for this item</label>
<select id="raDisposition{{ $line->id }}" name="disposition" required>
<option value="quarantine">Quarantine</option>
<option value="discard">Discard</option>
<option value="restock">Restock — increases inventory</option>
</select>
<label for="raDispositionCondition{{ $line->id }}">Condition</label>
<select id="raDispositionCondition{{ $line->id }}" name="condition" required>
<option value="">Select the actual condition</option>
@foreach(['good','sealed','damaged','faulty'] as $condition)
<option value="{{ $condition }}" @selected($line->checked_condition === $condition)>{{ ucfirst($condition) }}</option>
@endforeach
</select>
<label for="raDispositionNotes{{ $line->id }}">Notes</label>
<input id="raDispositionNotes{{ $line->id }}" name="notes" maxlength="1000">
<button type="submit">Save Product Action</button>
</form>
@endforeach
</details>
@else
<p class="ra-empty-note">A shop owner or manager can approve returns, record refunds and decide whether items return to stock.</p>
@endif

@endif
@if($canApproveReturns)
<details class="retail-details" id="ra-return-exchanges">
<summary>Replacement sale</summary>
<p>Complete the approved return and its stock disposition. For a fully paid sale, record the required refund. For a payment account, the goods credit reduces any unpaid balance; settle any remaining balance or money refund. Then record a separately and fully paid replacement sale. Both receipts stay linked.</p>
@include('ra.operations.partials.returns_pagination',['paginator'=>$returnsPaginator,'label'=>'Return records','anchor'=>'ra-return-exchanges'])
@forelse($returns->whereIn('status',['approved','completed']) as $exchangeReturn)
<p><a class="btn soft small" href="{{ route('ra.exchanges.start',$exchangeReturn->id) }}">Review replacement for Return #{{ $exchangeReturn->id }}</a></p>
@empty
<p class="ra-empty-note">Approve a return to review its replacement options.</p>
@endforelse
</details>
@endif

<div id="ra-action-feedback" role="status" aria-live="polite" hidden></div>
</div>

@if($queues)</details>@endif
@if($simpler)<details class="retail-details" id="ra-return-past" @if(request()->hasAny(['returns_page','refunds_page','credits_page','account_credits_page']) || $errors->hasAny(['return_days','receipt_required','condition_check_required','policy_notes'])) open @endif><summary>History, credits, totals and policy</summary>@endif
<details class="retail-details" id="ra-return-history" @if(request()->has('returns_page')) open @endif><summary>Return history</summary>
@include('ra.operations.partials.returns_pagination',['paginator'=>$returnsPaginator,'label'=>'Return records','anchor'=>'ra-return-history'])
<div class="table-wrap"><table><thead><tr><th>Return</th><th>Sale</th><th>Branch</th><th>Status</th><th>Reason</th></tr></thead><tbody>
@forelse($returns as $item)<tr><td>#{{ $item->id }}</td><td>#RA-{{ str_pad($item->ra_sale_id,6,'0',STR_PAD_LEFT) }}</td><td>{{ $raBranchNames->get($item->ra_branch_id, 'Branch #'.$item->ra_branch_id) }}</td><td>{{ ucfirst($item->status) }}</td><td>{{ $item->reason }}</td></tr>
@empty<tr><td colspan="5">No returns recorded.</td></tr>@endforelse</tbody></table></div></details>
<details class="retail-details" id="ra-refund-history" @if(request()->has('refunds_page')) open @endif><summary>Refunds (manual verification)</summary>
@include('ra.operations.partials.returns_pagination',['paginator'=>$refundsPaginator,'label'=>'Refund records','anchor'=>'ra-refund-history'])
<div class="table-wrap"><table><thead><tr><th>Refund</th><th>Sale</th><th>Amount</th><th>Method</th><th>Status</th></tr></thead><tbody>
@forelse($refunds as $item)<tr><td>#{{ $item->id }}</td><td>#RA-{{ str_pad($item->ra_sale_id,6,'0',STR_PAD_LEFT) }}</td><td>£{{ number_format($item->amount_pence/100,2) }}</td><td>{{ $raRefundMethods[$item->method] ?? $item->method }}</td><td>{{ ucfirst($item->status) }}</td></tr>
@empty<tr><td colspan="5">No refunds recorded.</td></tr>@endforelse</tbody></table></div></details>
<details class="retail-details" id="ra-credit-history" @if(request()->has('credits_page')) open @endif><summary>Credit notes</summary><p class="sub">Select a credit note to view or print it.</p>
@include('ra.operations.partials.returns_pagination',['paginator'=>$creditsPaginator,'label'=>'Credit notes','anchor'=>'ra-credit-history'])
<div class="table-wrap"><table><thead><tr><th>Credit note</th><th>Sale</th><th>Total</th><th>VAT</th><th>Issued</th></tr></thead><tbody>
@forelse($credits as $item)<tr><td><a href="{{ route('ra.credit-notes.show', $item->id) }}">CN-{{ str_pad($item->id,6,'0',STR_PAD_LEFT) }}</a></td><td>#RA-{{ str_pad($item->ra_sale_id,6,'0',STR_PAD_LEFT) }}</td><td>£{{ number_format($item->total_pence/100,2) }}</td><td>£{{ number_format($item->vat_pence/100,2) }}</td><td>{{ $item->issued_at }}</td></tr>
@empty<tr><td colspan="5">No credit notes issued.</td></tr>@endforelse</tbody></table></div></details>

<details class="retail-details" id="ra-account-credit-history" @if(request()->has('account_credits_page')) open @endif><summary>Payment account goods credits</summary><p class="sub">Issued when a return is approved. A goods credit reduces the invoice balance; any money refund is recorded separately.</p>
@include('ra.operations.partials.returns_pagination',['paginator'=>$accountCreditsPaginator,'label'=>'Account goods credits','anchor'=>'ra-account-credit-history'])
<div class="table-wrap"><table><thead><tr><th>Goods credit</th><th>Sale</th><th>Total</th><th>VAT</th><th>Issued</th></tr></thead><tbody>
@forelse($accountCredits ?? collect() as $item)
<tr><td><a href="{{ route('ra.account-credits.show',$item->id) }}">ACN-{{ str_pad($item->id,6,'0',STR_PAD_LEFT) }}</a></td><td><a href="{{ route('ra.payment-accounts.show',$item->ra_sale_id) }}">#RA-{{ str_pad($item->ra_sale_id,6,'0',STR_PAD_LEFT) }}</a></td><td>£{{ number_format($item->total_pence/100,2) }}</td><td>£{{ number_format($item->vat_pence/100,2) }}</td><td>{{ $item->issued_at }}</td></tr>
@empty<tr><td colspan="5">No payment account goods credits issued.</td></tr>@endforelse</tbody></table></div></details>


<details class="retail-details" id="ra-return-summaries"><summary>Page totals and accounting summaries</summary>
{{-- FINANCIAL REPORTING R15 --}}
<div class="card">
    <h2>Returns Summary</h2>
    <p>Summary of the return records on the selected page.</p>

    @php
        $r15Pending = $returns->where('status','pending')->count();
        $r15Approved = $returns->where('status','approved')->count();
        $r15Rejected = $returns->where('status','rejected')->count();
        $r15Completed = $returns->where('status','completed')->count();
    @endphp

    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Total shown</th>
                    <th>Pending</th>
                    <th>Approved</th>
                    <th>Rejected</th>
                    <th>Completed</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td>{{ $returns->count() }}</td>
                    <td>{{ $r15Pending }}</td>
                    <td>{{ $r15Approved }}</td>
                    <td>{{ $r15Rejected }}</td>
                    <td>{{ $r15Completed }}</td>
                </tr>
            </tbody>
        </table>
    </div>
    <p>Figures cover only the selected page of accessible returns and the receipt filter, when applied. Use Return history to browse older records.</p>
</div>

<div class="card">
    <h2>Refund & Credit Summary</h2>
    <p>Recorded refund status and credit-note totals.</p>

    @php
        $r15PendingRefunds = $refunds->where('status','pending');
        $r15CompletedRefunds = $refunds->where('status','completed');
        $r15CompletedAmount = $r15CompletedRefunds->sum('amount_pence');
        $r15CreditTotal = $credits->sum('total_pence') + ($accountCredits ?? collect())->sum('total_pence');
        $r15CreditVat = $credits->sum('vat_pence') + ($accountCredits ?? collect())->sum('vat_pence');
    @endphp

    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Pending refunds</th>
                    <th>Completed refunds</th>
                    <th>Completed value</th>
                    <th>Credit-note value</th>
                    <th>Credit VAT</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td>{{ $r15PendingRefunds->count() }}</td>
                    <td>{{ $r15CompletedRefunds->count() }}</td>
                    <td>£{{ number_format($r15CompletedAmount / 100, 2) }}</td>
                    <td>£{{ number_format($r15CreditTotal / 100, 2) }}</td>
                    <td>£{{ number_format($r15CreditVat / 100, 2) }}</td>
                </tr>
            </tbody>
        </table>
    </div>
    <p>Based on the selected page in each refund or credit category and the receipt filter, when applied. These are accounting records, not bank-confirmed settlement totals.</p>
</div>

</details>
<details class="retail-details" id="ra-return-settings" @if($errors->hasAny(['return_days', 'receipt_required', 'condition_check_required', 'policy_notes'])) open @endif><summary>Return policy and other tools</summary>
{{-- RETURN POLICY FORM R1 --}}
<details class="ra-return-policy-card" style="border:1px solid #d1d5db;border-radius:12px;padding:20px;margin:20px 0;background:#fff;"
    @if($errors->hasAny(['return_days', 'receipt_required', 'condition_check_required', 'policy_notes'])) open @endif>
    <summary style="cursor:pointer;font-weight:700;">Shop return policy — {{ $returnPolicy->return_days ?? 14 }} days</summary>

    @if($canEditReturnPolicy)
        <p>Configure the standard return policy for your shop.</p>

        <form method="POST" action="{{ route('ra.financial.policy.save') }}">
            @csrf

            <div style="margin-bottom:12px;">
                <label for="return_days">Return period (days)</label>
                <input id="return_days" type="number" name="return_days"
                    min="0" max="365" required
                    value="{{ old('return_days', $returnPolicy->return_days ?? 14) }}">
            </div>

            <div style="margin-bottom:12px;">
                <label>
                    <input type="hidden" name="receipt_required" value="0">
                    <input type="checkbox" name="receipt_required" value="1"
                        @checked(old('receipt_required', $returnPolicy->receipt_required ?? 1))>
                    Receipt required
                </label>
            </div>

            <div style="margin-bottom:12px;">
                <label>
                    <input type="hidden" name="condition_check_required" value="0">
                    <input type="checkbox" name="condition_check_required" value="1"
                        @checked(old('condition_check_required', $returnPolicy->condition_check_required ?? 1))>
                    Product condition check required
                </label>
            </div>

            <div style="margin-bottom:12px;">
                <label for="policy_notes">Policy notes</label>
                <textarea id="policy_notes" name="policy_notes"
                    maxlength="3000" rows="3"
                    style="display:block;width:100%;max-width:650px;">{{ old('policy_notes', $returnPolicy->policy_notes ?? '') }}</textarea>
            </div>

            <button type="submit">Save Return Policy</button>
        </form>
    @else
        <p><strong>Return period:</strong> {{ $returnPolicy->return_days ?? 14 }} days</p>
        <p><strong>Receipt required:</strong> {{ ($returnPolicy->receipt_required ?? 1) ? 'Yes' : 'No' }}</p>
        <p><strong>Condition check:</strong> {{ ($returnPolicy->condition_check_required ?? 1) ? 'Required' : 'Optional' }}</p>
        @if(!empty($returnPolicy->policy_notes))
            <p>{{ $returnPolicy->policy_notes }}</p>
        @endif
        <p>Only the shop owner can change these settings.</p>
    @endif

    <small>
        Standard shop policy does not override applicable consumer rights.
        Return eligibility is checked against the saved shop policy.
    </small>
</details>

<!-- RA_F22_FINANCIAL_NAV_LINK -->
@if($canApproveReturns)
<div class="retail-actions">
  <div>
    <strong style="display:block;color:#123052;font-size:15px;">Sale void review</strong>
    <span style="display:block;color:#64748b;font-size:13px;margin-top:3px;">Review void requests and any linked returns or refunds before taking action.</span>
  </div>
  <a href="{{ route('ra.financial.void-readiness') }}" style="display:inline-block;background:#2583eb;color:#fff;font-weight:600;padding:10px 16px;border-radius:9px;text-decoration:none;">Open Sale Void Review</a>
</div>
@endif
<!-- RA_F22_FINANCIAL_NAV_LINK_END -->
</details>

@if($simpler)</details>@endif
@if(config('ra_financial.actions_enabled',false))
<script>
(function(){
 'use strict';
 function ready(){
  const root=document.getElementById('ra-financial-actions');
  if(!root)return;
  const notice=document.getElementById('ra-action-feedback');
  try{
   const saved=sessionStorage.getItem('ra-returns-feedback');
   if(saved){sessionStorage.removeItem('ra-returns-feedback');show(saved,'success');}
  }catch(e){}
  function show(message,type){notice.textContent=message;notice.className='ra-action-feedback '+(type==='success'?'ra-good':'ra-bad');notice.hidden=false;notice.scrollIntoView({behavior:'smooth',block:'nearest'});}
  function uuid(){
   if(!window.crypto || !window.crypto.getRandomValues)throw new Error('Secure browser required to create refund reference.');
   const bytes=new Uint8Array(16);window.crypto.getRandomValues(bytes);bytes[6]=(bytes[6]&15)|64;bytes[8]=(bytes[8]&63)|128;
   const h=Array.from(bytes,function(b){return b.toString(16).padStart(2,'0');}).join('');
   return h.slice(0,8)+'-'+h.slice(8,12)+'-'+h.slice(12,16)+'-'+h.slice(16,20)+'-'+h.slice(20);
  }
  root.querySelectorAll('input.r17-uuid').forEach(function(el){if(!el.value){try{el.value=uuid();}catch(e){show(e.message,'error');}}});
  root.querySelectorAll('form.ra-item-refund').forEach(function(form){
   const items=Array.from(form.querySelectorAll('[data-refund-line]'));
   const total=form.querySelector('input[name="amount"]');
   function pennies(value){const match=/^(\d+)(?:\.(\d{1,2}))?$/.exec(value);return match?Number(match[1])*100+Number((match[2]||'').padEnd(2,'0')):null;}
   function update(){let sum=0;for(const item of items){const value=pennies(item.value);if(value===null){total.value='';return;}sum+=value;}total.value=(sum/100).toFixed(2);}
   total.readOnly=true;
   items.forEach(function(item){item.addEventListener('input',update);});
   form.querySelector('[data-refund-full]').addEventListener('click',function(){items.forEach(function(item){item.value=item.max;});
    // A restocking fee stays with the shop, so take it off the last items.
    let over=items.reduce(function(sum,item){return sum+pennies(item.value);},0)-pennies(total.max);
    for(let i=items.length-1;i>=0&&over>0;i--){const cut=Math.min(over,pennies(items[i].value));items[i].value=((pennies(items[i].value)-cut)/100).toFixed(2);over-=cut;}
    update();});
   update();
  });
  if(!window.fetch || !window.FormData)return;
  root.querySelectorAll('form.r17-form').forEach(function(form){
   form.addEventListener('submit',async function(e){
    e.preventDefault();
    if(!form.reportValidity())return;
    if(form.classList.contains('ra-item-refund') && Number(form.querySelector('input[name="amount"]').value)<=0){show('Enter an amount for at least one returned item.','error');return;}
    if(!window.confirm('Confirm this action? This will save changes to live records.'))return;
    const key=form.querySelector('.r17-uuid');
    if(key && !key.value){try{key.value=uuid();}catch(err){show(err.message,'error');return;}}
    const button=form.querySelector('button[type="submit"]');
    button.disabled=true;
    const oldLabel=button.textContent;
    button.textContent='Saving…';
    try{
     const options={method:'POST',credentials:'same-origin',headers:{'Accept':'application/json','X-Requested-With':'XMLHttpRequest'},body:new FormData(form)};
     const response=await fetch(form.action,options);
     const contentType=response.headers.get('content-type')||'';
     if(!contentType.includes('application/json'))throw new Error('Server returned an unexpected page. Please refresh and try again.');
     const data=await response.json();
     if(!response.ok){
      let errors=data.errors?Object.values(data.errors).reduce(function(a,b){return a.concat(b);},[]).join('; '):'';
      throw new Error(errors||data.message||'Operation failed ('+response.status+')');
     }
     const messages={'refund-request':'Refund request saved.','complete':'Refund settlement recorded.','cancel':'Refund request cancelled.','disposition':'Return disposition saved.'};
     const action=form.action;let message='Return record saved successfully.';
     if(action.includes('refund-request'))message=data.replayed?'This refund request was already recorded.':messages['refund-request'];
     else if(action.includes('/complete'))message=messages.complete;
     else if(action.includes('/cancel'))message=messages.cancel;
     else if(action.includes('/disposition'))message=messages.disposition;
     try{sessionStorage.setItem('ra-returns-feedback',message);}catch(e){}
     window.location.reload();
    }catch(err){show(err.message||'Unable to save. Please retry.','error');}
    finally{button.disabled=false;button.textContent=oldLabel;}
   });
  });
 }
 if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',ready);else ready();
})();
</script>
@endif

{{-- FINANCIAL WORKFLOW CLEANUP 2026 --}}
<style>
/* Keep modifications local to the Returns page. */
#ra-financial-actions .ra-workflow-hint{background:#eff6ff;border:1px solid #bfdbfe;color:#1e40af;border-radius:10px;padding:12px 14px;margin:10px 0 16px;font-size:13px;line-height:1.5}
#ra-financial-actions .r17-form>label{display:block;grid-column:1/-1;margin-top:3px}
#ra-financial-actions .r17-form>button{min-height:40px}
#ra-financial-actions .r17-form input:focus,#ra-financial-actions .r17-form select:focus,#ra-financial-actions .r17-form textarea:focus{outline:2px solid #93c5fd;outline-offset:1px}
@media(max-width:720px){
 #ra-returns-page .table-wrap{overflow:visible!important;width:100%;max-width:100%}
 #ra-returns-page .table-wrap table.ra-responsive-table,#ra-returns-page .table-wrap table.ra-responsive-table tbody,#ra-returns-page .table-wrap table.ra-responsive-table tr,#ra-returns-page .table-wrap table.ra-responsive-table td{display:block!important;width:100%!important;min-width:0!important;box-sizing:border-box}
 #ra-returns-page .table-wrap table.ra-responsive-table thead{display:none!important}
 #ra-returns-page .table-wrap table.ra-responsive-table tr{border:1px solid #e2e8f0;border-radius:9px;background:#fff;margin:10px 0;padding:6px 10px}
 #ra-returns-page .table-wrap table.ra-responsive-table td{border:0!important;padding:8px 4px!important;white-space:normal!important;overflow-wrap:anywhere;display:flex!important;gap:12px;justify-content:space-between;text-align:right!important}
 #ra-returns-page .table-wrap table.ra-responsive-table td::before{content:attr(data-ra-label);color:#64748b;font-weight:600;min-width:90px;max-width:50%;text-align:left}
 #ra-returns-page .table-wrap table.ra-responsive-table td[colspan]{display:block!important;text-align:left!important}
 #ra-returns-page .table-wrap table.ra-responsive-table td[colspan]::before{display:none}
}
</style>
<script>
(function(){
 function revealTarget(){
  if(!window.location.hash)return;
  var target=document.getElementById(window.location.hash.slice(1));
  if(!target)return;
  var node=target;
  while(node){if(node.tagName==='DETAILS')node.open=true;node=node.parentElement;}
 }
 window.addEventListener('hashchange',revealTarget);
 function apply(){
  revealTarget();
  document.querySelectorAll('#ra-returns-page a[href^="#"]').forEach(function(link){
   link.addEventListener('click',function(){
    var target=document.getElementById(link.getAttribute('href').slice(1));
    if(target && target.tagName==='DETAILS')target.open=true;
   });
  });
  document.querySelectorAll('#ra-returns-page .table-wrap table').forEach(function(table){
   if(table.classList.contains('ra-responsive-table'))return;
   var headings=Array.from(table.querySelectorAll('thead th')).map(function(h){return h.textContent.trim();});
   if(!headings.length)return;
   table.querySelectorAll('tbody tr').forEach(function(tr){
    Array.from(tr.querySelectorAll('td')).forEach(function(td,i){if(!td.hasAttribute('colspan'))td.setAttribute('data-ra-label',headings[i]||'Detail');});
   });
   table.classList.add('ra-responsive-table');
  });
 }
 if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',apply);else apply();
})();
</script>
</div>
@endsection
