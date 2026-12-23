@extends('ra.layout')
@section('title', 'Payment methods')
@section('topbar', 'Payment methods')
@section('content')
@include('ra.customer-tools._style')
@php $kinds = \App\Services\Customers\RaPayMethods::COUNTS_AS; @endphp
<div class="pagehead"><div><div class="eyebrow">Sales</div><h1>Payment methods</h1><p class="sub">Add your own ways to pay, such as a finance company or a second card machine. The till only records them: take the payment first.</p></div><div class="actions"><a class="btn soft" href="{{ route('ra.invoices.index') }}">Sales</a></div></div>
@include('ra.customer-tools._msg')
<div class="card"><h2>Always on the till</h2><p>Cash, card and bank transfer.</p></div>
<div class="card"><h2>Your own</h2>
@forelse($methods as $m)<form method="POST" action="{{ route('ra.payment-methods.update', $m->id) }}" class="ct-f" style="padding:12px 0;border-top:1px solid var(--stroke)">@csrf
<div class="field"><label for="m-{{ $m->id }}">Name</label><input id="m-{{ $m->id }}" name="name" maxlength="40" required value="{{ $m->name }}"></div>
<div class="field"><label for="k-{{ $m->id }}">Record it as</label><select id="k-{{ $m->id }}" name="counts_as">@foreach($kinds as $k => $l)<option value="{{ $k }}" @selected($m->counts_as === $k)>{{ $l }}</option>@endforeach</select></div>
<label class="check-row"><input type="checkbox" name="active" value="1" @checked($m->active)> On</label><button class="btn soft">Save</button><span class="tiny">{{ number_format($used[$m->id] ?? 0) }} {{ ($used[$m->id] ?? 0) == 1 ? 'payment' : 'payments' }}</span></form>
@empty<p>None yet.</p>@endforelse</div>
<div class="card"><h2>Add one</h2><form method="POST" action="{{ route('ra.payment-methods.save') }}" class="ct-f">@csrf
<div class="field"><label for="m-new">Name *</label><input id="m-new" name="name" maxlength="40" required value="{{ old('name') }}" placeholder="For example: Sample Finance"></div>
<div class="field"><label for="k-new">Record it as</label><select id="k-new" name="counts_as">@foreach($kinds as $k => $l)<option value="{{ $k }}" @selected(old('counts_as') === $k)>{{ $l }}</option>@endforeach</select></div><button class="btn">Add</button></form>
<p class="tiny" style="margin-top:12px">Your accounts and refunds treat it as that kind of payment. Its name shows on the sale and in your payment report.</p></div>
@endsection
