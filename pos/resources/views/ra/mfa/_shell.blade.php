<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex">
<title>@yield('title') · Repair Access</title>
<style>body{margin:0;font-family:system-ui,-apple-system,Segoe UI,Roboto,sans-serif;background:#f4f7fb;color:#172e43}.box{max-width:460px;margin:7vh auto;background:#fff;border:1px solid #d6e0ea;border-radius:16px;padding:28px}
h1{font-size:22px;margin:0 0 8px}p{line-height:1.5}.sub{color:#4c5e6b}label{display:block;font-weight:600;margin:14px 0 6px}input{width:100%;box-sizing:border-box;height:44px;border:1px solid #c9d3df;border-radius:10px;padding:0 12px;font-size:18px}
.btn{display:inline-block;margin-top:16px;width:100%;height:44px;border:0;border-radius:10px;background:#12568d;color:#fff;font-weight:700;font-size:16px;cursor:pointer}.link{background:none;border:0;color:#12568d;cursor:pointer;padding:0;font-size:14px}
.err{background:#fef2f2;border:1px solid #fecaca;color:#991b1b;border-radius:10px;padding:10px;margin:10px 0}.qr{display:flex;justify-content:center;margin:14px 0}.mono{font-family:ui-monospace,Menlo,monospace;letter-spacing:.06em;background:#f1f5f9;padding:8px;border-radius:8px;text-align:center;word-break:break-all}
.codes{display:grid;grid-template-columns:1fr 1fr;gap:6px;font-family:ui-monospace,Menlo,monospace}.codes span{background:#f1f5f9;border-radius:8px;padding:8px;text-align:center}</style></head>
<body><main class="box">@yield('body')
<form method="POST" action="{{ route('ra.logout') }}" style="margin-top:18px;text-align:center">@csrf<button class="link" type="submit">Sign out</button></form></main>@include('ra._eye')</body></html>
