<!doctype html>
<html lang="en">
<head><meta charset="utf-8">
    
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#f5f9ff">
    <title>@yield('title', 'Overview') · Repair Access</title>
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
        @media(max-width:610px){.grid,.grid.two,.form-grid{grid-template-columns:1fr}.page{padding:23px 15px 40px}.topbar{padding:0 15px}.card,.panel{padding:17px}.stat{padding:17px}.account span.name{display:none}.pagehead .actions{width:100%}}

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
@include('ra.partials.appearance_style')
</head>
<body>
@auth
    <div class="app">
        <aside class="sidebar" id="ra-sidebar" tabindex="-1">
          <div id="ra-navigation">
            <a class="brand" href="{{ route('ra.home') }}"><span class="brand-mark">R</span> Repair Access</a>
            <div class="ra-nav-search" hidden>
                <label for="ra-find-page">Find a page</label>
                <input id="ra-find-page" type="search" placeholder="e.g. Repairs" autocomplete="off"
                       aria-controls="ra-workspace-pages">
                <div id="ra-nav-results" role="status"></div>
            </div>
            <nav id="ra-workspace-pages" aria-label="Workspace pages">
            {{-- RA_W64_ROLE_SIDEBAR_START --}}
            @php ob_start(); @endphp
            <div class="nav-label">Workspace</div>
            @if(auth()->user()->ra_role === 'super_admin')
                <a href="{{ route('ra.admin') }}" class="nav-link {{ request()->routeIs('ra.admin') ? 'active' : '' }}"><span class="nav-icon">◫</span> Overview & Shops</a>
                    <a href="{{ route('ra.master.manage') }}" class="nav-link {{ request()->routeIs('ra.master.manage') ? 'active' : '' }}"><span class="nav-icon" aria-hidden="true">▦</span> Catalogue</a>
                    @if(\Illuminate\Support\Facades\Route::has('ra.admin.billing'))<a href="{{ route('ra.admin.billing') }}" class="nav-link {{ request()->routeIs('ra.admin.billing*') ? 'active' : '' }}"><span class="nav-icon">£</span> Commissions &amp; billing</a>@endif
                    @if(\Illuminate\Support\Facades\Route::has('ra.admin.company') && \App\Services\RaCompanyDetails::installed())<a href="{{ route('ra.admin.company') }}" class="nav-link {{ request()->routeIs('ra.admin.company*') ? 'active' : '' }}"><span class="nav-icon">§</span> Company &amp; legal details</a>@endif
                    @if(\Illuminate\Support\Facades\Route::has('ra.admin.store'))<a href="{{ route('ra.admin.store') }}" class="nav-link {{ request()->routeIs('ra.admin.store*') ? 'active' : '' }}"><span class="nav-icon">★</span> Online platform prices</a>@endif
                    @if(config('ra_customer_market.enabled'))<a href="{{ route('ra.admin.customer_app') }}" class="nav-link {{ request()->routeIs('ra.admin.customer_app*') ? 'active' : '' }}"><span class="nav-icon">▣</span> Customer app listings</a>@endif
                    @if(\Illuminate\Support\Facades\Route::has('ra.admin.frontend'))<a href="{{ route('ra.admin.frontend') }}" class="nav-link {{ request()->routeIs('ra.admin.frontend*') ? 'active' : '' }}"><span class="nav-icon">◎</span> Shop POS addresses</a>@endif
                    @if(\Illuminate\Support\Facades\Route::has('ra.admin.hosting') && \App\Services\RaHostingAutoSetup::installed())<a href="{{ route('ra.admin.hosting') }}" class="nav-link {{ request()->routeIs('ra.admin.hosting*') ? 'active' : '' }}"><span class="nav-icon">◎</span> Signup auto-setup</a>@endif
                    @if(\Illuminate\Support\Facades\Route::has('ra.trade-invite-terms.index') && \App\Services\RaTradeInvites::enabled() && \App\Services\RaTradeInviteTerms::available())<a href="{{ route('ra.trade-invite-terms.index') }}" class="nav-link {{ request()->routeIs('ra.trade-invite-terms*') ? 'active' : '' }}"><span class="nav-icon">✉</span> Invited shop pricing</a>@endif
                <!-- RA_W272_OVERVIEW_FIRST -->
    <div class="nav-label">Wholesale Marketplace</div>
    <a href="{{ route('ra.wholesale.admin') }}" class="nav-link {{ request()->routeIs('ra.wholesale.admin*') ? 'active' : '' }}"><span class="nav-icon">▤</span> Wholesale Applications</a>
    <a href="{{ route('ra.wholesale.catalogue.review') }}" class="nav-link {{ request()->routeIs('ra.wholesale.catalogue.review*') ? 'active' : '' }}"><span class="nav-icon">▤</span> Wholesale Product Reviews</a>
    <!-- RA_W42_LINK -->
    <a href="{{ route('ra.wholesale.stock.admin') }}" class="nav-link {{ request()->routeIs('ra.wholesale.stock.admin') ? 'active' : '' }}"><span class="nav-icon">▤</span> Quantity Change Audit</a>
    <!-- RA_W28_ORDER_NAV -->
    <a href="{{ route('ra.wholesale.orders.admin') }}" class="nav-link {{ request()->routeIs('ra.wholesale.orders.admin') ? 'active' : '' }}"><span class="nav-icon">▤</span> Wholesale Order Oversight</a>
    <!-- RA_W55_LINK -->
    <a href="{{ route('ra.wholesale.exposure.admin') }}" class="nav-link {{ request()->routeIs('ra.wholesale.exposure.admin') ? 'active' : '' }}"><span class="nav-icon">▤</span> Wholesale Availability Risk</a>
    <!-- RA_W58_LINK -->
    <a href="{{ route('ra.wholesale.launch.admin') }}" class="nav-link {{ request()->routeIs('ra.wholesale.launch.admin') ? 'active' : '' }}"><span class="nav-icon">▤</span> Wholesale Launch Readiness</a>
    <!-- RA_W46_LINK -->
    <a href="{{ route('ra.wholesale.fees.admin') }}" class="nav-link {{ request()->routeIs('ra.wholesale.fees.admin') ? 'active' : '' }}"><span class="nav-icon">▤</span> Fee Estimate Review</a>
    <!-- RA_W47_LINK -->
    <a href="{{ route('ra.wholesale.reconcile.admin') }}" class="nav-link {{ request()->routeIs('ra.wholesale.reconcile.admin') ? 'active' : '' }}"><span class="nav-icon">▤</span> Reconciliation Oversight</a>
    <!-- RA_W45_LINK -->
    <a href="{{ route('ra.wholesale.terms.admin') }}" class="nav-link {{ request()->routeIs('ra.wholesale.terms.admin') ? 'active' : '' }}"><span class="nav-icon">▤</span> Payment Terms Oversight</a>
    <!-- RA_W43_LINK -->
    <a href="{{ route('ra.wholesale.reviews.admin') }}" class="nav-link {{ request()->routeIs('ra.wholesale.reviews.admin') ? 'active' : '' }}"><span class="nav-icon">▤</span> Feedback Moderation</a>
    <!-- RA_W32_HANDOFF -->
    <a href="{{ route('ra.wholesale.handoffs.admin') }}" class="nav-link {{ request()->routeIs('ra.wholesale.handoffs.admin') ? 'active' : '' }}"><span class="nav-icon">▤</span> Wholesale Handover Oversight</a>
    <!-- RA_W34_LINK -->
    <a href="{{ route('ra.wholesale.intake.admin') }}" class="nav-link {{ request()->routeIs('ra.wholesale.intake.admin') ? 'active' : '' }}"><span class="nav-icon">▤</span> Wholesale Intake Oversight</a>
    <!-- RA_W48_LINK -->
    <a href="{{ route('ra.wholesale.inspection.admin') }}" class="nav-link {{ request()->routeIs('ra.wholesale.inspection.admin') ? 'active' : '' }}"><span class="nav-icon">▤</span> Inspection Oversight</a>
    <!-- RA_W49_LINK -->
    <a href="{{ route('ra.wholesale.grnlink.admin') }}" class="nav-link {{ request()->routeIs('ra.wholesale.grnlink.admin') ? 'active' : '' }}"><span class="nav-icon">▤</span> PO Handoff Oversight</a>
    <!-- RA_W52_GRN_READINESS -->
    <a href="{{ route('ra.wholesale.grnreadiness.admin') }}" class="nav-link {{ request()->routeIs('ra.wholesale.grnreadiness.admin') ? 'active' : '' }}"><span class="nav-icon">▤</span> GRN Readiness Oversight</a>
    <!-- RA_W33_LINK -->
    <a href="{{ route('ra.wholesale.disputes.admin') }}" class="nav-link {{ request()->routeIs('ra.wholesale.disputes.admin') ? 'active' : '' }}"><span class="nav-icon">▤</span> Wholesale Dispute Oversight</a>
    <!-- RA_W31_TIER_PRICING -->
    <a href="{{ route('ra.wholesale.tiers.review') }}" class="nav-link {{ request()->routeIs('ra.wholesale.tiers.review') ? 'active' : '' }}"><span class="nav-icon">▤</span> Wholesale Pricing Reviews</a>
                <div class="nav-label">Platform modules</div>
                @if(Route::has('ra.admin.theme-catalogue') && \App\Services\RaThemeShop::enabled())
                    <a href="{{ route('ra.admin.theme-catalogue') }}" class="nav-link {{ request()->routeIs('ra.admin.theme-catalogue*') ? 'active' : '' }}"><span class="nav-icon">🎨</span> Theme Catalogue</a>
                @endif
                @if(Route::has('ra.admin.verifications') && \App\Services\RaShopVerification::enabled())
                    <a href="{{ route('ra.admin.verifications') }}" class="nav-link {{ request()->routeIs('ra.admin.verifications*') ? 'active' : '' }}"><span class="nav-icon">✓</span> Shop Verification</a>
                @endif
                @if(Route::has('ra.trade.admin'))
                    <a href="{{ route('ra.trade.admin') }}" class="nav-link {{ request()->routeIs('ra.trade.admin*') ? 'active' : '' }}"><span class="nav-icon">◇</span> Trade Provider Approvals</a>
                @endif
                <div class="nav-label">Trade Finance</div>
                @if(Route::has('ra.trade.finance.ledger'))
                    <a href="{{ route('ra.trade.finance.ledger') }}" class="nav-link {{ request()->routeIs('ra.trade.finance.ledger*') ? 'active' : '' }}"><span class="nav-icon">▤</span> Payment Ledger</a>
                @endif
                @if(Route::has('ra.trade.finance.rates'))
                    <a href="{{ route('ra.trade.finance.rates') }}" class="nav-link {{ request()->routeIs('ra.trade.finance.rates*') ? 'active' : '' }}"><span class="nav-icon">%</span> Commission Settings</a>
                @endif
                @if(Route::has('ra.trade.finance.preview'))
                    <a href="{{ route('ra.trade.finance.preview') }}" class="nav-link {{ request()->routeIs('ra.trade.finance.preview*') ? 'active' : '' }}"><span class="nav-icon">▤</span> Invoice Previews</a>
                @endif
                <a href="{{ route('ra.trade.admin.jobs') }}" class="nav-link {{ request()->routeIs('ra.trade.admin.jobs*') ? 'active' : '' }}"><span class="nav-icon">▤</span> Trade Job Oversight</a>
                <a href="{{ route('ra.support') }}" class="nav-link {{ request()->routeIs('ra.support*') ? 'active' : '' }}"><span class="nav-icon">◷</span> Support centre</a>
                <!-- RA_W112_ORDERED_ADMIN -->
                @if(Route::has('ra.w111.complaints.index'))
                <div class="nav-label">Customer Service</div>
                <a href="{{ route('ra.w111.complaints.index') }}" class="nav-link {{ request()->routeIs('ra.w111.complaints.*') ? 'active' : '' }}"><span class="nav-icon">◷</span> Customer Complaints</a>
                <!-- RA_W116_NOTIFICATION_LINK -->
                @if(Route::has('ra.w116.notifications.index'))
                <a href="{{ route('ra.w116.notifications.index') }}" class="nav-link {{ request()->routeIs('ra.w116.notifications.*') ? 'active' : '' }}"><span class="nav-icon">◷</span> Complaint Notifications</a>
                @endif
                @endif

                @if(\Illuminate\Support\Facades\Route::has('ra.admin.marketing') && \App\Services\RaMarketing::enabled())<a href="{{ route('ra.admin.marketing') }}" class="nav-link {{ request()->routeIs('ra.admin.marketing*') ? 'active' : '' }}"><span class="nav-icon">✺</span> Marketing Studio prices</a>@endif
                @if(\Illuminate\Support\Facades\Route::has('ra.admin.growth'))<a href="{{ route('ra.admin.growth') }}" class="nav-link {{ request()->routeIs('ra.admin.growth*') ? 'active' : '' }}"><span class="nav-icon">✦</span> Growth Centre offers</a>@endif
                <a href="{{ route('ra.w128.apis.index') }}" class="nav-link {{ request()->routeIs('ra.w128.apis.*') ? 'active' : '' }}"><span class="nav-icon">⌁</span> Website APIs</a>
