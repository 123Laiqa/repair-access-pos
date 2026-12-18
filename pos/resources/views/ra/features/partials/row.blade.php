@php
  $F = \App\Support\RaShopFeatures::class;
  $f = $features[$key];
  $kids = array_values(array_filter($childrenOf[$key] ?? [], fn ($k) => isset($features[$k])));
  $extraDeps = array_values(array_filter($F::DEPENDS[$key] ?? [], fn ($d) => ($parentOf[$key] ?? null) !== $d));
  $paused = $f['entitled'] && $f['preferred'] && !$f['enabled'] && !empty($f['paused_by']);
  $kept = in_array($key, $F::KEEP_WHEN_PARENT_OFF, true);
  $mfStatus = !$f['entitled'] ? 'plan' : ($paused ? 'paused' : ($f['enabled'] ? 'on' : 'off'));
  $mfSettings = ($catalogue ?? false) && $f['enabled'] && isset($F::SETTINGS[$key]) && \Illuminate\Support\Facades\Route::has($F::SETTINGS[$key]) ? route($F::SETTINGS[$key]) : null;
@endphp
<article class="mf-item" data-mf-item data-mf-key="{{ $key }}" data-mf-status="{{ $mfStatus }}" data-mf-text="{{ strtolower($group.' '.$f['name'].' '.$f['description']) }}">
<div class="mf-head">
<h3>{{ $f['name'] }}
@if(!$f['entitled'])<span class="mf-state plan">Outside your plan</span>
@elseif($paused)<span class="mf-state paused">Paused</span>
@else<span class="mf-state {{ $f['enabled'] ? 'on' : 'off' }}">{{ $f['enabled'] ? 'On' : 'Off' }}</span>@endif
@isset($connections[$key])<span class="mf-state {{ $connections[$key]['connected'] ? 'on' : 'off' }}">{{ $connections[$key]['connected'] ? 'Connected' : 'Not connected' }}</span>@endisset
</h3>
@if($f['entitled'])
<form method="POST" action="{{ route('ra.features.preference', $key) }}">@csrf
<input type="hidden" name="enabled" value="{{ $f['preferred'] ? '0' : '1' }}">
@if($catalogue ?? false)
<button class="mf-switch" type="submit" role="switch" aria-checked="{{ $f['preferred'] ? 'true' : 'false' }}" aria-label="{{ $f['name'] }}: turn {{ $f['preferred'] ? 'off' : 'on' }}"><span class="mf-track" aria-hidden="true"><span class="mf-knob"></span></span><span class="mf-switch-label">{{ $f['preferred'] ? 'On' : 'Off' }}</span></button></form>
@else
<button class="btn {{ $f['preferred'] ? 'light' : '' }} small" aria-label="Turn {{ $f['preferred'] ? 'off' : 'on' }} {{ $f['name'] }}">Turn {{ $f['preferred'] ? 'off' : 'on' }}</button></form>
@endif
@endif
</div>
<p>{{ $f['description'] }}</p>
@isset($connections[$key])<p class="mf-meta">{{ $connections[$key]['label'] }}. Turning a feature on and connecting its account are separate steps.</p>@endisset
@if($paused)<p class="mf-meta">Paused because {{ implode(' and ', $f['paused_by']) }} {{ count($f['paused_by']) > 1 ? 'are' : 'is' }} off. Your choice is kept and comes back when {{ count($f['paused_by']) > 1 ? 'they are' : 'it is' }} switched on.</p>
@elseif(!$f['entitled'])<p class="mf-meta">Contact your platform administrator for access. Your saved preference is {{ $f['preferred'] ? 'on' : 'off' }}.</p>
@elseif(!$f['preferred'] && collect($F::DEPENDS[$key] ?? [])->contains(fn ($d) => !($features[$d]['enabled'] ?? false)))<p class="mf-meta">Also needs {{ collect($F::DEPENDS[$key])->filter(fn ($d) => !($features[$d]['enabled'] ?? false))->map(fn ($d) => $F::DEFINITIONS[$d]['name'])->join(' and ') }} to be on before it works.</p>@endif
@if($extraDeps)<p class="mf-meta">Also needs: {{ collect($extraDeps)->map(fn ($d) => $F::DEFINITIONS[$d]['name'] . (($features[$d]['enabled'] ?? false) ? '' : ' (off)'))->join(', ') }}</p>@endif
@if($kept && isset($parentOf[$key]))<p class="mf-meta">Stays available when {{ $F::DEFINITIONS[$parentOf[$key]]['name'] }} is off, so existing sales can be refunded and accounts closed.</p>@endif
@if(in_array($key, $F::WIND_DOWN, true))<p class="mf-meta">When off: no new jobs can start; existing jobs and history stay available to finish.</p>@endif
<p class="mf-meta">Changed by: shop owner</p>
@if($mfSettings)<a class="btn light small mf-settings" href="{{ $mfSettings }}">Settings</a>@endif
@if($f['enabled'])
@if($key === 'royal-mail')<a href="{{ route('ra.royal-mail.settings') }}">Manage Royal Mail connection</a>@endif
@if($key === 'website-customer-receipts')<a href="{{ route('ra.website.customer-emails') }}">Manage customer emails</a>@endif
@if($key === 'website-merchandising')<a href="{{ route('ra.website.home-sections') }}">Manage Buy homepage</a> · <a href="{{ route('ra.seo.index') }}">SEO &amp; Google profile</a>@endif
@endif
@if($kids)
<details class="mf-children">
<summary>{{ count($kids) }} {{ count($kids) === 1 ? 'sub-feature' : 'sub-features' }}{{ !$f['enabled'] && $f['entitled'] ? ' (paused while this is off)' : '' }}</summary>
@foreach($kids as $k)
@include('ra.features.partials.row', ['key' => $k, 'depth' => ($depth ?? 0) + 1])
@endforeach
</details>
@endif
</article>
