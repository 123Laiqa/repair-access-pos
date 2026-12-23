@extends('ra.layout')
@section('title', 'Repeat bills')
@section('topbar', 'Repeat bills')
@section('content')
@include('ra.customer-tools._style')
@php $m = fn ($p) => '£'.number_format($p / 100, 2); $d = fn ($x) => \Carbon\Carbon::parse($x)->format('j M Y'); $R = \App\Services\Customers\RaRepeatBills::class; @endphp
<div class="pagehead"><div><div class="eyebrow">Sales</div><h1>Repeat bills</h1><p class="sub">Nobody is charged by itself. When a bill is due, take the payment here.</p></div>@if($manage)<div class="actions"><a class="btn" href="{{ route('ra.repeat-bills.new') }}">New repeat bill</a></div>@endif</div>
@include('ra.customer-tools._msg')
<div class="card"><h2>Due now @if($due->isNotEmpty())<span class="badge warn">{{ $due->count() }}</span>@endif</h2>
@forelse($due as $x)<div class="ct-row"><div><b>{{ $x->customer }}</b><span class="tiny">{{ $x->name }}</span></div><div class="tiny">Due {{ $d($x->due_on) }}{{ count($branches) > 1 ? ' · '.$branches[$x->ra_branch_id] : '' }}</div><div class="ct-num">{{ $m($x->total_pence) }}</div>
<div class="actions"><form method="POST" action="{{ route('ra.repeat-bills.take', $x->id) }}">@csrf<button class="btn small">Take payment</button></form>@if($manage)<form method="POST" action="{{ route('ra.repeat-bills.skip', $x->id) }}" onsubmit="return confirm('Skip this bill this time?')">@csrf<button class="btn light small">Skip</button></form>@endif</div></div>
@empty<p>Nothing is due.</p>@endforelse</div>
<div class="card"><h2>All repeat bills</h2>
@forelse($bills as $b)<div class="ct-row"><div><b>{{ $b->customer }}</b><span class="tiny">{{ $b->name }}</span></div><div class="tiny">{{ $R::EVERY[$b->every] }} · {{ $b->active ? 'Next '.$d($b->next_on) : 'Stopped' }}{{ $b->ends_on ? ' · Until '.$d($b->ends_on) : '' }}</div><div class="ct-num">{{ $m($b->total_pence) }}</div>
<div class="actions">@if($manage)<form method="POST" action="{{ route('ra.repeat-bills.active', $b->id) }}">@csrf<input type="hidden" name="on" value="{{ $b->active ? 0 : 1 }}"><button class="btn light small">{{ $b->active ? 'Stop' : 'Start again' }}</button></form>@endif</div></div>
@empty<p>None yet.{{ $manage ? ' Add one for a service plan, rental or support contract.' : '' }}</p>@endforelse
<div class="pagination">{{ $bills->links() }}</div></div>
@if($past->isNotEmpty())<div class="card"><h2>Finished</h2>@foreach($past as $x)<div class="ct-row"><div><b>{{ $x->customer }}</b><span class="tiny">{{ $x->name }}</span></div><div class="tiny">Due {{ $d($x->due_on) }}</div><div class="ct-num">{{ $m($x->total_pence) }}</div><div>@if($x->ra_sale_id)<a href="{{ route('ra.invoices.show', $x->ra_sale_id) }}">Sold: see sale</a>@else<span class="tiny">Skipped</span>@endif</div></div>@endforeach</div>@endif
@endsection
