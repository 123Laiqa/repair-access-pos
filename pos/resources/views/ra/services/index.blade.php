@extends('ra.layout')
@section('title', 'Repair Access services')
@section('topbar', 'Repair Access services')
@section('content')
@php $m = fn ($p) => '£'.number_format($p / 100, 2); @endphp
<div class="pagehead"><div><div class="eyebrow">Settings</div><h1>Repair Access services</h1>
<p class="sub">Services that run through Repair Access's own accounts. Switch one on and use it straight away: you don't need to sign up with the provider or add keys.</p></div>@if(\App\Support\RaShopFeatures::allows((int) auth()->user()->ra_shop_id, 'ai-usage'))<div class="actions">@include('ra.ai-guide._how')<a class="btn light" href="{{ route('ra.ai-usage') }}">AI use and limits</a></div>@endif</div>
@if(session('message'))<div class="alert success">{{ session('message') }}</div>@endif
@if($errors->any())<div class="alert error">{{ $errors->first() }}</div>@endif
@if(!$services)<div class="card"><p>No services are offered yet.</p></div>@endif
@foreach($services as $k => $s)
<div class="card">
<h2>{{ $s['name'] }} @if($s['on'])<span class="badge ok">On</span>@else<span class="badge">Off</span>@endif</h2>
<p>{{ $s['note'] }}</p>
<p>{{ $m($s['price_pence']) }} per {{ $s['unit'] }}. This month: {{ number_format($s['used']) }} of {{ number_format($s['cap']) }} used.
@if($s['cap'] > 0 && $s['used'] * 100 >= $s['cap'] * config('ra_platform_accounts.warn_at_percent'))<strong>{{ $s['used'] >= $s['cap'] ? 'Paused: you have reached this month\'s limit.' : 'You have used most of this month\'s limit.' }}</strong>@endif</p>
<div class="progress" aria-hidden="true" style="height:6px;background:#eee;border-radius:3px"><div style="height:6px;border-radius:3px;background:#2563eb;width:{{ $s['cap'] > 0 ? min(100, round($s['used'] * 100 / $s['cap'])) : 0 }}%"></div></div>
@if($canManage)
<form method="POST" action="{{ route('ra.services.toggle', $k) }}" class="form-grid" style="margin-top:12px">@csrf
<div class="field"><label for="sv-cap-{{ $k }}">My monthly limit</label><input id="sv-cap-{{ $k }}" name="cap" type="number" min="0" max="{{ $s['default_cap'] }}" value="{{ $s['cap'] }}"><small class="field-help">Up to {{ number_format($s['default_cap']) }}.</small></div>
<div class="field"><label class="check-row"><input type="checkbox" name="enabled" value="1" @checked($s['on'])> Use {{ $s['name'] }}</label></div>
<div class="field"><button class="btn" type="submit">Save</button></div>
</form>
@endif
</div>
@endforeach
@endsection
