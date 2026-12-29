{{-- SPT admin look: orange accent, grouped side menu, stat cards, filter bar, table, paging. Shared by all App dashboard pages. --}}
<style>
.spt{--o:#f59e0b;--o2:#f97316;--ink:#1f2937;--mut:#6b7280;--line:#e5e7eb;display:grid;grid-template-columns:272px 1fr;gap:18px;align-items:start;color:var(--ink)}
.spt>section{min-width:0}
.spt-menu{background:linear-gradient(180deg,#111827,#1f2937 50%,#111827);border-radius:16px;padding:0 0 18px;position:sticky;top:12px;max-height:calc(100vh - 24px);overflow-y:auto;box-shadow:0 20px 40px -12px rgba(0,0,0,.35)}
.spt-brand{display:flex;gap:12px;align-items:center;padding:20px 18px;border-bottom:1px solid #374151;margin-bottom:14px}
.spt-brand b{display:grid;place-items:center;width:46px;height:46px;border-radius:16px;background:linear-gradient(135deg,#fbbf24,#f97316);color:#fff;box-shadow:0 8px 16px -6px rgba(249,115,22,.6);flex:none}
.spt-brand b svg{width:24px;height:24px}
.spt-brand span{font-weight:700;font-size:19px;line-height:1.15;color:#fff}.spt-brand small{display:block;color:#9ca3af;font-weight:500;font-size:12px}
.spt-menu details{margin:0 12px 4px}.spt-menu details details{margin:2px 0}
.spt-menu summary{list-style:none;cursor:pointer;display:flex;align-items:center;gap:12px;padding:12px;border-radius:12px;color:#d1d5db;font-weight:500;font-size:15px}
.spt-menu summary::-webkit-details-marker{display:none}.spt-menu summary:hover{background:#1f2937;color:#fff}.spt-menu summary:hover svg{color:#fbbf24}
.spt-menu summary::after{content:"";margin-left:auto;width:7px;height:7px;border-right:2px solid currentColor;border-bottom:2px solid currentColor;transform:rotate(-45deg);transition:transform .2s}
.spt-menu details[open]>summary::after{transform:rotate(45deg)}
.spt-menu svg{width:20px;height:20px;flex:none}.spt-menu a svg{width:16px;height:16px}
.spt-menu a{display:flex;align-items:center;gap:12px;padding:10px 12px;border-radius:12px;color:#9ca3af;text-decoration:none;font-size:14px;margin:0 12px 4px;transition:background .2s,color .2s}
.spt-menu details a{margin:0 0 4px}.spt-menu details summary.d1,.spt-menu details.d1>summary{padding-left:24px;font-size:14px}
.spt-menu a.d1{padding-left:24px}.spt-menu a.d2{padding-left:40px}.spt-menu details.d1>summary{padding-left:24px}
.spt-menu a:hover{background:#1f2937;color:#fff}
.spt-menu a[aria-current=page]{background:linear-gradient(90deg,#f59e0b,#f97316);color:#fff;box-shadow:0 4px 10px -4px rgba(249,115,22,.6)}
.spt-menu a.d0{color:#d1d5db;font-size:15px;font-weight:500}.spt-menu a.d0[aria-current=page]{color:#fff}
.spt-menu-pos{border-top:1px solid #374151;margin-top:12px;padding-top:12px}
.spt-head{display:flex;justify-content:space-between;align-items:flex-end;gap:12px;flex-wrap:wrap;margin-bottom:14px}
.spt-head h1{margin:0;font-size:24px}.spt-head p{margin:4px 0 0;color:var(--mut);font-size:14px}
.spt-stats{display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:12px;margin-bottom:14px}
.spt-stat{border-radius:14px;padding:14px 16px;background:#fff;border:1px solid var(--line)}
.spt-stat:first-child{background:linear-gradient(135deg,var(--o),var(--o2));color:#fff;border:0}
.spt-stat small{display:block;font-size:12.5px;opacity:.85}.spt-stat strong{font-size:24px}
.spt-box{background:#fff;border:1px solid var(--line);border-radius:14px;padding:14px}
.spt-filters{display:flex;flex-wrap:wrap;gap:8px;margin-bottom:12px}.spt-filters input,.spt-filters select{border:1px solid var(--line);border-radius:9px;padding:8px 10px;font:inherit;font-size:14px;background:#fff}
.spt .spt-filters input,.spt .spt-filters select,.spt .spt-act select,.spt .spt-act input{width:auto;min-width:0;margin:0;height:auto}
.spt .spt-filters input[type=search]{flex:1 1 220px}.spt .spt-filters{align-items:center}.spt .spt-filters label{display:flex;flex-direction:column;gap:4px;font-size:13px;font-weight:600}
.spt .spt-table td,.spt .spt-table th{white-space:nowrap}.spt .spt-table td.spt-act{white-space:normal;min-width:240px}.spt .spt-act form{flex-wrap:nowrap}
.spt-btn{border:0;border-radius:9px;padding:8px 14px;font:inherit;font-size:14px;font-weight:600;cursor:pointer;background:linear-gradient(135deg,var(--o),var(--o2));color:#fff}
.spt-btn.soft{background:#fff7ed;color:var(--o2)}.spt-btn.ghost{background:#fff;color:var(--ink);border:1px solid var(--line)}.spt-btn.bad{background:#fff;color:#b91c1c;border:1px solid #fecaca}
.spt-table{width:100%;border-collapse:collapse;font-size:14px}.spt-wrap{overflow-x:auto}
.spt-table th{text-align:left;font-size:11.5px;letter-spacing:.04em;text-transform:uppercase;color:var(--mut);padding:10px;border-bottom:1px solid var(--line);white-space:nowrap}
.spt-table td{padding:10px;border-bottom:1px solid #f3f4f6;vertical-align:middle}.spt-table tr:hover td{background:#fffaf5}
.spt-badge{display:inline-block;padding:2px 9px;border-radius:999px;font-size:12px;font-weight:600;background:#f3f4f6;color:#374151;margin:0 4px 4px 0}
.spt-badge.ok{background:#dcfce7;color:#166534}.spt-badge.warn{background:#fef3c7;color:#92400e}.spt-badge.bad{background:#fee2e2;color:#991b1b}.spt-badge.o{background:#ffedd5;color:#9a3412}
.spt-thumb{width:40px;height:40px;object-fit:contain;border-radius:8px;background:#f9fafb;border:1px solid var(--line)}
.spt-paging{display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;margin-top:12px;font-size:13.5px;color:var(--mut)}
.spt-paging nav{display:flex;gap:6px;flex-wrap:wrap}.spt-paging a,.spt-paging span.cur{padding:6px 11px;border-radius:8px;border:1px solid var(--line);text-decoration:none;color:var(--ink)}
.spt-paging span.cur{background:var(--o);border-color:var(--o);color:#fff}
.spt-cards{display:grid;grid-template-columns:repeat(auto-fill,minmax(240px,1fr));gap:12px}
.spt-card{background:#fff;border:1px solid var(--line);border-radius:14px;padding:16px}.spt-card h3{margin:0 0 6px;font-size:16px}.spt-card p{margin:0 0 10px;color:var(--mut);font-size:13.5px}
.spt-card img{width:100%;max-height:140px;object-fit:cover;border-radius:10px;margin-bottom:10px}
.spt-empty{text-align:center;padding:36px 12px;color:var(--mut)}
.spt-act{display:flex;gap:6px;flex-wrap:wrap;align-items:center}.spt-act form{display:flex;gap:6px;align-items:center;flex-wrap:wrap;margin:0}
.spt-act select,.spt-act input{border:1px solid var(--line);border-radius:8px;padding:6px 8px;font:inherit;font-size:13px}
.spt-act details summary{cursor:pointer;color:var(--o2);font-weight:600;font-size:13px}
.spt .spt-act form.spt-prices{display:grid;gap:8px;justify-items:start}.spt-prices>div{display:flex;gap:10px;flex-wrap:wrap}.spt-prices>div input{width:120px}.spt-prices label[hidden]{display:none}.spt .spt-act form.spt-edit{flex-wrap:wrap;margin:6px 0}.spt-edit label{display:flex;flex-direction:column;gap:2px}.spt-edit label input,.spt-edit label select{width:auto}
.spt-note{padding:12px 14px;border-radius:12px;background:#fff7ed;border:1px solid #fed7aa;margin-bottom:12px;font-size:14px}
.spt-note.err{background:#fef2f2;border-color:#fecaca;color:#991b1b}.spt-note.ok{background:#f0fdf4;border-color:#bbf7d0;color:#166534}
.spt-back{font-size:13.5px;color:var(--mut);text-decoration:none}
/* SPT admin page look */
.spt-head h1{font-size:28px;font-weight:800;letter-spacing:-.01em}
.spt-stat{border-left:4px solid var(--o);box-shadow:0 1px 2px rgba(0,0,0,.05);padding:20px 22px}
.spt-stat:first-child{background:linear-gradient(135deg,#f59e0b,#f97316);box-shadow:0 10px 20px -8px rgba(249,115,22,.55)}
.spt-stat strong{font-size:28px;display:block;margin-top:6px}
.spt-box,.spt-filterbox{border:0;border-radius:18px;box-shadow:0 10px 25px -10px rgba(15,23,42,.18)}
.spt-filterbox{background:#fff;padding:20px;margin-bottom:16px}.spt-filterbox .spt-filters{margin:0}
.spt .spt-filters input,.spt .spt-filters select{padding:11px 14px;border-radius:12px;border-color:#e5e7eb}
.spt .spt-filters .spt-search{position:relative;flex:1 1 240px;display:flex}
.spt .spt-filters .spt-search svg{position:absolute;left:12px;top:50%;transform:translateY(-50%);width:16px;height:16px;color:#9ca3af}
.spt .spt-filters .spt-search input{width:100%;padding-left:36px}
.spt-hint{margin-top:12px;font-size:13.5px;padding:8px 10px;border-radius:10px;background:#eff6ff;color:#2563eb}
.spt-hint.warn{background:#fffbeb;color:#d97706}
.spt-box{padding:0;overflow:hidden}.spt-box>.spt-empty{padding:48px 12px}
.spt-table thead th{background:#f9fafb;border-bottom:2px solid #e5e7eb;padding:16px 20px;font-weight:600}
.spt-table td{padding:14px 20px;border-bottom:1px solid #e5e7eb}
.spt-pill{display:inline-block;padding:3px 9px;border-radius:999px;font-size:12px;font-weight:600;margin:0 4px 2px 0}
.spt-pill.Display{background:#dbeafe;color:#1d4ed8}.spt-pill.Parts{background:#dcfce7;color:#15803d}
.spt-icon{display:inline-grid;place-items:center;width:34px;height:34px;border-radius:9px;border:0;background:none;cursor:pointer}
.spt-icon svg{width:17px;height:17px}.spt-icon.edit{color:#2563eb}.spt-icon.edit:hover{background:#eff6ff}.spt-icon.del{color:#dc2626}.spt-icon.del:hover{background:#fef2f2}
.spt-grip{touch-action:none;user-select:none;cursor:grab;color:#6b7280;width:28px;padding-right:0!important}.spt-grip svg{width:18px;height:18px;stroke-width:3.4}.spt-grip:hover{color:var(--o2)}.spt-grip:focus{outline:2px solid var(--o);outline-offset:-4px}
tr.spt-dragging td{background:#fff7ed!important;opacity:.6}tr.spt-over td{box-shadow:inset 0 2px 0 var(--o2)}
.spt-paging{background:#f9fafb;border-top:1px solid #e5e7eb;margin:0;padding:14px 20px}
.spt-paging span.cur{background:#f59e0b;border-color:#f59e0b}.spt-paging a{background:#fff}
.spt-add{display:inline-flex;align-items:center;gap:8px;padding:11px 18px;border-radius:12px;font-weight:600;box-shadow:0 8px 16px -8px rgba(249,115,22,.7)}
.spt-add svg{width:16px;height:16px}
dialog.spt-modal{border:0;border-radius:18px;padding:0;width:min(560px,94vw);box-shadow:0 25px 50px -12px rgba(0,0,0,.35)}
dialog.spt-modal::backdrop{background:rgba(17,24,39,.5);backdrop-filter:blur(2px)}
.spt-modal header{display:flex;justify-content:space-between;align-items:center;padding:18px 22px;border-bottom:1px solid #e5e7eb}
.spt-modal header h2{margin:0;font-size:19px}.spt-modal form{padding:20px 22px;display:grid;gap:14px}
.spt-modal label{display:grid;gap:6px;font-size:13.5px;font-weight:600;color:#374151}
.spt-modal input:not([type=checkbox]),.spt-modal select,.spt-modal textarea{width:100%;border:1px solid #e5e7eb;border-radius:12px;padding:10px 12px;font:inherit;font-weight:400;box-sizing:border-box}
.spt-modal .row{display:flex;gap:16px;flex-wrap:wrap}.spt-modal .row label{display:flex;align-items:center;gap:6px;font-weight:500}
.spt .spt-modal input[type=checkbox],.spt-modal input[type=checkbox]{width:18px;height:18px;min-width:0;margin:0;flex:none;accent-color:#f97316}
.spt-modal label.chk{display:flex;align-items:center;gap:8px;font-weight:500}
.spt-modal footer{display:flex;justify-content:flex-end;gap:10px;padding-top:6px}
.spt-toast{position:fixed;right:20px;bottom:20px;z-index:60;padding:12px 16px;border-radius:12px;color:#fff;background:#16a34a;box-shadow:0 10px 25px -8px rgba(0,0,0,.35);font-size:14px}
.spt-toast.err{background:#dc2626}
@media(max-width:900px){.spt{grid-template-columns:1fr}.spt-menu{position:static}}
</style>
@php
// SPT admin's own menu (from its admin build): nested groups, dark sidebar, amber active link.
$sptIcon = function (string $k) {
    $d = [
        'dashboard' => 'M3 13h8V3H3zm10 8h8V11h-8zM3 21h8v-6H3zm10-18v6h8V3z',
        'users' => 'M16 11a4 4 0 1 0-4-4 4 4 0 0 0 4 4zm-8 0a3 3 0 1 0-3-3 3 3 0 0 0 3 3zm0 2c-2.7 0-8 1.3-8 4v3h8v-3c0-1 .4-2 1.2-2.7A10 10 0 0 0 8 13zm8 0c-2.7 0-8 1.3-8 4v3h16v-3c0-2.7-5.3-4-8-4z',
        'box' => 'M21 8l-9-5-9 5v8l9 5 9-5zM12 12L3.5 7.3M12 12l8.5-4.7M12 12v9',
        'tag' => 'M20.6 13.4l-7.2 7.2a2 2 0 0 1-2.8 0L2 12V2h10l8.6 8.6a2 2 0 0 1 0 2.8zM7 7h.01',
        'phone' => 'M7 2h10a2 2 0 0 1 2 2v16a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2zm5 17h.01',
        'grid' => 'M4 4h6v6H4zm10 0h6v6h-6zM4 14h6v6H4zm10 0h6v6h-6z',
        'pound' => 'M18 20H6c2-2 2-5 2-8V8a4 4 0 0 1 7.5-2M5 12h9',
        'list' => 'M8 6h13M8 12h13M8 18h13M3 6h.01M3 12h.01M3 18h.01',
        'globe' => 'M12 2a10 10 0 1 0 0 20 10 10 0 0 0 0-20zm-10 10h20M12 2a15 15 0 0 1 0 20 15 15 0 0 1 0-20',
        'gear' => 'M12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6zm7.4-3a7.4 7.4 0 0 0-.1-1.2l2-1.6-2-3.4-2.4 1a7 7 0 0 0-2-1.2L14.5 3h-4l-.4 2.6a7 7 0 0 0-2 1.2l-2.4-1-2 3.4 2 1.6a7 7 0 0 0 0 2.4l-2 1.6 2 3.4 2.4-1a7 7 0 0 0 2 1.2l.4 2.6h4l.4-2.6a7 7 0 0 0 2-1.2l2.4 1 2-3.4-2-1.6c.1-.4.1-.8.1-1.2z',
        'bell' => 'M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9M13.7 21a2 2 0 0 1-3.4 0',
        'check' => 'M22 11.1V12a10 10 0 1 1-5.9-9.1M22 4L12 14l-3-3',
        'gift' => 'M20 12v10H4V12M2 7h20v5H2zM12 22V7m0 0H7.5a2.5 2.5 0 1 1 0-5C11 2 12 7 12 7zm0 0h4.5a2.5 2.5 0 1 0 0-5C13 2 12 7 12 7z',
        'cart' => 'M9 21a1 1 0 1 0 0-2 1 1 0 0 0 0 2zm11 0a1 1 0 1 0 0-2 1 1 0 0 0 0 2zM1 1h4l2.7 13.4a2 2 0 0 0 2 1.6h9.7a2 2 0 0 0 2-1.6L23 6H6',
        'truck' => 'M1 3h15v13H1zm15 5h4l3 3v5h-7zM5.5 21a2.5 2.5 0 1 0 0-5 2.5 2.5 0 0 0 0 5zm13 0a2.5 2.5 0 1 0 0-5 2.5 2.5 0 0 0 0 5z',
        'megaphone' => 'M3 11l18-5v12L3 14v-3zm8.6 5.8a3 3 0 1 1-5.8-1.6',
        'chat' => 'M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z',
        'sync' => 'M23 4v6h-6M1 20v-6h6M3.5 9a9 9 0 0 1 14.9-3.4L23 10M1 14l4.6 4.4A9 9 0 0 0 20.5 15',
        'eye' => 'M1 12s4-7 11-7 11 7 11 7-4 7-11 7S1 12 1 12zm11 3a3 3 0 1 0 0-6 3 3 0 0 0 0 6z',
        'copy' => 'M9 9h13v13H9zM5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1',
    ][$k] ?? 'M12 12h.01';
    return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="'.$d.'"/></svg>';
};
$sptPageIcons = ['dashboard' => 'dashboard', 'part-views' => 'eye', 'roles' => 'check', 'users' => 'users', 'brands' => 'tag', 'devices' => 'phone', 'models' => 'phone', 'products' => 'box',
    'accessory-categories' => 'grid', 'accessory-products' => 'box', 'price-lists' => 'list', 'product-pricing' => 'pound', 'website-pricing' => 'globe',
    'app-content' => 'list', 'push-notifications' => 'bell', 'business-verification' => 'check', 'device-logins' => 'phone', 'app-customers' => 'users',
    'referrals' => 'gift', 'orders' => 'cart', 'delivery-types' => 'truck', 'ads' => 'megaphone', 'support-tickets' => 'chat'];
$sptGroupIcons = ['User Management' => 'users', 'Device Management' => 'phone', 'Accessories Management' => 'grid', 'Pricing' => 'pound', 'App Settings' => 'gear', 'Approvals' => 'check'];
// SPT nests Device and Accessories Management under "Catalog & Inventory".
$sptTree = [];
foreach ($menu as [$group, $pages]) {
    if (in_array($group, ['Device Management', 'Accessories Management'], true)) {
        $sptLast = count($sptTree) - 1;
        if ($sptLast < 0 || ($sptTree[$sptLast]['name'] ?? '') !== 'Catalog & Inventory') $sptTree[] = ['name' => 'Catalog & Inventory', 'icon' => 'box', 'children' => []];
        $sptTree[count($sptTree) - 1]['children'][] = ['name' => $group, 'icon' => $sptGroupIcons[$group], 'children' => $pages];
    } elseif ($group === '') {
        foreach ($pages as $p) $sptTree[] = $p;
    } else {
        $sptTree[] = ['name' => $group, 'icon' => $sptGroupIcons[$group] ?? 'list', 'children' => $pages];
    }
}
if (\App\Services\Spt\RaSptPartViews::available()) array_splice($sptTree, 1, 0, [['key' => 'part-views', 'label' => 'Part views']]);
$sptInGroup = function (array $node) use (&$sptInGroup, $page): bool {
    foreach ($node['children'] ?? [] as $c) { if (isset($c['children']) ? $sptInGroup($c) : ($c['key'] ?? null) === $page) return true; }
    return false;
};
$sptLink = fn (array $p) => ($p['key'] === 'dashboard' ? route('ra.spt') : ($p['key'] === 'part-views' ? route('ra.spt.part-views') : route('ra.spt.page', $p['key'])));
@endphp
<div class="spt">
<nav class="spt-menu" aria-label="Old dashboard menu">
<div class="spt-brand"><b>{!! $sptIcon('phone') !!}</b><span>Dashboard<small>Enterprise Management · SPT</small></span></div>
@php $sptRender = function (array $nodes, int $depth) use (&$sptRender, $sptIcon, $sptPageIcons, $sptInGroup, $sptLink, $page) {
    $html = '';
    foreach ($nodes as $n) {
        if (isset($n['children'])) {
            $open = $sptInGroup($n) || $depth === 0 && in_array($n['name'], ['Catalog & Inventory'], true) ? ' open' : '';
            $html .= '<details class="d'.$depth.'"'.$open.'><summary>'.$sptIcon($n['icon']).'<span>'.e($n['name']).'</span></summary><div>'.$sptRender($n['children'], $depth + 1).'</div></details>';
        } else {
            $cur = $n['key'] === $page ? ' aria-current="page"' : '';
            $html .= '<a class="d'.$depth.'" href="'.e($sptLink($n)).'"'.$cur.'>'.$sptIcon($sptPageIcons[$n['key']] ?? 'list').'<span>'.e($n['label']).'</span></a>';
        }
    }
    return $html;
}; @endphp
{!! $sptRender($sptTree, 0) !!}
@if(!\App\Services\Spt\RaSptDashboard::practice((int) auth()->user()->ra_shop_id))
<div class="spt-menu-pos">
<a class="d0" href="{{ route('ra.spt.sync') }}" @if($page === 'sync') aria-current="page" @endif>{!! $sptIcon('sync') !!}<span>POS ⇄ SPT sync</span></a>
<a class="d0" href="{{ route('ra.spt.website') }}" @if($page === 'website') aria-current="page" @endif>{!! $sptIcon('copy') !!}<span>Website designs</span></a>
<a class="d0" href="{{ route('ra.spt.copy') }}" @if($page === 'copy-to-pos') aria-current="page" @endif>{!! $sptIcon('copy') !!}<span>Copy SPT into the POS</span></a>
</div>
@endif
</nav>
<section>
@if(\App\Services\Spt\RaSptDashboard::practice((int) auth()->user()->ra_shop_id))<div class="spt-note">Practice copy. Every record here is made up, and nothing reaches SPT, its app or its customers.</div>@endif
@if(session('spt_ok'))<div class="spt-note ok" role="status">{{ session('spt_ok') }}</div>@endif
@if(session('spt_error'))<div class="spt-note err" role="alert">{{ session('spt_error') }}</div>@endif
@if(!$configured)
<div class="spt-note">Not connected yet. SPT's API address and the POS's SPT admin sign-in haven't been added to this server, so there's nothing to show.</div>
@endif
@include($bodyView)
</section>
</div>