<!-- RA_W26_ADMIN_LINK -->
<span class="nav-link unavailable"><span class="nav-icon">▣</span> Marketplace · Upcoming</span>
            @else
                <a href="{{ route('ra.pos') }}" class="nav-link {{ request()->routeIs('ra.pos') ? 'active' : '' }}"><span class="nav-icon">◫</span> Overview</a>
                <!-- RA_W272_OVERVIEW_FIRST -->
                @if(\Illuminate\Support\Facades\Route::has('ra.hub.marketplace') && in_array(auth()->user()->ra_role, ['owner','manager'], true))
                <a href="{{ route('ra.hub.marketplace') }}" class="nav-link {{ request()->routeIs('ra.hub.marketplace') ? 'active' : '' }}"><span class="nav-icon">▦</span> Marketplace</a>
                @endif
                @if(\Illuminate\Support\Facades\Route::has('ra.hub.customer_services') && in_array(auth()->user()->ra_role, ['owner','manager','cashier','technician','staff'], true))
                <a href="{{ route('ra.hub.customer_services') }}" class="nav-link {{ request()->routeIs('ra.hub.customer_services') ? 'active' : '' }}"><span class="nav-icon">◷</span> Customer Services</a>
                @endif
                @if(\Illuminate\Support\Facades\Route::has('ra.marketing') && \App\Services\RaMarketing::enabled() && in_array(auth()->user()->ra_role, ['owner','manager'], true))
                <a href="{{ route('ra.marketing') }}" class="nav-link {{ request()->routeIs('ra.marketing*') ? 'active' : '' }}"><span class="nav-icon">✺</span> Marketing Studio</a>
                @endif
                @if(auth()->user()->ra_role === 'owner' && \Illuminate\Support\Facades\Route::has('ra.discounts') && (\App\Services\RaTillDiscounts::available() || \App\Services\RaMultibuy::available() || \App\Services\RaGiveaways::available()))
                <a href="{{ route('ra.discounts') }}" class="nav-link {{ request()->routeIs('ra.discounts*') ? 'active' : '' }}"><span class="nav-icon">%</span> Discounts and promo codes</a>
                @endif
                @if(auth()->user()->ra_role === 'owner' && \Illuminate\Support\Facades\Route::has('ra.aftercare.templates') && \App\Services\RaRepairAftercare::waiversOn())
                <a href="{{ route('ra.aftercare.templates') }}" class="nav-link {{ request()->routeIs('ra.aftercare.templates') ? 'active' : '' }}"><span class="nav-icon">✎</span> Repair forms</a>
                @endif
                @if(auth()->user()->ra_role === 'owner' && \Illuminate\Support\Facades\Route::has('ra.aftercare.reviews') && \App\Services\RaRepairAftercare::reviewsOn())
                <a href="{{ route('ra.aftercare.reviews') }}" class="nav-link {{ request()->routeIs('ra.aftercare.reviews') ? 'active' : '' }}"><span class="nav-icon">★</span> Review requests</a>
                @endif
                @if(in_array(auth()->user()->ra_role, ['owner','manager'], true) && \Illuminate\Support\Facades\Route::has('ra.customers.duplicates') && \App\Services\Platform\RaCustomerMerge::available())
                <a href="{{ route('ra.customers.duplicates') }}" class="nav-link {{ request()->routeIs('ra.customers.duplicates','ra.customers.merge*') ? 'active' : '' }}"><span class="nav-icon">⧉</span> Duplicate customers</a>
                @endif
                @if(auth()->user()->ra_role === 'owner' && \Illuminate\Support\Facades\Route::has('ra.integrations') && (\App\Services\Platform\RaWebhooks::available() || (config('ra_platform_tools.api_keys_enabled') && \Illuminate\Support\Facades\Schema::hasTable('ra_api_clients'))))
                <a href="{{ route('ra.integrations') }}" class="nav-link {{ request()->routeIs('ra.integrations*') ? 'active' : '' }}"><span class="nav-icon">⇄</span> Integrations</a>
                @endif
                {{-- Website booking widget now opens from the Website Management hub (brief 17 Dec, item 6). --}}
                @if(auth()->user()->ra_role === 'owner' && !\Illuminate\Support\Facades\Route::has('ra.website.hub') && \Illuminate\Support\Facades\Route::has('ra.website-widget') && \App\Services\Website\RaWebsiteWidget::available())
                <a href="{{ route('ra.website-widget') }}" class="nav-link {{ request()->routeIs('ra.website-widget*') ? 'active' : '' }}"><span class="nav-icon">⌘</span> Website booking widget</a>
                @endif
                @if(in_array(auth()->user()->ra_role, ['owner','manager'], true) && \Illuminate\Support\Facades\Route::has('ra.appointments') && \App\Services\Website\RaAppointments::available())
                <a href="{{ route('ra.appointments') }}" class="nav-link {{ request()->routeIs('ra.appointments*') ? 'active' : '' }}"><span class="nav-icon">◷</span> Appointment settings</a>
                @endif
                @if(in_array(auth()->user()->ra_role, ['owner','manager','staff'], true) && \Illuminate\Support\Facades\Route::has('ra.device-checks') && \App\Services\Connections\RaDeviceChecks::available())
                <a href="{{ route('ra.device-checks') }}" class="nav-link {{ request()->routeIs('ra.device-checks*') ? 'active' : '' }}"><span class="nav-icon">⊘</span> IMEI checks</a>
                @endif
                @if(auth()->user()->ra_role === 'owner' && \Illuminate\Support\Facades\Route::has('ra.woocommerce') && \App\Services\Connections\RaWooCommerce::available())
                <a href="{{ route('ra.woocommerce') }}" class="nav-link {{ request()->routeIs('ra.woocommerce*') ? 'active' : '' }}"><span class="nav-icon">⇅</span> WooCommerce</a>
                @endif
                @if(auth()->user()->ra_role === 'owner' && \Illuminate\Support\Facades\Route::has('ra.google-calendar') && \App\Services\Connections\RaGoogleCalendar::available())
                <a href="{{ route('ra.google-calendar') }}" class="nav-link {{ request()->routeIs('ra.google-calendar*') ? 'active' : '' }}"><span class="nav-icon">▦</span> Google Calendar</a>
                @endif
                @if(in_array(auth()->user()->ra_role, ['owner','manager'], true) && \Illuminate\Support\Facades\Route::has('ra.print-agent') && \App\Services\Printing\RaPrintAgent::available())
                <a href="{{ route('ra.print-agent') }}" class="nav-link {{ request()->routeIs('ra.print-agent*') ? 'active' : '' }}"><span class="nav-icon">⎙</span> Print agent</a>
                @endif
                @if(\Illuminate\Support\Facades\Route::has('ra.labels') && \App\Services\RaLabels::available())
                <a href="{{ route('ra.labels') }}" class="nav-link {{ request()->routeIs('ra.labels*') ? 'active' : '' }}"><span class="nav-icon">▥</span> Print labels</a>
                @endif
                @if(in_array(auth()->user()->ra_role, ['owner','manager'], true) && \Illuminate\Support\Facades\Route::has('ra.email-reports') && \App\Services\Platform\RaEmailReports::available())
                <a href="{{ route('ra.email-reports') }}" class="nav-link {{ request()->routeIs('ra.email-reports*') ? 'active' : '' }}"><span class="nav-icon">✉</span> Email reports</a>
                @endif
                @if(auth()->user()->ra_role === 'owner' && \Illuminate\Support\Facades\Route::has('ra.growth') && \App\Support\RaShopFeatures::allows((int) auth()->user()->ra_shop_id, 'growth-centre'))
                <a href="{{ route('ra.growth') }}" class="nav-link {{ request()->routeIs('ra.growth*') ? 'active' : '' }}"><span class="nav-icon">✦</span> Business Growth Centre</a>
                @endif
                @if(\Illuminate\Support\Facades\Route::has('ra.hub.tips') && in_array(auth()->user()->ra_role, ['owner','manager'], true))
                <a href="{{ route('ra.hub.tips') }}" class="nav-link {{ request()->routeIs('ra.hub.tips') ? 'active' : '' }}"><span class="nav-icon">✦</span> Free Daily Marketing Tips</a>
                @endif
    <div class="nav-label">Wholesale Marketplace</div>
    <a href="{{ route('ra.wholesale.application') }}" class="nav-link {{ request()->routeIs('ra.wholesale.application*') ? 'active' : '' }}"><span class="nav-icon">▤</span> Wholesale Supplier Application</a>
    <a href="{{ route('ra.wholesale.catalogue.supplier') }}" class="nav-link {{ request()->routeIs('ra.wholesale.catalogue.supplier*') ? 'active' : '' }}"><span class="nav-icon">▤</span> Supplier Listings</a>
    <!-- RA_W42_LINK -->
    <a href="{{ route('ra.wholesale.stock.supplier') }}" class="nav-link {{ request()->routeIs('ra.wholesale.stock.supplier') ? 'active' : '' }}"><span class="nav-icon">▤</span> Supplier Stock Updates</a>
    <!-- RA_W55_LINK -->
    <a href="{{ route('ra.wholesale.exposure.supplier') }}" class="nav-link {{ request()->routeIs('ra.wholesale.exposure.supplier') ? 'active' : '' }}"><span class="nav-icon">▤</span> Supplier Availability Risk</a>
    <!-- RA_W54_LINK -->
    <a href="{{ route('ra.wholesale.csv.index') }}" class="nav-link {{ request()->routeIs('ra.wholesale.csv.*') ? 'active' : '' }}"><span class="nav-icon">▤</span> Supplier CSV Imports</a>
    <!-- RA_W61_LINK -->
    <a href="{{ route('ra.wholesale.visibility.index') }}" class="nav-link {{ request()->routeIs('ra.wholesale.visibility.*') ? 'active' : '' }}"><span class="nav-icon">◫</span> Supplier Listing Visibility</a>
    <!-- RA_W28_ORDER_NAV -->
    <a href="{{ route('ra.wholesale.orders.supplier') }}" class="nav-link {{ request()->routeIs('ra.wholesale.orders.supplier') ? 'active' : '' }}"><span class="nav-icon">▤</span> Incoming Wholesale Enquiries</a>
    <!-- RA_W46_LINK -->
    <a href="{{ route('ra.wholesale.fees.supplier') }}" class="nav-link {{ request()->routeIs('ra.wholesale.fees.supplier') ? 'active' : '' }}"><span class="nav-icon">▤</span> Supplier Fee Estimates</a>
    <!-- RA_W47_LINK -->
    <a href="{{ route('ra.wholesale.reconcile.supplier') }}" class="nav-link {{ request()->routeIs('ra.wholesale.reconcile.supplier') ? 'active' : '' }}"><span class="nav-icon">▤</span> Supplier Reconciliation</a>
    <!-- RA_W45_LINK -->
    <a href="{{ route('ra.wholesale.terms.supplier') }}" class="nav-link {{ request()->routeIs('ra.wholesale.terms.supplier') ? 'active' : '' }}"><span class="nav-icon">▤</span> Supplier Payment Terms</a>
    <!-- RA_W43_LINK -->
    <a href="{{ route('ra.wholesale.reviews.supplier') }}" class="nav-link {{ request()->routeIs('ra.wholesale.reviews.supplier') ? 'active' : '' }}"><span class="nav-icon">▤</span> Supplier Feedback</a>
    <!-- RA_W32_HANDOFF -->
    <a href="{{ route('ra.wholesale.handoffs.supplier') }}" class="nav-link {{ request()->routeIs('ra.wholesale.handoffs.supplier') ? 'active' : '' }}"><span class="nav-icon">▤</span> Supplier Handover</a>
    <!-- RA_W33_LINK -->
    <a href="{{ route('ra.wholesale.disputes.supplier') }}" class="nav-link {{ request()->routeIs('ra.wholesale.disputes.supplier') ? 'active' : '' }}"><span class="nav-icon">▤</span> Supplier Disputes</a>
    <!-- RA_W31_TIER_PRICING -->
    <a href="{{ route('ra.wholesale.tiers.supplier') }}" class="nav-link {{ request()->routeIs('ra.wholesale.tiers.supplier') ? 'active' : '' }}"><span class="nav-icon">▤</span> Supplier Volume Pricing</a>
    <!-- RA_W63_MARKETPLACE_LINK -->
    <a href="{{ route('ra.wholesale.marketplace.home') }}" class="nav-link {{ request()->routeIs('ra.wholesale.marketplace.*') ? 'active' : '' }}"><span class="nav-icon">▦</span> Wholesale Marketplace</a>
    <a href="{{ route('ra.wholesale.catalogue.browse') }}" class="nav-link {{ request()->routeIs('ra.wholesale.catalogue.browse*') ? 'active' : '' }}"><span class="nav-icon">▤</span> Wholesale Catalogue</a>
    <!-- RA_W28_ORDER_NAV -->
    <a href="{{ route('ra.wholesale.orders.buyer') }}" class="nav-link {{ request()->routeIs('ra.wholesale.orders.buyer') ? 'active' : '' }}"><span class="nav-icon">▤</span> Wholesale Order Requests</a>
    <!-- RA_W46_LINK -->
    <a href="{{ route('ra.wholesale.fees.buyer') }}" class="nav-link {{ request()->routeIs('ra.wholesale.fees.buyer') ? 'active' : '' }}"><span class="nav-icon">▤</span> Buyer Fee Estimates</a>
    <!-- RA_W47_LINK -->
    <a href="{{ route('ra.wholesale.reconcile.buyer') }}" class="nav-link {{ request()->routeIs('ra.wholesale.reconcile.buyer') ? 'active' : '' }}"><span class="nav-icon">▤</span> Buyer Reconciliation</a>
    <!-- RA_W45_LINK -->
    <a href="{{ route('ra.wholesale.terms.buyer') }}" class="nav-link {{ request()->routeIs('ra.wholesale.terms.buyer') ? 'active' : '' }}"><span class="nav-icon">▤</span> Buyer Payment Terms</a>
    <!-- RA_W44_LINK -->
    <a href="{{ route('ra.wholesale.cart.index') }}" class="nav-link {{ request()->routeIs('ra.wholesale.cart.*') ? 'active' : '' }}"><span class="nav-icon">▤</span> Multi-Supplier Cart</a>
    <!-- RA_W43_LINK -->
    <a href="{{ route('ra.wholesale.reviews.buyer') }}" class="nav-link {{ request()->routeIs('ra.wholesale.reviews.buyer') ? 'active' : '' }}"><span class="nav-icon">▤</span> Buyer Feedback</a>
    <!-- RA_W32_HANDOFF -->
    <a href="{{ route('ra.wholesale.handoffs.buyer') }}" class="nav-link {{ request()->routeIs('ra.wholesale.handoffs.buyer') ? 'active' : '' }}"><span class="nav-icon">▤</span> Wholesale Handover</a>
    <!-- RA_W34_LINK -->
    <a href="{{ route('ra.wholesale.intake.buyer') }}" class="nav-link {{ request()->routeIs('ra.wholesale.intake.buyer') ? 'active' : '' }}"><span class="nav-icon">▤</span> Wholesale Intake Drafts</a>
    <!-- RA_W48_LINK -->
    <a href="{{ route('ra.wholesale.inspection.buyer') }}" class="nav-link {{ request()->routeIs('ra.wholesale.inspection.buyer') ? 'active' : '' }}"><span class="nav-icon">▤</span> Buyer Inspections</a>
    <!-- RA_W49_LINK -->
    <a href="{{ route('ra.wholesale.grnlink.buyer') }}" class="nav-link {{ request()->routeIs('ra.wholesale.grnlink.buyer') ? 'active' : '' }}"><span class="nav-icon">▤</span> PO / GRN Handoff</a>
    <!-- RA_W52_GRN_READINESS -->
    <a href="{{ route('ra.wholesale.grnreadiness.buyer') }}" class="nav-link {{ request()->routeIs('ra.wholesale.grnreadiness.buyer') ? 'active' : '' }}"><span class="nav-icon">▤</span> Goods Receipt Readiness</a>
    <!-- RA_W51_READINESS -->
    <a href="{{ route('ra.wholesale.po.readiness') }}" class="nav-link {{ request()->routeIs('ra.wholesale.po.readiness') ? 'active' : '' }}"><span class="nav-icon">▤</span> PO Readiness</a>
    <!-- RA_W33_LINK -->
    <a href="{{ route('ra.wholesale.disputes.buyer') }}" class="nav-link {{ request()->routeIs('ra.wholesale.disputes.buyer') ? 'active' : '' }}"><span class="nav-icon">▤</span> Wholesale Disputes</a>
    <!-- RA_W31_TIER_PRICING -->
    <a href="{{ route('ra.wholesale.tiers.buyer') }}" class="nav-link {{ request()->routeIs('ra.wholesale.tiers.buyer') ? 'active' : '' }}"><span class="nav-icon">▤</span> Wholesale Volume Pricing</a>
                <div class="nav-label">Store operations</div>
                @if(in_array(auth()->user()->ra_role, ['owner','manager','cashier'], true))
                    @include('ra.counter-shortcuts', ['sidebar' => true])
                    <a href="{{ route('ra.hardware') }}" class="nav-link {{ request()->routeIs('ra.hardware') ? 'active' : '' }}"><span class="nav-icon">▤</span> Hardware & Printing</a>
                    <!-- RA_UNIVERSAL_HARDWARE_NAV_20261202 -->
                    <a href="{{ route('ra.hardware.universal.index') }}" class="nav-link {{ request()->routeIs('ra.hardware.universal.*') ? 'active' : '' }}"><span class="nav-icon">▤</span> Universal Hardware Settings</a>
                    <a href="{{ route('ra.returns.index') }}" class="nav-link {{ request()->routeIs('ra.returns.*', 'ra.financial.refund.*') ? 'active' : '' }}"><span class="nav-icon">↩</span> Returns &amp; Refunds</a>
                    <a href="{{ route('ra.invoices.index') }}" class="nav-link {{ request()->routeIs('ra.invoices.*') ? 'active' : '' }}"><span class="nav-icon">▤</span> Invoices &amp; Payments</a>
                    <a href="{{ route('ra.financial') }}" class="nav-link {{ request()->routeIs('ra.financial*') ? 'active' : '' }}"><span class="nav-icon">▤</span> Financial</a>
                    <!-- RA_W772_CLEAN_VOID_MENU -->
                    @if(auth()->user()->ra_role === 'owner')
                    <a href="{{ route('ra.financial.clean-void.index') }}" class="nav-link {{ request()->routeIs('ra.financial.clean-void*') ? 'active' : '' }}"><span class="nav-icon">▤</span> Clean Sale VOID Review</a>
                    @endif
