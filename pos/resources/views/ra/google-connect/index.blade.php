@extends('ra.layout')
@section('title', 'Connect with Google')
@section('topbar', 'Connect with Google')
@section('content')
@php
    $cards = [
        'drive' => ['Google Drive and Sheets', 'Prices, stock and reports in Google Sheets in your own Drive.', 'ra.google-drive', null, null],
        'insights' => ['Google Analytics and Search Console', 'Website visitors, and what people searched on Google to find you. One sign-in covers both. Read only.', 'ra.seo.insights', 'Open Search Console', 'https://search.google.com/search-console'],
        'business' => ['Google Business Profile', 'Your Google listing, opening details and posts for each branch. Nothing is sent until you approve it.', 'ra.seo.google', 'Open Business Profile', 'https://business.google.com/'],
        'ads' => ['Google Ads', 'Clicks, spend and enquiries from your ads. '.(\App\Services\Marketing\RaAdsCampaigns::on() ? 'Nothing changes in your account unless you approve it.' : 'Figures only: the POS does not change your ads.'), 'ra.marketing', 'Open Google Ads', 'https://ads.google.com/'],
    ];
@endphp
<div class="pagehead"><div><div class="eyebrow">Integrations</div><h1>Connect with Google</h1>
<p class="sub">Press Connect, sign in with your Google account and press Allow. You come straight back here. Repair Access never sees your Google password.</p></div></div>
@if(session('status'))<div class="notice" role="status">{{ session('status') }}</div>@endif
@if(session('google_problem'))<div class="notice error" role="alert">{{ session('google_problem') }}</div>@endif

<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,290px),1fr));gap:14px">
@foreach($cards as $key => [$name, $about, $manage, $openLabel, $openUrl])
@php $s = $status[$key]; @endphp
<div class="card" style="margin:0;display:flex;flex-direction:column;gap:10px" data-google="{{ $key }}" data-state="{{ $s['connected'] ? 'connected' : ($ready[$key] ? 'ready' : 'waiting') }}">
<h2 style="margin:0">{{ $name }}</h2>
<p class="muted" style="margin:0">{{ $about }}</p>
@if($s['connected'])
<p style="margin:0"><span class="badge">Connected</span> {{ $s['detail'] }}</p>
@if($s['problem'])<p class="muted" style="margin:0"><b>Last problem:</b> {{ $s['problem'] }}</p>@endif
<div class="actions" style="margin-top:auto">@if($ready[$key])<a class="btn light" href="{{ route($manage) }}">Manage</a>@endif
@if($key === 'ads' && $isOwner && $ready[$key] && $stagedAds)
<form method="POST" action="{{ route('ra.google-connect.start', 'ads') }}">@csrf<button class="btn light">Verify or change advertiser</button></form>
@if($adsRequest)<form method="POST" action="{{ route('ra.google-connect.ads-agency.withdraw') }}">@csrf<p>Team access request pending human review; no Google permission has been granted.</p><button class="btn light">Withdraw request</button></form>@endif
@elseif($key === 'ads' && $isOwner && $ready[$key])<a class="btn light" href="{{ route('ra.google-connect', ['choose' => 'ads']) }}">Change account</a>@endif</div>
@elseif(!$ready[$key])
<p class="muted" style="margin:auto 0 0">Coming soon. Repair Access is finishing the set-up with Google.</p>
@elseif($isOwner)
<ol style="margin:0;padding-left:20px"><li>Press Connect.</li><li>Choose the Google account that owns {{ $key === 'drive' ? 'the Drive you want to use' : 'this service' }}.</li><li>Tick every box Google shows, then press Allow.</li></ol>
<form method="POST" action="{{ route('ra.google-connect.start', $key) }}" data-google-start style="margin-top:auto">@csrf<button class="btn primary" type="submit">Connect with Google</button></form>
@if($openUrl)<a class="tiny" href="{{ $openUrl }}" target="_blank" rel="noopener">Not set up with Google yet? {{ $openLabel }}</a>@endif
@else
<p class="muted" style="margin:auto 0 0">Ask the shop owner to connect it.</p>
@endif
</div>
@endforeach
</div>

@if($accounts)
<div class="card" id="ads-account" style="margin-top:14px"><h2>Choose your Google Ads account</h2>
<form method="POST" action="{{ route('ra.google-connect.ads-account') }}">@csrf
@foreach($accounts as $a)<label style="display:flex;align-items:center;gap:10px;margin:10px 0"><input type="radio" style="width:20px;height:20px;min-height:0;margin:0;flex:none" name="account" value="{{ $a }}" required @checked($a === $current)> {{ \App\Services\RaMarketing::adsAccountName($a) }}</label>@endforeach
@if($stagedAds)
<p>Choose the advertiser that exclusively belongs to this shop, not a manager account. Your existing connection stays unchanged until verified.</p>
<label><input type="checkbox" name="request_agency" value="1"> Request our team’s Google Ads manager access for human review (optional). No access is granted by this request.</label>
@endif
<button class="btn primary" type="submit">Use this account</button></form></div>
@endif

<div class="card" id="ra-google-desktop" style="margin-top:14px" hidden><h2>Connect in your normal browser</h2>
<p>Google sign-in opens in your normal browser, not inside the till app. Sign in to your POS there and press Connect.</p>
<a class="btn primary" href="{{ route('ra.google-connect') }}" target="_blank" rel="noopener">Open in my browser</a></div>
<script>
// The Windows till app is not a normal browser, and Google may refuse to sign in inside it. A new-window link opens the real browser.
if (/Electron/i.test(navigator.userAgent)) {
    document.getElementById('ra-google-desktop').hidden = false;
    document.querySelectorAll('[data-google-start]').forEach(function (f) {
        f.addEventListener('submit', function (e) { e.preventDefault(); window.open(@json(route('ra.google-connect')), '_blank'); });
    });
}
</script>
@endsection
