<!doctype html>
<html lang="en">
<head><meta charset="utf-8">
    
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#f5f9ff">
    <title>@yield('title', 'Overview') · Repair Access</title>
    @if(auth()->check() && ($raWords = \App\Services\Phones\Words::page(auth()->user())))@include('ra.phones._words')@endif
    <style>
        :root{--brand:#2583eb;--dark:#122c49;--ink:#213c59;--muted:#71839b;--sky:#eaf4ff;--sky2:#f6faff;--stroke:#dce8f4;--paper:#fff;--shadow:0 8px 32px rgba(30,68,118,.055);--radius:16px}
        *{box-sizing:border-box}html{scroll-behavior:smooth}body{margin:0;background:#f4f8fd;color:var(--ink);font:14px/1.5 Inter,system-ui,-apple-system,Segoe UI,Arial,sans-serif}
        a{color:var(--brand);text-decoration:none}button,input,select,textarea{font:inherit}button{cursor:pointer}
        button:focus-visible,a:focus-visible,input:focus-visible,select:focus-visible,textarea:focus-visible,summary:focus-visible{outline:3px solid #85b9fb;outline-offset:2px}
        .app{min-height:100vh;display:flex}.sidebar{width:246px;flex:none;background:#fff;border-right:1px solid var(--stroke);padding:25px 14px;position:sticky;top:0;height:100vh;overflow-y:auto}
        .brand{display:flex;align-items:center;gap:10px;padding:3px 10px 28px;color:var(--dark);font-size:19px;font-weight:800;letter-spacing:-.6px}.brand-mark{display:grid;place-items:center;width:35px;height:35px;background:linear-gradient(140deg,#409aff,#1370de);color:#fff;border-radius:11px;font-weight:800;box-shadow:0 6px 14px #2583eb33}
        .nav-label{margin:18px 12px 8px;font-size:10px;font-weight:800;letter-spacing:1.7px;color:#99a7b9;text-transform:uppercase}.nav-link{display:flex;gap:12px;align-items:center;color:#60758c;font-weight:600;padding:11px 13px;margin:3px 0;border-radius:11px}.nav-link:hover,.nav-link.active{background:#eaf4ff;color:#1974da}.nav-icon{width:19px;text-align:center;font-size:17px}.nav-link.unavailable{opacity:.5;cursor:not-allowed}
        .nav-bottom{padding:16px 11px;margin-top:30px;border:1px solid var(--stroke);border-radius:13px;background:var(--sky2)}.nav-bottom b{color:var(--dark)}.nav-bottom p{margin:6px 0 0;color:var(--muted);font-size:12px}
        .work{min-width:0;flex:1}.topbar{height:76px;background:#fff;border-bottom:1px solid var(--stroke);display:flex;justify-content:space-between;align-items:center;padding:0 clamp(20px,3vw,44px);gap:15px}.topbar-title{font-weight:800;color:var(--dark)}.top-actions{display:flex;gap:14px;align-items:center}.account{display:flex;align-items:center;gap:9px}.avatar{display:grid;place-items:center;background:#dfedff;color:#1567bd;width:33px;height:33px;border-radius:12px;font-weight:800}.account small{display:block;color:var(--muted)}.menu-btn{display:none;background:#eaf4ff;color:var(--dark);border:0;border-radius:9px;padding:8px 11px}
        .page{max-width:1540px;margin:0 auto;padding:30px clamp(20px,3vw,44px) 55px}.eyebrow{text-transform:uppercase;color:var(--brand);font-size:11px;font-weight:800;letter-spacing:1.6px}.pagehead{display:flex;align-items:flex-start;justify-content:space-between;gap:14px;margin:0 0 24px;flex-wrap:wrap}h1{color:var(--dark);font-size:clamp(23px,2.5vw,31px);line-height:1.2;letter-spacing:-.8px;margin:6px 0 7px}h2{font-size:18px;letter-spacing:-.4px;color:var(--dark);margin:0 0 15px}h3{color:var(--dark);margin:0 0 9px;font-size:15px}.muted,.sub{color:var(--muted)}.sub{margin:2px 0 0}.tiny{font-size:12px;color:var(--muted)}
        .card,.panel{background:var(--paper);border:1px solid var(--stroke);border-radius:var(--radius);box-shadow:var(--shadow);padding:22px;margin-bottom:20px}.card.no-pad{padding:0}.grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:16px}.grid.two{grid-template-columns:repeat(2,minmax(0,1fr))}.stat{background:white;border:1px solid var(--stroke);border-radius:15px;padding:20px 21px;box-shadow:var(--shadow)}.stat .label{font-size:12px;color:#6c8097;font-weight:700}.stat strong{display:block;color:var(--dark);font-size:29px;margin:6px 0 4px;letter-spacing:-.7px}.stat .hint{font-size:12px;color:#89a0b5}.stat-icon{float:right;background:var(--sky);padding:9px 12px;border-radius:11px;color:var(--brand)}
        .btn,button.btn{background:var(--brand);border:1px solid var(--brand);border-radius:10px;color:white;font-weight:700;padding:10px 15px;display:inline-flex;gap:8px;align-items:center;justify-content:center;white-space:nowrap}.btn:hover{background:#096cd0}.btn.soft,button.soft{background:#edf5ff;border-color:#d9e9fc;color:#1668c0}.btn.danger{background:#fff2f2;border-color:#f9c6c6;color:#ac3030}.btn.light{background:white;color:var(--ink);border-color:var(--stroke)}.btn.small{padding:6px 10px;font-size:12px;border-radius:8px}.btn:disabled{opacity:.55;cursor:not-allowed}.actions{display:flex;gap:7px;align-items:center;flex-wrap:wrap}.actions form{display:inline-block}.inline{display:inline}.separator{border:0;border-top:1px solid var(--stroke);margin:20px 0}
        label{display:block;font-size:12px;font-weight:750;margin:0 0 6px;color:#476078}input,select,textarea{width:100%;border:1px solid #cfdfed;border-radius:9px;padding:10px 11px;color:var(--dark);background:#fff;min-height:41px}textarea{min-height:70px;resize:vertical}input::placeholder{color:#a3afbc}.form-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px}.field{margin-bottom:13px}.field.full{grid-column:1/-1}.field-help{display:block;margin:4px 0;color:var(--muted);font-size:11px}.input-search{max-width:340px}
        .table-wrap,.scroll{width:100%;overflow-x:auto}table{width:100%;border-collapse:collapse;min-width:650px}th{background:#f8fbff;color:#8191a5;font-size:11px;text-transform:uppercase;letter-spacing:.7px;font-weight:800;text-align:left;padding:14px 16px}td{padding:14px 16px;border-top:1px solid #eaf0f6;vertical-align:top}tbody tr:hover{background:#fcfdff}.table-sub{color:var(--muted);font-size:12px;margin-top:4px}.table-title{font-weight:800;color:var(--dark)}
        .pill{display:inline-flex;align-items:center;border-radius:999px;padding:4px 9px;font-size:11px;font-weight:800;background:#eaf4ff;color:#1b72ce;white-space:nowrap}.pill.approved,.pill.active{background:#e4f7ed;color:#21804c}.pill.pending{background:#fff4df;color:#94680f}.pill.suspended,.pill.rejected,.pill.disabled,.pill.archived{background:#ffe9e9;color:#ac3c3c}
        .notice{border-radius:10px;padding:12px 15px;margin:0 0 17px;background:#e9f8f0;color:#176a41;border:1px solid #b9e8d0}.notice.error{background:#fff0f0;color:#a53333;border-color:#f3c1c1}.notice ul{margin:7px 0 0}.empty{text-align:center;padding:37px 18px;color:var(--muted)}.empty-icon{font-size:36px;display:block;margin-bottom:5px}.empty b{display:block;color:var(--dark);font-size:15px}
        details.details{border:1px solid var(--stroke);border-radius:10px;background:#fff;margin:7px 0;padding:9px 11px}details.details summary{cursor:pointer;color:#1875da;font-weight:750;list-style:none}details.details summary::before{content:'› ';font-size:18px;vertical-align:middle}details.details[open]{background:#fcfdff}details.details .form-grid{margin-top:14px}.check-row{display:flex;align-items:center;gap:7px;padding:5px 0;color:#476078}.check-row input{width:auto;min-height:0}.checkbox-grid{display:flex;flex-wrap:wrap;gap:0 14px}.pagination{margin:13px}.lock{color:var(--muted);font-size:12px}.quick{display:flex;gap:11px;flex-wrap:wrap;margin:16px 0}.two-col{display:grid;grid-template-columns:1.3fr 1fr;gap:18px}.feature{background:linear-gradient(115deg,#e7f2ff,#fafcff);border:1px solid #dceafd;border-radius:15px;padding:20px;margin:0 0 20px}.feature b{display:block;color:#154e88;font-size:17px;margin-bottom:4px}
        .auth-screen{min-height:100vh;display:flex;justify-content:center;align-items:center;background:radial-gradient(circle at 70% 10%,#dfedff,transparent 40%),#f5f9ff;padding:35px 15px}.auth-card{background:white;width:100%;max-width:470px;border:1px solid var(--stroke);border-radius:20px;padding:33px;box-shadow:0 30px 70px rgba(25,72,135,.11)}.auth-card h1{font-size:27px}.auth-card .brand{padding:0 0 27px}.auth-card .btn{width:100%}.footnote{font-size:12px;color:var(--muted);text-align:center;margin-top:17px}
        @media(max-width:1150px){.grid{grid-template-columns:repeat(2,minmax(0,1fr))}.sidebar{width:218px}.two-col{grid-template-columns:1fr}}
        @media(max-width:800px){.sidebar{display:none;position:fixed;z-index:100;box-shadow:0 0 0 100vmax rgba(16,38,65,.33);height:100%;overflow:auto}.nav-open .sidebar{display:block}.menu-btn{display:block}.topbar{height:66px}.topbar-title{font-size:13px}.account small{display:none}}
        @media(max-width:610px){.grid,.grid.two,.form-grid{grid-template-columns:minmax(0,1fr)}.card:has(>table),.panel:has(>table){overflow-x:auto}.page{padding:23px 15px 40px}.topbar{padding:0 15px}.card,.panel{padding:17px}.stat{padding:17px}.account span.name{display:none}.pagehead .actions{width:100%}}

        .ra-lookup, .ra-bell, .ra-order-alert, .ra-account summary, .ra-nav-close {
            display: inline-flex; align-items: center; justify-content: center; gap: 6px;
            min-height: 40px; border: 1px solid var(--stroke); border-radius: 9px;
            padding: 6px 10px; background: white; color: var(--dark); font-weight: 650;
        }
        .ra-bell { min-width: 40px; padding: 6px; }
        .ra-header-left { min-width: 0; display: flex; align-items: center; gap: 12px; }
        .ra-header-left .topbar-title { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .ra-lookup { flex-shrink: 0; }
        .ra-lookup .ra-mobile-label { display: none; }
        .ra-account { position: relative; }
        .ra-account summary { cursor: pointer; list-style: none; }
        .ra-account summary::-webkit-details-marker { display: none; }
        .ra-account-panel { position: absolute; inset-inline-end: 0; top: calc(100% + 5px);
            width: max-content; max-width: min(220px, 90vw); padding: 12px; overflow-wrap: anywhere;
            z-index: 10; background: #fff; border: 1px solid var(--stroke);
            border-radius: 12px; box-shadow: var(--shadow); }
        .ra-account-panel p { margin: 0 0 8px; }
        .ra-account-panel a { display: block; padding: 6px 0; }
        .ra-account-panel button { width: 100%; }
        .ra-desktop { position: relative; }
        .ra-desktop summary { cursor: pointer; list-style: none; display: inline-flex; align-items: center; gap: 6px;
            min-height: 40px; border: 1px solid #b9d6f5; border-radius: 9px; padding: 6px 10px;
            background: #eaf4ff; color: #1567bd; font-weight: 700; white-space: nowrap; }
        .ra-desktop summary::-webkit-details-marker { display: none; }
        .ra-desktop-panel { position: absolute; inset-inline-end: 0; top: calc(100% + 5px); width: max-content;
            max-width: min(280px, 92vw); padding: 12px; z-index: 11; background: #fff; border: 1px solid var(--stroke);
            border-radius: 12px; box-shadow: var(--shadow); }
        .ra-desktop-panel ul { list-style: none; margin: 0 0 8px; padding: 0; }
        .ra-desktop-panel li { display: flex; justify-content: space-between; align-items: center; gap: 12px; padding: 6px 0; }
        .ra-desktop-panel li[data-recommended] { font-weight: 700; }
        .ra-desktop-soon { color: var(--muted); font-size: 12px; }
        @media (max-width:610px) { .ra-desktop .ra-desktop-long { display: none; }
            .topbar { position: relative; } .ra-desktop { position: static; }
            .ra-desktop-panel { top: calc(100% + 4px); left: 8px; right: 8px; inset-inline-end: 8px; width: auto; max-width: none; } }
        .ra-nav-search { margin: 0 8px 16px; }
        .ra-nav-search [role=status] { color: #526981; font-size: 12px; margin-top: 4px; }
        .ra-nav-search [role=status]:empty { display: none; }
        #ra-find-list { margin-top: 6px; display: grid; gap: 2px; }
        .ra-find-item { display: block; padding: 8px 10px; border-radius: 9px; color: #102641; text-decoration: none; font-size: 14px; font-weight: 700; line-height: 1.3; overflow-wrap: anywhere; }
        .ra-find-item small { display: block; font-size: 12px; font-weight: 500; color: #526981; margin-top: 1px; }
        .ra-find-item:hover, .ra-find-item:focus-visible, .ra-find-item.on { background: #e4efff; }
        #ra-navigation [hidden], .ra-bell[hidden], .ra-order-alert[hidden], .ra-account-panel [hidden] { display: none !important; }
        #ra-nav-dialog { padding: 15px; margin: 0; width: min(350px, 93vw);
            max-width: 100%; height: 100%; max-height: 100%; border: 0; color: var(--ink);
            overscroll-behavior: contain; }
        #ra-nav-dialog::backdrop { background: rgba(16,38,65,.4); }
        .ra-nav-close { float: right; position: relative; }
        #ra-nav-dialog .brand { padding-right: 70px; }
        @media (max-width:800px) {
            .ra-lookup .ra-mobile-label { display: inline; }
            .ra-lookup .ra-desktop-label { display: none; }
            .top-actions { gap: 6px; }
            .ra-header-left { gap: 8px; }
            /* A link to navigation also works on devices without dialog support. */
            .sidebar:target { display: block; position: static; height: auto; width: 100%;
                box-shadow: none; }
            .app:has(> .sidebar:target) { display: block; }
        }
        /* RA_SIDEBAR_GROUPING_V1 */
        .ra-nav-group{margin:7px 0;border-radius:11px}
        .ra-nav-group>summary{
            cursor:pointer;
            list-style:none;
            padding:12px 13px;
            color:#314d69;
            font-size:12px;
            font-weight:800;
            display:flex;
            align-items:center;
            justify-content:space-between;
        }
        .ra-nav-group>summary::-webkit-details-marker{display:none}
        .ra-nav-group>summary::after{content:'+';font-size:17px;color:#7b91aa}
        .ra-nav-group[open]>summary::after{content:'−'}
        .ra-nav-group[open]>summary{color:#1974da;background:#f3f8ff}
        .ra-nav-group .nav-link{margin-left:7px;font-size:12px}
    .counter-actions{display:grid;gap:6px;margin:12px 0}.counter-actions a{display:block;padding:9px 12px;border-left:4px solid #1472bd;border-radius:6px;background:#e8f2ff;color:#143f67;font-weight:700;line-height:1.35}.counter-actions a:nth-child(2){border-color:#177a59;background:#eaf6ef;color:#21533f}.counter-actions a:nth-child(3){border-color:#7454a1;background:#f3eff8;color:#52346e}.counter-actions a:nth-child(4){border-color:#ac690c;background:#fff3dc;color:#6e460a}.page .counter-actions{grid-template-columns:repeat(auto-fit,minmax(160px,1fr))}.counter-actions a:hover,.counter-actions a:focus-visible{text-decoration:underline}.sidebar .counter-action{border-left:4px solid #348ac4;background:#edf5fc;color:#234561}.sidebar .counter-action:nth-of-type(2){border-color:#258862;background:#edf8f2}.sidebar .counter-action:nth-of-type(3){border-color:#8962af;background:#f6f0fa}.sidebar .counter-action:nth-of-type(4){border-color:#c37b22;background:#fff4e0}.sidebar .counter-action:hover,.sidebar .counter-action:focus-visible{text-decoration:underline}</style>
@includeIf('ra.partials.frontend_site_theme')
@if(\App\Support\RaSimpler::on())@include('ra.partials.simpler')@endif
@include('ra.partials.appearance_style')
{{-- Owner, 18 Dec 2026: on the Old dashboard (SPT) the POS sidebar folds to icons so SPT's own menu shows in full. Hover or focus opens it.
     Owner, 19 Dec call: the same on every page. Once the pointer moves onto the page, the menu folds to icons so the page has
     the full width; pointing at the menu opens it again over the page, and moving away folds it. "Keep menu open" pins it. --}}
<style>
@media(min-width:801px){
.ra-rail .sidebar{width:68px;padding:20px 8px;overflow-x:hidden;transition:width .15s;z-index:60}
.ra-rail .sidebar:not(:hover):not(:focus-within) .nav-link{font-size:0;justify-content:center;padding:11px 0;gap:0}
.ra-rail .sidebar:not(:hover):not(:focus-within) .nav-link .nav-icon{font-size:17px}
.ra-rail .sidebar:not(:hover):not(:focus-within) :is(.nav-label,.nav-bottom,.ra-nav-search,.ra-nav-group,.ra-menu-edit-panel,.ra-menu-tools,.ra-menu-handle,.ra-menu-edit-btn,.ra-invite-nav){display:none!important}
.ra-rail .sidebar:not(:hover):not(:focus-within) .brand{font-size:0;justify-content:center}
.ra-rail .sidebar:not(:hover):not(:focus-within) .brand .brand-mark{font-size:16px}
.ra-rail .sidebar:is(:hover,:focus-within){width:246px;margin-right:-178px;box-shadow:8px 0 24px rgba(15,23,42,.12)}
}
.ra-pin{display:none;margin:10px 4px 0;font-size:11.5px;color:#6c8097;align-items:center;gap:6px;cursor:pointer}
.ra-pin input{width:auto;min-height:0;margin:0}
@media(min-width:801px){.ra-pin{display:flex}.ra-rail .sidebar:not(:hover):not(:focus-within) .ra-pin{display:none}}
</style>
@php $raPlaces = \App\Services\RaShopLayouts::for(auth()->user()); @endphp
@if($raPlaces['two'])@include('ra.layouts2.style')@includeWhen(in_array($raPlaces['key'], config('ra_layouts2.gated'), true), 'ra.layouts2.fresh')@elseif($raPlaces['nav'] !== 'side' || $raPlaces['summary'] === 'left')@include('ra.partials.layout_places')@endif
</head>
@php $raBody = $raPlaces['two'] ? 'l2 ra-nav-home l2b-'.$raPlaces['bar'].' l2f-'.$raPlaces['find'].' l2s-'.$raPlaces['job'].' l2k-'.$raPlaces['key'] : trim(($raPlaces['nav'] !== 'side' ? 'ra-nav-'.$raPlaces['nav'] : (request()->routeIs('ra.spt*') ? 'ra-rail' : '')).($raPlaces['summary'] === 'left' ? ' ra-sum-left' : '')); $ptMenu = \App\Services\Phones\PhoneMenu::on(auth()->user()); if ($ptMenu) $raBody = 'pt-menu'.(request()->routeIs('ra.phones*', 'ra.accounts*') ? ' pt-in' : ''); @endphp
<body @if($raBody) class="{{ $raBody }}" @endif>
@if($ptMenu)@include('ra.phones._menu_style')@endif
{{-- Owner, 19 Dec call (again): the menu is a slide-out bar. It starts folded to icons on every page (no flash of the full
     menu after clicking a feature), opens while the pointer is on it, and folds as soon as the pointer leaves. --}}
<script>(function(){if(/ra-nav-|pt-menu/.test(document.body.className))return;try{if(localStorage.getItem('repair-access.menu-pinned')!=='1'&&window.matchMedia('(min-width: 801px)').matches)document.body.classList.add('ra-rail');}catch(e){document.body.classList.add('ra-rail');}})();</script>
@auth
    <div class="app">
        @if($raPlaces['two'])@include('ra.layouts2.bar')@endif
        <aside class="sidebar" id="ra-sidebar" tabindex="-1">
          <div id="ra-navigation">
            <a class="brand" href="{{ route('ra.home') }}"><span class="brand-mark">R</span> {{ $ptMenu ? (\Illuminate\Support\Facades\DB::table('ra_shops')->where('id', auth()->user()->ra_shop_id)->value('name') ?: 'Repair Access') : 'Repair Access' }}</a>
            <div class="ra-nav-search" hidden>
                <label for="ra-find-page">Find a page</label>
                <input id="ra-find-page" type="search" placeholder="e.g. Google, VAT" autocomplete="off" maxlength="80"
                       aria-controls="ra-find-list" data-src="{{ route('ra.find_pages') }}">
                <div class="ra-find-panel"><div id="ra-nav-results" role="status"></div><div id="ra-find-list" hidden></div></div>
            </div>
            <label class="ra-pin"><input type="checkbox" id="raPinMenu"> Keep menu open</label>
            <nav id="ra-workspace-pages" aria-label="Workspace pages">
            @if($ptMenu)@include('ra.phones._menu')<details class="pt-g pt-rest"><summary>All other pages</summary>@endif
            @if(\App\Services\RaStarterMenus::active(auth()->user()))
            @include('ra.partials.starter_nav')
            @else
            {{-- RA_W64_ROLE_SIDEBAR_START --}}
            @php ob_start(); @endphp
            @include('ra.partials.full_nav')
            <div class="nav-bottom"><b>Release 1.8 · Pilot</b><p>POS, stock and trade job management. Check payment settings for the current online payment setup.</p></div>
                        
            @php
                $raSidebarHtml = \App\Support\RaRoleSidebarFilter::render(
                    ob_get_clean(),
                    auth()->user()
                );

                echo \App\Support\RaSidebarNavigation::render(
                    $raSidebarHtml,
                    auth()->user()
                );
            @endphp
            {{-- RA_W64_ROLE_SIDEBAR_END --}}
            @endif
            @if($ptMenu)</details>@endif
            </nav>
            @include('ra.partials.invite_nudge', ['where' => 'nav'])
          </div>
        </aside>
        <dialog id="ra-nav-dialog" aria-label="Workspace navigation">
            <button class="ra-nav-close" type="button">Close</button>
            <div id="ra-nav-host"></div>
        </dialog>
        <div class="work">
            <header class="topbar">
                <div class="ra-header-left">
                    <a class="ra-lookup" href="#ra-sidebar">
                        <span class="ra-mobile-label">@if($raPlaces['two']){!! \App\Support\RaLayoutLook::icon('menu') !!}@endif Menu</span><span class="ra-desktop-label">Find a page</span>
                    </a>
                    @if($raPlaces['two'] ? $raPlaces['bar'] === 'home' : $raPlaces['nav'] === 'home')<a class="ra-home-btn" href="{{ route('ra.pos') }}"><span aria-hidden="true">⌂</span> Home</a>@endif
                    <div class="topbar-title">@yield('topbar', 'Workspace')</div>
                </div>
                @if(auth()->user()->ra_shop_id && in_array(auth()->user()->ra_role, ['owner','manager','cashier','technician','staff'], true))
                <div class="ra-lookup-area" id="ra-lookup-area">
                    <form class="ra-lookup-form" id="ra-lookup-form" role="search" action="{{ route('ra.lookup') }}">
                        <label class="sr-only" for="ra-lookup-q">Search IMEI, SKU or product</label>
                        <input id="ra-lookup-q" name="q" type="search" placeholder="{{ \App\Services\Phones\OldWords::for(auth()->user()) ? 'Enter IMEI or barcode...' : 'Search IMEI, SKU or product' }}" autocomplete="off" enterkeyhint="search" maxlength="120" required>
                        <button type="submit">Search</button>
                    </form>
                    <section class="ra-lookup-results" id="ra-lookup-results" aria-labelledby="ra-lookup-title" hidden>
                        <div class="ra-lookup-head"><h2 id="ra-lookup-title">Search results</h2><button type="button" id="ra-lookup-close" aria-label="Close search results">×</button></div>
                        <p class="ra-lookup-summary" id="ra-lookup-summary" role="status" aria-live="polite"></p>
                        <div id="ra-lookup-list"></div>
                    </section>
                </div>
                @if(\App\Support\TestCopy::here())<span class="ra-test-copy" title="{{ \App\Support\TestCopy::NO }}">Test copy</span>@endif
                @php($raBranches = \App\Support\RaActiveBranch::allowed(auth()->user()))
                @php($raActive = \App\Support\RaActiveBranch::id(auth()->user()))
                @if($raBranches->isNotEmpty())
                <form class="ra-branch-chip" method="POST" action="{{ route('ra.active_branch') }}">@csrf
                    <span class="ra-branch-mark" aria-hidden="true">{{ strtoupper(substr($raBranches->firstWhere('id', $raActive)->name ?? 'B', 0, 1)) }}</span>
                    @if($raBranches->count() > 1)
                    <label class="sr-only" for="ra-branch-select">Working branch</label>
                    <select id="ra-branch-select" name="branch_id" onchange="this.form.submit()">@foreach($raBranches as $b)<option value="{{ $b->id }}" @selected($b->id === $raActive)>{{ $b->name }}</option>@endforeach</select>
                    @else<span class="ra-branch-name">{{ $raBranches->first()->name }}</span>@endif
                </form>
                @endif
                @endif
                <div class="top-actions">
                    @if($raPlaces['two'] && in_array($raPlaces['key'], config('ra_layouts2.gated'), true))<button type="button" class="ev-call ev-top" data-ev-call hidden>{!! \App\Support\RaLayoutLook::icon('call') !!}<span>Eva</span></button>@endif
                    @if(\App\Services\AgentChat\RaAgentChat::for(auth()->user()))
                    <link rel="stylesheet" href="{{ asset('css/ra-agent.css') }}?v={{ filemtime(public_path('css/ra-agent.css')) }}">
                    @include('ra.agent._views', ['ai' => false])
                    @endif
                    @if($raPlaces['two'] && $raPlaces['act'] !== 'none')
                    @php($raFlags = \App\Support\RaShopFeatures::states((int) auth()->user()->ra_shop_id))
                    @php($raAtCounter = in_array(auth()->user()->ra_role, ['owner', 'manager', 'cashier'], true))
                    @if($raAtCounter && in_array($raPlaces['act'], ['sale', 'both'], true) && $raFlags['retail-checkout']['enabled'] && !request()->routeIs('ra.checkout'))<a class="l2-act {{ $raPlaces['act'] === 'both' ? 'b' : '' }}" href="{{ route('ra.checkout') }}">Checkout</a>@endif
                    @if($raAtCounter && in_array($raPlaces['act'], ['book', 'both'], true) && $raFlags['retail-repairs']['enabled'] && !request()->routeIs('ra.fast_repair'))<a class="l2-act" href="{{ route('ra.fast_repair') }}">+ New repair</a>@endif
                    @endif
                    @include('ra.partials.invite_nudge', ['where' => 'header'])
                    @php($raNotifyPanel = \App\Services\RaNotificationPanel::available(auth()->user()) ? \App\Services\RaNotificationPanel::panel(auth()->user()) : null)
                    @if($raNotifyPanel)
                    <details class="ra-notify" data-ra-notify>
                        <summary aria-label="Notifications, {{ $raNotifyPanel['unread'] }} unread"><svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M18 8a6 6 0 0 0-12 0c0 6-2.5 7-2.5 8.5h17C20.5 15 18 14 18 8ZM10 20a2.3 2.3 0 0 0 4 0"/></svg>@if($raNotifyPanel['unread'])<span class="ra-notify-badge">{{ $raNotifyPanel['unread'] > 99 ? '99+' : $raNotifyPanel['unread'] }}</span>@endif</summary>
                        <div class="ra-notify-panel" role="region" aria-label="Unread notifications">
                            <div class="ra-notify-head"><b>Notifications</b><a href="{{ route('ra.notifications.settings') }}">Settings</a></div>
                            @forelse($raNotifyPanel['items'] as $item)
                            <a class="ra-notify-item" href="{{ $item['url'] }}"><b>{{ $item['title'] }}</b>@if($item['body'])<small>{{ $item['body'] }}</small>@endif</a>
                            @if(!empty($item['action']))<a class="btn small" data-notify-action style="margin:0 2px 8px" href="{{ $item['action']['url'] }}">{{ $item['action']['label'] }}</a>@endif
                            @empty
                            <p class="ra-notify-empty">You're all caught up.</p>
                            @endforelse
                            <div class="ra-notify-foot">@if($raNotifyPanel['unread'])<form method="POST" action="{{ route('ra.notifications.read-all') }}">@csrf<button class="btn light small" type="submit">Mark all as read</button></form>@endif
                            @if(Route::has('ra.repair_notifications.index') && in_array(auth()->user()->ra_role, ['owner','manager','cashier','technician'], true))<a href="{{ route('ra.repair_notifications.index') }}">Repair notifications</a>@endif</div>
                        </div>
                    </details>
                    <style>.ra-notify{position:relative}.ra-notify summary{list-style:none;cursor:pointer;display:grid;place-items:center;min-width:40px;height:40px;border-radius:10px;position:relative}.ra-notify summary::-webkit-details-marker{display:none}
                    .ra-notify-badge{position:absolute;top:2px;right:0;min-width:18px;height:18px;border-radius:9px;background:#c62828;color:#fff;font-size:11px;font-weight:800;display:grid;place-items:center;padding:0 4px}
                    .ra-notify-panel{position:absolute;right:0;top:46px;z-index:210;width:min(340px,92vw);background:#fff;border:1px solid #d6e0ea;border-radius:12px;box-shadow:0 12px 30px #10264126;padding:10px}
                    .ra-notify-head,.ra-notify-foot{display:flex;justify-content:space-between;align-items:center;gap:8px;padding:4px 2px}.ra-notify-item{display:block;border-top:1px solid #eef2f6;padding:9px 2px;color:inherit;text-decoration:none}.ra-notify-item:hover,.ra-notify-item:focus{background:#f6f9fc}
                    .ra-notify-item small{display:block;color:#4c5e6b}.ra-notify-empty{color:#4c5e6b;margin:8px 2px}</style>
                    @elseif(in_array(auth()->user()->ra_role, ['owner','manager','cashier','technician'], true))
                    <a class="ra-bell" hidden aria-label="Repair notifications" title="Repair notifications">
                        <svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M18 8a6 6 0 0 0-12 0c0 6-2.5 7-2.5 8.5h17C20.5 15 18 14 18 8ZM10 20a2.3 2.3 0 0 0 4 0"/></svg>
                    </a>
                    @endif
                    @php($orderAlertsEnabled = in_array(auth()->user()->ra_role, ['owner','manager','staff','cashier'], true) && auth()->user()->ra_status === 'active' && Route::has('ra.storefront.order-alerts') && \App\Support\RaShopFeatures::allows((int) auth()->user()->ra_shop_id, 'website-order-alerts'))
                    @if($orderAlertsEnabled)
                    <a hidden class="ra-order-alert" href="{{ route('ra.storefront.inbox',['unread'=>1]) }}"
                        data-order-alerts="{{ route('ra.storefront.order-alerts') }}" data-audience="{{ auth()->user()->ra_shop_id }}-{{ auth()->id() }}">
                        Orders <span data-order-count aria-live="polite" aria-atomic="true"></span>
                    </a>
                    @endif
                    @php($raDesktopBuilds = \App\Support\RaDesktopRelease::all())
                    <details class="ra-desktop" data-ra-desktop>
                        <summary aria-label="Download desktop app"><svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M12 3v11m0 0-4-4m4 4 4-4M4 17v2a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-2"/></svg><span class="ra-desktop-long">Download Desktop App</span></summary>
                        <div class="ra-desktop-panel">
                            <ul>
                                @foreach($raDesktopBuilds as $b)
                                <li data-os="{{ $b['os'] }}">
                                    <span>{{ $b['label'] }}</span>
                                    @if($b['available'])<a class="btn small" href="{{ route('ra.desktop.download', $b['os']) }}">Download {{ $b['version'] }}</a>
                                    @elseif($b['os'] === 'windows' && in_array(auth()->user()->ra_role, ['owner','manager'], true) && auth()->user()->ra_shop_id && \App\Support\RaWindowsTill::build())<a class="btn small" href="{{ route('ra.devices.index') }}#windows-app">Early version</a>
                                    @else<span class="ra-desktop-soon">Coming soon</span>@endif
                                </li>
                                @endforeach
                            </ul>
                            <a href="{{ route('ra.desktop.index') }}">About the desktop app</a>
                        </div>
                    </details>
                    @php($raAccountTools = \App\Services\Staff\RaAccountTools::on(auth()->user()))
                    @includeWhen($raAccountTools, 'ra.account._header')
                    <details class="ra-account">
                        <summary aria-label="Account for {{ auth()->user()->name }}"><span class="avatar" aria-hidden="true">{{ strtoupper(substr(auth()->user()->name,0,1)) }}</span><span class="name">Account</span></summary>
                        <div class="ra-account-panel">
                            <p><b>{{ auth()->user()->name }}</b><br>{{ ucwords(str_replace('_',' ',auth()->user()->ra_role)) }}</p>
                            @php($raSoundAlerts = \App\Support\RaSoundAlerts::available(auth()->user()))
                            @if($raSoundAlerts)
                            <a href="{{ route('ra.sounds.mine') }}" data-ra-sound="{{ route('ra.sounds.feed') }}" data-audience="{{ auth()->user()->ra_shop_id ?: 'platform' }}-{{ auth()->id() }}" data-poll="{{ config('ra_sounds.poll_seconds') }}">Sound settings</a>
                            @elseif($orderAlertsEnabled)
                            <button hidden type="button" data-order-sound class="btn light small" aria-pressed="false">Website order sound</button>
                            @endif
                            @if($raAccountTools)
                            <a href="{{ route('ra.my.profile') }}">My profile</a>
                            @foreach(\App\Services\Staff\RaAccountTools::shortcuts(auth()->user()) as $raLabel => $raUrl)<a href="{{ $raUrl }}">{{ $raLabel }}</a>@endforeach
                            @endif
                            @if(\App\Services\RaStaffHours::available(auth()->user()))<a href="{{ route('ra.hours') }}">Clock in and out</a>@endif
                            @unless(auth()->user()->ra_support_grant_id)<a href="{{ route('ra.account.emails') }}">Sign-in &amp; security</a>@endunless
                            @if(!auth()->user()->hasMfa() && auth()->user()->mfaRequired())<a href="{{ route('ra.mfa.setup') }}">Set up two-step sign-in</a>@endif
                            @if(config('ra_mobile_staff.enabled') && auth()->user()->ra_shop_id)<a href="{{ route('ra.mobile_sessions.index') }}">Signed-in phones</a>@endif
                            @if(config('ra_desktop_devices.enabled') && in_array(auth()->user()->ra_role ?? null, config('ra_desktop_devices.pin_roles', []), true))<a href="{{ route('ra.till_pin.edit') }}">Till PIN</a>@endif
                            @if(config('ra_customer_market.enabled') && auth()->user()->ra_role === 'owner' && auth()->user()->ra_shop_id && !auth()->user()->ra_support_grant_id)<a href="{{ route('ra.customer_app.index') }}">Customer app</a>@endif
                            @if(\App\Services\AgentPro\EvaReminders::on(auth()->user()))<a href="{{ route('ra.eva.alerts') }}">Reminders and alerts</a>@endif
                            @if(\App\Services\AgentPro\EvaShopNotes::on(auth()->user()))<a href="{{ route('ra.eva.notes') }}">What Eva remembers</a>@endif
                            @if(\App\Services\ShopJobs\ShopJobs::manages(auth()->user()))<a href="{{ route('ra.shop_jobs') }}">Repair Agent jobs</a>@endif
                            @if(\App\Services\ShopJobs\ShopJobs::repairs(auth()->user()))<a href="{{ route('ra.shop_jobs.late') }}">Late repair messages</a>@endif
                            @if(\App\Services\MyEmail\MyEmail::on(auth()->user()))<a href="{{ route('ra.my_email') }}">My emails</a>@endif
                            @if(\App\Services\Logins\Logins::for(auth()->user()))<a href="{{ route('ra.logins') }}">Logins</a>@endif
                            @if(auth()->user()->ra_role === 'owner' && auth()->user()->ra_shop_id && !auth()->user()->ra_support_grant_id)<a href="{{ route('ra.privacy_lock') }}">{{ \App\Services\RaShutdown::for(auth()->user()) ? 'Shut down my POS' : 'Privacy Lock' }}</a>@endif
                            @if(\App\Services\RaAppearance::enabled() && \App\Services\RaAppearance::eligible(auth()->user()))<a href="{{ route('ra.appearance.index') }}">Appearance</a>@endif
                            @if(\App\Services\RaTrialBilling::ownerHasPlan(auth()->user()))<a href="{{ route('ra.plan.index') }}">Plan and billing</a>@endif
                            @if(auth()->user()->ra_role === 'owner' && !auth()->user()->ra_support_grant_id && \Illuminate\Support\Facades\Route::has('ra.subscriptions.index') && \App\Services\RaSubscriptions::available())<a href="{{ route('ra.subscriptions.index') }}">Manage Subscriptions</a>@endif
                            @if(auth()->user()->ra_role === 'owner' && auth()->user()->ra_shop_id && !auth()->user()->ra_support_grant_id && \App\Services\RaWallet::walletOn())<a href="{{ route('ra.wallet') }}">Wallet</a>@endif
                            @if(\App\Services\Till\RaTillCare::canLock(auth()->user()))<a href="{{ route('ra.till-care.pin') }}">My PIN</a><a href="{{ route('ra.lock') }}" data-ra-lock role="button">{{ $raAccountTools ? 'Lock screen or change person' : 'Lock screen' }}</a>@endif
                            <a data-ra-account-settings hidden>Counter preferences</a>
                            <form action="{{ route('ra.logout') }}" method="POST">@csrf<button class="btn light small" type="submit">Log out</button></form>
                        </div>
                    </details>
                    @if(\App\Services\RaShutdown::for(auth()->user()) && !request()->routeIs('ra.shutdown'))
                    <a class="ra-shutdown" href="{{ route('ra.shutdown') }}" aria-label="Shut down my POS" title="Shut down my POS"><svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><path d="M12 3v9M6.3 6.8a8 8 0 1 0 11.4 0"/></svg><span>Shut down</span></a>
                    <style>.ra-shutdown{display:inline-flex;align-items:center;gap:7px;min-height:40px;padding:0 13px;border:1.5px solid #b3261e;border-radius:10px;color:#b3261e;background:#fff;font-weight:700;font-size:14px;text-decoration:none;white-space:nowrap}.ra-shutdown:hover{background:#fdecea}@media(max-width:1600px){.top-actions .ra-desktop summary{width:42px;padding:0;justify-content:center}.top-actions .ra-desktop summary>:not(svg){display:none}}@media(min-width:801px) and (max-width:1200px){.topbar{flex-wrap:wrap;height:auto!important;padding-top:8px!important;padding-bottom:8px!important}.topbar .ra-lookup-area{order:3;flex-basis:100%;max-width:none}}@media(max-width:360px){.top-actions{flex-wrap:wrap}}@media(max-width:1100px){.ra-shutdown span{display:none}.ra-shutdown{padding:0;width:42px;justify-content:center;flex:none}}</style>
                    @endif
                </div>
            </header>
            @if($raPlaces['two'] && \App\Services\RaShopLayouts::trying((int) auth()->user()->ra_shop_id))
            <div class="l2-try" role="status"><span>You are trying {{ $raPlaces['name'] }}. Only you see it until you use it for the shop.{{ \App\Services\RaShopLayouts::arranged((int) auth()->user()->ra_shop_id) ? ' It replaces your own button order, which is kept so you can go back.' : '' }}</span><span><form method="POST" action="{{ route('ra.layouts.try') }}">@csrf<button>Stop trying</button></form> <form method="POST" action="{{ route('ra.layouts.choose') }}">@csrf<input type="hidden" name="layout" value="{{ $raPlaces['key'] }}"><button class="yes">Use it for the shop</button></form></span></div>
            @endif
            <main class="page">
                @if($ptMenu && !\App\Services\RaAppWeb::inside() && request()->headers->get('Sec-Fetch-Dest') !== 'iframe')<a class="pt-help" href="{{ route(\App\Services\RaHelpGuides::available() ? 'ra.help' : 'ra.support') }}" aria-label="Help" title="Help">?</a>@endif
                @if(!$ptMenu && \App\Services\Phones\PhoneTrade::for(auth()->user()) && !\App\Services\RaAppWeb::inside() && request()->headers->get('Sec-Fetch-Dest') !== 'iframe')
                @include('ra.phones._quick')
                @endif
                @if(\App\Services\Marketing\Screens\Screens::on((int) auth()->user()?->ra_shop_id))
                @include('ra.marketing.screens._box')
                @endif
                @include('ra.live-support._banner')
                @includeWhen(\App\Services\Connector\Links::has(auth()->user()), 'ra.connector._waiting')
                @unless(\App\Services\RaAppWeb::inside())@include('ra.website-renewal._banner')@endunless
                @include('ra.mfa._window_banner')
                @includeWhen(!\App\Services\RaAppWeb::inside() && \App\Services\Grow\OwnDomain::remind(auth()->user()), 'ra.grow._domain_reminder')
                @if(session('message'))<div class="notice" role="status">{{ session('message') }}</div>@endif
                @if($errors->any())
                    <div class="notice error" role="alert"><b>Please check your details.</b><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
                @endif
                @if(!request()->routeIs('ra.marketing.screens*', 'ra.marketing.listing', 'ra.marketing.reminders', 'ra.marketing.waiting') && \App\Services\RaStarterMenus::active(auth()->user()))@include('ra.partials.section_tabs')@endif
                @include('ra.phones._sign')
                @yield('content')
                @include('ra.phones._grid_stock')
            </main>
        </div>
    </div>
    <script>
    (function () {
      // Owner, 19 Dec call: fold the menu to icons once the pointer moves onto the page (unless pinned open).
      const pin = document.getElementById('raPinMenu'), page = document.querySelector('.app > .sidebar + *');
      let pinned = false; try { pinned = localStorage.getItem('repair-access.menu-pinned') === '1'; } catch (e) {}
      const spt = document.body.classList.contains('ra-rail');
      if (pin) { pin.checked = pinned && !spt; pin.addEventListener('change', function () { try { localStorage.setItem('repair-access.menu-pinned', pin.checked ? '1' : '0'); } catch (e) {} document.body.classList.toggle('ra-rail', !pin.checked); }); }
      const fold = function () { if (!/ra-nav-|pt-menu/.test(document.body.className) && !(pin && pin.checked) && window.matchMedia('(min-width: 801px)').matches) document.body.classList.add('ra-rail'); };
      if (page && !spt) page.addEventListener('mouseenter', fold);
      const bar = document.getElementById('ra-sidebar');
      if (bar) bar.addEventListener('mouseleave', function () {
        // A clicked item keeps focus inside the menu, which would hold it open: let go of it so the menu folds.
        if (!(pin && pin.checked) && bar.contains(document.activeElement) && !document.activeElement.matches('input,select,textarea')) document.activeElement.blur();
        fold();
      });
    })();
    </script>
    <script>
    (() => {
        // Desktop app menu: put this computer's system first and close on outside click or Escape.
        const ua = (navigator.userAgentData && navigator.userAgentData.platform) || navigator.platform || navigator.userAgent || '';
        const os = /win/i.test(ua) ? 'windows' : (/mac/i.test(ua) && !/iphone|ipad/i.test(navigator.userAgent) ? 'macos' : null);
        if (os) {
            document.querySelectorAll('.ra-desktop-panel li[data-os="' + os + '"]').forEach(li => {
                li.setAttribute('data-recommended', '');
                li.parentNode.prepend(li);
            });
            document.querySelectorAll('[data-ra-desktop-page] [data-os="' + os + '"] [data-ra-desktop-recommended]').forEach(el => { el.hidden = false; });
        }
        const menu = document.querySelector('[data-ra-desktop]');
        if (!menu) return;
        document.addEventListener('click', e => { if (menu.open && !menu.contains(e.target)) menu.open = false; });
        document.addEventListener('keydown', e => {
            if (e.key === 'Escape' && menu.open) { menu.open = false; menu.querySelector('summary').focus(); }
        });
    })();
    </script>
    @if($raPlaces['two'])@include('ra.layouts2.script')@endif
    @include('ra.partials.find_script')
    <script>
    (() => {
        const sidebar = document.getElementById('ra-sidebar');
        const navigation = document.getElementById('ra-navigation');
        const pages = document.getElementById('ra-workspace-pages');
        const lookup = document.querySelector('.ra-lookup');
        const input = document.getElementById('ra-find-page');
        const results = document.getElementById('ra-nav-results');
        const dialog = document.getElementById('ra-nav-dialog');
        const compact = window.matchMedia('(max-width:800px)');
        const account = document.querySelector('.ra-account');
        const links = Array.from(pages.querySelectorAll('a.nav-link[href]'));
        const list = document.getElementById('ra-find-list');
        const pageName = link => Array.from(link.childNodes)
            .filter(node => !node.classList?.contains('nav-icon'))
            .map(node => node.textContent).join('').trim();
        // Only offer shortcuts to links that survived the server's role and module filters.
        function copyVisibleShortcut(sourceSelector, targetSelector) {
            const source = pages.querySelector(sourceSelector);
            const target = document.querySelector(targetSelector);
            if (source && target) {
                target.href = source.href;
                target.hidden = false;
            }
        }
        copyVisibleShortcut('a[data-ra-repair-notifications]', '.ra-bell');
        copyVisibleShortcut('a[data-ra-counter-settings]', '[data-ra-account-settings]');

        // The full list (every page, setting, plugin and guide this person can open) comes the first time the box is used.
        // Until then, or if it can't be fetched, the menu's own links are searched.
        const find = window.RaFind;
        find.items = links.map(a => ({label: pageName(a), url: a.href, where: 'Menu', words: '', state: null}));
        let asked = false, picked = -1;
        const load = () => {
            if (asked) return; asked = true;
            fetch(input.dataset.src, {headers: {Accept: 'application/json'}, credentials: 'same-origin'}).then(r => r.ok ? r.json() : Promise.reject())
                .then(j => {
                    const known = new Set(j.items.map(i => new URL(i.url, location.href).pathname));
                    find.setTerms(j.terms);
                    find.items = j.items.concat(find.items.filter(i => !known.has(new URL(i.url, location.href).pathname)));
                    document.dispatchEvent(new Event('ra-find-ready'));
                    filterPages();
                }).catch(() => { asked = false; });
        };
        find.load = load;
        const mark = n => {
            const all = [...list.children]; if (!all.length) return;
            picked = (n + all.length) % all.length;
            all.forEach((a, i) => a.classList.toggle('on', i === picked)); all[picked].scrollIntoView({block: 'nearest'});
        };
        function filterPages() {
            const q = input.value.trim(), side = !/ra-nav-(top|bottom)/.test(document.body.className);
            const r = q ? find.search(q) : {items: [], word: null};
            pages.hidden = q !== '' && side;
            list.hidden = !r.items.length; picked = -1;
            list.replaceChildren(...r.items.map(i => {
                const a = document.createElement('a'); a.className = 'ra-find-item'; a.href = i.url; a.textContent = i.label;
                const small = document.createElement('small'); small.textContent = i.where + (i.state ? ' · ' + i.state : ''); a.append(small);
                return a;
            }));
            const n = r.items.length;
            results.textContent = !q ? '' : n ? (r.word ? 'Showing "' + r.word + '": ' : '') + n + (n === 1 ? ' result' : ' results') : 'Nothing found. Try another word.';
        }
        input.addEventListener('focus', load);
        input.addEventListener('keydown', event => {
            if (event.key === 'ArrowDown') { event.preventDefault(); mark(picked + 1); }
            else if (event.key === 'ArrowUp') { event.preventDefault(); mark(picked - 1); }
            else if (event.key === 'Enter' && list.children.length) { event.preventDefault(); list.children[Math.max(picked, 0)].click(); }
            else if (event.key === 'Escape' && input.value) { event.preventDefault(); event.stopPropagation(); input.value = ''; filterPages(); }
        });
        input.closest('.ra-nav-search').hidden = false;
        input.addEventListener('input', () => { load(); filterPages(); });
        lookup.addEventListener('click', event => {
            const asDialog = compact.matches || document.body.classList.contains('ra-nav-home');
            if (asDialog && typeof dialog.showModal !== 'function') return;
            event.preventDefault();
            account.open = false;
            if (asDialog) {
                document.getElementById('ra-nav-host').append(navigation);
                dialog.showModal();
                dialog.querySelector('button').focus();
            } else {
                input.focus();
            }
        });
        dialog.querySelector('button').addEventListener('click', () => dialog.close());
        dialog.addEventListener('keydown', event => {
            if (event.key === 'Escape') {
                event.preventDefault();
                dialog.close();
            }
        }, true);
        dialog.addEventListener('click', event => {
            if (event.target === dialog && event.clientX > dialog.getBoundingClientRect().right) dialog.close();
        });
        dialog.addEventListener('close', () => {
            sidebar.append(navigation);
            input.value = '';
            filterPages();
            lookup.focus();
        });
        compact.addEventListener('change', () => { if (dialog.open) dialog.close(); });
        document.addEventListener('click', event => {
            if (account.open && !account.contains(event.target)) account.open = false;
        });
        document.addEventListener('keydown', event => {
            if (event.key === 'Escape' && account.open) {
                account.open = false;
                account.querySelector('summary').focus();
            }
        });
    })();
    </script>
    @if($orderAlertsEnabled)
    <script>@include('ra.website-order-alert-script')</script>
    @endif
    @if($raSoundAlerts ?? false)
    <script>@include('ra.sounds.script')</script>
    @endif
@else
    <main class="auth-screen"><div class="auth-card">
        <a href="{{ route('ra.login') }}" class="brand"><span class="brand-mark">R</span> Repair Access</a>
        @if(session('message'))<div class="notice" role="status">{{ session('message') }}</div>@endif
        @if($errors->any())
            <div class="notice error" role="alert"><b>Please check your details.</b><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
        @endif
        @yield('content')
    </div></main>
@endauth
<style>
.sr-only{position:absolute;width:1px;height:1px;padding:0;margin:-1px;overflow:hidden;clip:rect(0,0,0,0);border:0}
.ra-lookup-area{position:relative;flex:1;max-width:520px;min-width:0}
.ra-lookup-form{display:flex;gap:6px}.ra-lookup-form input{flex:1;min-width:0;height:40px;border:1px solid var(--stroke,#d6e0ea);border-radius:10px;padding:0 12px;font-size:15px}
.ra-lookup-form button{height:40px;border:0;border-radius:10px;background:#12568d;color:#fff;font-weight:700;padding:0 14px;cursor:pointer}
.ra-lookup-results{position:absolute;top:46px;left:0;right:0;z-index:200;background:#fff;border:1px solid #d6e0ea;border-radius:12px;box-shadow:0 12px 30px #10264126;padding:12px;max-height:70vh;overflow:auto}
.ra-lookup-head{display:flex;justify-content:space-between;align-items:center}.ra-lookup-head h2{font-size:15px;margin:0}.ra-lookup-head button{border:0;background:none;font-size:22px;cursor:pointer;line-height:1}
.ra-lookup-summary{font-size:13px;color:#4c5e6b;margin:6px 0}.ra-lookup-item{display:block;border-top:1px solid #eef2f6;padding:9px 2px;color:inherit;text-decoration:none}.ra-lookup-item:hover{background:#f6f9fc}
.ra-lookup-item b{display:block}.ra-lookup-item small{display:block;color:#4c5e6b}.ra-lookup-tag{display:inline-block;font-size:11px;font-weight:700;border-radius:8px;padding:1px 7px;background:#eaf4ff;color:#12568d;margin-right:6px;text-transform:uppercase}
.ra-branch-chip{display:flex;align-items:center;gap:7px;white-space:nowrap}.ra-branch-mark{display:grid;place-items:center;width:30px;height:30px;border-radius:9px;background:#e6f6ee;color:#146b51;font-weight:800}
.ra-branch-chip select{border:1px solid #d6e0ea;border-radius:9px;height:34px;max-width:150px}.ra-branch-name{font-weight:700}
@media(max-width:800px){.topbar{flex-wrap:wrap;height:auto!important;padding-top:8px!important;padding-bottom:8px!important}.ra-lookup-area{order:3;flex-basis:100%;max-width:none}.ra-branch-chip select{max-width:110px}}
</style>
<script>
(()=>{const f=document.getElementById('ra-lookup-form');if(!f)return;const q=document.getElementById('ra-lookup-q'),box=document.getElementById('ra-lookup-results'),list=document.getElementById('ra-lookup-list'),sum=document.getElementById('ra-lookup-summary');
const esc=s=>String(s??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const pagesFor=v=>window.RaFind?window.RaFind.search(v,true).items.slice(0,6):[];
const pageRows=v=>pagesFor(v).map(p=>`<a class="ra-lookup-item" href="${esc(p.url)}"><span class="ra-lookup-tag">Page</span><b>${esc(p.label)}</b><small>${esc(p.where)}${p.state?' · '+esc(p.state):''}</small></a>`).join('');
q.addEventListener('focus',()=>window.RaFind?.load?.());
async function run(){const v=q.value.trim();if(!v)return;box.hidden=false;sum.textContent='Searching…';list.innerHTML='';
 try{const r=await fetch(f.action+'?q='+encodeURIComponent(v),{headers:{Accept:'application/json'}});const j=await r.json();sum.textContent=j.summary||'';
  list.innerHTML=(j.results||[]).map(x=>{const inner=`<span class="ra-lookup-tag">${esc(x.type)}</span><b>${esc(x.title)}</b><small>${[x.identifier,x.branch,x.status,x.reference].filter(Boolean).map(esc).join(' · ')}</small>${x.location?`<small>${esc(x.location)}</small>`:''}`;
   return x.url?`<a class="ra-lookup-item" href="${esc(x.url)}">${inner}</a>`:`<div class="ra-lookup-item">${inner}</div>`}).join('');
  const rows=pageRows(v);if(rows){if(!(j.results||[]).length)sum.textContent='No stock matches. These pages do:';list.insertAdjacentHTML('beforeend',rows);}}
 catch(e){sum.textContent='Search is unavailable right now. Try again.';}}
f.addEventListener('submit',e=>{e.preventDefault();run();});
document.getElementById('ra-lookup-close').addEventListener('click',()=>{box.hidden=true;q.focus();});
document.addEventListener('keydown',e=>{if(e.key==='Escape'&&!box.hidden){box.hidden=true;}});
document.addEventListener('click',e=>{if(!box.hidden&&!document.getElementById('ra-lookup-area').contains(e.target))box.hidden=true;});
})();
</script>
<style>
    #ra-navigation .nav-link[aria-current="page"] {
        color: #174e9a;
        background: #e4efff;
        box-shadow: inset 3px 0 #246ee9;
        font-weight: 750;
    }
</style>
<script>
(() => {
    const sidebar = document.getElementById('ra-sidebar');
    const navigation = document.getElementById('ra-navigation');
    if (!sidebar || !navigation) return;

    const current = new URL(location.href);
    const normalizePath = path => path.replace(/\/+$/, '') || '/';
    const currentPath = normalizePath(current.pathname);
    const candidates = [...navigation.querySelectorAll('a.nav-link[href]')]
        .map(link => ({link, url: new URL(link.href, current)}))
        .filter(({url}) => url.origin === current.origin && (!url.hash || url.hash === current.hash))
        .map(({link, url}) => {
            const path = normalizePath(url.pathname);
            const params = [...url.searchParams];
            if (!params.every(([key, value]) => current.searchParams.getAll(key).includes(value))) return null;
            if (path === currentPath) return {link, score: 10000 + params.length};
            if (path !== '/' && !params.length && currentPath.startsWith(path + '/')) return {link, score: path.length};
            return null;
        })
        .filter(Boolean)
        .sort((a, b) => b.score - a.score);
    // A section the server marked (the page sits inside it) wins over a loose prefix match such as Overview.
    const sectionLink = navigation.querySelector('a.nav-link[data-ra-section-active="1"]');
    const selected = (sectionLink && !(candidates[0]?.score >= 10000)) ? sectionLink : candidates[0]?.link;
    if (selected) {
        navigation.querySelectorAll('a.nav-link[aria-current="page"]').forEach(link => {
            if (link !== selected) link.removeAttribute('aria-current');
        });
        selected.setAttribute('aria-current', 'page');
        for (let ancestor = selected.parentElement; ancestor && ancestor !== navigation; ancestor = ancestor.parentElement) {
            if (ancestor.tagName === 'DETAILS') ancestor.open = true;
        }
    }

    const key = 'repair-access.sidebar-scroll';
    function saveScroll() {
        if (!sidebar.clientHeight) return;
        try { sessionStorage.setItem(key, String(sidebar.scrollTop)); } catch (_) { }
    }
    function revealSelected() {
        if (!selected || !sidebar.clientHeight) return;
        const bounds = sidebar.getBoundingClientRect();
        const item = selected.getBoundingClientRect();
        if (item.top < bounds.top) sidebar.scrollTop += item.top - bounds.top - 12;
        else if (item.bottom > bounds.bottom) sidebar.scrollTop += item.bottom - bounds.bottom + 12;
    }
    function restoreScroll() {
        if (!sidebar.clientHeight) return;
        try { sidebar.scrollTop = Number(sessionStorage.getItem(key)) || 0; } catch (_) { }
        revealSelected();
    }
    navigation.addEventListener('click', event => {
        if (event.target.closest('a.nav-link[href]')) saveScroll();
    });
    window.addEventListener('pagehide', saveScroll);
    window.addEventListener('pageshow', restoreScroll);
    requestAnimationFrame(restoreScroll);

    const dialog = navigation.ownerDocument.getElementById('ra-nav-dialog');
    dialog?.addEventListener('toggle', () => {
        if (!dialog.open || !selected || !dialog.contains(selected)) return;
        const bounds = dialog.getBoundingClientRect();
        const item = selected.getBoundingClientRect();
        if (item.top < bounds.top || item.bottom > bounds.bottom) selected.scrollIntoView({block: 'nearest'});
    });
})();
</script>
@auth @if(request()->headers->get('Sec-Fetch-Dest') === 'iframe' || \App\Services\RaAppWeb::inside()) <style>.sidebar,.topbar{display:none!important}@if(\App\Services\RaAppWeb::inside()) {!! \App\Services\RaAppWeb::css() !!}@endif </style> @elseif(\App\Services\AgentChat\RaAgentChat::for(auth()->user())) @include('ra.agent._chat', ['size' => 'corner', 'open' => null, 'chats' => []]) @else @include('ra.support_chat._widget') @endif @endauth
@if(\App\Services\Till\RaTillCare::canLock(auth()->user()))@include('ra.till-care._lock')@endif
@if(config('ra_camera_scan.enabled'))
<script src="{{ asset('js/ra-camera-scan.js') }}?v=1" data-zxing="{{ asset('js/vendor/zxing/zxing-0.21.3.min.js') }}" defer></script>
@endif
@if(auth()->check() && \App\Services\AgentPro\EvaReminders::on(auth()->user()))
<script src="{{ asset('js/ra-eva-alerts.js') }}?v={{ filemtime(public_path('js/ra-eva-alerts.js')) }}" data-feed="{{ route('ra.eva.alerts.fresh', [], false) }}" data-change="{{ route('ra.eva.reminders', [], false) }}" data-csrf="{{ csrf_token() }}" data-who="{{ auth()->id() }}" data-poll="{{ config('ra_eva_reminders.poll_seconds') }}"></script>
@endif
@if(\App\Support\TestCopy::here())
<style>.ra-test-copy{padding:5px 10px;border-radius:999px;background:#fff3d6;color:#7a4b00;font-weight:700;font-size:13px;white-space:nowrap}</style>
<script>(()=>{const no=@json(\App\Support\TestCopy::NO),out=u=>/^(mailto:|sms:|tel:|whatsapp:|https?:\/\/(wa\.me|api\.whatsapp\.com|web\.whatsapp\.com|chat\.whatsapp\.com))/i.test(String(u||''));
document.addEventListener('click',e=>{const a=e.target.closest&&e.target.closest('a[href]');if(a&&out(a.href)){e.preventDefault();e.stopPropagation();alert(no)}},true);
const open=window.open;window.open=function(u,...r){if(out(u)){alert(no);return null}return open.call(window,u,...r)}})()</script>
@endif
@include('ra._eye')
</body>
</html>
