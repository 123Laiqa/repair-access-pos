<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex">
<title>{{ $card['name'] ?? 'Shop not available' }} · Repair Access</title>
<style>body{margin:0;font-family:system-ui,-apple-system,Segoe UI,Roboto,sans-serif;background:#f3f6fb;color:#0f2340}main{max-width:520px;margin:40px auto;padding:0 18px}.card{background:#fff;border-radius:18px;padding:26px;box-shadow:0 8px 28px rgba(15,35,64,.08)}h1{margin:0 0 6px;font-size:26px}.sub{color:#5b6b85;margin:0 0 18px}.btn{display:block;text-align:center;background:#1463c7;color:#fff;text-decoration:none;padding:14px;border-radius:12px;font-weight:700;margin-top:12px}.btn.alt{background:#e8f0fb;color:#1463c7}ul{padding-left:18px;color:#33445f}li{margin:6px 0}.tiny{font-size:13px;color:#5b6b85}</style></head>
<body><main><div class="card">
@if($card)
<h1>{{ $card['name'] }}</h1><p class="sub">Shop, book a repair or sell your device in the Repair Access app.</p>
<ul>@foreach($card['branches'] as $b)<li><strong>{{ $b['name'] }}</strong>@if($b['address'])<br>{{ $b['address'] }}@endif</li>@endforeach</ul>
<a class="btn" href="{{ $appUrl }}">Open in the app</a>
@if(!empty($web))<a class="btn alt" href="https://{{ $web }}">Visit the shop's website</a>@endif
<p class="tiny">If the app does not open, it may not be installed on this phone yet.</p>
@elseif($seller)
<h1>Shop unavailable</h1><p class="sub">This shop is not taking app orders right now. Please try again later.</p>
@else
<h1>Shop not found</h1><p class="sub">This link is not active. Check the QR code or ask the shop for its current link.</p>
@endif
</div></main></body></html>
