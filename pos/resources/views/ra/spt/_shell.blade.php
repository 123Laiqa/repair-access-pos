{{-- SPT admin look: orange accent, grouped side menu, stat cards, filter bar, table, paging. Shared by all App dashboard pages. --}}
<style>
.spt{--o:#f97316;--o2:#ea580c;--ink:#1f2937;--mut:#6b7280;--line:#e5e7eb;display:grid;grid-template-columns:230px 1fr;gap:18px;align-items:start;color:var(--ink)}
.spt>section{min-width:0}
.spt-menu{background:#fff;border:1px solid var(--line);border-radius:14px;padding:12px 8px;position:sticky;top:12px}
.spt-brand{display:flex;gap:10px;align-items:center;padding:4px 10px 12px;border-bottom:1px solid var(--line);margin-bottom:8px}
.spt-brand b{display:grid;place-items:center;width:34px;height:34px;border-radius:9px;background:linear-gradient(135deg,var(--o),var(--o2));color:#fff;font-size:13px}
.spt-brand span{font-weight:700;font-size:14px;line-height:1.1}.spt-brand small{display:block;color:var(--mut);font-weight:500;font-size:11px}
.spt-menu details{margin:2px 0}.spt-menu summary{list-style:none;cursor:pointer;padding:8px 10px;font-size:11.5px;font-weight:700;letter-spacing:.04em;text-transform:uppercase;color:var(--mut);display:flex;justify-content:space-between}
.spt-menu summary::-webkit-details-marker{display:none}.spt-menu summary::after{content:"▾";font-size:10px}.spt-menu details:not([open]) summary::after{content:"▸"}
.spt-menu a{display:block;padding:8px 12px;border-radius:9px;color:var(--ink);text-decoration:none;font-size:14px}
.spt-menu a:hover{background:#fff7ed}.spt-menu a[aria-current=page]{background:linear-gradient(135deg,var(--o),var(--o2));color:#fff;font-weight:600}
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
.spt .spt-act form.spt-edit{flex-wrap:wrap;margin:6px 0}.spt-edit label{display:flex;flex-direction:column;gap:2px}.spt-edit label input,.spt-edit label select{width:auto}
.spt-note{padding:12px 14px;border-radius:12px;background:#fff7ed;border:1px solid #fed7aa;margin-bottom:12px;font-size:14px}
.spt-note.err{background:#fef2f2;border-color:#fecaca;color:#991b1b}.spt-note.ok{background:#f0fdf4;border-color:#bbf7d0;color:#166534}
.spt-back{font-size:13.5px;color:var(--mut);text-decoration:none}
@media(max-width:900px){.spt{grid-template-columns:1fr}.spt-menu{position:static}}
</style>
<div class="spt">
<nav class="spt-menu" aria-label="Old dashboard menu">
<div class="spt-brand"><b>SPT</b><span>SPT Manchester<small>Old dashboard</small></span></div>
@foreach($menu as [$group, $pages])
@if($group === '')
@foreach($pages as $p)<a href="{{ $p['key'] === 'dashboard' ? route('ra.spt') : route('ra.spt.page', $p['key']) }}" @if($p['key'] === $page) aria-current="page" @endif>{{ $p['label'] }}</a>@endforeach
@else
<details open><summary>{{ $group }}</summary>
@foreach($pages as $p)<a href="{{ route('ra.spt.page', $p['key']) }}" @if($p['key'] === $page) aria-current="page" @endif>{{ $p['label'] }}</a>@endforeach
</details>
@endif
@endforeach
<a href="{{ route('ra.spt.sync') }}" @if($page === 'sync') aria-current="page" @endif style="margin-top:10px;border-top:1px solid var(--line);padding-top:12px">POS ⇄ SPT sync</a>
<a href="{{ route('ra.spt.copy') }}" @if($page === 'copy-to-pos') aria-current="page" @endif>Copy SPT into the POS</a>
</nav>
<section>
@if(session('spt_ok'))<div class="spt-note ok" role="status">{{ session('spt_ok') }}</div>@endif
@if(session('spt_error'))<div class="spt-note err" role="alert">{{ session('spt_error') }}</div>@endif
@if(!$configured)
<div class="spt-note">Not connected yet. SPT's API address and the POS's SPT admin sign-in haven't been added to this server, so there's nothing to show.</div>
@endif
@include($bodyView)
</section>
</div>
