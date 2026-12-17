@extends('ra.layout')
@section('title', 'Business Growth Centre')
@section('topbar', 'Business Growth Centre')
@section('content')
<style>.gc-svc{border:1px solid var(--stroke,#d6e0ea);border-radius:14px;padding:16px;background:#fff;margin-bottom:12px}.gc-modes{display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:10px;margin-top:10px}
.gc-mode{border:1px solid #d6e0ea;border-radius:12px;padding:12px;display:flex;gap:10px;cursor:pointer}.gc-mode:has(input:checked){border-color:#12568d;background:#f3f8ff}.gc-mode small{display:block;color:#4c5e6b}.gc-price{font-weight:800}</style>
<div class="pagehead"><div><div class="eyebrow">Soft Access</div><h1>Business Growth Centre</h1><p class="sub">Choose a management plan for each service. You can pick a different plan for each one, and ask for a person at any time.</p></div></div>
@if(session('message'))<div class="notice">{{ session('message') }}</div>@endif
@if(request('paid'))<div class="notice">Thanks — we’re confirming your payment with the card processor. Your agreement shows “active” once it is confirmed.</div>@endif
@if($errors->any())<div class="notice error" role="alert">{{ $errors->first() }}</div>@endif
<div class="grid" style="margin-bottom:14px">@foreach(\App\Services\RaGrowthCentre::MODES as $k => $l)<div class="stat"><div class="label">{{ $l }}</div><span class="hint">{{ \App\Services\RaGrowthCentre::MODE_TEXT[$k] }}</span></div>@endforeach</div>
<nav class="tabs" aria-label="Service types" style="display:flex;gap:8px;margin-bottom:12px">
<a class="btn {{ $tab === null ? '' : 'light' }} small" href="{{ route('ra.growth') }}" @if($tab === null) aria-current="page" @endif>All</a>
@foreach(\App\Services\RaGrowthCentre::TABS as $k => $t)@if(($tabCounts[$k] ?? 0) > 0 || $tab === $k)
<a class="btn {{ $tab === $k ? '' : 'light' }} small" href="{{ route('ra.growth', ['tab' => $k]) }}" @if($tab === $k) aria-current="page" @endif>{{ $t['label'] }}</a>
@endif @endforeach</nav>
@if($services->isEmpty())<div class="card"><p>No services are available yet.</p></div>@else
<form method="POST" action="{{ route('ra.growth.review') }}">@csrf
@foreach($services as $s)
<section class="gc-svc" aria-labelledby="svc-{{ $s->key }}"><h2 id="svc-{{ $s->key }}">{{ $s->name }}</h2><p>{{ $s->description }}</p>
<div class="gc-modes" role="radiogroup" aria-label="Plan for {{ $s->name }}">
<label class="gc-mode"><input type="radio" name="selection[{{ $s->key }}]" value="none" checked><span><b>Not now</b></span></label>
@foreach($s->offers as $mode => $o)
<label class="gc-mode"><input type="radio" name="selection[{{ $s->key }}]" value="{{ $mode }}"><span><b>{{ \App\Services\RaGrowthCentre::MODES[$mode] }}</b>
<span class="gc-price">{{ $o && $o->price_pence !== null ? '£' . number_format($o->price_pence / 100, 2) . ' / month' : 'Quote' }}</span>@if($o && $o->ra_shop_id)<small>Your offer</small>@endif
@if($o?->inclusions)<small>{{ $o->inclusions }}</small>@endif @if($o?->frequency)<small>{{ $o->frequency }}</small>@endif @if($o?->limits)<small>Limits: {{ $o->limits }}</small>@endif
@if($o?->turnaround)<small>Turnaround: {{ $o->turnaround }}</small>@endif @if($o?->approvals)<small>Needs your approval: {{ $o->approvals }}</small>@endif</span></label>
@endforeach
</div></section>
@endforeach
<button class="btn">Review selection</button></form>
@endif
<div class="card" style="margin-top:16px"><h2>Your agreements</h2><div class="table-wrap"><table><thead><tr><th>Date</th><th>Services</th><th>Monthly</th><th>Status</th></tr></thead><tbody>
@forelse($agreements as $a)<tr><td>{{ \Illuminate\Support\Carbon::parse($a->accepted_at)->setTimezone('Europe/London')->format('d M Y') }}</td>
<td>{{ collect(json_decode($a->lines, true))->map(fn ($l) => $l['service_name'] . ' (' . $l['mode_name'] . ')')->join(', ') }}</td>
<td>£{{ number_format($a->monthly_total_pence / 100, 2) }}</td><td><span class="pill">{{ str_replace('_', ' ', $a->status) }}</span></td></tr>
@empty<tr><td colspan="4" class="empty">None yet.</td></tr>@endforelse</tbody></table></div>
<p class="tiny">Agency fees, any ad budget and API usage are always shown separately. Ad spend is paid to the ad platform, not included here.</p></div>
@endsection
