@extends('ra.layout')
@section('title','Marketing plans')
@section('topbar','Marketing Studio')
@section('content')
@php $gbp = fn($p) => $p === null ? 'Not set' : '£'.number_format(((int) $p)/100, 2); @endphp
<div class="page-head"><div><div class="eyebrow">SUPER ADMIN</div><h1>Marketing plans</h1>
<p class="muted">Set the plans shops can pick. A plan with no price shows “Price to be confirmed” and can’t be chosen. Choosing a plan never charges a shop: mark it subscribed here once payment is arranged.</p></div>
<a class="btn light" href="{{ route('ra.admin.marketing') }}">← Back to Marketing Studio</a></div>
@if(session('message'))<div class="alert success">{{ session('message') }}</div>@endif
@if($errors->any())<div class="alert danger">{{ $errors->first() }}</div>@endif
<div class="card"><h2>Shops asking for a plan</h2>
@if($requests->isEmpty())<p class="muted">None yet.</p>@else
<table class="table"><thead><tr><th>Shop</th><th>Plan</th><th>Price</th><th>Status</th><th></th></tr></thead><tbody>
@foreach($requests as $q)<tr><td>{{ $q->shop }}</td><td>{{ $q->plan }}</td><td>{{ $gbp($q->price_pence) }}</td><td>{{ ucfirst($q->status) }}</td>
<td>@if($pay = $due->get($q->id))<a class="btn light small" href="{{ route('ra.admin.billing.bank', ['find' => $pay->reference]) }}">Waiting for bank transfer {{ $pay->reference }}</a> @elseif($q->status === 'requested')<form method="POST" action="{{ route('ra.admin.marketing.plans.decide', $q->id) }}" style="display:inline">@csrf<input type="hidden" name="status" value="subscribed"><button class="btn primary small">Mark subscribed</button></form>@endif
<form method="POST" action="{{ route('ra.admin.marketing.plans.decide', $q->id) }}" style="display:inline">@csrf<input type="hidden" name="status" value="cancelled"><button class="btn light small">Cancel</button></form></td></tr>@endforeach
</tbody></table>@endif</div>
@foreach($plans->concat([null]) as $p)
<div class="card"><h2>{{ $p ? $p->name : 'Add a plan' }}</h2>
<form method="POST" action="{{ route('ra.admin.marketing.plans.save') }}">@csrf
@if($p)<input type="hidden" name="id" value="{{ $p->id }}">@endif
<label>Name <input name="name" maxlength="80" required value="{{ $p->name ?? '' }}"></label>
<label>Service (plans with the same service are shown together) <input name="service" maxlength="80" value="{{ $p->service ?? '' }}"></label>
<label>Delivery (AI, Human or AI + Human) <input name="delivery" maxlength="20" value="{{ $p->delivery ?? '' }}"></label>
<label>Price a month (£, leave empty if not decided) <input name="price" inputmode="decimal" value="{{ $p && $p->price_pence !== null ? number_format($p->price_pence / 100, 2, '.', '') : '' }}"></label>
<label>Summary <input name="summary" maxlength="255" value="{{ $p->summary ?? '' }}"></label>
<label>What's included (one per line) <textarea name="features" rows="4">{{ $p->features ?? '' }}</textarea></label>
<label>Order <input name="sort" type="number" min="0" max="999" value="{{ $p->sort ?? 0 }}"></label>
<label><input type="hidden" name="active" value="0"><input type="checkbox" name="active" value="1" @checked(!$p || $p->active)> Shown to shops</label>
<p><button class="btn primary">Save</button></p>
</form></div>
@endforeach
@endsection
