@extends('ra.layout')
@section('title','Credit accounts')
@section('topbar','Credit accounts')
@section('content')
@include('ra.operations.partials.retail_nav', ['active' => ''])
@php $m = fn ($p) => '£'.number_format($p / 100, 2); @endphp
<div class="pagehead"><div><div class="eyebrow">Trade credit</div><h1>Credit accounts</h1><p class="sub">Customers you let buy now and pay later. At checkout choose <strong>On account (trade credit)</strong> and the customer; the sale is due by their payment terms.</p></div>
<div class="actions">@if($canManage)<a class="btn soft" href="{{ route('ra.credit-accounts.aged') }}">Aged debt</a> <a class="btn soft" href="{{ route('ra.credit-accounts.ledger') }}">Sales ledger</a> @endif<a class="btn soft" href="{{ route('ra.checkout') }}">Back to checkout</a></div></div>
@if(session('message'))<div class="alert success">{{ session('message') }}</div>@endif
@if($errors->any())<div class="alert error">{{ $errors->first() }}</div>@endif
<div class="retail-stats" aria-label="Totals">
<div class="retail-stat"><span>Owed to you</span><strong>{{ $m($totals['owed']) }}</strong><span>Across {{ $accounts->count() }} {{ \Illuminate\Support\Str::plural('account', $accounts->count()) }}</span></div>
<div class="retail-stat"><span>Overdue</span><strong>{{ $m($totals['overdue']) }}</strong><span>Past the due date</span></div>
</div>
<div class="card"><h2>Accounts</h2>
@if($accounts->isEmpty())<p>No credit accounts yet.@if($canManage) Open one below.@endif</p>@else
<div class="table-wrap"><table class="table"><thead><tr><th>Customer</th><th>Terms</th><th>Limit</th><th>Owed</th><th>Current</th><th>1–30 days late</th><th>31–60 days late</th><th>Over 60 days late</th><th>Status</th><th></th></tr></thead><tbody>
@foreach($accounts as $a)
<tr><td>{{ $a->name }}<div class="tiny">{{ $a->phone }}</div></td><td>{{ $a->terms_days }} days</td><td>{{ $a->limit_pence === null ? 'No limit' : $m($a->limit_pence) }}</td><td><strong>{{ $m($a->owed_pence) }}</strong></td>
<td>{{ $m($a->ageing['current']) }}</td><td>{{ $m($a->ageing['1_30']) }}</td><td>{{ $m($a->ageing['31_60']) }}</td><td>{{ $m($a->ageing['60_plus']) }}</td>
<td>@if(!$a->enabled)<span class="badge">Paused</span>@elseif($a->overdue_pence > 0)<span class="badge warn">Overdue</span>@else<span class="badge ok">OK</span>@endif</td>
<td><a class="btn soft small" href="{{ route('ra.credit-accounts.show', $a->ra_customer_id) }}">Open</a></td></tr>
@endforeach
</tbody></table></div>@endif
</div>
@if($canManage)
<div class="card"><h2>Open a credit account</h2>
<form method="POST" action="{{ route('ra.credit-accounts.store') }}">@csrf
<div class="form-grid">
<div class="field"><label for="ca-customer">Customer *</label><select id="ca-customer" name="customer_id" required><option value="">Select customer</option>@foreach($customers as $c)<option value="{{ $c->id }}" @selected((string) old('customer_id') === (string) $c->id)>{{ $c->name }} — {{ $c->phone }}</option>@endforeach</select></div>
<div class="field"><label for="ca-terms">Payment terms *</label><select id="ca-terms" name="terms_days">@foreach($terms as $t)<option value="{{ $t }}" @selected((int) old('terms_days', 30) === $t)>{{ $t }} days</option>@endforeach</select></div>
<div class="field"><label for="ca-limit">Credit limit (£)</label><input id="ca-limit" name="limit" inputmode="decimal" pattern="[0-9]{1,8}(\.[0-9]{1,2})?" value="{{ old('limit') }}" placeholder="Leave empty for no limit"></div>
<div class="field"><label for="ca-note">Note</label><input id="ca-note" name="note" maxlength="300" value="{{ old('note') }}"></div>
</div>
<label class="check-row"><input type="checkbox" name="block_when_overdue" value="1" checked> Stop new sales on account while anything is overdue</label>
<button class="btn" type="submit">Open account</button>
</form></div>
@endif
@endsection
