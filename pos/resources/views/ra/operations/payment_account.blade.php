@extends('ra.layout')
@section('title','Payments & balance')
@section('topbar','Retail payments and balance')
@section('content')
@include('ra.operations.partials.retail_nav', ['active'=>'sales'])
@php
 $reference='RA-'.str_pad((string)$sale->id,6,'0',STR_PAD_LEFT);
 $methods=['cash'=>'Cash','card_recorded'=>'Card — recorded','bank_transfer_recorded'=>'Bank transfer — recorded'];
@endphp
<div class="pagehead"><div><div class="eyebrow">{{ $reference }}</div><h1>Payments &amp; balance</h1><p class="sub">Record money received against this sale and review its goods credits and refunds.</p></div><div class="actions"><a href="{{ route('ra.invoices.index',['mode'=>'accounts']) }}" class="btn soft">Find another payment account</a><a href="{{ route('ra.sales.show',$sale->id) }}" class="btn soft">Original invoice / receipt</a><a href="{{ route('ra.invoices.show',$sale->id) }}" class="btn soft">Invoice details</a><a href="{{ route('ra.returns.index',['receipt'=>$reference]) }}" class="btn soft">Returns &amp; refunds</a></div></div>
<div class="retail-stats" aria-label="Current account balance">
<div class="retail-stat"><span>Balance due</span><strong>£{{ number_format($summary['balance_due_pence']/100,2) }}</strong><span>Still owed by the customer</span></div>
<div class="retail-stat"><span>Refund due</span><strong>£{{ number_format($summary['refund_due_pence']/100,2) }}</strong><span>Review the return before recording money refunded</span></div>
<div class="retail-stat"><span>Pending refund requests</span><strong>£{{ number_format($summary['pending_refund_pence']/100,2) }}</strong><span>Requested, not yet recorded as paid</span></div>
</div>
<details class="retail-details"><summary>How this balance is calculated</summary>
<div class="form-grid">
<div class="stat"><div class="label">Original sale</div><strong>£{{ number_format($summary['gross_pence']/100,2) }}</strong></div>
<div class="stat"><div class="label">Payments recorded</div><strong>£{{ number_format($summary['paid_pence']/100,2) }}</strong></div>
<div class="stat"><div class="label">Goods credited</div><strong>£{{ number_format($summary['credited_pence']/100,2) }}</strong></div>
<div class="stat"><div class="label">Refunds recorded</div><strong>£{{ number_format($summary['refunded_pence']/100,2) }}</strong></div>
</div><p>Goods credits reduce the invoice value. Money refunds are recorded separately after they are paid. Card and bank entries are staff-recorded payments, not processor or bank settlement confirmations. The original invoice keeps its details from the time of sale.</p>
</details>

@if($summary['balance_due_pence']>0)
<div class="card"><h2>Record a payment received</h2>
@if(config('ra_financial.actions_enabled'))
<p>Enter the money already received. You can record part of the balance or use more than one method. Only cash overpayment can be returned as change.</p>
<form method="POST" action="{{ route('ra.payment-accounts.payments.store',$sale->id) }}" id="ra-account-payment-form">@csrf
<input type="hidden" name="payment_token" value="{{ old('payment_token',$paymentToken) }}">
<label class="check-row"><input type="checkbox" name="confirmed_received" value="1" required @checked(old('confirmed_received'))> I confirm these payments have already been received.</label>
<div id="ra-account-tenders"></div><button type="button" class="btn soft small" id="ra-account-add-tender">＋ Add payment</button>
<div class="form-grid" aria-live="polite" style="margin:16px 0"><div><span class="tiny">Applied to balance</span><div id="ra-account-applied">£0.00</div></div><div><span class="tiny">Balance after payment</span><div id="ra-account-remaining">£{{ number_format($summary['balance_due_pence']/100,2) }}</div></div><div><span class="tiny">Cash change</span><div id="ra-account-change">£0.00</div></div></div>
<p class="tiny" id="ra-account-warning" role="status"></p><button class="btn" type="submit">Record payment received</button><p class="tiny">This records an existing payment. It does not take a card payment or transfer money.</p>
</form>
@else
<p>Payment recording is currently disabled. Ask the shop owner to review the financial action setting.</p>
@endif
</div>
@elseif($summary['refund_due_pence']>0)
<div class="notice">A refund is due. An owner or manager can review the approved return and record the refund once it has been paid. Available for a new refund request: <strong>£{{ number_format($summary['available_refund_pence']/100,2) }}</strong>.</div>
@else
<div class="notice">No balance or money refund is due on the current recorded account.</div>
@endif

<details class="retail-details"><summary>Payment records ({{ $summary['events']->count() }})</summary><div class="table-wrap"><table><thead><tr><th>Record</th><th>Recorded at</th><th>Received</th><th>Applied</th><th>Cash change</th></tr></thead><tbody>
@forelse($summary['events'] as $paymentEvent)<tr><td><a href="{{ route('ra.payment-events.show',$paymentEvent->id) }}">{{ $paymentEvent->document['document_number'] }}</a><div class="tiny">{{ $paymentEvent->event_kind==='checkout' ? 'At checkout' : 'Later payment' }}</div></td><td>{{ $paymentEvent->received_at }}</td><td>£{{ number_format($paymentEvent->received_pence/100,2) }}</td><td>£{{ number_format($paymentEvent->applied_pence/100,2) }}</td><td>£{{ number_format($paymentEvent->change_pence/100,2) }}</td></tr>
@empty<tr><td colspan="5">No payment records.</td></tr>@endforelse
</tbody></table></div></details>