<a href="{{ route('ra.reports') }}" class="nav-link {{ request()->routeIs('ra.reports') ? 'active' : '' }}"><span class="nav-icon">▤</span> Reports</a>

@if(auth()->check() && in_array(auth()->user()->ra_role, ['owner','manager'], true) && \App\Support\RaShopFeatures::allows((int) auth()->user()->ra_shop_id, 'retail-vat'))
<a href="{{ route('ra.tax.review') }}" class="nav-link {{ request()->routeIs('ra.tax.review') ? 'active' : '' }}"><span class="nav-icon">▤</span> VAT Review</a>
<a href="{{ route('ra.tax.settings') }}" class="nav-link {{ request()->routeIs('ra.tax.settings*') ? 'active' : '' }}"><span class="nav-icon">▤</span> VAT Settings</a>
<a href="{{ route('ra.tax.branch.index') }}" class="nav-link {{ request()->routeIs('ra.tax.branch.*') ? 'active' : '' }}"><span class="nav-icon">▤</span> Branch VAT Settings</a>
<a href="{{ route('ra.tax.margin.index') }}" class="nav-link {{ request()->routeIs('ra.tax.margin.*') ? 'active' : '' }}"><span class="nav-icon">▤</span> Margin Evidence</a>
<a href="{{ route('ra.tax.preflight') }}" class="nav-link {{ request()->routeIs('ra.tax.preflight') ? 'active' : '' }}"><span class="nav-icon">▤</span> Margin Preflight</a>
@endif
                    @if(auth()->check() && in_array(auth()->user()->ra_role, ['owner','manager'], true))
                    <!-- RA_P23_PROCUREMENT_NAV -->
                    <a href="{{ route('ra.procurement.overview') }}" class="nav-link {{ request()->routeIs('ra.procurement.*') ? 'active' : '' }}"><span class="nav-icon">▤</span> Procurement Overview</a>
