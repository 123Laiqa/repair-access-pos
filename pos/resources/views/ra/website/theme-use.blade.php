@extends('ra.layout')
@section('title', 'Use this theme')
@section('topbar', 'Website Management')
@section('content')
<div class="pagehead"><div><span class="eyebrow">Theme Shop</span><h1>Use “{{ $t['name'] }}”</h1>
<p class="sub">Check where this design will go before you confirm.</p></div></div>
@if($errors->any())<p class="notice error" role="alert">⚠ {{ $errors->first() }}</p>
@endif
<div class="card" id="use-target" style="max-width:720px">
<dl>
<dt>Shop</dt><dd>{{ $shopName }}</dd>
<dt>Design</dt><dd>{{ $t['name'] }} ({{ $t['version'] }})@if($owner && (int) $owner === $shop) — already yours
@endif</dd>
<dt>Your theme site</dt><dd><b>{{ \App\Services\RaWebsiteLive::previewHost($shop) ?? $host }}</b> <span class="tiny">({{ $store ? 'installed here automatically after payment' : 'staging record only: no live address is created yet' }})</span></dd>
<dt>Branding</dt><dd>@if($branding['primary'])<span style="display:inline-block;width:14px;height:14px;border-radius:4px;vertical-align:middle;background:{{ $branding['primary'] }}"></span> {{ $branding['primary'] }}
@else theme colours
@endif · {{ $branding['font'] === 'theme' ? 'theme font' : $fonts[$branding['font']][0] }} · {{ $branding['logo_url'] ? 'your logo' : 'no logo' }}</dd>
<dt>Your live website</dt><dd>{{ $live ? 'Stays on '.$live : 'Stays on the standard design' }} until you publish. Nothing is replaced automatically.</dd>
</dl>
@if($store && $quote)
<div id="use-quote"><h2>What you pay</h2>
@if($quote['kind'] === 'same')<p>{{ $quote['active'] ? 'This design is on your site now. Updating your site is free.' : 'You already bought this design. Switching back to it is free.' }}</p>
@elseif($quote['kind'] === 'unavailable')<p class="notice error">This premium design has no price yet, so it cannot be bought today.</p>
@else
<table><tbody>@foreach($quote['lines'] as $l)<tr><td>{{ $l['label'] }}</td><td style="text-align:right">£{{ number_format($l['pence'] / 100, 2) }}</td></tr>@endforeach
<tr><th>Total</th><th style="text-align:right" id="use-total">£{{ number_format($quote['total'] / 100, 2) }}</th></tr></tbody></table>
@if($quote['kind'] === 'switch')<p class="tiny">You already have a website licence, so you only pay for the new design. Designs you bought before stay reserved for you, and switching back to them is free.</p>
@endif
@if($quote['total'] > 0 && !\App\Services\RaThemeStore::purchasesClosed())<p class="tiny">{{ str_ends_with(\App\Services\RaThemeStore::gateway()->name(), '_live') ? '' : 'Test payments only: no money is taken. ' }}The design is held for you for {{ (int) config('ra_storefront_themes.hold_minutes', 30) }} minutes while you pay; if payment fails it goes back to the gallery.</p>
@endif
@endif
</div>
@endif
<p>Your catalogue, prices, stock, branches and services are used automatically. Once you confirm, this design is reserved for your shop and other shops see it as Sold.</p>
@if($owner && (int) $owner !== $shop)
<p class="notice error">This design belongs to another shop.</p>
@elseif(!$store && $claim && $claim->theme_slug !== $t['slug'])
<p class="notice error">Your shop already has its own design. Changing to another design is not available yet.</p>
@elseif($store && $quote && $quote['kind'] === 'unavailable')
<p><a class="btn light" href="{{ route('ra.website.themes') }}">Back to themes</a></p>
@elseif($store && $quote && $quote['total'] > 0 && \App\Services\RaThemeStore::purchasesClosed())
<p class="notice" data-purchases-closed>Theme purchases open soon. You can preview this design with your shop now, and Repair Access can add it to your account in the meantime.</p>
<p><a class="btn light" href="{{ route('ra.website.themes.preview', [$t['slug'], $t['version']]) }}" target="_blank" rel="noopener">Preview with my shop ↗</a> <a class="btn light" href="{{ route('ra.website.themes') }}">Back to themes</a></p>
@else
<form method="POST" action="{{ route('ra.website.themes.use.submit', [$t['slug'], $t['version']]) }}">@csrf
@if($store && $quote)<input type="hidden" name="total" value="{{ $quote['total'] }}">
@endif
<label><input type="checkbox" name="confirm" value="1"> I want {{ $t['name'] }} for {{ $shopName }}@if($store && $quote && $quote['total'] > 0) and agree to pay £{{ number_format($quote['total'] / 100, 2) }}
@endif</label>
<div class="actions"><button class="btn">{{ $store && $quote && $quote['total'] > 0 ? 'Continue to payment' : ($store && $quote && $quote['kind'] === 'same' && !$quote['active'] ? 'Switch back (free)' : 'Use this theme') }}</button> <a class="btn light" href="{{ route('ra.website.themes.preview', [$t['slug'], $t['version']]) }}" target="_blank" rel="noopener">Preview with my shop ↗</a>
<a class="btn light" href="{{ route('ra.website.themes') }}">Back to themes</a></div>
</form>
@endif
</div>
@endsection
