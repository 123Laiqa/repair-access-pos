<!DOCTYPE html>
<html lang="en-GB">
<head>
<meta charset="utf-8">
<title>{{ $name }} Trade | Phones and tablets for shops</title>
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="description" content="Phones and tablets for phone shops and resellers. Open a trade account with {{ $name }} to see prices and order.">
@if($state['test'])<meta name="robots" content="noindex, nofollow">@endif
{!! \App\Services\TradeSite\GoLive::mark($design) !!}
@if($state['shop']['logo'])<link rel="icon" href="{{ $state['shop']['logo'] }}">@endif
<link rel="stylesheet" href="/trade/assets/trade.css?v={{ $v }}">
<link rel="stylesheet" href="/trade/assets/design-1.css?v={{ $v }}" data-css="1"@if($design !== 1) media="not all"@endif>
<link rel="stylesheet" href="/trade/assets/design-2.css?v={{ $v }}" data-css="2"@if($design !== 2) media="not all"@endif>
</head>
<body>
<div id="site"></div>
<noscript><p style="padding:40px;text-align:center">Please switch JavaScript on to use this website.</p></noscript>
<script type="application/json" id="boot" nonce="{{ $nonce }}">{!! json_encode(['state' => $state, 'design' => $design, 'csrf' => $csrf], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE) !!}</script>
@foreach(['footer', 'trade', 'design-1', 'design-2'] as $f)
<script nonce="{{ $nonce }}" src="/trade/assets/{{ $f }}.js?v={{ $v }}"></script>
@endforeach
<script nonce="{{ $nonce }}">T.init()</script>
</body>
</html>