<!-- RA_W27_LINKS -->
<!-- RA_W26_OWNER_LINK -->
<a href="{{ route('ra.po.index') }}" class="nav-link {{ request()->routeIs('ra.po.*', 'ra.grn.*') ? 'active' : '' }}"><span class="nav-icon">▤</span> Purchase Orders</a>
                    @endif
                @endif
                @if(in_array(auth()->user()->ra_role,['owner','manager','cashier'],true))
                    <a href="{{ route('ra.fast_repair') }}" class="nav-link {{ request()->routeIs('ra.fast_repair*') ? 'active' : '' }}"><span class="nav-icon">＋</span> New Repair</a>
                @elseif(auth()->user()->ra_role === 'technician' && \App\Support\RaShopFeatures::allows((int) auth()->user()->ra_shop_id, 'retail-repairs'))
                    <a href="{{ route('ra.fast_repair') }}" class="nav-link counter-action {{ request()->routeIs('ra.fast_repair*') ? 'active' : '' }}">Book Repair</a>
                @endif
                <a data-ra-repair-notifications href="{{ route('ra.repair_notifications.index') }}" class="nav-link {{ request()->routeIs('ra.repair_notifications.*') ? 'active' : '' }}"><span class="nav-icon">▤</span> Repair Notifications</a>

