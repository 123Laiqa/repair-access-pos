@extends('ra.layout')
@section('title', 'Theme Shop')
@section('topbar', 'Website Management')
@section('content')
@php($live = $choice && $choice->published_theme ? $choice->published_theme.'@'.$choice->published_version : null)
@php($draft = $choice && $choice->draft_theme ? $choice->draft_theme.'@'.$choice->draft_version : null)
<style>
.ts-bar{position:sticky;top:0;z-index:20;background:#fff;border:1px solid #dbe5f0;border-radius:14px;padding:10px 14px;margin-bottom:14px;box-shadow:0 4px 14px rgba(18,44,73,.06)}
.ts-bar form{display:flex;flex-wrap:wrap;gap:10px 16px;align-items:end}.ts-bar label{font-size:12px;font-weight:600;display:block;margin-bottom:3px}
.ts-bar select,.ts-bar input[type=file]{width:auto;max-width:200px;min-height:34px;padding:4px 8px;font-size:13px}.ts-bar input[type=color]{width:46px;min-height:34px;padding:2px}
.ts-bar .btn{padding:7px 14px}.ts-bar #ts-brand-now{flex-basis:100%}.ts-swatch{display:inline-block;width:18px;height:18px;border-radius:5px;vertical-align:middle;border:1px solid rgba(0,0,0,.15)}
.ts-filters{display:flex;flex-wrap:wrap;gap:8px;margin:0 0 14px}.ts-filters a{border-radius:999px}
.ts-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(300px,1fr));gap:18px}
.ts-card{background:#fff;border:1px solid #dbe5f0;border-radius:16px;overflow:hidden;display:flex;flex-direction:column;content-visibility:auto;contain-intrinsic-size:auto 640px}
.ts-shot{display:block;position:relative;aspect-ratio:3/4;overflow:hidden;background:#eef3f9;border-bottom:1px solid #dbe5f0}
.ts-shot.dual{aspect-ratio:4/3}.ts-shot .ts-mobile{position:absolute;right:12px;bottom:12px;width:26%;height:78%;border:4px solid #122c49;border-radius:16px;background:#fff;box-shadow:0 10px 24px rgba(18,44,73,.25)}
.ts-grid.dual-on{grid-template-columns:repeat(auto-fill,minmax(360px,1fr))}
.ts-shot img{width:100%;height:100%;object-fit:cover;object-position:top;transition:object-position 3s ease}
.ts-shot:hover img,.ts-shot:focus img{object-position:bottom}
.ts-body{padding:12px 14px;display:flex;flex-direction:column;gap:8px;flex:1}.ts-body h2{font-size:17px;margin:0}
.ts-tags{display:flex;flex-wrap:wrap;gap:5px}.ts-tags span{font-size:11px;background:#eef3f9;border-radius:999px;padding:2px 8px}
.ts-card .actions{margin-top:auto}.ts-card[hidden]{display:none}
</style>
<div class="pagehead"><div><span class="eyebrow">Website Management</span><h1>Theme Shop</h1>
<p class="sub">Every design is exclusive: once a shop uses it, it shows as Sold. Preview any theme with your own shop's details, or open the live demo with sample data. Nothing on your website changes until you publish.</p></div></div>
@if($errors->any())<p class="notice error" role="alert">⚠ {{ $errors->first() }}</p>
@endif

<div class="ts-bar" id="ts-branding" aria-label="Branding for every theme preview">
<form method="POST" action="{{ route('ra.website.themes.branding') }}" enctype="multipart/form-data">@csrf
<div><label for="logo_source">Logo</label><select id="logo_source" name="logo_source">
<option value="website" @selected($branding['logo_source'] === 'website') @disabled(!$branding['has_website_logo'])>My website logo{{ $branding['has_website_logo'] ? '' : ' (none yet)' }}</option>
<option value="upload" @selected($branding['logo_source'] === 'upload')>Upload a logo</option>
<option value="none" @selected($branding['logo_source'] === 'none')>No logo</option></select></div>
<div><label for="logo">Upload (PNG, JPG, WebP, 1 MB)</label><input id="logo" name="logo" type="file" accept="image/png,image/jpeg,image/webp"></div>
<div><label for="colour_mode">Colours</label><select id="colour_mode" name="colour_mode">
<option value="theme" @selected($branding['colour_mode'] === 'theme')>Theme colours</option>
<option value="logo" @selected($branding['colour_mode'] === 'logo')>Match my logo</option>
<option value="manual" @selected($branding['colour_mode'] === 'manual')>Choose a colour</option></select></div>
<div><label for="primary">Main colour</label><input id="primary" name="primary" type="color" value="{{ $branding['wanted'] ?? '#2583eb' }}"></div>
<div><label for="font">Font</label><select id="font" name="font"><option value="theme" @selected($branding['font'] === 'theme')>Theme font</option>
@foreach($fonts as $k => $f)<option value="{{ $k }}" @selected($branding['font'] === $k)>{{ $f[0] }}</option>
@endforeach</select></div>
<div><button class="btn">Save branding</button></div>
<div class="tiny" id="ts-brand-now">Now: @if($branding['primary'])<span class="ts-swatch" style="background:{{ $branding['primary'] }}"></span> {{ $branding['primary'] }}@if($branding['adjusted']) (darkened for readable text)@endif
@else theme colours
@endif · {{ $branding['font'] === 'theme' ? 'theme font' : $fonts[$branding['font']][0] }} · {{ $branding['logo_url'] ? 'logo on' : 'no logo' }}. Used in every preview.</div>
</form></div>

@if($store)
<div class="card" id="ts-store">
<p><b>Website licence:</b> @if($licence) yours ({{ $licence->source === 'grant' ? 'granted by Repair Access' : 'paid' }}) @else not yet — the one-off £{{ number_format(config('ra_storefront_themes.licence_pence', 85000) / 100, 2) }} licence includes one standard design. You see every amount before you confirm. @endif</p>
@if($site && $site->status === 'installed')<p><b>Your theme site:</b> {{ $site->subdomain }} shows {{ $site->theme_slug }} {{ $site->version }}. @if($site->live_at)Live on <b>{{ $site->live_domain }}</b>. @endif
@if($golive)<a class="btn small light" href="{{ route('ra.website.themes.golive') }}">Go live on my main domain</a>
@endif</p>
@endif
<p class="tiny">Changing your logo, colours or font is always free.</p>
</div>
@endif
<div class="card">
<p><b>Your website now:</b> {{ $live ? 'published theme '.$live : 'the standard design' }}@if($draft && $draft !== $live) · <b>Chosen, not published:</b> {{ $draft }}
@endif</p>
@if($publishEnabled)
<div class="actions">
@if($draft && $draft !== $live)<form method="POST" action="{{ route('ra.website.themes.publish') }}" onsubmit="return confirm('Publish the chosen theme to your connected website?')">@csrf<button class="btn">Publish chosen theme</button></form>
@endif
@if($live)<form method="POST" action="{{ route('ra.website.themes.unpublish') }}" onsubmit="return confirm('Go back to the standard design?')">@csrf<button class="btn light">Back to standard design</button></form>
@endif
</div>
@else
<p class="tiny">Publishing to your website opens when the Theme Shop is released. You can preview and choose now.</p>
@endif
</div>

<nav class="ts-filters" id="ts-filters" aria-label="Filter themes">
<a class="btn small {{ $filter ? 'light' : '' }}" data-filter="" href="{{ route('ra.website.themes') }}" @if(!$filter) aria-current="true" @endif>All ({{ count($cards) }})</a>
@foreach($filters as $k => $label)
<a class="btn small {{ $filter === $k ? '' : 'light' }}" data-filter="{{ $k }}" href="{{ route('ra.website.themes', ['filter' => $k]) }}" @if($filter === $k) aria-current="true" @endif>{{ $label }} ({{ count(array_filter($cards, fn ($c) => in_array($k, $c['filter_keys'], true))) }})</a>
@endforeach
</nav>

<div class="ts-grid dual-on" id="ts-grid">
@foreach($cards as $t)
@php($mine = $t['claim'] && (int) $t['claim']->ra_shop_id === $shop && ($t['claim']->status ?? 'sold') === 'sold')
@php($held = $t['claim'] && ($t['claim']->status ?? 'sold') === 'held')
@php($sold = $t['claim'] && !$mine && !($held && (int) $t['claim']->ra_shop_id === $shop))
<article class="ts-card" data-filters="{{ implode(' ', $t['filter_keys']) }}" data-theme="{{ $t['slug'] }}" @if($filter && !in_array($filter, $t['filter_keys'], true)) hidden @endif>
<a class="ts-shot{{ $t['thumbnail_mobile'] ? ' dual' : '' }}" href="{{ $t['status'] === 'ready' ? route('ra.website.themes.preview', [$t['slug'], $t['version']]) : '#' }}" target="_blank" rel="noopener" aria-label="Preview {{ $t['name'] }} with my shop">
<img src="{{ route('ra.website.themes.thumb', [$t['slug'], $t['version']]) }}" alt="Desktop view of {{ $t['name'] }}" loading="lazy" decoding="async" width="600" height="800">
@if($t['thumbnail_mobile'])<img class="ts-mobile" src="{{ route('ra.website.themes.thumb', [$t['slug'], $t['version'], 'view' => 'mobile']) }}" alt="Mobile view of {{ $t['name'] }}" loading="lazy" decoding="async" width="390" height="844">
@endif</a>
<div class="ts-body">
<h2>{{ $t['name'] }} <span class="pill">{{ $t['version'] }}</span>
@if($mine)<span class="pill approved">Yours</span>@elseif($held && !$sold)<span class="pill pending">In your checkout</span>@elseif($held)<span class="pill pending">Reserved</span>@elseif($sold)<span class="pill rejected">Sold</span>@elseif($t['status'] !== 'ready')<span class="pill pending">Coming soon</span>@else<span class="pill approved">Available</span>@endif</h2>
<div class="ts-tags">@foreach($t['filter_keys'] as $k)<span>{{ $filters[$k] }}</span>@endforeach</div>
<p class="tiny">{{ $t['description'] }}</p>
@if($store)<p class="tiny ts-price"><b>{{ ($prices[$t['slug']] ?? 0) > 0 ? 'Premium design £'.number_format($prices[$t['slug']] / 100, 2) : 'Standard design'.($licence ? '' : ' (included with the website licence)') }}</b></p>
@endif
@if($t['status'] === 'ready')
<div class="actions">
<a class="btn small" href="{{ route('ra.website.themes.preview', [$t['slug'], $t['version']]) }}" target="_blank" rel="noopener">Preview with my shop ↗</a>
<a class="btn small light" href="{{ \App\Services\RaThemeShop::demoUrl($t) }}" target="_blank" rel="noopener">Live demo ↗</a>
@if(!$sold && ($store || !$claim || $mine))<a class="btn small light" href="{{ route('ra.website.themes.use', [$t['slug'], $t['version']]) }}">{{ $mine ? 'Update my site' : 'Use this theme' }}</a>
@endif
</div>
@endif
</div></article>
@endforeach
</div>
<p class="card empty" id="ts-empty" @if(!$filter || count(array_filter($cards, fn ($c) => in_array($filter, $c['filter_keys'], true)))) hidden @endif><b>No themes match this filter yet.</b> <a href="{{ route('ra.website.themes') }}">Show all themes</a></p>
<script>
(function () {
  var nav = document.getElementById('ts-filters'), cards = document.querySelectorAll('#ts-grid .ts-card'), empty = document.getElementById('ts-empty');
  nav.addEventListener('click', function (e) {
    var a = e.target.closest('a[data-filter]'); if (!a) return; e.preventDefault();
    var f = a.getAttribute('data-filter'), shown = 0;
    cards.forEach(function (c) { var ok = !f || (' ' + c.dataset.filters + ' ').indexOf(' ' + f + ' ') > -1; c.hidden = !ok; if (ok) shown++; });
    nav.querySelectorAll('a').forEach(function (x) { var on = x === a; x.classList.toggle('light', !on); if (on) x.setAttribute('aria-current', 'true'); else x.removeAttribute('aria-current'); });
    empty.hidden = shown > 0; history.replaceState(null, '', a.href);
  });
})();
</script>
@endsection
