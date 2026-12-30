@extends('ra.layout')
@section('title','Marketing Studio')
@section('topbar','Marketing Studio')
@section('content')
@php $gbp = fn($p) => '£'.number_format(((int) $p)/100, 2); $chg = function($now, $was) { if (!$was) return ''; $d = round(($now - $was) / $was * 100); return ($d >= 0 ? '+' : '').$d.'%'; }; @endphp
<div class="page-head"><div><div class="eyebrow">MARKETING</div><h1>Marketing Studio</h1>
<p class="muted">Your Google Ads results, {{ \App\Services\RaAppWeb::inside() ? '' : 'AI banners and videos, ' }}and posts to your social pages in one place.</p></div>
@if(!\App\Services\RaAppWeb::inside() && \App\Services\Videos\RaVideos::on((int) auth()->user()->ra_shop_id))<a class="btn primary" href="{{ route('ra.videos') }}">Make a video</a>@endif</div>
@include('ra.marketing._tabs')

@if($adsOn)
<div class="card"><div style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap"><h2 style="margin:0">Google Ads</h2>
@if($adsLive)
<a class="btn light" href="https://ads.google.com/aw/campaigns" target="_blank" rel="noopener">Open Google Ads</a>
@elseif($isOwner && \Illuminate\Support\Facades\Schema::hasTable('ra_marketing_ad_budgets'))
<details class="ra-budget" style="position:relative" @if($errors->has('daily_budget')) open @endif><summary class="btn light" style="list-style:none;cursor:pointer">Control my budget</summary>
<form method="POST" action="{{ route('ra.marketing.ads.budget') }}" class="card" style="position:absolute;right:0;top:calc(100% + 8px);z-index:5;width:320px;max-width:calc(100vw - 48px);box-shadow:0 12px 32px rgba(17,24,39,.14);margin:0">@csrf
<label for="ra-daily-budget">Daily budget (£)</label>
<input id="ra-daily-budget" name="daily_budget" inputmode="decimal" required value="{{ old('daily_budget', $budget !== null ? number_format($budget / 100, 2, '.', '') : '') }}" aria-describedby="ra-daily-budget-help">
<p id="ra-daily-budget-help" class="muted" style="font-size:.85em;margin:6px 0 10px">Enter the daily budget you want to spend on Google. Setting the budget to zero stops all your ads.</p>
@error('daily_budget')<p style="color:#b42318;margin:0 0 8px">{{ $message }}</p>@enderror
<button class="btn primary" type="submit">Save budget</button>
</form></details>
@endif
</div>
@if(!$adsLive && $budget !== null)<p class="muted">Daily budget: <strong>£{{ number_format($budget / 100, 2) }}</strong>@if((int) $budget === 0) (ads stopped)@endif</p>@endif
@if(!$ads['connected'])
<p>Connect your own Google Ads account to see clicks, spend and enquiries here every day.@if(\App\Services\Marketing\RaAdsCampaigns::on()) Nothing in your account changes unless you approve it.@else Repair Access only reads your figures from Google.@endif</p>
@if($isOwner)<a class="btn primary" href="{{ route('ra.marketing.connect','google_ads') }}">Connect Google Ads</a>@else<p class="muted">The shop owner can connect it.</p>@endif
@if($isOwner && $adsLive)
<details style="margin-top:12px"><summary style="cursor:pointer">No Google Ads account yet? Three steps only you can do</summary>
<ol><li>Create your account and add your company details. <a href="https://ads.google.com/" target="_blank" rel="noopener">Open Google Ads</a></li>
<li>Add your own card. You pay Google directly. <a href="https://ads.google.com/aw/billing/summary" target="_blank" rel="noopener">Open billing</a></li>
<li>If Google asks, finish its advertiser verification. It is in Google Ads under Billing.</li></ol>
<p class="muted">Repair Access never sees your card or identity details. Come back here and press Connect when you have finished.</p></details>
@endif
<div class="card" aria-label="Sample figures" style="opacity:.6;pointer-events:none;margin-top:14px"><p><span class="badge">Sample</span> <span class="muted">Made-up figures to show what you'll see once you connect. These aren't your results.</span></p>
<table class="table"><thead><tr><th>Spend</th><th>Clicks</th><th>Shown</th><th>Click rate</th><th>Cost per click</th><th>Enquiries</th><th>Cost per enquiry</th></tr></thead><tbody>
<tr><td>£120.00</td><td>240</td><td>6,000</td><td>4%</td><td>£0.50</td><td>12</td><td>£10.00</td></tr></tbody></table></div>
@else
<p class="muted">{{ $ads['account'] }} · last {{ $days }} days to yesterday · <a href="{{ route('ra.marketing',['days'=> $days === 7 ? 30 : 7]) }}">Show {{ $days === 7 ? 30 : 7 }} days</a></p>
@if($ads['last_error'])<div class="alert danger">{{ $ads['last_error'] }}</div>@endif
@php $t = $ads['totals']; $p = $ads['previous']; @endphp
<table class="table"><thead><tr><th>Spend</th><th>Clicks</th><th>Shown</th><th>Click rate</th><th>Cost per click</th><th>Enquiries</th><th>Cost per enquiry</th></tr></thead><tbody>
<tr><td><strong>{{ $gbp($t['cost_pence']) }}</strong> <span class="muted">{{ $chg($t['cost_pence'],$p['cost_pence']) }}</span></td>
<td><strong>{{ number_format($t['clicks']) }}</strong> <span class="muted">{{ $chg($t['clicks'],$p['clicks']) }}</span></td>
<td>{{ number_format($t['impressions']) }}</td><td>{{ $t['ctr'] }}%</td><td>{{ $gbp($t['cpc_pence']) }}</td>
<td><strong>{{ $t['conversions'] }}</strong></td><td>{{ $t['cost_per_conversion_pence'] !== null ? $gbp($t['cost_per_conversion_pence']) : '–' }}</td></tr></tbody></table>
<p class="muted">Change is against the {{ $days }} days before.</p>
<details><summary>Day by day</summary><table class="table"><thead><tr><th>Day</th><th>Spend</th><th>Clicks</th><th>Shown</th><th>Enquiries</th></tr></thead><tbody>
@foreach($ads['rows'] as $row)<tr><td>{{ \Carbon\Carbon::parse($row->day)->format('D j M') }}</td><td>{{ $gbp(round($row->cost_micros/10000)) }}</td><td>{{ $row->clicks }}</td><td>{{ $row->impressions }}</td><td>{{ (float) $row->conversions }}</td></tr>@endforeach
</tbody></table></details>
@if($campaignProblem)<p class="muted">{{ $campaignProblem }}</p>
@elseif($campaigns)
<h3>Your campaigns</h3>
<div style="overflow-x:auto"><table class="table" data-ads-campaigns><thead><tr><th>Campaign</th><th>State</th><th>Daily budget</th><th>Calls</th><th>Clicks</th><th>Spend</th></tr></thead><tbody>
@foreach($campaigns as $cp)<tr><td>{{ $cp['name'] }}</td><td>{{ ['ENABLED' => 'On', 'PAUSED' => 'Paused'][$cp['status']] ?? '—' }}</td><td>{{ $cp['budget_micros'] === null ? '—' : $gbp(round($cp['budget_micros'] / 10000)) }}</td><td>{{ $cp['calls'] ?? '—' }}</td><td>{{ $cp['clicks'] }}</td><td>{{ $gbp(round($cp['cost_micros'] / 10000)) }}</td></tr>@endforeach
</tbody></table></div>
@if(!\App\Services\Marketing\RaAdsCampaigns::on())<p class="muted">To change a budget or pause a campaign, use Google Ads. The POS only reads your figures.</p>@endif
@endif
<form method="POST" action="{{ route('ra.marketing.ads.sync') }}">@csrf<button class="btn light" type="submit">Update now</button></form>
@endif
</div>
@endif