<!-- RA_W98_REPAIR_OPERATIONS_NAV -->
@if(auth()->check() && in_array(auth()->user()->ra_role, ['owner', 'manager'], true))
<a href="{{ route('ra.w98.operations.index') }}" class="nav-link {{ request()->routeIs('ra.w98.operations.*') ? 'active' : '' }}"><span class="nav-icon">▤</span> Repair Operations (10)</a>
@endif

<!-- RA_W91_REPAIR_REVIEW_HUB_NAV -->
@if(auth()->check() && in_array(auth()->user()->ra_role,['owner','manager'],true))
    <a href="{{ route('ra.w91.repair_review.index') }}" class="nav-link {{ request()->routeIs('ra.w91.repair_review.*') ? 'active' : '' }}"><span class="nav-icon">▤</span> Repair Review Hub</a>
@endif
<a href="{{ route('ra.repairs') }}" class="nav-link {{ request()->routeIs('ra.repairs*') ? 'active' : '' }}"><span class="nav-icon">◇</span> Repairs</a>

@if(auth()->check() && in_array(auth()->user()->ra_role,['owner','manager','staff'],true))
<a href="{{ route('ra.pos_repair_requests.create') }}" class="nav-link {{ request()->routeIs('ra.pos_repair_requests.*') ? 'active' : '' }}"><span class="nav-icon">◇</span> New Repair Request</a>
<a href="{{ route('ra.storefront.inbox') }}" class="nav-link"><span class="nav-icon">▤</span> Website Requests</a>
<a href="{{ route('ra.online_requests.index') }}" class="nav-link {{ request()->routeIs('ra.online_requests.*') ? 'active' : '' }}"><span class="nav-icon">◇</span> Online Repair Requests</a>
@endif
<a href="{{ route('ra.repair_quotes.index') }}" class="nav-link {{ request()->routeIs('ra.repair_quotes.*') ? 'active' : '' }}"><span class="nav-icon">▤</span> Repair Quotes</a>
<a href="{{ route('ra.repair_board') }}" class="nav-link {{ request()->routeIs('ra.repair_board','ra.repair_diag.*') ? 'active' : '' }}"><span class="nav-icon">▤</span> Repair Jobs Board</a>
@if(config('ra_spt.enabled') && in_array(auth()->user()->ra_role, ['owner','manager'], true) && in_array((int) auth()->user()->ra_shop_id, config('ra_spt.shop_ids', []), true) && Route::has('ra.spt'))
                    <div class="nav-label">App Management</div>
                    <a href="{{ route('ra.spt') }}" class="nav-link {{ request()->routeIs('ra.spt*') ? 'active' : '' }}"><span class="nav-icon">▣</span> SPT Manchester app</a>
                @endif
                @if(auth()->user()->ra_role === 'owner' && !\App\Support\RaShopFeatures::allows((int) auth()->user()->ra_shop_id, 'retail-trade') && Route::has('ra.trade.jobs'))
                    <div class="nav-label">Trade Repairs</div>
                    <a href="{{ route('ra.trade.jobs') }}" class="nav-link {{ request()->routeIs('ra.trade.jobs*') ? 'active' : '' }}"><span class="nav-icon">▤</span> Trade jobs (history)</a>
                @endif
                @if(auth()->user()->ra_role === 'owner' && \App\Support\RaShopFeatures::allows((int) auth()->user()->ra_shop_id, 'retail-trade'))
                    <div class="nav-label">Trade Repairs</div>
                    @if(Route::has('ra.trade.directory'))
                        <a href="{{ route('ra.trade.directory') }}" class="nav-link {{ request()->routeIs('ra.trade.directory') ? 'active' : '' }}"><span class="nav-icon">⌕</span> Find Trade Providers</a>
                    @endif
                    @if(Route::has('ra.trade.notifications.index'))
<a href="{{ route('ra.trade.notifications.index') }}" class="nav-link {{ request()->routeIs('ra.trade.notifications.*') ? 'active' : '' }}"><span class="nav-icon">▤</span> Trade Notifications</a>
@endif
                    @if(Route::has('ra.trade.jobs'))
                        <a href="{{ route('ra.trade.jobs') }}" class="nav-link {{ request()->routeIs('ra.trade.jobs*') ? 'active' : '' }}"><span class="nav-icon">▤</span> My Trade Jobs</a>
                    @endif
                    @if(Route::has('ra.trade.mine'))
                        <a href="{{ route('ra.trade.mine') }}" class="nav-link {{ request()->routeIs('ra.trade.mine*', 'ra.trade.services.*') ? 'active' : '' }}"><span class="nav-icon">◇</span> Offer Trade Repairs</a>
                    @endif
                @endif
                @if(in_array(auth()->user()->ra_role, ['owner','manager'], true) && Route::has('ra.corporate.index') && \App\Support\RaShopFeatures::allows((int) auth()->user()->ra_shop_id, 'retail-corporate'))
                    <div class="nav-label">Corporate Repairs</div>
                    <a href="{{ route('ra.corporate.index') }}" class="nav-link {{ request()->routeIs('ra.corporate.*') ? 'active' : '' }}"><span class="nav-icon">▤</span> Corporate Accounts & Batches</a>                    @if(Route::has('ra.corporate.finance.register'))<a href="{{ route('ra.corporate.finance.register') }}" class="nav-link {{ request()->routeIs('ra.corporate.finance.*') ? 'active' : '' }}"><span class="nav-icon">▤</span> Finance Register</a>@endif
                                    @if(Route::has('ra.corporate.workload'))
                        <a href="{{ route('ra.corporate.workload') }}" class="nav-link {{ request()->routeIs('ra.corporate.workload') ? 'active' : '' }}"><span class="nav-icon">▤</span> Workload</a>
                    @endif
                    @if(Route::has('ra.corporate.ageing'))
                        <a href="{{ route('ra.corporate.ageing') }}" class="nav-link {{ request()->routeIs('ra.corporate.ageing') ? 'active' : '' }}"><span class="nav-icon">▤</span> Ageing Watchlist</a>
                    @endif
                    @if(Route::has('ra.corporate.followups'))
                        <a href="{{ route('ra.corporate.followups') }}" class="nav-link {{ request()->routeIs('ra.corporate.followups') ? 'active' : '' }}"><span class="nav-icon">▤</span> Follow-ups</a>
                    @endif
                    @if(Route::has('ra.corporate.reminders'))
                        <a href="{{ route('ra.corporate.reminders') }}" class="nav-link {{ request()->routeIs('ra.corporate.reminders') ? 'active' : '' }}"><span class="nav-icon">▤</span> Reminder Queue</a>
                    @endif
                    @if(Route::has('ra.corporate.operations.report'))
                        <a href="{{ route('ra.corporate.operations.report') }}" class="nav-link {{ request()->routeIs('ra.corporate.operations.report') ? 'active' : '' }}"><span class="nav-icon">▤</span> Operations Report</a>
                    @endif
