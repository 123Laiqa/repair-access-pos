@extends('ra.layout')
@section('title','Google Ads campaigns')
@section('topbar','Marketing Studio')
@section('content')
<div class="page-head"><div><div class="eyebrow">MARKETING</div><h1>Google Ads campaigns</h1>
<p class="muted">Start small and see what it brings. You read and approve each campaign before it goes to Google, and nothing is spent until you press Start.</p></div></div>
@include('ra.marketing._tabs')
@if($test)<p class="notice">Test mode: nothing on these pages reaches Google.</p>@endif
@if(!$connection)<div class="card"><h2>Connect Google Ads first</h2><p>You can prepare a campaign now. To send it to Google, connect your own account.</p><a class="btn primary" href="{{ route('ra.marketing.connect', 'google_ads') }}">Connect Google Ads</a></div>@endif
@if($campaigns->isNotEmpty())
<div class="card"><h2>Your campaigns</h2><div style="overflow-x:auto"><table class="table"><thead><tr><th>Campaign</th><th>State</th><th>Daily budget</th><th></th></tr></thead><tbody>
@foreach($campaigns as $c)<tr><td><a href="{{ route('ra.marketing.campaigns.show', $c->id) }}">{{ $kinds[$c->kind]['name'] }}</a></td><td>{{ ['draft' => 'Draft, not at Google', 'creating' => 'Being created', 'paused' => 'Paused', 'on' => 'On'][$c->status] }}</td><td>£{{ number_format($c->daily_pence / 100, 2) }}</td><td><a class="btn light small" href="{{ route('ra.marketing.campaigns.show', $c->id) }}">Open</a></td></tr>@endforeach
</tbody></table></div></div>
@endif
@include('ra.marketing._ads_plan')
<div class="card"><h2>New campaign</h2>
<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,230px),1fr));gap:12px">
@foreach($kinds as $key => $k)<div class="card" style="margin:0;display:flex;flex-direction:column;gap:8px"><strong>{{ $loop->iteration }}. {{ $k['name'] }}</strong><p class="muted" style="margin:0">{{ $k['about'] }} {{ $k['miles'] ? 'About '.$k['miles'].' miles around the shop.' : 'You choose the area.' }}</p>
<a class="btn {{ $loop->first ? 'primary' : 'light' }}" style="margin-top:auto" href="{{ route('ra.marketing.campaigns.form', ['kind' => $key]) }}">Prepare</a></div>@endforeach
</div>
<p class="muted" style="margin-top:14px">Google restricts some repair ads and checks every ad itself. Describe your shop as it is. If Google refuses an ad, the campaign page says so.</p></div>
@endsection
