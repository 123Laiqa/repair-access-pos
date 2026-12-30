@php
    // The staff portal address serves the free-trial pages but not /features, /pricing or /demo, which live
    // on the static sales site. With RA_PUBLIC_SITE_HOST set these point there; unset, they stay as they were.
    $raSiteHome = \App\Support\RaPortalHosts::salesUrl('/', url('/'));
    $raSiteFeatures = \App\Support\RaPortalHosts::salesUrl('features', route('ra.site.features'));
    $raSitePricing = \App\Support\RaPortalHosts::salesUrl('pricing', route('ra.site.pricing'));
    $raSiteDemo = \App\Support\RaPortalHosts::salesUrl('demo', route('ra.site.demo'));
@endphp
<!doctype html>
<html lang="en">
<head><meta charset="utf-8">
    
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#f5f9ff">
    @if(config('ra_trial.show_test_links'))<meta name="robots" content="noindex,nofollow">@endif
    <title>@yield('title', 'POS for repair and phone shops') · Repair Access</title>
    <style>
        :root{--brand:#2583eb;--brand2:#096cd0;--dark:#122c49;--ink:#213c59;--muted:#61758e;--sky:#eaf4ff;--stroke:#dce8f4;--ok:#21804c;--radius:16px}
        *{box-sizing:border-box}body{margin:0;background:#f7faff;color:var(--ink);font:16px/1.6 Inter,system-ui,-apple-system,Segoe UI,Arial,sans-serif}
        a{color:var(--brand);text-decoration:none}a:hover{text-decoration:underline}
        :focus-visible{outline:3px solid #85b9fb;outline-offset:2px}
        .wrap{max-width:1140px;margin:0 auto;padding:0 22px}
        .testbar{background:#fff4df;color:#7a5508;font-size:13px;text-align:center;padding:7px 12px;border-bottom:1px solid #f1dcae}
        header.site{background:#fff;border-bottom:1px solid var(--stroke);position:sticky;top:0;z-index:5}
        header.site .wrap{display:flex;align-items:center;justify-content:space-between;height:70px;gap:16px}
        .brand{display:flex;align-items:center;gap:10px;color:var(--dark);font-weight:800;font-size:19px;letter-spacing:-.5px}.brand:hover{text-decoration:none}
        .mark{display:grid;place-items:center;width:34px;height:34px;border-radius:10px;background:linear-gradient(140deg,#409aff,#1370de);color:#fff;font-weight:800}
        nav.main{display:flex;gap:22px;align-items:center}nav.main a{color:#4c637d;font-weight:600}nav.main a.on{color:var(--brand)}nav.main a.btn{color:#fff}
        .btn{display:inline-flex;align-items:center;justify-content:center;gap:8px;background:var(--brand);border:1px solid var(--brand);color:#fff;font-weight:700;border-radius:10px;padding:11px 18px;cursor:pointer;font:inherit;font-weight:700}
        .btn:hover{background:var(--brand2);text-decoration:none}.btn.soft{background:#edf5ff;border-color:#d9e9fc;color:#1668c0}.btn.big{padding:14px 24px;font-size:17px}
        .hero{padding:72px 0 56px;background:radial-gradient(circle at 80% 0,#dfedff,transparent 45%)}
        .hero h1{font-size:clamp(32px,4.6vw,52px);line-height:1.1;letter-spacing:-1.5px;color:var(--dark);margin:10px 0 18px;max-width:760px}
        .eyebrow{text-transform:uppercase;color:var(--brand);font-size:12px;font-weight:800;letter-spacing:1.6px}
        .lead{font-size:19px;color:var(--muted);max-width:640px;margin:0 0 28px}
        .cta-row{display:flex;gap:12px;flex-wrap:wrap;align-items:center}.small{font-size:14px;color:var(--muted)}
        section.block{padding:56px 0}section.block h2{font-size:clamp(25px,3vw,34px);color:var(--dark);letter-spacing:-.8px;margin:0 0 10px}
        .grid3{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:18px}.grid2{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:18px}
        .card{background:#fff;border:1px solid var(--stroke);border-radius:var(--radius);padding:24px;box-shadow:0 8px 32px rgba(30,68,118,.05)}
        .card h3{margin:0 0 6px;color:var(--dark);font-size:18px}.card p{margin:0;color:var(--muted)}
        .icon{font-size:26px;display:block;margin-bottom:8px}
        .price{font-size:46px;font-weight:800;color:var(--dark);letter-spacing:-1.5px}.price small{font-size:17px;color:var(--muted);font-weight:600;letter-spacing:0}
        ul.ticks{list-style:none;padding:0;margin:14px 0}ul.ticks li{padding:5px 0 5px 28px;position:relative}ul.ticks li::before{content:'✓';position:absolute;left:0;color:var(--ok);font-weight:800}
        .steps{counter-reset:s;display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:16px}.steps .card{position:relative;padding-top:46px}
        .steps .card::before{counter-increment:s;content:counter(s);position:absolute;top:14px;left:24px;width:26px;height:26px;border-radius:50%;background:var(--sky);color:var(--brand);font-weight:800;display:grid;place-items:center;font-size:14px}
        .form-card{max-width:620px;margin:40px auto 60px;background:#fff;border:1px solid var(--stroke);border-radius:20px;padding:34px;box-shadow:0 30px 70px rgba(25,72,135,.09)}
        .form-card h1{font-size:28px;color:var(--dark);letter-spacing:-.8px;margin:6px 0 6px}
        label{display:block;font-size:13px;font-weight:750;margin:0 0 6px;color:#476078}
        input,select{width:100%;border:1px solid #cfdfed;border-radius:9px;padding:11px 12px;color:var(--dark);background:#fff;min-height:44px;font:inherit}
        .field{margin-bottom:16px}.row2{display:grid;grid-template-columns:1fr 1fr;gap:14px}
        .check{display:flex;gap:10px;align-items:flex-start;margin:14px 0;font-size:15px;font-weight:400;color:var(--ink)}.check input{width:auto;min-height:0;margin-top:5px}
        .hint{font-size:13px;color:var(--muted);margin-top:5px}.hint.ok{color:var(--ok)}.hint.bad{color:#a53333}
        .notice{border-radius:10px;padding:12px 15px;margin:0 0 17px;background:#e9f8f0;color:#176a41;border:1px solid #b9e8d0}
        .notice.error{background:#fff0f0;color:#a53333;border-color:#f3c1c1}.notice.test{background:#fff8e8;color:#7a5508;border-color:#f1dcae}.notice ul{margin:6px 0 0;padding-left:20px}
        .addr{display:flex;align-items:stretch}.addr span{display:flex;align-items:center;background:#f3f7fc;border:1px solid #cfdfed;border-right:0;border-radius:9px 0 0 9px;padding:0 10px;color:var(--muted);font-size:14px;white-space:nowrap}.addr input{border-radius:0 9px 9px 0}
        .summary{background:#f6faff;border:1px solid var(--stroke);border-radius:12px;padding:16px 18px;margin:16px 0}.summary dt{font-size:13px;color:var(--muted)}.summary dd{margin:0 0 10px;font-weight:700;color:var(--dark)}
        .progress{display:flex;gap:6px;margin:0 0 18px;font-size:12px;font-weight:700;color:#99a7b9}.progress span{flex:1;border-top:4px solid #e3ecf6;padding-top:6px}.progress span.on{border-color:var(--brand);color:var(--brand)}
        .sample{display:inline-block;background:#fff4df;color:#94680f;font-size:11px;font-weight:800;border-radius:999px;padding:3px 9px;text-transform:uppercase;letter-spacing:.8px}
        table.demo{width:100%;border-collapse:collapse;font-size:14px}table.demo th{text-align:left;color:#8191a5;font-size:11px;text-transform:uppercase;letter-spacing:.7px;padding:10px;background:#f8fbff}table.demo td{padding:10px;border-top:1px solid #eaf0f6}
        footer.site{border-top:1px solid var(--stroke);background:#fff;padding:28px 0;color:var(--muted);font-size:14px}footer.site .wrap{display:flex;justify-content:space-between;gap:16px;flex-wrap:wrap}
        @media(max-width:880px){.grid3,.steps{grid-template-columns:1fr 1fr}nav.main a.hide-sm{display:none}}
        @media(max-width:600px){.brand{font-size:16px;white-space:nowrap;gap:8px}.mark{width:30px;height:30px}nav.main a{white-space:nowrap}nav.main .btn{padding:8px 11px;font-size:14px}header.site .wrap{padding:0 14px}.grid3,.grid2,.steps,.row2{grid-template-columns:1fr}.form-card{padding:22px;margin:20px 12px 40px}nav.main{gap:12px}.hero{padding:44px 0 36px}}
    </style>
</head>
<body>
@if($testMode ?? false)<div class="testbar" role="note">Test site: sample data only. No real payments are taken and no real emails are sent.</div>@endif
<header class="site"><div class="wrap">
    <a class="brand" href="{{ $raSiteHome }}"><span class="mark">R</span>Repair Access</a>
    <nav class="main" aria-label="Main">
        <a class="hide-sm {{ request()->routeIs('ra.site.features') ? 'on' : '' }}" href="{{ $raSiteFeatures }}">Features</a>
        <a class="hide-sm {{ request()->routeIs('ra.site.pricing') ? 'on' : '' }}" href="{{ $raSitePricing }}">Pricing</a>
        <a class="hide-sm {{ request()->routeIs('ra.site.demo') ? 'on' : '' }}" href="{{ $raSiteDemo }}">See a demo</a>
        @auth<a href="{{ route('ra.home') }}">Open POS</a>@else<a href="{{ route('ra.login') }}">Sign in</a>@endauth
        @guest<a class="btn" href="{{ route('ra.trial.form') }}">Start free trial</a>@endguest
    </nav>
</div></header>
<main>@yield('content')</main>
<footer class="site"><div class="wrap">
    <span>© {{ date('Y') }} Repair Access</span>
    <span><a href="{{ $raSiteFeatures }}">Features</a> · <a href="{{ $raSitePricing }}">Pricing</a> · <a href="{{ $raSiteDemo }}">Demo</a> · <a href="{{ route('ra.legal.terms') }}">Terms</a> · <a href="{{ route('ra.legal.privacy') }}">Privacy</a> · <a href="{{ route('ra.login') }}">Sign in</a></span>
</div></footer>
@include('ra._eye')
</body>
</html>
