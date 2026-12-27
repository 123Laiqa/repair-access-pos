@extends('ra.layout')
@section('title', 'Free Daily Marketing Tips')
@section('topbar', 'Free Daily Marketing Tips')
@section('content')
<style>.tip{display:grid;gap:18px}.tip.has-media{grid-template-columns:minmax(0,1.1fr) minmax(0,1fr);align-items:start}.tip-media img,.tip-media video{width:100%;height:auto;border-radius:12px;display:block}.tip-media small{color:#4c5e6b}.tip-title{margin:4px 0 8px}@media(max-width:760px){.tip.has-media{grid-template-columns:1fr}}</style>
<div class="pagehead"><div><h1>Free Daily Marketing Tips</h1><p class="sub">A short, practical marketing idea from the Soft Access team every day. Free — no package needed.</p></div></div>
@if($ours)@include('ra.grow._tips')@endif
@if(!$res['ok'] && $ours)
@elseif(!$res['ok'])
<div class="card"><p>{{ $res['error'] === 'not_configured' ? 'Tips are not connected yet. Contact Soft Access to connect your shop.' : 'Tips are unavailable right now. Please try again later.' }}</p></div>
@else
@if($res['stale'])<p class="notice">Showing the last tips we received ({{ $res['synced_at'] }}).</p>@endif
<form method="GET" action="{{ route('ra.hub.tips') }}" class="card quick" aria-label="Filter tips">
<label>Topic <select name="topic"><option value="">All topics</option>@foreach($options['topics'] as $topic)<option value="{{ $topic }}" @selected(($filters['topic'] ?? '') === $topic)>{{ $topic }}</option>@endforeach</select></label>
<label>Sales channel <select name="channel"><option value="">All channels</option>@foreach($options['channels'] as $key => $label)<option value="{{ $key }}" @selected(($filters['channel'] ?? '') === $key)>{{ $label }}</option>@endforeach</select></label>
@if($branches->count() > 1)<label>Branch <select name="branch_id"><option value="">All my branches</option>@foreach($branches as $b)<option value="{{ $b->id }}" @selected((string)($filters['branch_id'] ?? '') === (string)$b->id)>{{ $b->name }}</option>@endforeach</select></label>@endif
<button class="btn soft">Filter</button>@if($filters)<a class="btn soft" href="{{ route('ra.hub.tips') }}">Clear filters</a>@endif
</form>
@if($filters && $tips->isEmpty())<div class="card"><p>No tips match these filters. <a href="{{ route('ra.hub.tips') }}">Clear filters</a> to see all {{ $allCount }} tips.</p></div>@endif
@php($todayTip = $tips->firstWhere('is_today', true))
@if($todayTip)<div class="card" style="border-color:#12568d" id="today-tip">@include('ra.hubs._tip', ['tip' => $todayTip, 'slot' => new \Illuminate\Support\HtmlString('<div class="eyebrow">Today · '.e(\Illuminate\Support\Carbon::parse($todayTip['publish_on'])->format('l d M')).'</div>')])</div>
@elseif(!$filters && !$ours)<div class="card"><p>No tip published for today yet.</p></div>@endif
<div class="card"><h2>Past tips</h2>
@forelse($tips->where('is_today', false) as $t)<details style="margin:6px 0"><summary><b>{{ \Illuminate\Support\Carbon::parse($t['publish_on'])->format('d M Y') }}</b> — {{ $t['title'] }}</summary>@include('ra.hubs._tip', ['tip' => $t, 'slot' => null, 'showTitle' => false])</details>
@empty<p class="tiny">No past tips yet.</p>@endforelse</div>
@endif
@endsection