@if(\App\Services\RaMarketingPlans::channelCardsOn())
@include('ra.marketing._channels')
@endif
@if(($socialOn || $adsOn) && !\App\Services\RaMarketingPlans::channelCardsOn())
<div class="card"><h2>Connected accounts</h2>
<table class="table"><tbody>
@foreach(\App\Services\RaMarketing::PLATFORMS as $key => $label)
@if(($key === 'google_ads' && $adsOn) || ($key !== 'google_ads' && $socialOn))
@php $c = $connections->get($key); $on = $c && $c->status === 'active'; @endphp
<tr><td>{{ $label }}</td><td>@if($on){{ $c->account_name }}@if($c->provider === 'fake') <span class="muted">(test account)</span>@endif @else <span class="muted">Not connected</span>@endif</td>
<td>@if($isOwner)@if($on)<form method="POST" action="{{ route('ra.marketing.disconnect',$key) }}">@csrf<button class="btn light" type="submit">Disconnect</button></form>
@else<a class="btn light" href="{{ route('ra.marketing.connect',$key) }}">Connect</a>@endif @endif</td></tr>
@endif
@endforeach
</tbody></table>
@if($socialOn)<p class="muted">Facebook and Instagram connect together through your Facebook Page. Google Business Profile posts use your existing Google Business connection under SEO.</p>@endif
</div>
@endif

@php $socialLive = collect(['facebook','instagram','tiktok'])->contains(fn($k) => ($connections->get($k)->status ?? null) === 'active'); @endphp
@if(!$socialLive)
<div class="card" aria-label="Sample posts"><h2>What your social posts could look like</h2>
<p><span class="badge">Sample</span> <span class="muted">Made-up examples. Nothing here is posted, and these buttons do nothing.@if($socialOn) To post for real, connect your pages above.@endif</span></p>
<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:12px;opacity:.6;pointer-events:none" aria-hidden="true">
@foreach(['Facebook' => 'Cracked screen? Most iPhone screens fixed while you wait. Pop in today.', 'Instagram' => 'Before and after: a water-damaged phone back to life this morning.', 'TikTok' => '30 seconds of a battery swap, start to finish.', 'Google Business Profile' => 'Open late on Thursdays. Walk in for a free repair quote.'] as $net => $text)
<div class="card" style="margin:0"><p><strong>{{ $net }}</strong> <span class="badge">{{ \App\Support\RaSimpler::on() ? 'Sample post · preview only' : 'Sample' }}</span></p><p>{{ $text }}</p><p class="muted">Example shop · just now</p><button class="btn light small" type="button" disabled tabindex="-1">Post</button></div>
@endforeach
</div></div>
@endif

<div class="card"><h2>Marketing balance: {{ $gbp($balance) }}</h2>
<p class="muted">{{ \App\Services\RaAppWeb::inside() ? 'Used for designs.' : 'Used for AI banners and videos.' }} Each design shows its price before you order. Ask Repair Access to top up.</p>
@if($pending)<p><a href="{{ route('ra.marketing.posts') }}">{{ $pending }} post{{ $pending === 1 ? '' : 's' }} waiting for the owner’s approval</a></p>@endif
</div>
@endsection
