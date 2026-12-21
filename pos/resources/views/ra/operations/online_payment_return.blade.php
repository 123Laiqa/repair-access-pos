<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex,nofollow"><title>Payment status</title>
<style>body{font-family:system-ui,sans-serif;margin:0;background:#f3f5f7;color:#172331}main{max-width:38rem;margin:8vh auto;padding:2rem;background:white;border-radius:1rem}h1{font-size:1.6rem}p{line-height:1.6}a{color:#075c68}</style></head><body><main>
@if($mode === 'test')<p><strong>Test payment — no real customer purchase</strong></p>@endif
@if($completed)<h1>Payment confirmed</h1><p>The shop has recorded this payment. Ask the shop for your receipt and collection details.</p>
@elseif($expired)<h1>Checkout expired without payment</h1><p>The shop has confirmed the checkout is closed. Contact the shop if you still want to buy the items.</p>
@else<h1>Payment confirmation pending</h1><p>The shop is checking this existing payment with the payment provider. Refreshing this page checks again; it never takes a second payment. Please do not pay a second time while the outcome is being checked.</p>@endif
<p><a href="{{ url()->current() }}">Refresh payment status</a></p>
</main></body></html>
