@extends('ra.layout')
@section('title', $l ? 'Lead' : 'New lead')
@section('topbar','Sell')
@section('content')
@include('ra.estimates._style')
@php
    $N = \App\Services\RaEstimates::class;
    $uk = fn ($d, $f) => \Carbon\Carbon::parse($d, 'UTC')->timezone('Europe/London')->format($f);
@endphp
<div class="pagehead"><div><h1>{{ $l ? $l->name : 'New lead' }}</h1>@if($l)<p class="sub">Added {{ $uk($l->created_at, 'j M Y, H:i') }}</p>@endif</div>@if($l && $l->status !== 'won')<a class="btn" href="{{ route('ra.estimates.new', ['lead' => $l->id]) }}">Make an estimate</a>@endif</div>
<form class="card" method="POST" action="{{ $l ? route('ra.leads.update', $l->id) : route('ra.leads.save') }}">@csrf
@include('ra.estimates._person', ['p' => $l])
<div class="form-grid"><div class="field"><label for="pb">What do they need?</label><textarea id="pb" name="problem" rows="3" maxlength="1000">{{ old('problem', $l->problem ?? '') }}</textarea></div>
<div class="field"><label for="so">How did they find you?</label><select id="so" name="source">@foreach($N::sources() as $k => $n)<option value="{{ $k }}" @selected(old('source', $l->source ?? 'phone') === $k)>{{ $n }}</option>@endforeach</select></div>
<div class="field"><label for="va">Likely value (£)</label><input id="va" name="value" inputmode="decimal" value="{{ old('value', !empty($l->value_pence) ? number_format($l->value_pence / 100, 2, '.', '') : '') }}"></div>
<div class="field"><label for="fu">Call back or visit</label><input id="fu" type="datetime-local" name="follow_up" value="{{ old('follow_up', !empty($l->follow_up_at) ? $uk($l->follow_up_at, 'Y-m-d\TH:i') : '') }}"></div>
<div class="field"><label for="st">Status</label><select id="st" name="status">@foreach($N::LEADS as $k => $n)<option value="{{ $k }}" @selected(old('status', $l->status ?? 'new') === $k)>{{ $n }}</option>@endforeach</select></div>
<div class="field"><label for="as">Who looks after it</label><select id="as" name="assigned_to"><option value="">Anyone</option>@foreach($staff as $id => $n)<option value="{{ $id }}" @selected((int) old('assigned_to', $l->assigned_to ?? 0) === $id)>{{ $n }}</option>@endforeach</select></div>
<div class="field" id="lr"><label for="lo">Why was it lost?</label><input id="lo" name="lost_reason" maxlength="300" value="{{ old('lost_reason', $l->lost_reason ?? '') }}"></div></div>
<button class="btn">Save lead</button> <a class="btn light" href="{{ route('ra.leads') }}">Back to leads</a></form>
@if($l)
@if($estimates->isNotEmpty())<div class="card"><h2>Estimates</h2>@foreach($estimates as $e)<a class="es-r" href="{{ route('ra.estimates.show', $e->id) }}"><div><b>{{ $N::number($e->id) }}</b></div><div>{{ $uk($e->created_at, 'j M Y') }}</div><div class="es-n"><b>£{{ number_format($e->total_pence / 100, 2) }}</b></div><div>@include('ra.estimates._state')</div></a>@endforeach</div>@endif
<div class="card"><h2>Notes</h2><form method="POST" action="{{ route('ra.leads.note', $l->id) }}">@csrf<div class="field"><label for="no">What happened?</label><textarea id="no" name="note" rows="2" maxlength="1000" required></textarea></div><button class="btn soft">Add note</button></form>
@foreach($notes as $n)<p style="border-top:1px solid var(--stroke);padding-top:12px;white-space:pre-line">{{ $n->note }}<br><span class="tiny">{{ $n->by_name ?: 'Former staff' }}, {{ $uk($n->created_at, 'j M Y, H:i') }}</span></p>@endforeach</div>@endif
<script>(()=>{const s=document.getElementById('st'),l=document.getElementById('lr'),go=()=>l.hidden=s.value!=='lost';s.addEventListener('change',go);go();})();</script>
@endsection
