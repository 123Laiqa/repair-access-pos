@extends('ra.layout')
@section('title', 'Trade sign-ups')
@section('topbar', 'Trade sign-ups')
@section('content')
@php
    $T = \App\Services\Grow\TradeJoin::class;
@endphp
<style>.ts{border-top:1px solid #dce8f4;padding:16px 0;display:grid;grid-template-columns:minmax(0,1fr) minmax(220px,300px);gap:20px}.ts:first-of-type{border:0}.ts p{margin:4px 0;overflow-wrap:anywhere}.ts form{display:grid;gap:8px;align-content:start}@media(max-width:760px){.ts{grid-template-columns:1fr}}</style>
<div class="pagehead"><div><h1>Trade sign-ups</h1><p class="sub">Other shops ask for a trade account on your website, and tell you what they need.</p></div></div>
<div class="card"><h2>Asked for a trade account</h2>
@forelse($list as $x)
@php
    $n = (array) json_decode((string) $x->needs, true);
    $wants = array_intersect_key($T::WANTS, array_flip((array) ($n['wants'] ?? [])));
@endphp
<div class="ts"><div><h3 style="margin:0">{{ $x->company }}</h3><p>{{ $x->contact }}, {{ $x->phone }}, {{ $x->email }}</p>
@if($x->address)<p>{{ $x->address }}</p>@endif
@if($x->company_number || $x->vat_number)<p>{{ implode(', ', array_filter([$x->company_number ? 'Company number '.$x->company_number : null, $x->vat_number ? 'VAT number '.$x->vat_number : null])) }}</p>@endif
@if($wants)<p><b>Needs:</b> {{ implode(', ', $wants) }}</p>@endif
@foreach(['brands' => 'Brands', 'spend' => 'Each month', 'get' => 'Delivery', 'more' => 'More'] as $k => $label)@if($n[$k] ?? null)<p><b>{{ $label }}:</b> {{ $n[$k] }}</p>@endif @endforeach
<p class="muted">{{ \Illuminate\Support\Carbon::parse($x->created_at)->timezone('Europe/London')->format('j M Y, H:i') }}</p></div>
<form method="POST" action="{{ route('ra.trade-signups.decide', $x->id) }}">@csrf<label for="st{{ $x->id }}">Status</label><select id="st{{ $x->id }}" name="status">@foreach($T::STATUS as $k => $label)<option value="{{ $k }}" @selected($x->status === $k)>{{ $label }}</option>@endforeach</select>
<label for="no{{ $x->id }}">Your note</label><input id="no{{ $x->id }}" name="note" maxlength="500" value="{{ $x->note }}"><button class="btn light">Save</button></form></div>
@empty<p>Nobody has asked yet.</p>@endforelse
</div>
<div class="card"><h2>On your website</h2>
<form method="POST" action="{{ route('ra.trade-signups.settings') }}" style="display:grid;gap:14px;max-width:620px">@csrf
<label style="display:flex;gap:10px;align-items:center;min-height:44px;font-size:15px"><input type="checkbox" style="width:20px;height:20px;min-height:0;margin:0;flex:none" name="on" value="1" @checked($s->on)> Show a "Trade customers" link at the bottom of my website</label>
<div class="field"><label for="intro">Words at the top of the form</label><input id="intro" name="intro" maxlength="300" value="{{ old('intro', $s->intro) }}" placeholder="Trade prices for repair shops. Tell us what you need."></div>
<div class="field"><label for="url">My separate trade website, if I have one</label><input id="url" name="url" maxlength="255" value="{{ old('url', $s->url) }}" placeholder="https://" inputmode="url"><p class="muted" style="margin:6px 0 0">Leave this empty to use the sign-up form. With an address here, the link opens that website instead.</p></div>
<div><button class="btn">Save</button></div></form>
@if($s->on && !$s->url && $link)<p>Your form: <a href="{{ $link }}" target="_blank" rel="noopener">{{ $link }}</a></p>@elseif(!$link)<p class="muted">Connect your website first, then the link can show on it.</p>@endif</div>
@endsection
