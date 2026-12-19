<!doctype html><html lang="en-GB"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex">
<title>Stop offers · {{ $shopName }}</title>
<style>body{font-family:system-ui,-apple-system,Segoe UI,sans-serif;margin:0;background:#f5f7fa;color:#17212b}main{max-width:560px;margin:0 auto;padding:24px 16px}
.card{background:#fff;border:1px solid #d6e0ea;border-radius:14px;padding:18px;margin-bottom:16px}.ok{background:#e7f6ec;border-color:#8cc9a0}
button{background:#12568d;color:#fff;border:0;border-radius:8px;padding:12px 18px;font-size:16px;cursor:pointer}.muted{color:#4c5e6b}</style></head><body><main>
<p class="muted">{{ $shopName }}</p><h1>Stop {{ $label }} offers</h1>
@if($done)
<div class="card ok" role="status"><strong>Done. You won't get offers by {{ $label }} from {{ $shopName }}.</strong></div>
<p class="muted">You'll still get messages about your own repairs and orders.</p>
@else
<div class="card"><p>Tap the button to stop offers, giveaways and news by {{ $label }} from {{ $shopName }}.</p>
<p class="muted">Messages about your own repairs and orders will still arrive.</p>
<form method="POST">@csrf<button>Stop {{ $label }} offers</button></form></div>
@endif
</main></body></html>
