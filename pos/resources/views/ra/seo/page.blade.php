<!doctype html>
<html lang="en-GB">
<head><meta charset="utf-8">

<meta name="viewport" content="width=device-width,initial-scale=1">
<title>{{ $page['title'] }}</title>
<meta name="description" content="{{ $page['description'] }}">
<link rel="canonical" href="{{ $base }}/{{ $page['path'] }}">
<meta property="og:type" content="{{ $page['type'] === 'product' ? 'product' : 'website' }}">
<meta property="og:title" content="{{ $page['title'] }}">
<meta property="og:description" content="{{ $page['description'] }}">
<meta property="og:url" content="{{ $base }}/{{ $page['path'] }}">
<meta property="og:site_name" content="{{ $site['name'] }}">
@if(!empty($page['photos']))<meta property="og:image" content="{{ $page['photos'][0]['url'] }}">@elseif($site['logo'])<meta property="og:image" content="{{ $site['logo'] }}">@endif
@if($site['favicon'])<link rel="icon" href="{{ $site['favicon'] }}">@endif
@if($jsonLd)<script type="application/ld+json">{!! json_encode($jsonLd, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>@endif
<style>
:root{--ink:#14213d;--muted:#5b6475;--line:#e3e7ee;--accent:#0b63ce;--bg:#f6f8fb}
*{box-sizing:border-box}body{margin:0;font:16px/1.55 system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;color:var(--ink);background:var(--bg)}
header,main,footer{max-width:960px;margin:0 auto;padding:16px}
header{display:flex;align-items:center;gap:12px}header img{height:40px;width:auto}header a{color:var(--ink);text-decoration:none;font-weight:700}
nav.crumbs{font-size:14px;color:var(--muted)}nav.crumbs a{color:var(--muted)}
h1{font-size:clamp(24px,4vw,34px);line-height:1.2;margin:8px 0 12px}
.card{background:#fff;border:1px solid var(--line);border-radius:12px;padding:16px;margin:16px 0}
table{width:100%;border-collapse:collapse}td,th{padding:10px 6px;border-bottom:1px solid var(--line);text-align:left}td.price{text-align:right;font-weight:700;white-space:nowrap}
.cta{display:inline-block;background:var(--accent);color:#fff;padding:12px 18px;border-radius:10px;text-decoration:none;font-weight:700}
ul.links{columns:2;padding-left:18px}@media(max-width:600px){ul.links{columns:1}}
.muted{color:var(--muted)}footer{font-size:14px;color:var(--muted)}
</style>
</head>
<body>
<header>
<a href="/">@if($site['logo'])<img src="{{ $site['logo'] }}" alt="{{ $site['name'] }}">@else{{ $site['name'] }}@endif</a>
</header>
<main>
<nav class="crumbs" aria-label="Breadcrumb"><a href="/">Home</a>
@if(in_array($page['type'], ['repair', 'service'], true)) › <a href="/repairs">Repairs</a> › <a href="/repairs/{{ $page['brand_slug'] }}">{{ $page['brand'] }}</a>@endif
@if($page['type'] === 'service') › <a href="/{{ $page['model_path'] }}">{{ $page['item']['name'] }}</a>@endif
@if($page['type'] === 'branch') › <a href="/branches">Our shops</a>@endif
</nav>
<h1>{{ $page['h1'] }}</h1>
@if(!empty($page['photos']))
<div class="photos" style="display:flex;gap:8px;overflow-x:auto;margin:0 0 16px">@foreach($page['photos'] as $n => $ph)<img src="{{ $ph['url'] }}" alt="{{ $ph['alt'] ?: $page['h1'].' photo '.($n + 1) }}" loading="{{ $n ? 'lazy' : 'eager' }}" style="height:220px;max-width:100%;object-fit:cover;border-radius:10px;border:1px solid var(--line)">@endforeach</div>
@endif

@if($page['type'] === 'repair')
<p>{{ $page['description'] }}</p>
<div class="card"><table><thead><tr><th>Repair</th><th style="text-align:right">Price</th></tr></thead><tbody>
@foreach($page['item']['services'] as $sv)<tr><td>@if(isset($page['service_pages'][$sv[0]]))<a href="/{{ $page['service_pages'][$sv[0]] }}">{{ $sv[0] }}</a>@else{{ $sv[0] }}@endif</td><td class="price">{{ count(array_unique(array_values((array) ($page['item']['branchRepairPrices']->{$sv[0]} ?? [])))) > 1 ? 'from ' : '' }}£{{ \App\Services\RaSeo::money((float) $sv[1]) }}</td></tr>@endforeach
</tbody></table></div>
<p><a class="cta" href="{{ $page['book_url'] ?? $booking }}">Request this repair</a></p>
@if($related)<div class="card"><h2>Other {{ $page['brand'] }} repairs</h2><ul class="links">@foreach($related as $r)<li><a href="/{{ $r['path'] }}">{{ $r['item']['name'] }}</a></li>@endforeach</ul></div>@endif

@elseif($page['type'] === 'service')
<p>{{ $page['description'] }}</p>
<div class="card">
<p style="font-size:28px;font-weight:800;margin:0">{{ $page['from'] ? 'From ' : '' }}£{{ \App\Services\RaSeo::money($page['price']) }}</p>
<p class="muted">{{ $page['service'] }} for {{ $page['item']['brand'] ? $page['item']['brand'].' ' : '' }}{{ $page['item']['name'] }}@if($page['from']) · price depends on the branch you choose @endif</p>
<p><a class="cta" href="{{ $page['book_url'] }}">Book this repair</a></p>
</div>
@if($related)<div class="card"><h2>Other {{ $page['item']['name'] }} repairs</h2><ul class="links">@foreach($related as $r)<li><a href="/{{ $r['path'] }}">{{ $r['service'] }} · £{{ \App\Services\RaSeo::money($r['price']) }}</a></li>@endforeach</ul></div>@endif

@elseif($page['type'] === 'product')
@php($i = $page['item'])
<div class="card">
<p style="font-size:28px;font-weight:800;margin:0">£{{ \App\Services\RaSeo::money((float) $i['price']) }}</p>
<p class="muted">{{ collect([$i['storage'] ?? null, $i['colour'] ?? null, $i['grade'] ?? null])->filter()->implode(' · ') }}</p>
<p>In stock. Collect and pay in store.</p>
<p><a class="cta" href="{{ $page['buy_url'] ?? '/' }}">{{ isset($page['buy_url']) ? 'Buy now' : 'See it in our shop' }}</a></p>
</div>

@elseif($page['type'] === 'branch')
@php($b = $page['branch'])
<div class="card">
<p>{{ collect([$b['address_line1'], $b['address_line2'], $b['city'], $b['postcode']])->filter()->implode(', ') }}</p>
@if($b['landline'] || $b['mobile'])<p>Phone: <a href="tel:{{ preg_replace('/[^0-9+]/', '', $b['landline'] ?: $b['mobile']) }}">{{ $b['landline'] ?: $b['mobile'] }}</a></p>@endif
@if($b['hours'])<table><tbody>@foreach($b['hours'] as $h)<tr><td>{{ $h['day'] }}</td><td class="price">{{ $h['closed'] || !$h['opens'] ? 'Closed' : substr($h['opens'],0,5).'–'.substr($h['closes'],0,5) }}</td></tr>@endforeach</tbody></table>
@elseif($b['hours_text'])<p>{{ $b['hours_text'] }}</p>@endif
@if($b['map_profile_url'])<p><a href="{{ $b['map_profile_url'] }}" rel="noopener">Directions on Google Maps</a></p>@endif
</div>
<p><a class="cta" href="{{ $booking }}">Request a repair</a></p>

@else
<p>{{ $page['description'] }}</p>
<div class="card"><ul class="links">@foreach($list as $r)<li><a href="/{{ $r['path'] }}">{{ $r['type'] === 'branch' ? $r['branch']['name'] : $r['item']['name'] }}</a></li>@endforeach</ul></div>
@endif
</main>
<footer>
<p>{{ $site['name'] }}@foreach($site['branches'] as $b) · <a href="/branches/{{ \App\Services\RaSeo::slug($b['name']) }}">{{ $b['name'] }}</a>@endforeach · <a href="/repairs">Repairs</a></p>
</footer>
@include('ra.live_chat._tag')
</body>
</html>