@endif
                <a href="{{ route('ra.products') }}" class="nav-link {{ request()->routeIs('ra.products*') ? 'active' : '' }}"><span class="nav-icon">▦</span> Products</a>
                @php
                    [$raStockRequestsOn, $raStockRequestsBadge] = app(\App\Services\RaStockRequests::class)->nav(auth()->user());
                @endphp
                @if($raStockRequestsOn)
                    <a href="{{ route('ra.stock-requests.index') }}" class="nav-link {{ request()->routeIs('ra.stock-requests.*') ? 'active' : '' }}"><span class="nav-icon">⇄</span> Stock Requests @if($raStockRequestsBadge)<span class="pill warn" aria-label="{{ $raStockRequestsBadge }} waiting">{{ $raStockRequestsBadge }}</span>@endif</a>
                @endif
                @if(in_array(auth()->user()->ra_role, ['owner','manager'], true))
                    @if(auth()->check() && in_array(auth()->user()->ra_role, ['owner','manager'], true))
                    <a href="{{ route('ra.stock.index') }}" class="nav-link {{ request()->routeIs('ra.stock.*') ? 'active' : '' }}"><span class="nav-icon">▣</span> Stock Controls</a>
                    @endif
                    <a href="{{ route('ra.inventory') }}" class="nav-link {{ request()->routeIs('ra.inventory*') ? 'active' : '' }}"><span class="nav-icon">▣</span> Inventory</a>
                @endif
                
                @if(auth()->check() && in_array(auth()->user()->ra_role, ['owner','manager'], true))
                <a href="{{ route('ra.w101.devices.index') }}" class="nav-link {{ request()->routeIs('ra.w101.devices.*') ? 'active' : '' }}"><span class="nav-icon">▣</span> Customer Devices</a>
                @endif
                <!-- RA_W112_ORDERED_DEVICE -->
                @if(auth()->check() && in_array(auth()->user()->ra_role, ['owner','manager'],true))
                  @if(Route::has('ra.w105.assets.index'))
                    <a href="{{ route('ra.w105.assets.index') }}" class="nav-link {{ request()->routeIs('ra.w105.assets.*') ? 'active' : '' }}"><span class="nav-icon">▣</span> Loaner Assets</a>
                  @endif
                  @if(Route::has('ra.w106.storage.index'))
                    <a href="{{ route('ra.w106.storage.index') }}" class="nav-link {{ request()->routeIs('ra.w106.storage.*') ? 'active' : '' }}"><span class="nav-icon">▣</span> Repair Storage Bins</a>
                  @endif
                @endif
