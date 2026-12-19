@extends('ra.layout')
@section('title','Credit account')
@section('topbar','Credit account')
@section('content')
@include('ra.operations.partials.retail_nav', ['active' => ''])
@php $m = fn ($p) => '£'.number_format($p / 100, 2); $methods = ['cash' => 'Cash', 'card_recorded' => 'Card — recorded', 'bank_transfer_recorded' => 'Bank transfer — recorded']; @endphp
<div class="pagehead"><div><div class="eyebrow">Credit account</div><h1>{{ $customer->name }}</h1><p class="sub">{{ $account->terms_days }}-day terms · {{ $account->limit_pence === null ? 'no credit limit' : 'limit '.$m($account->limit_pence) }}@if(!$account->enabled) · <strong>paused</strong>@endif</p></div>
<div class="actions"><a class="btn soft" href="{{ route('ra.credit-accounts.statement', $customer->id) }}" target="_blank" rel="noopener">Print statement</a><a class="btn soft" href="{{ route('ra.credit-accounts.index') }}">All accounts</a></div></div>
@if(session('message'))<div class="alert success">{{ session('message') }}</div>@endif
@if($errors->any())<div class="alert error">{{ $errors->first() }}</div>@endif
<div class="retail-stats">
<div class="retail-stat"><span>Owed</span><strong>{{ $m($position['owed_pence']) }}</strong></div>
<div class="retail-stat"><span>Overdue</span><strong>{{ $m($position['overdue_pence']) }}</strong></div>
<div class="retail-stat"><span>Credit left</span><strong>{{ $account->limit_pence === null ? 'No limit' : $m(max(0, $account->limit_pence - $position['owed_pence'])) }}</strong></div>
</div>
<div class="card"><h2>Invoices</h2>
@if($invoices->isEmpty())<p>Nothing sold on account yet.</p>@else
<div class="table-wrap"><table class="table"><thead><tr><th>Sale</th><th>Date</th><th>Due</th><th>Total</th><th>Paid</th><th>Returns</th><th>Owed</th><th></th></tr></thead><tbody>
@foreach($invoices as $i)
<tr><td><a href="{{ route('ra.sales.show', $i->ra_sale_id) }}">#{{ $i->ra_sale_id }}</a></td><td>{{ \Carbon\Carbon::parse($i->issued_at)->format('j M Y') }}</td>
<td>{{ \Carbon\Carbon::parse($i->due_on)->format('j M Y') }}@if($i->overdue) <span class="badge warn">{{ $i->days_overdue }} {{ \Illuminate\Support\Str::plural('day', $i->days_overdue) }} late</span>@endif</td>
<td>{{ $m($i->total_pence) }}</td><td>{{ $m($i->paid_pence) }}</td><td>{{ $m($i->credited_pence) }}</td><td><strong>{{ $m($i->balance_pence) }}</strong></td>
<td><a class="btn soft small" href="{{ route('ra.payment-accounts.show', $i->ra_sale_id) }}">Payments</a></td></tr>
@endforeach
</tbody></table></div>@endif
</div>
@if($position['owed_pence'] > 0)
<div class="card"><h2>Record a payment received</h2>
@if($recording)
<p>Enter money the customer has already paid. It is used to pay the oldest invoices first. This records a payment; it does not take a card payment or move money.</p>
<form method="POST" action="{{ route('ra.credit-accounts.payments', $customer->id) }}">@csrf
<input type="hidden" name="payment_token" value="{{ old('payment_token', $paymentToken) }}">
<div class="form-grid">
<div class="field"><label for="cr-amount">Amount (£) *</label><input id="cr-amount" name="amount" inputmode="decimal" pattern="[0-9]{1,8}(\.[0-9]{1,2})?" required value="{{ old('amount', number_format($position['owed_pence'] / 100, 2, '.', '')) }}"></div>
<div class="field"><label for="cr-method">Paid by *</label><select id="cr-method" name="method">@foreach($methods as $k => $l)<option value="{{ $k }}" @selected(old('method', 'bank_transfer_recorded') === $k)>{{ $l }}</option>@endforeach</select></div>
<div class="field"><label for="cr-ref">Reference</label><input id="cr-ref" name="reference" maxlength="160" value="{{ old('reference') }}"></div>
</div>
<label class="check-row"><input type="checkbox" name="confirmed_received" value="1" required> I confirm this payment has already been received.</label>
<button class="btn" type="submit">Record payment</button>
</form>
@else<p>Payment recording is currently disabled. Ask the shop owner to review the financial action setting.</p>@endif
</div>
@endif
@if($receipts->isNotEmpty())
<div class="card"><h2>Payments received</h2><div class="table-wrap"><table class="table"><thead><tr><th>Date</th><th>Amount</th><th>Method</th><th>Reference</th><th>Paid off</th></tr></thead><tbody>
@foreach($receipts as $rc)
<tr><td>{{ \Carbon\Carbon::parse($rc->created_at)->format('j M Y H:i') }}</td><td>{{ $m($rc->amount_pence) }}</td><td>{{ $methods[$rc->method] ?? $rc->method }}</td><td>{{ $rc->reference }}</td>
<td>@foreach(json_decode($rc->allocations, true) ?: [] as $al)#{{ $al['sale_id'] }}: {{ $m($al['amount_pence']) }}@if(!$loop->last), @endif @endforeach</td></tr>
@endforeach
</tbody></table></div></div>
@endif
@if($canManage)
<div class="card"><h2>Account settings</h2>
<form method="POST" action="{{ route('ra.credit-accounts.update', $customer->id) }}">@csrf
<div class="form-grid">
<div class="field"><label for="cs-terms">Payment terms</label><select id="cs-terms" name="terms_days">@foreach($terms as $t)<option value="{{ $t }}" @selected((int) $account->terms_days === $t)>{{ $t }} days</option>@endforeach</select><small class="field-help">New sales use the new terms; existing invoices keep their due dates.</small></div>
<div class="field"><label for="cs-limit">Credit limit (£)</label><input id="cs-limit" name="limit" inputmode="decimal" pattern="[0-9]{1,8}(\.[0-9]{1,2})?" value="{{ $account->limit_pence === null ? '' : number_format($account->limit_pence / 100, 2, '.', '') }}" placeholder="Leave empty for no limit"></div>
<div class="field"><label for="cs-note">Note</label><input id="cs-note" name="note" maxlength="300" value="{{ $account->note }}"></div>
</div>
<label class="check-row"><input type="checkbox" name="block_when_overdue" value="1" @checked($account->block_when_overdue)> Stop new sales on account while anything is overdue</label>
<label class="check-row"><input type="checkbox" name="enabled" value="1" @checked($account->enabled)> Account open for new sales on account</label>
<button class="btn" type="submit">Save settings</button>
</form></div>
@endif
@endsection
