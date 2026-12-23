{{-- Owner, 18 Dec 2026: each channel as a card with its badge and a Connect button (RA_MARKETING_CHANNEL_CARDS).
     The shop signs in to each service itself. Badges are plain coloured initials; official logos from each brand's
     own brand kit can replace them later. --}}
@php
    $gbpOn = class_exists(\App\Services\RaGbpApi::class) && \App\Services\RaGbpApi::enabled();
    $adsOn = \App\Services\RaMarketing::adsOn();
    $cards = ($adsOn ? ['google_ads' => ['Google Ads', 'Ad', '#1a73e8', 'Calls, clicks and spend from your own Google Ads.']] : []) + [
        'facebook' => ['Facebook page', 'f', '#1877f2', 'Post offers and opening times to your Facebook page.'],
        'instagram' => ['Instagram', 'IG', '#d62976', 'Share before-and-after photos and short videos.'],
        'tiktok' => ['TikTok', 'TT', '#111111', 'Short repair videos for people nearby.'],
        'gbp' => ['Google Business Profile', 'G', '#34a853', 'Keep your Google listing, hours and posts up to date.'],
    ];
    $simpler = \App\Support\RaSimpler::on(); $soon = [];
    // Google Ads has its own card, with its own connect button, on the Marketing page.
    if ($simpler && $adsOn && request()->routeIs('ra.marketing')) unset($cards['google_ads']);
@endphp
<div class="card"><h2>Your channels</h2>
<p class="muted">Press Connect and sign in with that service yourself. Repair Access never sees your passwords.</p>
<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(210px,1fr));gap:12px">
@foreach($cards as $key => [$label, $initials, $colour, $text])
@php
    if ($key === 'gbp') {
        $on = $gbpOn && \App\Services\RaGbpApi::connected((int) auth()->user()->ra_shop_id);
        $url = $gbpOn && \Illuminate\Support\Facades\Route::has('ra.seo.google') ? route('ra.seo.google') : null;
        $account = null;
    } else {
        $c = $connections->get($key); $on = $c && $c->status === 'active'; $account = $on ? $c->account_name : null;
        $url = $socialOn ? route('ra.marketing.connect', $key) : null;
        if ($key === 'google_ads') $url = route('ra.marketing.connect', $key);
    }
@endphp
@if($simpler && !$on && !$url)@php $soon[] = $label; @endphp @continue @endif
<div class="card" style="margin:0;display:flex;flex-direction:column;gap:8px" data-channel="{{ $key }}">
  <div style="display:flex;align-items:center;gap:10px">
    <span aria-hidden="true" style="width:40px;height:40px;border-radius:10px;background:{{ $colour }};color:#fff;display:grid;place-items:center;font-weight:800">{{ $initials }}</span>
    <strong>{{ $label }}</strong>
  </div>
  <p class="muted" style="margin:0">{{ $text }}</p>
  @if($simpler)<p style="margin:0">Status: <b>{{ $on ? ($key !== 'gbp' && $connections->get($key)?->last_error ? 'Connected, but the last update did not work' : 'Connected') : 'Not connected' }}</b> {{ $account }}</p>@if($on && $key !== 'gbp' && $connections->get($key)?->last_error)<p class="muted" style="margin:0">We will try again. If it keeps happening, the owner can connect it again.</p>@endif @endif
  @if($on)@unless($simpler)<p style="margin:0"><span class="badge">Connected</span> {{ $account }}</p>@endunless
  @elseif($isOwner && $url)<a class="btn primary" href="{{ $url }}">Connect</a>
  @elseif($isOwner)<button class="btn light" type="button" disabled title="Repair Access is finishing approval with this service">Connect (coming soon)</button>
  @else<p class="muted" style="margin:0">The shop owner can connect it.</p>@endif
</div>
@endforeach
</div>@if($soon)<h3 style="margin:18px 0 4px">Coming soon</h3><p class="muted" data-channels-soon style="margin:0">{{ implode(', ', $soon) }}. Nothing to do yet: these open when each service has approved Repair Access.</p>@endif</div>
