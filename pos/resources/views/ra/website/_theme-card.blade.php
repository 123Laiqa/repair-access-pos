@php($mine = $t['claim'] && (int) $t['claim']->ra_shop_id === $shop && ($t['claim']->status ?? 'sold') === 'sold')
@php($active = $mine && $store && $site && $site->status === 'installed' && $site->theme_slug === $t['slug'])
@php($pr = $prices[$t['slug']] ?? ['tier' => 'standard', 'price' => 0])
@php($held = $t['claim'] && ($t['claim']->status ?? 'sold') === 'held')
@php($sold = $t['claim'] && !$mine && !($held && (int) $t['claim']->ra_shop_id === $shop))
<article class="ts-card" data-filters="{{ implode(' ', $t['filter_keys']) }}" data-theme="{{ $t['slug'] }}" @if($filter && !in_array($filter, $t['filter_keys'], true)) hidden @endif>
<a class="ts-shot{{ $t['thumbnail_mobile'] ? ' dual' : '' }}" href="{{ $t['status'] === 'ready' ? route('ra.website.themes.preview', [$t['slug'], $t['version']]) : '#' }}" target="_blank" rel="noopener" aria-label="Preview {{ $t['name'] }} with my shop">
<img src="{{ route('ra.website.themes.thumb', [$t['slug'], $t['version']]) }}" alt="Desktop view of {{ $t['name'] }}" loading="lazy" decoding="async" width="600" height="800">
@if($t['thumbnail_mobile'])<img class="ts-mobile" src="{{ route('ra.website.themes.thumb', [$t['slug'], $t['version'], 'view' => 'mobile']) }}" alt="Mobile view of {{ $t['name'] }}" loading="lazy" decoding="async" width="390" height="844">
@endif</a>
<div class="ts-body">
<h2>{{ $t['name'] }} <span class="pill">{{ $t['version'] }}</span>
@if($active)<span class="pill approved">Yours · on your site</span>@elseif($mine)<span class="pill approved">Yours</span>@elseif($held && !$sold)<span class="pill pending">In your checkout</span>@elseif($held)<span class="pill pending">Reserved</span>@elseif($sold)<span class="pill rejected">Sold</span>@elseif($t['status'] !== 'ready')<span class="pill pending">Coming soon</span>@else<span class="pill approved">Available</span>@endif</h2>
@if(!empty($t['only_shops']))<p class="tiny"><b>Made for your shop. Other shops can’t see it.</b></p>
@endif
<div class="ts-tags">@foreach($t['filter_keys'] as $k)<span>{{ $filters[$k] }}</span>@endforeach</div>
<p class="tiny">{{ $t['description'] }}</p>
@if($store)<p class="tiny ts-price"><b>@if($mine)Bought: switching to it is free
@elseif($pr['tier'] === 'premium'){{ $pr['price'] ? 'Premium design £'.number_format($pr['price'] / 100, 2) : 'Premium design: price coming soon' }}
@else Standard design{{ $licence ? '' : ' (included with the website licence)' }}
@endif</b></p>
@endif
@if($t['status'] === 'ready')
<div class="actions">
@if($pick)
@php($chosen = $choice && $choice->draft_theme === $t['slug'])
@if(!$sold && !($store && $pr['tier'] === 'premium' && !$pr['price']))
@if($chosen)<span class="pill approved">✓ Your theme</span>
@else<form method="POST" action="{{ route('ra.website.themes.choose') }}" style="margin:0">@csrf<input type="hidden" name="theme" value="{{ $t['slug'] }}"><input type="hidden" name="version" value="{{ $t['version'] }}"><button class="btn small" aria-label="Choose {{ $t['name'] }}">Choose this theme</button></form>
@endif
@endif
@endif
<a class="btn small {{ $pick ? 'light' : '' }}" href="{{ route('ra.website.themes.preview', [$t['slug'], $t['version']]) }}" target="_blank" rel="noopener">Preview with my shop ↗</a>
@if(empty($t['only_shops']))<a class="btn small light" href="{{ \App\Services\RaThemeShop::demoUrl($t) }}" target="_blank" rel="noopener">Live demo ↗</a>
@endif
@if(!$pick && !$sold && ($store || !$claim || $mine) && !($store && !$mine && $pr['tier'] === 'premium' && !$pr['price']))<a class="btn small light" href="{{ route('ra.website.themes.use', [$t['slug'], $t['version']]) }}">{{ $active || ($mine && !$store) ? 'Update my site' : ($mine ? 'Switch back to this design' : 'Use this theme') }}</a>
@endif
</div>
@endif
</div></article>
