@extends('ra.layout')
@section('title', 'Store credit')
@section('topbar', 'Store credit')
@section('content')
@include('ra.customer-tools._style')
@php $names = ['credit' => 'Added', 'debit' => 'Taken off', 'redeem' => 'Spent', 'refund' => 'Given back', 'void' => 'Cancelled']; @endphp
<div class="pagehead"><div><div class="eyebrow">Store credit</div><h1>{{ $c->name }}</h1><p class="sub">{{ $c->phone ?: $c->email }}</p></div><div class="actions"><a class="btn soft" href="{{ route('ra.store-credit') }}">Everyone</a><a class="btn soft" href="{{ route('ra.checkout', ['customer_id' => $c->id]) }}">New sale</a></div></div>
@include('ra.customer-tools._msg')
<div class="ct-cards"><div><span>They can spend</span><b>£{{ number_format($balance / 100, 2) }}</b><small>At the till, choose Store credit</small></div></div>
@if($manage)<div class="card"><h2>Add or take off credit</h2><form method="POST" action="{{ route('ra.store-credit.change', $c->id) }}">@csrf<input type="hidden" name="key" value="{{ old('key', $key) }}">
<div class="form-grid"><div class="field"><label for="sc-w">What to do</label><select id="sc-w" name="way"><option value="add">Add credit</option><option value="take" @selected(old('way') === 'take')>Take credit off</option></select></div>
<div class="field"><label for="sc-a">Amount (£) *</label><input id="sc-a" name="amount" inputmode="decimal" required value="{{ old('amount') }}" placeholder="10.00"></div>
<div class="field"><label for="sc-n">Why? *</label><input id="sc-n" name="note" minlength="3" maxlength="200" required value="{{ old('note') }}" placeholder="For example: sorry for the delay"></div>
@if(count($branches) === 1)<input type="hidden" name="branch_id" value="{{ $branches->keys()->first() }}">@else<div class="field"><label for="sc-b">Branch</label><select id="sc-b" name="branch_id">@foreach($branches as $id => $n)<option value="{{ $id }}" @selected((string) old('branch_id') === (string) $id)>{{ $n }}</option>@endforeach</select></div>@endif</div>
<button class="btn">Save</button></form></div>@endif
<div class="card"><h2>History</h2>
@forelse($entries as $e)<div class="ct-row"><div><b>{{ $names[$e->type] ?? ucfirst($e->type) }}</b><span class="tiny">{{ $e->note }}@if($e->ra_sale_id) <a href="{{ route('ra.invoices.show', $e->ra_sale_id) }}">Sale RA-{{ str_pad((string) $e->ra_sale_id, 6, '0', STR_PAD_LEFT) }}</a>@endif</span></div><div class="tiny">{{ \Carbon\Carbon::parse($e->created_at)->timezone('Europe/London')->format('j M Y, H:i') }}{{ $e->by_name ? ' · '.$e->by_name : '' }}</div><div class="ct-num">{{ $e->amount_pence < 0 ? '−' : '+' }}£{{ number_format(abs($e->amount_pence) / 100, 2) }}</div><div class="tiny ct-num">Left: £{{ number_format($e->balance_after_pence / 100, 2) }}</div></div>
@empty<p>Nothing yet.</p>@endforelse
<div class="pagination">{{ $entries->links() }}</div></div>
@endsection
