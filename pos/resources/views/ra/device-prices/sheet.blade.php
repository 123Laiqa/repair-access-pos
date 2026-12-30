@extends('ra.layout')
@section('title', 'Buy and sell prices')
@section('topbar', 'Buy and sell prices')
@section('content')
@include('ra.repair-prices._style')
@php
    $gbp = fn ($p) => $p === null ? '–' : '£'.($p % 100 ? number_format($p / 100, 2) : number_format($p / 100));
    $tabs = $brands->filter(fn ($b) => in_array($b, $main, true)); $rest = $brands->diff($tabs);
    if ($tabs->isEmpty()) [$tabs, $rest] = [$brands->take(8), $brands->slice(8)];
    $link = fn ($b) => route('ra.grid.devices', array_filter(['brand' => $b, 'empty' => $empty ? 1 : null]));
    $size = fn ($gb) => \App\Services\DevicePrices\RaDevicePriceSheet::size($gb);
    $levels = ['low' => 'Low', 'medium' => 'Medium', 'high' => 'High'];
    $older = array_filter([$older ? $older.' older '.($older === 1 ? 'offer' : 'offers') : null, $others ? $others.' '.($others === 1 ? 'device' : 'devices').' in other conditions' : null]);
@endphp
<style>
.rp.wide{max-width:1400px}.rp-line{display:flex;justify-content:space-between;align-items:center;gap:20px;margin-bottom:16px}.rp-line .rp-tabs{min-width:0}.rp-more{position:static}.rp-more div{position:absolute;z-index:9;background:#fff;border-radius:16px;box-shadow:0 14px 40px #1e447633;padding:8px;max-height:320px;overflow:auto;display:grid;min-width:190px}.rp .rp-more div a{padding:10px 14px}.rp .rp-more div a::after{display:none}
.rp-right{display:flex;gap:24px;align-items:center;white-space:nowrap}.rp .rp-sw{display:flex;gap:10px;align-items:center;font-weight:550;color:var(--m);font-size:15px;min-height:44px}.rp-sw i,.sw{width:46px;height:26px;border-radius:99px;background:#d3deea;position:relative;flex:none}.rp-sw i::after,.sw::after{content:"";position:absolute;width:20px;height:20px;border-radius:50%;background:#fff;left:3px;top:3px;transition:.15s}.rp-sw.on i,.sw[aria-checked=true]{background:var(--b)}.rp-sw.on i::after,.sw[aria-checked=true]::after{left:23px}.sw{border:0;padding:0;cursor:pointer}
.rp-tools{display:flex;gap:14px;align-items:center;flex-wrap:wrap}.rp-tools .rp-find{width:min(300px,100%)}
.ds{background:#fff;border:1px solid var(--l);border-radius:24px;box-shadow:0 10px 30px #1e447612;overflow:hidden}.ds-scroll{overflow-x:auto}.ds table{min-width:1080px;font-size:15px;width:100%;border-collapse:collapse}.ds th{background:none;text-transform:none;letter-spacing:0;font-size:14px;color:var(--d);font-weight:700;padding:8px 6px 12px;text-align:center;border-bottom:1px solid var(--l)}.ds thead tr:first-child th{border:0;color:var(--m);font-weight:550;padding:14px 6px 0}.ds thead tr.fl th{background:#f2f8ff;padding:12px 6px;border-bottom:1px solid var(--l);color:var(--d);font-weight:650}
.ds td{vertical-align:middle;padding:6px;text-align:center;border-bottom:1px solid #edf2f8;color:var(--d);height:51px}.ds .l{text-align:left}.ds td.md,.ds th.md{padding-left:28px}.ds td.same{color:#7b8ca1}.ds td.gb{font-weight:700}.ds td.gb.same{font-weight:400}.ds tr.last td{border-bottom-color:#cbd8e6}.ds tr:last-child td{border-bottom:0}.ds .y{background:#eef6ff;width:150px}.ds thead .y{color:#1162c0}.ds .md a{font-weight:650;text-decoration:none}.ds .mh,.ds .ph{display:none}
.ds input.p{width:112px;height:38px;text-align:center;border-radius:12px;border:1px solid #cfe0f2;font-weight:700;font-size:15px;padding:0 4px;color:var(--d);background:#fff}.ds input.p:focus{outline:0;border:2px solid #2583eb}.ds input.p::placeholder{color:#6d7f95;opacity:1;font-weight:600}.ds input.saving{opacity:.6}.ds input.saved{border-color:#28a475}.ds input.bad{border:2px solid #c33}
.co{border:0;background:none;color:var(--m);font-size:15px;min-height:38px;padding:0 4px;white-space:nowrap}.co::after{content:"⌄";margin-left:7px;display:inline-block;transform:translateY(-3px)}.co[aria-expanded=true]{color:#1162c0}.co[aria-expanded=true]::after{transform:rotate(180deg) translateY(-3px)}.dot{display:inline-block;width:12px;height:12px;border-radius:50%;margin-right:9px;border:1px solid #0002;vertical-align:-1px}.ds input.new{width:150px;height:38px;border-radius:12px;border:1px solid #cfe0f2;padding:0 12px;font-size:15px}
.rp-foot{display:flex;justify-content:space-between;gap:8px 24px;flex-wrap:wrap;margin:16px 0;font-weight:550}.rp-foot span{color:var(--m)}.rp-foot .rp-err{margin:0;color:#a32020}.rp-foot .rp-warn{color:#8a5300}.rp-seg{display:inline-flex;background:#e4ecf6;border-radius:99px;padding:4px}.rp-seg button{border:0;background:none;border-radius:99px;min-height:36px;padding:0 13px;font-weight:650;font-size:14px;color:var(--m)}.rp-seg button.on,.rp-seg button:hover{background:#fff;color:var(--d);box-shadow:0 2px 6px #1e447622}.rp-view,.fillm{display:none}
.rp [hidden]{display:none!important}.ds thead tr.fl .md{padding-left:28px}#cdone{margin-top:12px}#cond{width:min(610px,calc(100vw - 24px))}#cond h2,#cond .rp-sub{text-align:left}#cond h2{font-size:27px;margin:0 44px 6px 0}.cr{display:flex;gap:16px;align-items:center;padding:15px 0;border-bottom:1px solid var(--l)}.cr:last-child{border:0}.cr div{flex:1;min-width:0}.cr b{display:block;font-size:16px}.cr small{color:var(--m);font-size:14px}#cond label{display:block;color:var(--m);font-weight:550;margin:18px 0 8px}#cond input[type=text],#cond textarea{width:100%;border:1px solid #cfe0f2;border-radius:14px;padding:12px 16px;font-size:16px;color:var(--d);background:#fff}#cond textarea{min-height:140px;line-height:1.7}.wh{display:flex;justify-content:space-between;align-items:end;gap:10px;margin-bottom:8px}.wh label{margin-bottom:4px!important}
@media(max-width:800px){.rp-line{display:block}.rp-right{justify-content:space-between}.rp-view{display:flex;margin-bottom:14px}.rp-view button{flex:1;min-height:44px}.ds{border-radius:20px}.ds table{min-width:0;font-size:14px;table-layout:fixed}.ds thead tr:first-child,.ds thead tr.fl,.ds .md,.ds .gb,.ds .cc,.ds:not(.buy) .b,.ds.buy .s{display:none}.ds tr.mh{display:table-row}.ds:not(.buy) tr.cl{display:none}.ds tr.mh td{background:#f6f9fd;height:50px;text-align:left;padding-left:14px}.ds tr.mh a{display:flex;justify-content:space-between;padding-right:12px;text-decoration:none;font-size:15px;font-weight:650}.ds tr.mh b{color:var(--d);margin-left:7px;font-weight:600}.ds .cn{padding-left:14px;width:29%;font-size:13px}.ds.buy .ph{display:block}.ds .ph .co{font-size:13px;padding:0;min-height:30px}.ds td{padding:6px 2px}.ds th{font-size:12px;padding:10px 2px}.ds .y{width:25%;background:none;padding-right:10px}.ds input.p{width:100%;max-width:92px;height:44px;font-size:16px}.ds input.new{width:100%;height:44px;font-size:16px;padding:0 8px}.fillm{display:flex;justify-content:space-between;align-items:center;gap:8px;padding:10px 12px;background:#f2f8ff;border-bottom:1px solid var(--l);font-weight:650;font-size:14px}.fillm .rp-seg button{padding:0 10px;min-height:44px}.ds:not(.buy) .fillm.fb,.ds.buy .fillm.fs{display:none}.rp-tools{width:100%}}
</style>
<div class="rp wide">
@if($one)<a class="rp-back" href="{{ route('ra.grid.devices', ['brand' => $brand]) }}"><svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M10 3 5 8l5 5"/></svg>All {{ $brand }} prices</a>@endif
<div class="rp-top"><h1>{{ $one ? $one->model : 'Buy and sell prices' }}</h1><div class="rp-tools">@include('ra.repair-prices._drive')@include('ra.repair-prices._search', ['to' => route('ra.grid.devices')])</div></div>
@if($brands->isEmpty())<p class="rp-card">There are no devices yet. Add them in <a href="{{ route('ra.catalog2.repairs') }}">Catalogue Management</a> and they appear here.</p>@else
<div class="rp-line">@if($one)<span></span>@else<nav class="rp-tabs" aria-label="Brands">
@foreach($tabs as $b)<a href="{{ $link($b) }}" @if($q === '' && $b === $brand) aria-current="page" @endif>{{ $b }}</a>@endforeach
@if($rest->isNotEmpty())<details class="rp-more"><summary class="{{ $q === '' && $rest->contains($brand) ? 'on' : '' }}">{{ $q === '' && $rest->contains($brand) ? $brand : 'More' }}</summary><div>@foreach($rest as $b)<a href="{{ $link($b) }}">{{ $b }}</a>@endforeach</div></details>@endif
</nav>@endif
<div class="rp-right">@if($owner)<button type="button" class="rp-text" id="editc">Edit conditions</button>@endif
@if(!$one)<a class="rp-sw {{ $empty ? 'on' : '' }}" role="switch" aria-checked="{{ $empty ? 'true' : 'false' }}" href="{{ route('ra.grid.devices', array_filter(['brand' => $brand, 'q' => $q, 'empty' => $empty ? null : 1])) }}">Empty only<i></i></a>@endif</div></div>
<div class="rp-seg rp-view" role="group" aria-label="Prices to show"><button type="button" data-v="sell" class="{{ $side === 'sell' ? 'on' : '' }}">Sell to us</button><button type="button" data-v="buy" class="{{ $side === 'buy' ? 'on' : '' }}">Buy from us</button></div>
@if($badSize)<p class="rp-err" role="alert">Write the memory like 128, 256 GB or 1 TB.</p>@endif
@if($models->isEmpty())<p class="rp-card">{{ $empty ? 'Every price here is filled in.' : 'No model matches that. Check the spelling, or search for less of the name.' }}</p>@else
<div class="ds {{ $side === 'buy' ? 'buy' : '' }}" id="sheet">
@if($canFill && $q === '' && !$one)
@foreach(['sell' => 'fs', 'buy' => 'fb'] as $s => $c)<div class="fillm {{ $c }}"><span>Fill empty with</span><div class="rp-seg fill" data-s="{{ $s }}">@foreach($levels as $k => $n)<button type="button" data-l="{{ $k }}">{{ $n }}</button>@endforeach</div></div>@endforeach
@endif
<div class="ds-scroll"><table><thead>
<tr><th class="md"></th><th class="gb"></th><th></th><th class="s" colspan="3">Sell to us: market prices</th><th class="y s"></th><th class="cc"></th><th class="b" colspan="3">Buy from us: market prices</th><th class="y b"></th></tr>
@if($canFill && $q === '' && !$one)<tr class="fl"><th class="md l" colspan="3">Fill every empty price with</th>@foreach(['sell', 'buy'] as $s)@if($s === 'buy')<th class="cc"></th>@endif<th colspan="3"><div class="rp-seg fill" data-s="{{ $s }}">@foreach($levels as $k => $n)<button type="button" data-l="{{ $k }}">{{ $n }}</button>@endforeach</div></th><th></th>@endforeach</tr>@endif
<tr><th class="md l">Model</th><th class="gb l">Memory</th><th class="cn l">Condition</th><th class="s">Low</th><th class="s">Medium</th><th class="s">High</th><th class="y s">Your Sell price</th><th class="cc l">Colour</th><th class="b">Low</th><th class="b">Medium</th><th class="b">High</th><th class="y b">Your Buy price</th></tr></thead><tbody>
@foreach($models as $m)
@php $was = null; $url = route('ra.grid.devices', ['model' => $m->id]); @endphp
@foreach($rows[$m->id] ?? [] as $x)
@php $new = $was !== $x['size']; $was = $x['size']; $next = $rows[$m->id][$loop->index + 1]['size'] ?? null; $label = $m->model.', '.$size($x['size']).', '.$x['condition']; @endphp
@if($new)<tr class="mh"><td colspan="5"><a href="{{ $url }}"><span>{{ $m->model }}<b>{{ $size($x['size']) }}</b></span>@if(!$one)<span aria-hidden="true">›</span>@endif</a></td></tr>@endif
<tr @class(['last' => $next !== $x['size']]) data-d="{{ $m->id }}" data-g="{{ $x['size'] }}" data-k="{{ $x['key'] }}" data-n="{{ $label }}" data-c="{{ json_encode((object) $x['colours']) }}">
<td class="md l {{ $loop->first ? '' : 'same' }}">@if($loop->first && !$one)<a href="{{ $url }}">{{ $m->model }} ›</a>@else{{ $m->model }}@endif</td><td class="gb l {{ $new ? '' : 'same' }}">{{ $size($x['size']) }}</td>
<td class="cn l">{{ $x['condition'] }}<span class="ph"><button type="button" class="co" aria-expanded="false" aria-label="Colours, {{ $label }}">All colours</button></span></td>
@for($i = 0; $i < 3; $i++)<td class="s">{{ $gbp($x['market']['sell'][$i] ?? null) }}</td>@endfor
<td class="y s"><input class="p" inputmode="decimal" autocomplete="off" maxlength="12" data-s="sell" value="{{ $x['sell'] === null ? '' : $gbp($x['sell']) }}" aria-label="Your Sell price, {{ $label }}"></td>
<td class="cc l"><button type="button" class="co" aria-expanded="false" aria-label="Colours, {{ $label }}">All colours</button></td>
@for($i = 0; $i < 3; $i++)<td class="b">{{ $gbp($x['market']['buy'][$i] ?? null) }}</td>@endfor
<td class="y b"><input class="p" inputmode="decimal" autocomplete="off" maxlength="12" data-s="buy" value="{{ $x['buy'] === null ? '' : $gbp($x['buy']) }}" aria-label="Your Buy price, {{ $label }}"></td></tr>
@endforeach
@endforeach
</tbody></table></div></div>
<div class="rp-foot"><div id="say" role="status">Type a price and press Enter. It saves by itself.</div><span>@if(!$market)Market prices are not loaded yet. @endif Grey price: same as all colours</span></div>
<p class="rp-foot"><span><b>Sell</b>: a customer sells to you, so you pay it. <b>Buy</b>: a customer buys from you.</span></p>
@if($one)<form method="GET" action="{{ route('ra.grid.devices') }}" style="display:flex;gap:10px;align-items:center;flex-wrap:wrap"><input type="hidden" name="model" value="{{ $one->id }}"><input name="add" maxlength="10" placeholder="Another memory size, like 1 TB" aria-label="Another memory size" style="width:270px;border-radius:99px;min-height:46px;padding:0 20px"><button class="rp-text">Add it</button></form>@endif
@if($models->hasPages())<p class="rp-foot">@if($models->previousPageUrl())<a class="rp-link" href="{{ $models->previousPageUrl() }}">‹ Newer models</a>@else<i></i>@endif @if($models->nextPageUrl())<a class="rp-link" href="{{ $models->nextPageUrl() }}">Older models ›</a>@endif</p>@endif
@endif
@if($older)<p style="color:var(--m)">Kept as they were and not shown here: {{ implode(' and ', $older) }}. See <a href="{{ route('ra.sell.index') }}">Sell To Us</a> and <a href="{{ route('ra.retail.index') }}">Retail devices</a>.</p>@endif
@endif
<dialog id="ask" aria-labelledby="askh"><button type="button" class="rp-x" aria-label="Close">×</button><h2 id="askh"></h2><p class="rp-sub" id="askp"></p><button type="button" class="rp-go" id="askgo">Fill them</button></dialog>
@if($owner)<dialog id="cond" aria-labelledby="condh"><button type="button" class="rp-x" aria-label="Close">×</button>
<div id="clist"><h2 id="condh">Your conditions</h2><p class="rp-sub">Keep the ones you want, five at most. Customers read these words.</p><div id="crows"></div><p class="rp-err" id="cerr" role="alert" hidden></p><button type="button" class="rp-go" id="cdone">Done</button></div>
<form id="cedit" hidden><button type="button" class="rp-text" id="cback">‹ Your conditions</button><h2>Edit this condition</h2><label for="cname">Name</label><input type="text" id="cname" maxlength="80" required><div class="wh"><label for="clines">Words customers read</label><div class="rp-seg" id="cwords" hidden><button type="button" data-w="short">Short</button><button type="button" data-w="detailed">Detailed</button></div></div><textarea id="clines" maxlength="6000" placeholder="One point on each line"></textarea><p class="rp-sub" id="chelp"></p><p class="rp-err" id="eerr" role="alert" hidden></p><button class="rp-go">Save</button></form></dialog>@endif
</div>
<script>
(() => {
  const URLS = {price: @json(route('ra.grid.devices.price')), fill: @json(route('ra.grid.devices.fill')), cond: @json(route('ra.grid.devices.conditions'))}, CSRF = @json(csrf_token()), BRAND = @json($brand), $ = i => document.getElementById(i), say = $('say');
  const post = async (url, body) => { let r; try { r = await fetch(url, {method: 'POST', credentials: 'same-origin', headers: {Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': CSRF}, body: JSON.stringify(body)}); } catch (e) { throw 'Not saved: no connection.'; } const j = await r.json().catch(() => ({})); if (!r.ok) throw r.status === 419 ? 'This page is out of date. Refresh it.' : (j.errors && Object.values(j.errors)[0][0]) || j.message || 'Not saved. Try again.'; return j; };
  const tell = (t, kind) => { say.textContent = t; say.className = kind || ''; }, gbp = p => p === null || p === undefined ? '' : '£' + (p % 100 ? (p / 100).toLocaleString('en-GB', {minimumFractionDigits: 2}) : (p / 100).toLocaleString('en-GB'));
  const HUE = [[/midnight|graphite|black|obsidian|phantom/, '#2b2f36'], [/white|starlight|cream|silver|porcelain/, '#eef0f2'], [/rose|pink|coral|peony/, '#f3b3cd'], [/red/, '#c8202f'], [/orange|copper|bronze/, '#d9793a'], [/yellow/, '#f4dc72'], [/gold|desert|beige|bay/, '#e2c9a3'], [/green|mint|sage|teal|olive/, '#7fae91'], [/blue|navy|sky|ultramarine/, '#6f93c4'], [/purple|violet|lavender|lilac/, '#b7a3d8'], [/titanium|gr[ea]y|natural/, '#a4a5a3']];
  let open = 0;
  const cells = () => [...document.querySelectorAll('#sheet input.p')].filter(c => c.offsetParent);
  function wire(c, row, colour) {
    let was = c.value; const side = c.dataset.s;
    const save = async () => {
      const v = c.value.trim(), name = colour ? colour() : ''; if (v === was) return;
      if (!v && !name) { c.value = was; c.classList.remove('bad'); return; }
      if (v && was && v.replace(/[£,]/g, '') === was.replace(/[£,]/g, '')) { c.value = was; return; }
      if (colour && !name) { tell('Write the colour first.', 'rp-err'); return; }
      c.classList.remove('saved', 'bad'); c.classList.add('saving'); open++;
      try {
        const j = await post(URLS.price, {device: +row.dataset.d, size: +row.dataset.g, condition: row.dataset.k, side, colour: name, value: v});
        if (side === 'buy' && window.raGridPhones) raGridPhones.cell({d: +row.dataset.d, g: +row.dataset.g, key: row.dataset.k, ...(name ? {c: name} : {})}); // phones in stock with a price of their own
        const now = name ? gbp((j.colours[Object.keys(j.colours).find(k => k.toLowerCase() === name.toLowerCase())] ?? null)) : gbp(j[side]);
        was = now; if (c.value.trim() === v) c.value = now; c.classList.add('saved'); c.removeAttribute('aria-invalid');
        if (side === 'buy') { row.dataset.c = JSON.stringify(j.colours); const all = row.querySelector('input[data-s=buy]'); if (name && all !== document.activeElement) all.value = gbp(j.buy); for (let n = row.nextElementSibling; n && n.classList.contains('cl'); n = n.nextElementSibling) { const i = n.querySelector('input.p'); i.placeholder = gbp(j.buy); if (i.dataset.c && i !== document.activeElement && !name) i.refresh(j.colours[i.dataset.c]); } }
        tell(j.note || 'Saved: ' + row.dataset.n + (name ? ', ' + name : '') + ', ' + (now || 'same as all colours'), j.note ? 'rp-warn' : '');
      } catch (e) { c.classList.add('bad'); c.setAttribute('aria-invalid', 'true'); tell(String(e), 'rp-err'); }
      open--; c.classList.remove('saving');
    };
    c.refresh = p => { was = c.value = gbp(p ?? null); };
    c.addEventListener('focus', () => c.select()); c.addEventListener('blur', save);
    c.addEventListener('keydown', e => { const to = {Enter: 1, ArrowDown: 1, ArrowUp: -1}[e.key]; if (to) { e.preventDefault(); const all = cells().filter(x => x.dataset.s === side), n = all[all.indexOf(c) + to]; n ? n.focus() : c.blur(); } if (e.key === 'Escape') { c.value = was; c.classList.remove('bad'); } });
  }
  document.querySelectorAll('#sheet input.p').forEach(c => wire(c, c.closest('tr')));
  function colourRow(row, name, price) {
    const tr = document.createElement('tr'), td = (cls, n = 1) => { for (let i = 0; i < n; i++) { const t = document.createElement('td'); t.className = cls; tr.append(t); } return tr.lastChild; };
    tr.className = 'cl'; td('md'); td('gb'); const phone = td('cn l'); td('s', 3); td('y s'); const cc = td('cc l'); td('b', 3); const y = td('y b'), i = document.createElement('input');
    const fill = box => { if (name) { const d = document.createElement('i'); d.className = 'dot'; d.style.background = (HUE.find(h => h[0].test(name.toLowerCase())) || [0, '#c9d3de'])[1]; box.append(d, name); } else { const n = document.createElement('input'); n.className = 'new'; n.maxLength = 80; n.placeholder = 'Another colour'; n.setAttribute('aria-label', 'Another colour, ' + row.dataset.n); box.append(n); } };
    fill(cc); const s = document.createElement('span'); s.className = 'ph'; fill(s); phone.append(s);
    Object.assign(i, {className: 'p', inputMode: 'decimal', autocomplete: 'off', maxLength: 12, value: gbp(price), placeholder: row.querySelector('input[data-s=buy]').value}); i.dataset.s = 'buy'; if (name) i.dataset.c = name; i.setAttribute('aria-label', 'Your Buy price, ' + row.dataset.n + ', ' + (name || 'another colour')); y.append(i);
    wire(i, row, () => name || [...tr.querySelectorAll('input.new')].map(n => n.value.trim()).find(Boolean) || ''); return tr;
  }
  document.querySelectorAll('#sheet .co').forEach(b => { b.onclick = () => { const row = b.closest('tr'), show = b.getAttribute('aria-expanded') !== 'true'; row.querySelectorAll('.co').forEach(x => x.setAttribute('aria-expanded', show)); while (row.nextElementSibling?.classList.contains('cl')) row.nextElementSibling.remove(); if (show) { let at = row; for (const [n, p] of [...Object.entries(JSON.parse(row.dataset.c)), ['', null]]) { const t = colourRow(row, n, p); at.after(t); at = t; } } }; });
  addEventListener('beforeunload', e => { if (open) e.preventDefault(); });
  document.querySelectorAll('.rp-view button').forEach(b => { b.onclick = () => { $('sheet')?.classList.toggle('buy', b.dataset.v === 'buy'); document.querySelectorAll('.rp-view button').forEach(x => x.classList.toggle('on', x === b)); const u = new URL(location); u.searchParams.set('side', b.dataset.v); history.replaceState(null, '', u); }; });
  const more = document.querySelector('.rp-more'); more && document.addEventListener('click', e => { if (!more.contains(e.target)) more.open = false; });
  const ask = $('ask'); ask.querySelector('.rp-x').onclick = () => ask.close(); let level, side;
  document.querySelectorAll('.fill button').forEach(b => { b.onclick = async () => { level = b.dataset.l; side = b.parentNode.dataset.s; const what = side === 'sell' ? 'Sell' : 'Buy'; try { const j = await post(URLS.fill, {brand: BRAND, side, level, go: 0}); if (!j.empty) return tell('There is nothing empty to fill, or the market prices are too old to use.'); $('askh').textContent = 'Fill ' + j.empty + ' empty ' + BRAND + ' ' + what + (j.empty === 1 ? ' price?' : ' prices?'); $('askp').textContent = (side === 'sell' ? 'This is what you will offer customers for their devices. ' : 'This is what your till will charge. ') + 'Each one gets the ' + level + ' price. Prices you already have stay as they are.'; $('askgo').disabled = false; $('askgo').textContent = 'Fill them'; ask.showModal(); } catch (e) { tell(String(e), 'rp-err'); } }; });
  $('askgo').onclick = async () => { const go = $('askgo'); go.disabled = true; open++; let n = 0, skip = 0; try { for (;;) { const j = await post(URLS.fill, {brand: BRAND, side, level, go: 1, skip}); n += j.done; skip = j.skip; go.textContent = n + ' filled'; if (!j.left) break; } open--; if (side === 'buy' && window.raGridPhones) raGridPhones.later(); sessionStorage.raFilled = skip ? n + ' filled. ' + skip + ' could not be filled and are still empty.' : 'Filled for you. Change only the ones you want.'; location.reload(); } catch (e) { open--; ask.close(); tell(n + ' filled, then it stopped. ' + e, 'rp-err'); } };
  if (say && sessionStorage.raFilled) { tell(sessionStorage.raFilled); delete sessionStorage.raFilled; }
  const cond = $('cond'); if (!cond || !$('editc')) return;
  let list = @json($conditions), key = null, changed = false; const READY = @json((object) $ready), err = (id, t) => { $(id).textContent = t || ''; $(id).hidden = !t; };
  const view = k => { key = k; $('clist').hidden = !!k; $('cedit').hidden = !k; err('cerr'); err('eerr'); if (!k) return draw(); $('cname').value = list[k].name; $('clines').value = list[k].lines.join('\n'); $('cwords').hidden = !READY[k]; document.querySelectorAll('#cwords button').forEach(b => { b.hidden = !READY[k] || !READY[k][b.dataset.w].length; }); $('chelp').textContent = READY[k] ? 'Pick ready words, then change anything you like.' : 'Write one point on each line.'; mark(); };
  const mark = () => document.querySelectorAll('#cwords button').forEach(b => b.classList.toggle('on', !!READY[key] && READY[key][b.dataset.w].join('\n') === $('clines').value.trim()));
  const draw = () => { $('crows').textContent = ''; for (const [k, c] of Object.entries(list)) { const r = document.createElement('div'), t = document.createElement('div'), n = document.createElement('b'), w = document.createElement('small'), e = document.createElement('button'), s = document.createElement('button'); r.className = 'cr'; n.textContent = c.name; w.textContent = c.lines.join(' · ') || 'No words yet'; t.append(n, w); e.type = s.type = 'button'; e.className = 'rp-text'; e.textContent = 'Edit'; e.setAttribute('aria-label', 'Edit ' + c.name); e.onclick = () => view(k); s.className = 'sw'; s.setAttribute('role', 'switch'); s.setAttribute('aria-checked', c.on); s.setAttribute('aria-label', c.name); s.onclick = async () => { s.disabled = true; err('cerr'); try { list = (await post(URLS.cond, {key: k, on: !c.on})).conditions; changed = true; draw(); } catch (x) { s.disabled = false; err('cerr', String(x)); } }; r.append(t, e, s); $('crows').append(r); } };
  $('editc').onclick = () => { view(null); cond.showModal(); }; $('cback').onclick = () => view(null); $('clines').oninput = mark;
  document.querySelectorAll('#cwords button').forEach(b => { b.onclick = () => { $('clines').value = READY[key][b.dataset.w].join('\n'); mark(); }; });
  $('cedit').onsubmit = async e => { e.preventDefault(); try { list = (await post(URLS.cond, {key, name: $('cname').value, lines: $('clines').value})).conditions; changed = true; view(null); } catch (x) { err('eerr', String(x)); } };
  $('cdone').onclick = cond.querySelector('.rp-x').onclick = () => cond.close(); cond.onclose = () => { if (changed) location.reload(); };
})();
</script>
@include('ra.phones._grid')
@endsection
