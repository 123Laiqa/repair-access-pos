<!doctype html><html lang="en-GB"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex,nofollow"><title>{{ $title }} · {{ $shop }}</title>
<style>*{box-sizing:border-box}body{font-family:system-ui,sans-serif;margin:0;padding:16px;background:#f3f5f7;color:#172331}main{max-width:34rem;margin:5vh auto;padding:24px 20px;background:#fff;border-radius:16px;box-shadow:0 1px 3px #0002}h1{font-size:1.5rem;margin:4px 0 8px}p{line-height:1.5;margin:8px 0}.shop{font-weight:700;color:#475569}.ref{margin:16px 0;padding:12px 14px;border-radius:12px;background:#f1f5f9}.ref b{display:block;font-size:1.2rem;letter-spacing:.02em;overflow-wrap:anywhere}dl{margin:0}dl div{display:flex;justify-content:space-between;gap:16px;padding:9px 0;border-top:1px solid #e2e8f0}dt{color:#475569}dd{margin:0;font-weight:650;text-align:right;overflow-wrap:anywhere}.buttons{display:grid;gap:10px;margin-top:18px}.buttons a{display:block;min-height:48px;padding:13px;border:2px solid #172331;border-radius:12px;text-align:center;font-weight:700;text-decoration:none;color:#172331}.buttons a:first-child{background:#172331;color:#fff}.buttons a:focus-visible{outline:3px solid #2563eb;outline-offset:2px}</style></head><body><main>
<p class="shop">{{ $shop }}</p>
@if($mode === 'test')<p><strong>Test payment — no real charge</strong></p>@endif
<h1 role="status">{{ $title }}</h1>
<p>{{ $next }}</p>
<div class="ref">Reference<b>{{ $ref }}</b></div>
<dl>@foreach($lines as $label => $value)<div><dt>{{ $label }}</dt><dd>{{ $value }}</dd></div>@endforeach</dl>
@if($email)<p>{{ $email }}</p>@endif
<div class="buttons"><a href="{{ $status }}">Check status</a><a href="/">Return to homepage</a></div>
</main>@include('ra.live_chat._tag')</body></html>
