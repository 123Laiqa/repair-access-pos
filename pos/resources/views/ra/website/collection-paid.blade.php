<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex,nofollow"><title>Repair payment status</title>
<style>body{font-family:system-ui,sans-serif;margin:0;background:#f3f5f7;color:#172331}main{max-width:38rem;margin:8vh auto;padding:2rem;background:white;border-radius:1rem}h1{font-size:1.6rem}p{line-height:1.6}a{color:#075c68}</style></head><body><main>
@if($mode==='test')<p><strong>Test payment — no real charge</strong></p>@endif
@if($state==='paid')<h1>Payment received</h1><p>Reference {{ $ref }}. Paid online £{{ number_format($paid/100,2) }}. Estimated balance £{{ number_format(($total-$paid)/100,2) }}.</p><p>@if($collection ?? true)Your collection time is requested, not confirmed. The shop will contact you to agree the collection.@elseif(($method??'store')==='postal')The shop will contact you with posting instructions. Do not send your device until arrangements are confirmed.@else The shop will contact you to confirm your preferred visit.@endif</p>
@elseif($state==='expired')<h1>Payment expired</h1><p>No repair has been arranged. The payment session expired without payment. Start a new request or choose another repair method.</p>
@else<h1>Payment not confirmed</h1><p>Reference {{ $ref }}. Please wait for payment verification or contact the shop before paying again. A repair is not confirmed.</p><p><a href="{{ url()->full() }}">Refresh payment status</a></p>@endif
<p><a href="/">Return to the shop</a></p>
</main></body></html>
