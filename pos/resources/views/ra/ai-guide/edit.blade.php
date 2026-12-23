@extends('ra.layout')
@section('title', 'AI guide for shops')
@section('topbar', 'Super Admin')
@section('content')
@php
    $G = \App\Services\AgentPro\AiGuide::class;
@endphp
<style>.ag-l{padding:12px 0;border-top:1px solid var(--stroke,#d6e0ea)}.ag-l label{display:flex;flex-wrap:wrap;gap:4px 10px;justify-content:space-between}</style>
<div class="pagehead"><div><h1>AI guide for shops</h1><p class="sub">The wording behind the "How it works" button. A line stays hidden from shops until that AI is connected.</p></div></div>
<div class="card"><h2>What shops see now</h2>@foreach($guide['paragraphs'] as $p)<p>{{ $p }}</p>@endforeach @if($guide['lines'])<ul>@foreach($guide['lines'] as $l)<li>{{ $l }}</li>@endforeach</ul>@endif</div>
<form method="POST" action="{{ route('ra.admin.ai-guide.save') }}">@csrf
<div class="card"><h2>Paragraphs</h2>
@foreach($G::TEXTS as $k => $t)<div class="field"><label for="ag-{{ $k }}">{{ $t[0] }}</label><textarea id="ag-{{ $k }}" name="{{ $k }}" rows="3" maxlength="{{ $t[2] }}">{{ old($k, $w[$k]) }}</textarea>@if($k === 'price')<p class="muted">Leave blank until you have compared real prices. Shops see it with the date you checked.</p>@endif</div>@endforeach
<div class="field" style="max-width:240px"><label for="ag-pc">Prices checked on</label><input id="ag-pc" name="price_checked" type="date" max="{{ now()->toDateString() }}" value="{{ old('price_checked', $w['price_checked']) }}"></div></div>
<div class="card"><h2>Lines</h2><p class="muted">{ai} is replaced with the AI company in use. Clear a line to hide it.</p>
@foreach($G::LINES as $k => $l)<div class="ag-l"><label for="ag-{{ $k }}"><span>{{ $l[0] }}</span><span class="badge {{ $connected[$k] === null ? '' : 'ok' }}">{{ $connected[$k] === null ? 'Not connected, hidden' : 'Shown to shops' }}</span></label><input id="ag-{{ $k }}" name="{{ $k }}" maxlength="200" value="{{ old($k, $w[$k]) }}"></div>@endforeach</div>
<button class="btn">Save</button></form>
@endsection