<a href="{{ route('ra.customers') }}" class="nav-link {{ request()->routeIs('ra.customers*') ? 'active' : '' }}"><span class="nav-icon">♙</span> Customers</a>
                @if(in_array(auth()->user()->ra_role, ['owner','manager'], true))
                    <a href="{{ route('ra.support') }}" class="nav-link {{ request()->routeIs('ra.support*') ? 'active' : '' }}"><span class="nav-icon">◷</span> Support</a>
                <!-- RA_W112_ORDERED_OWNER -->
                @if(auth()->check() && in_array(auth()->user()->ra_role, ['owner','manager','cashier'], true) && Route::has('ra.w111.complaints.index'))
                <div class="nav-label">Customer Service</div>
                <a href="{{ route('ra.w111.complaints.index') }}" class="nav-link {{ request()->routeIs('ra.w111.complaints.*') ? 'active' : '' }}"><span class="nav-icon">◷</span> Customer Complaints</a>
                <!-- RA_W116_NOTIFICATION_LINK -->
                @if(Route::has('ra.w116.notifications.index'))
                <a href="{{ route('ra.w116.notifications.index') }}" class="nav-link {{ request()->routeIs('ra.w116.notifications.*') ? 'active' : '' }}"><span class="nav-icon">◷</span> Complaint Notifications</a>
                @endif
                @endif

                @endif
                <div class="nav-label">Catalogue Management</div>
                <a href="{{ route('ra.catalog2.home') }}" class="nav-link {{ request()->routeIs('ra.catalog2.home') ? 'active' : '' }}"><span class="nav-icon">▧</span> Catalogue Overview</a>
                <a href="{{ route('ra.category.manager') }}" class="nav-link {{ request()->routeIs('ra.category.manager') ? 'active' : '' }}"><span class="nav-icon">▧</span> Categories</a>
                <a href="{{ route('ra.catalog2.library') }}" class="nav-link {{ request()->routeIs('ra.catalog2.library') ? 'active' : '' }}"><span class="nav-icon">▣</span> Device Types, Brands &amp; Models</a>
                <a href="{{ route('ra.catalog2.repairs') }}" class="nav-link"><span class="nav-icon">⚒</span> Repair Services</a>
                <a href="{{ route('ra.retail.index') }}" class="nav-link"><span class="nav-icon">▤</span> Buy From Us</a>
                <a href="{{ route('ra.sell.index') }}" class="nav-link"><span class="nav-icon">⇄</span> Sell To Us</a>
                <a href="{{ route('ra.accessory.manage') }}" class="nav-link {{ request()->routeIs('ra.catalog2.accessories') ? 'active' : '' }}"><span class="nav-icon">◉</span> Accessories</a>
                <a href="{{ route('ra.junk.index') }}" class="nav-link {{ request()->routeIs('ra.junk.*') ? 'active' : '' }}"><span class="nav-icon">▤</span> All Junk</a>
                <div class="nav-label">Management</div>
                @if(in_array(auth()->user()->ra_role,['owner','manager'],true))
                    <a href="{{ route('ra.repair.settings') }}" class="nav-link {{ request()->routeIs('ra.repair.settings*') ? 'active' : '' }}"><span class="nav-icon">⚙</span> Repair Methods</a>
                    @if(\Illuminate\Support\Facades\Route::has('ra.trade-buying.index') && \App\Services\RaTradeBuying::enabled() && \App\Services\RaTradeInvites::link((int) auth()->user()->ra_shop_id))<a href="{{ route('ra.trade-buying.index') }}" class="nav-link {{ request()->routeIs('ra.trade-buying*') ? 'active' : '' }}"><span class="nav-icon">⇩</span> Trade Buying</a>@endif
                    @if(auth()->user()->ra_role === 'owner')
                    @if(\Illuminate\Support\Facades\Route::has('ra.migration.index'))<a href="{{ route('ra.migration.index') }}" class="nav-link {{ request()->routeIs('ra.migration.*') ? 'active' : '' }}"><span class="nav-icon">⇄</span> Migration review</a>@endif
                    <a data-ra-counter-settings href="{{ route('ra.counter.settings') }}" class="nav-link {{ request()->routeIs('ra.counter.settings*') ? 'active' : '' }}"><span class="nav-icon">⚙</span> Counter Preferences</a>
                    @if(in_array(auth()->user()->ra_role, ['owner','manager'], true) && \App\Support\RaDeliveryMethods::enabled())<a href="{{ route('ra.hub.delivery') }}" class="nav-link {{ request()->routeIs('ra.hub.delivery*') ? 'active' : '' }}"><span class="nav-icon">🚚</span> Delivery Methods</a>@endif
                    @if(auth()->user()->ra_role==='owner' && \Illuminate\Support\Facades\Route::has('ra.website.hub'))<a href="{{ route('ra.website.hub') }}" class="nav-link {{ request()->routeIs('ra.website.*','ra.website-widget*') ? 'active' : '' }}"><span class="nav-icon">🌐</span> Website Management</a>@endif
                    @if(in_array(auth()->user()->ra_role,['owner','manager'],true) && \Illuminate\Support\Facades\Route::has('ra.pricing.bulk'))<a href="{{ route('ra.pricing.bulk') }}" class="nav-link {{ request()->routeIs('ra.pricing.bulk*') ? 'active' : '' }}"><span class="nav-icon">%</span> Bulk Pricing</a>@endif
                    @if(in_array(auth()->user()->ra_role,['owner','manager'],true) && \Illuminate\Support\Facades\Route::has('ra.price-lists.index') && \App\Services\RaPriceLists::available())<a href="{{ route('ra.price-lists.index') }}" class="nav-link {{ request()->routeIs('ra.price-lists*') ? 'active' : '' }}"><span class="nav-icon">£</span> Price Lists</a>@endif
                    @if(in_array(auth()->user()->ra_role,['owner','manager'],true) && \Illuminate\Support\Facades\Route::has('ra.trade-website.accounts') && \App\Services\RaTradeWebsite::accountsEnabled())<a href="{{ route('ra.trade-website.accounts') }}" class="nav-link {{ request()->routeIs('ra.trade-website*') ? 'active' : '' }}"><span class="nav-icon">T</span> Website Trade</a>@endif
                    @if(\Illuminate\Support\Facades\Route::has('ra.trade-notify.inbox') && \App\Services\RaTradeNotify::enabled() && \App\Services\RaTradeInvites::link((int) auth()->user()->ra_shop_id))@php $raAlerts = \App\Services\RaTradeNotify::unread((int) auth()->id()); @endphp<a href="{{ route('ra.trade-notify.inbox') }}" class="nav-link {{ request()->routeIs('ra.trade-notify.inbox') ? 'active' : '' }}"><span class="nav-icon">🔔</span> Supplier Alerts @if($raAlerts)<span class="pill pending">{{ $raAlerts }}</span>@endif</a>@endif
                    @if(\Illuminate\Support\Facades\Route::has('ra.trade-supplier.show') && \App\Services\RaTradeInvites::enabled() && \App\Services\RaTradeInvites::link((int) auth()->user()->ra_shop_id))<a href="{{ route('ra.trade-supplier.show') }}" class="nav-link {{ request()->routeIs('ra.trade-supplier*') ? 'active' : '' }}"><span class="nav-icon">⇄</span> Trade Supplier</a>@endif
                    @if(in_array(auth()->user()->ra_role,['owner','manager'],true) && \Illuminate\Support\Facades\Route::has('ra.trade-invites.index') && \App\Services\RaTradeInvites::enabled() && \App\Services\RaTradeInvites::isTrader((int) auth()->user()->ra_shop_id))<a href="{{ route('ra.trade-invites.index') }}" class="nav-link {{ request()->routeIs('ra.trade-invites*') ? 'active' : '' }}"><span class="nav-icon">✉</span> Invited Shops</a>@endif
                    @if(auth()->user()->ra_role==='owner' && \Illuminate\Support\Facades\Route::has('ra.terminals'))<a href="{{ route('ra.terminals') }}" class="nav-link {{ request()->routeIs('ra.terminals*') ? 'active' : '' }}"><span class="nav-icon">▭</span> Card Terminals</a>@endif
                    @if(in_array(auth()->user()->ra_role,['owner','manager'],true) && \Illuminate\Support\Facades\Route::has('ra.marketplaces'))<a href="{{ route('ra.marketplaces') }}" class="nav-link {{ request()->routeIs('ra.marketplaces*') ? 'active' : '' }}"><span class="nav-icon">🛒</span> Marketplaces</a>@endif
                    @if(auth()->user()->ra_role==='owner' && \Illuminate\Support\Facades\Route::has('ra.store'))<a href="{{ route('ra.store') }}" class="nav-link {{ request()->routeIs('ra.store*') ? 'active' : '' }}"><span class="nav-icon">★</span> Online Platforms</a>@endif
                    @if(auth()->user()->ra_role==='owner' && \Illuminate\Support\Facades\Route::has('ra.billing'))<a href="{{ route('ra.billing') }}" class="nav-link {{ request()->routeIs('ra.billing*') ? 'active' : '' }}"><span class="nav-icon">£</span> Billing</a>@endif
                    @endif
                @endif
                @if(in_array(auth()->user()->ra_role,['owner','manager'],true) && \Illuminate\Support\Facades\Route::has('ra.business') && app(\App\Services\RaCrmPortal::class)->configured())<a href="{{ route('ra.business') }}" class="nav-link {{ request()->routeIs('ra.business*') ? 'active' : '' }}"><span class="nav-icon">✦</span> My Business Services</a>@endif
                @if(\Illuminate\Support\Facades\Route::has('ra.email.index') && app(\App\Services\RaBusinessEmail::class)->hasAny(auth()->user()))<a href="{{ route('ra.email.index') }}" class="nav-link {{ request()->routeIs('ra.email.*') ? 'active' : '' }}"><span class="nav-icon">✉</span> {{ \App\Services\RaEmailManagement::enabled() ? 'Email Management' : 'Business Email' }}</a>@endif
                @if(\Illuminate\Support\Facades\Route::has('ra.live_chat.index') && \App\Services\RaLiveChat::enabled() && \App\Services\RaLiveChat::staff(auth()->user()))@php $raChatUnread = \App\Services\RaLiveChat::unreadCount(auth()->user()); @endphp<a href="{{ route('ra.live_chat.index') }}" class="nav-link {{ request()->routeIs('ra.live_chat.*') ? 'active' : '' }}"><span class="nav-icon">💬</span> Live Chat @if($raChatUnread)<span class="pill pending" aria-label="{{ $raChatUnread }} unread">{{ $raChatUnread }}</span>@endif</a>@endif
                <a href="{{ route('ra.branches') }}" class="nav-link {{ request()->routeIs('ra.branches*') ? 'active' : '' }}"><span class="nav-icon">⌂</span> Branches</a>
                @if(in_array(auth()->user()->ra_role, ['owner','manager'], true) && !auth()->user()->ra_support_grant_id && \Illuminate\Support\Facades\Route::has('ra.support_access'))<a href="{{ route('ra.support_access') }}" class="nav-link {{ request()->routeIs('ra.support_access*') ? 'active' : '' }}"><span class="nav-icon">⚿</span> Support Access</a>@endif
                @if(\App\Services\RaLiveSupport::enabled() && \App\Services\RaLiveSupport::canShare(auth()->user()))<a href="{{ route('ra.live_support') }}" class="nav-link {{ request()->routeIs('ra.live_support*') ? 'active' : '' }}"><span class="nav-icon">◉</span> Live help</a>@endif
                @if(config('ra_desktop_devices.enabled') && in_array(auth()->user()->ra_role ?? null,['owner','manager'],true))<a href="{{ route('ra.devices.index') }}" class="nav-link {{ request()->routeIs('ra.devices.*') ? 'active' : '' }}"><span class="nav-icon">▭</span> Desktop tills</a>@endif
                @if(auth()->user()->ra_role === 'owner')
                    <a href="{{ route('ra.staff') }}" class="nav-link {{ request()->routeIs('ra.staff*') ? 'active' : '' }}"><span class="nav-icon">♧</span> Staff & Access</a>
                @endif
            @endif
            @include('ra.features.nav')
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
            </nav>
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
                        <span class="ra-mobile-label">Menu</span><span class="ra-desktop-label">Find a page</span>
                    </a>
                    <div class="topbar-title">@yield('topbar', 'Workspace')</div>
                </div>
                @if(auth()->user()->ra_shop_id && in_array(auth()->user()->ra_role, ['owner','manager','cashier','technician','staff'], true))
                <div class="ra-lookup-area" id="ra-lookup-area">
                    <form class="ra-lookup-form" id="ra-lookup-form" role="search" action="{{ route('ra.lookup') }}">
                        <label class="sr-only" for="ra-lookup-q">Search IMEI, SKU or product</label>
                        <input id="ra-lookup-q" name="q" type="search" placeholder="Search IMEI, SKU or product" autocomplete="off" enterkeyhint="search" maxlength="120" required>
                        <button type="submit">Search</button>
                    </form>
                    <section class="ra-lookup-results" id="ra-lookup-results" aria-labelledby="ra-lookup-title" hidden>
                        <div class="ra-lookup-head"><h2 id="ra-lookup-title">Search results</h2><button type="button" id="ra-lookup-close" aria-label="Close search results">×</button></div>
                        <p class="ra-lookup-summary" id="ra-lookup-summary" role="status" aria-live="polite"></p>
                        <div id="ra-lookup-list"></div>
                    </section>
                </div>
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
                    @php($raNotifyPanel = \App\Services\RaNotificationPanel::available(auth()->user()) ? \App\Services\RaNotificationPanel::panel(auth()->user()) : null)
                    @if($raNotifyPanel)
                    <details class="ra-notify" data-ra-notify>
                        <summary aria-label="Notifications, {{ $raNotifyPanel['unread'] }} unread"><svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M18 8a6 6 0 0 0-12 0c0 6-2.5 7-2.5 8.5h17C20.5 15 18 14 18 8ZM10 20a2.3 2.3 0 0 0 4 0"/></svg>@if($raNotifyPanel['unread'])<span class="ra-notify-badge">{{ $raNotifyPanel['unread'] > 99 ? '99+' : $raNotifyPanel['unread'] }}</span>@endif</summary>
                        <div class="ra-notify-panel" role="region" aria-label="Unread notifications">
                            <div class="ra-notify-head"><b>Notifications</b><a href="{{ route('ra.notifications.settings') }}">Settings</a></div>
                            @forelse($raNotifyPanel['items'] as $item)
                            <a class="ra-notify-item" href="{{ $item['url'] }}"><b>{{ $item['title'] }}</b>@if($item['body'])<small>{{ $item['body'] }}</small>@endif</a>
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
                    @php($orderAlertsEnabled = in_array(auth()->user()->ra_role, ['owner','manager','staff','cashier'], true) && auth()->user()->ra_status === 'active' && Route::has('ra.storefront.order-alerts'))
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
                                    @else<span class="ra-desktop-soon">Coming soon</span>@endif
                                </li>
                                @endforeach
                            </ul>
                            <a href="{{ route('ra.desktop.index') }}">About the desktop app</a>
                        </div>
                    </details>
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
                            @unless(auth()->user()->ra_support_grant_id)<a href="{{ route('ra.account.emails') }}">Sign-in &amp; security</a>@endunless
                            @if(!auth()->user()->hasMfa() && auth()->user()->mfaRequired())<a href="{{ route('ra.mfa.setup') }}">Set up two-step sign-in</a>@endif
                            @if(config('ra_mobile_staff.enabled') && auth()->user()->ra_shop_id)<a href="{{ route('ra.mobile_sessions.index') }}">Signed-in phones</a>@endif
                            @if(config('ra_desktop_devices.enabled') && in_array(auth()->user()->ra_role ?? null, config('ra_desktop_devices.pin_roles', []), true))<a href="{{ route('ra.till_pin.edit') }}">Till PIN</a>@endif
                            @if(config('ra_customer_market.enabled') && auth()->user()->ra_role === 'owner' && auth()->user()->ra_shop_id && !auth()->user()->ra_support_grant_id)<a href="{{ route('ra.customer_app.index') }}">Customer app</a>@endif
                            @if(auth()->user()->ra_role === 'owner' && auth()->user()->ra_shop_id && !auth()->user()->ra_support_grant_id)<a href="{{ route('ra.privacy_lock') }}">Privacy Lock</a>@endif
                            @if(\App\Services\RaAppearance::enabled() && \App\Services\RaAppearance::eligible(auth()->user()))<a href="{{ route('ra.appearance.index') }}">Appearance</a>@endif
                            @if(\App\Services\RaTrialBilling::ownerHasPlan(auth()->user()))<a href="{{ route('ra.plan.index') }}">Plan and billing</a>@endif
                            @if(auth()->user()->ra_role === 'owner' && !auth()->user()->ra_support_grant_id && \Illuminate\Support\Facades\Route::has('ra.subscriptions.index') && \App\Services\RaSubscriptions::available())<a href="{{ route('ra.subscriptions.index') }}">Manage Subscriptions</a>@endif
                            <a data-ra-account-settings hidden>Counter preferences</a>
                            <form action="{{ route('ra.logout') }}" method="POST">@csrf<button class="btn light small" type="submit">Log out</button></form>
                        </div>
                    </details>
                </div>
            </header>
            <main class="page">
                @include('ra.live-support._banner')
                @include('ra.website-renewal._banner')
                @include('ra.mfa._window_banner')
                @if(session('message'))<div class="notice" role="status">{{ session('message') }}</div>@endif
                @if($errors->any())
                    <div class="notice error" role="alert"><b>Please check your details.</b><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
                @endif
                @yield('content')
            </main>
        </div>
    </div>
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
        const groups = Array.from(pages.querySelectorAll('details.ra-nav-group'));
        const groupStates = new Map();
        const pageName = link => Array.from(link.childNodes)
            .filter(node => !node.classList?.contains('nav-icon'))
            .map(node => node.textContent).join('').trim();
        const labels = links.map(link => {
            const heading = link.closest('details')?.querySelector('summary')?.textContent || '';
            return (pageName(link) + ' ' + heading).toLowerCase();
        });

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

        function filterPages() {
            const terms = input.value.toLowerCase().trim().split(/\s+/).filter(Boolean);
            let matches = 0;
            links.forEach((link, i) => {
                link.hidden = !terms.every(term => labels[i].includes(term));
                if (!link.hidden) matches++;
            });
            groups.forEach(group => {
                if (terms.length) {
                    if (!groupStates.has(group)) groupStates.set(group, group.open);
                    group.hidden = !group.querySelector('a.nav-link[href]:not([hidden])');
                    group.open = !group.hidden;
                } else {
                    group.hidden = false;
                    if (groupStates.has(group)) group.open = groupStates.get(group);
                }
            });
            if (!terms.length) groupStates.clear();
            pages.querySelectorAll('.nav-label,.nav-bottom,.unavailable').forEach(item => {
                item.hidden = terms.length > 0;
            });
            results.textContent = terms.length
                ? (matches ? matches + (matches === 1 ? ' page found' : ' pages found') : 'No pages found')
                : '';
        }
        input.closest('.ra-nav-search').hidden = false;
        input.addEventListener('input', filterPages);
        lookup.addEventListener('click', event => {
            if (compact.matches && typeof dialog.showModal !== 'function') return;
            event.preventDefault();
            account.open = false;
            if (compact.matches) {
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
async function run(){const v=q.value.trim();if(!v)return;box.hidden=false;sum.textContent='Searching…';list.innerHTML='';
 try{const r=await fetch(f.action+'?q='+encodeURIComponent(v),{headers:{Accept:'application/json'}});const j=await r.json();sum.textContent=j.summary||'';
  list.innerHTML=(j.results||[]).map(x=>{const inner=`<span class="ra-lookup-tag">${esc(x.type)}</span><b>${esc(x.title)}</b><small>${[x.identifier,x.branch,x.status,x.reference].filter(Boolean).map(esc).join(' · ')}</small>${x.location?`<small>${esc(x.location)}</small>`:''}`;
   return x.url?`<a class="ra-lookup-item" href="${esc(x.url)}">${inner}</a>`:`<div class="ra-lookup-item">${inner}</div>`}).join('');}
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
    const selected = candidates[0]?.link;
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
@if(config('ra_camera_scan.enabled'))
<script src="{{ asset('js/ra-camera-scan.js') }}?v=1" data-zxing="{{ asset('js/vendor/zxing/zxing-0.21.3.min.js') }}" defer></script>
@endif
</body>
</html>
