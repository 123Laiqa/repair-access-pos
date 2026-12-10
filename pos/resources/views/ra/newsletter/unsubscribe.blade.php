<!doctype html><html lang="en"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex">
<title>Unsubscribe · {{ $shopName }}</title>
<style>body{font-family:system-ui,sans-serif;max-width:520px;margin:60px auto;padding:0 18px;color:#1f2937}button{background:#1d4ed8;color:#fff;border:0;border-radius:8px;padding:12px 18px;font-size:16px}</style>
<h1>{{ $shopName }}</h1>
@if($done)<p>You are unsubscribed. {{ $s->email }} will not receive marketing emails from {{ $shopName }}.</p>
@else<p>Stop marketing emails from {{ $shopName }} to {{ $s->email }}?</p>
<form method="post">@csrf<button type="submit">Unsubscribe</button></form>@endif
</html>
