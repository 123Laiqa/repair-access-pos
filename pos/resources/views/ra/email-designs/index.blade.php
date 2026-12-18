@extends('ra.layout')
@section('title', 'Customer emails')
@section('topbar', 'Customer emails')
@section('content')
<style>.ed-row{display:flex;gap:12px;align-items:center;justify-content:space-between;border-top:1px solid #eef2f6;padding:10px 0;flex-wrap:wrap}.ed-dot{display:inline-block;width:14px;height:14px;border-radius:50%;border:1px solid #0002;vertical-align:middle}
.ed-bar{display:flex;gap:16px;flex-wrap:wrap;align-items:end}.ed-bar form{display:flex;gap:8px;align-items:end;flex-wrap:wrap;margin:0}.ed-meta{color:#4c5e6b;font-size:13px}</style>
<div class="pagehead"><div><span class="eyebrow">Settings</span><h1>Customer emails</h1>
<p class="sub">Choose a design and a colour for each email your customers get. Every design keeps your logo, colour and contact details.</p></div></div>
@if($errors->any())<div class="notice error" role="alert">{{ $errors->first() }}</div>@endif
<div class="card ed-bar">
<form method="POST" action="{{ route('ra.email-designs.apply-all') }}">@csrf
<div class="field"><label for="ed-all">Apply one design to all emails</label><select id="ed-all" name="design">@foreach($designs as $k => $n)<option value="{{ $k }}">{{ $n }}</option>@endforeach</select></div>
<label style="display:flex;gap:6px;align-items:center"><input type="checkbox" name="confirm" value="1"> Confirm</label>
<button class="btn light" type="submit">Apply to all</button></form>
<form method="POST" action="{{ route('ra.email-designs.reset-all') }}">@csrf
<label style="display:flex;gap:6px;align-items:center"><input type="checkbox" name="confirm" value="1"> Confirm</label>
<button class="btn light" type="submit">Reset all to default</button></form>
</div>
@foreach($groups as $group => $templates)
<div class="card"><h2>{{ $group }}</h2>
@foreach($templates as $key => $t)
@php $s = $settings[$key]; $col = $s['color'] ?? $brand; @endphp
<div class="ed-row" data-ed-key="{{ $key }}">
<div><b>{{ $t['name'] }}</b>@if($t['marketing']) <span class="pill pending">Marketing</span>@endif<br>
<span class="ed-meta"><span class="pill {{ $s['enabled'] ? 'approved' : 'rejected' }}">{{ $s['enabled'] ? 'On' : 'Off' }}</span>
{{ \App\Services\Email\RaEmailDesigns::DESIGNS[$s['design']] ?? 'Classic' }} · <span class="ed-dot" style="background:{{ $col }}" aria-hidden="true"></span> {{ $s['color'] ? $col : 'Brand colour' }}</span></div>
<a class="btn light small" href="{{ route('ra.email-designs.edit', $key) }}">Edit</a>
</div>
@endforeach
</div>
@endforeach
@endsection
