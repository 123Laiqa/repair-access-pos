@extends('ra.layout')
@section('title', 'Free Daily Marketing Tips')
@section('topbar', 'Free Daily Marketing Tips')
@section('content')
<div class="pagehead"><div><h1>Free Daily Marketing Tips</h1><p class="sub">A short, practical marketing idea from the Soft Access team every day. Free — no package needed.</p></div></div>
@if(!$res['ok'])
<div class="card"><p>{{ $res['error'] === 'not_configured' ? 'Tips are not connected yet. Contact Soft Access to connect your shop.' : 'Tips are unavailable right now. Please try again later.' }}</p></div>
@else
@if($res['stale'])<p class="notice">Showing the last tips we received ({{ $res['synced_at'] }}).</p>@endif
@php($tips = collect($res['data'] ?? []))
@php($todayTip = $tips->firstWhere('is_today', true))
@if($todayTip)<div class="card" style="border-color:#12568d"><div class="eyebrow">Today · {{ \Illuminate\Support\Carbon::parse($todayTip['publish_on'])->format('l d M') }}</div><h2>{{ $todayTip['title'] }}</h2><p style="white-space:pre-wrap">{{ $todayTip['body'] }}</p></div>
@else<div class="card"><p>No tip published for today yet.</p></div>@endif
<div class="card"><h2>Past tips</h2>
@forelse($tips->where('is_today', false) as $t)<details style="margin:6px 0"><summary><b>{{ \Illuminate\Support\Carbon::parse($t['publish_on'])->format('d M Y') }}</b> — {{ $t['title'] }}</summary><p style="white-space:pre-wrap">{{ $t['body'] }}</p></details>
@empty<p class="tiny">No past tips yet.</p>@endforelse</div>
@endif
@endsection