<details class="retail-details"><summary>Goods credits ({{ $summary['credits']->count() }})</summary><p class="tiny">Each credit records the returned goods. Its amount may reduce an unpaid balance, create a refund due, or do both.</p><div class="table-wrap"><table><thead><tr><th>Credit</th><th>Issued</th><th>Return</th><th>Amount</th></tr></thead><tbody>
@forelse($summary['credits'] as $accountCredit)<tr><td><a href="{{ route('ra.account-credits.show',$accountCredit->id) }}">{{ $accountCredit->document['document_number'] }}</a></td><td>{{ $accountCredit->issued_at }}</td><td>#{{ $accountCredit->ra_sale_return_id }}</td><td>£{{ number_format($accountCredit->total_pence/100,2) }}</td></tr>@empty<tr><td colspan="4">No goods credits issued.</td></tr>@endforelse
</tbody></table></div></details>

<details class="retail-details"><summary>Money refunds ({{ $summary['refunds']->count() }})</summary><div class="table-wrap"><table><thead><tr><th>Refund</th><th>Method</th><th>Amount</th><th>Status</th><th>Recorded completion</th></tr></thead><tbody>
@forelse($summary['refunds'] as $accountRefund)<tr><td>#{{ $accountRefund->id }}</td><td>{{ $methods[$accountRefund->method] ?? $accountRefund->method }}</td><td>£{{ number_format($accountRefund->amount_pence/100,2) }}</td><td>{{ ucfirst($accountRefund->status) }}</td><td>{{ $accountRefund->completed_at ?: 'Not recorded' }}@if($accountRefund->settlement_reference)<div class="tiny">{{ $accountRefund->settlement_reference }}</div>@endif</td></tr>@empty<tr><td colspan="5">No money refunds requested or recorded.</td></tr>@endforelse
</tbody></table></div></details>

@if($summary['balance_due_pence']>0 && config('ra_financial.actions_enabled'))
<template id="ra-account-tender-template"><div class="ra-account-tender-row form-grid" style="margin:12px 0">
<div class="field"><label for="ra-account-method-__INDEX__">Method</label><select name="tenders[__INDEX__][method]" id="ra-account-method-__INDEX__" class="ra-account-method"><option value="cash">Cash</option><option value="card_recorded">Card — recorded</option><option value="bank_transfer_recorded">Bank transfer — recorded</option></select></div>
<div class="field"><label for="ra-account-amount-__INDEX__">Amount received (£)</label><input name="tenders[__INDEX__][amount]" id="ra-account-amount-__INDEX__" class="ra-account-amount" inputmode="decimal" pattern="[0-9]{1,8}(\.[0-9]{1,2})?" placeholder="0.00"></div>
<div class="field"><label for="ra-account-reference-__INDEX__">Reference (optional)</label><input name="tenders[__INDEX__][reference]" id="ra-account-reference-__INDEX__" class="ra-account-reference" maxlength="160" placeholder="Payment reference"></div>
<div class="field"><label>&nbsp;</label><button class="btn soft small ra-account-remove" type="button">Remove payment</button></div></div></template>
<script>
(()=>{
 const target=document.getElementById('ra-account-tenders');
 const template=document.getElementById('ra-account-tender-template').innerHTML;
 const due=@json($summary['balance_due_pence']);
 const saved=@json(is_array(old('tenders')) ? array_values(old('tenders')) : []);
 let sequence=0;
 const money=value=>'£'+(value/100).toFixed(2);
 function pence(value){const text=String(value).trim();if(!/^\d{1,8}(\.\d{1,2})?$/.test(text))return text===''?0:null;const parts=text.split('.');return Number(parts[0])*100+Number((parts[1]||'').padEnd(2,'0'));}
 function calculate(){let cash=0,other=0,invalid=false;target.querySelectorAll('.ra-account-tender-row').forEach(row=>{const value=pence(row.querySelector('.ra-account-amount').value);if(value===null){invalid=true;return;}if(row.querySelector('.ra-account-method').value==='cash')cash+=value;else other+=value;});const total=cash+other;document.getElementById('ra-account-applied').textContent=money(Math.min(total,due));document.getElementById('ra-account-remaining').textContent=money(Math.max(0,due-total));document.getElementById('ra-account-change').textContent=money(Math.min(cash,Math.max(0,total-due)));document.getElementById('ra-account-warning').textContent=invalid?'Enter amounts in pounds with up to two decimal places.':other>due?'Card and bank amounts exceed the balance. Correct these amounts before recording.':'The server checks the latest balance before recording this payment.';}
 function add(rowData={}){if(target.children.length>=10)return;if(!rowData||typeof rowData!=='object')rowData={};const wrapper=document.createElement('div');wrapper.innerHTML=template.replaceAll('__INDEX__',sequence++);const row=wrapper.firstElementChild;row.querySelector('.ra-account-method').value=rowData.method||'cash';row.querySelector('.ra-account-amount').value=rowData.amount||'';row.querySelector('.ra-account-reference').value=rowData.reference||'';row.querySelector('.ra-account-remove').addEventListener('click',()=>{row.remove();calculate();});row.querySelectorAll('input,select').forEach(el=>{el.addEventListener('input',calculate);el.addEventListener('change',calculate);});target.appendChild(row);calculate();}
 document.getElementById('ra-account-add-tender').addEventListener('click',()=>add());if(saved.length)saved.forEach(add);else add();
})();
</script>
@endif
@endsection
