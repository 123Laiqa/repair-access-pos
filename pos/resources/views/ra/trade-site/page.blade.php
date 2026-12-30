<!DOCTYPE html>
<html lang="en-GB">
<head>
<meta charset="utf-8">
<title>{{ $name }} B2B | Phones and tablets for shops</title>
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="description" content="Phones and tablets for phone shops and resellers. Open a B2B account with {{ $name }} to see prices and order.">
@if($state['test'])<meta name="robots" content="noindex, nofollow">@endif
{!! \App\Services\TradeSite\GoLive::mark($design) !!}
@if($state['shop']['logo'])<link rel="icon" href="{{ $state['shop']['logo'] }}">@endif
{{-- Styles and scripts are in the page: it is one request, so no design can arrive half dressed. --}}
@foreach(['trade' => null, 'banners' => null, 'design-1' => 1, 'design-2' => 2] as $f => $n)
<style nonce="{{ $nonce }}"@if($n) data-css="{{ $n }}"@if($design !== $n) media="not all"@endif @endif>{!! \App\Services\TradeSite\Pictures::own($f.'.css') !!}</style>
@endforeach
</head>
<body>
<div id="site"></div>
<noscript><p style="padding:40px;text-align:center">Please switch JavaScript on to use this website.</p></noscript>
<script type="application/json" id="boot" nonce="{{ $nonce }}">{!! json_encode(['state' => $state, 'design' => $design, 'csrf' => $csrf], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE) !!}</script>
@foreach(['footer', 'trade', 'banners', 'design-1', 'design-2'] as $f)
<script nonce="{{ $nonce }}">{!! \App\Services\TradeSite\Pictures::own($f.'.js') !!}</script>
@endforeach
<script nonce="{{ $nonce }}">T.init()</script>
@include('ra.live_chat._tag')
</body>
</html>
