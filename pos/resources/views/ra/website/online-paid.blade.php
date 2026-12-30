<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex,nofollow"><title>Payment status</title>
<style>body{font-family:system-ui,sans-serif;margin:0;background:#f3f5f7;color:#172331}main{max-width:38rem;margin:8vh auto;padding:2rem;background:white;border-radius:1rem}h1{font-size:1.6rem}p{line-height:1.6}a{color:#075c68}</style></head><body><main>
@if($mode === 'test')<p><strong>Test payment — no real customer purchase</strong></p>@endif
@if($state === 'paid')<h1>Payment received</h1><p>Thank you. Your order <strong>{{ $ref }}</strong> is paid. The shop will let you know when it is ready.</p>
@elseif($state === 'expired')<h1>Payment expired</h1><p>Order {{ $ref }} was cancelled. Your items have been released.</p>
@elseif($state === 'cancelled')<h1>Payment not completed</h1><p>Your order <strong>{{ $ref }}</strong> is saved, and you can pay at the store instead. No payment was taken.</p>
@else<h1>Payment being confirmed</h1><p>We are checking your payment for order <strong>{{ $ref }}</strong> with the payment provider. Please do not pay a second time. Refreshing this page checks again.</p><p><a href="{{ url()->full() }}">Refresh payment status</a></p>@endif
<p><a href="/">Return to the shop</a></p>
</main>@include('ra.live_chat._tag')</body></html>
