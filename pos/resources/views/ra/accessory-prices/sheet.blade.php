@extends('ra.layout')
@section('title', 'Accessory prices')
@section('topbar', 'Accessory prices')
@section('content')
@include('ra.repair-prices._style')
@php
    $gbp = fn ($p) => $p === null ? '–' : '£'.($p % 100 ? number_format($p / 100, 2) : number_format($p / 100));
    $was = null;
@endphp
<style>
.rp.wide{max-width:1320px}.rp-line{display:flex;justify-content:space-between;align-items:center;gap:20px;margin-bottom:16px}.rp-line .rp-tabs{min-width:0}.rp .rp-sw{display:flex;gap:10px;align-items:center;white-space:nowrap;font-weight:550;color:var(--m);font-size:15px;min-height:44px}.rp-sw i{width:46px;height:26px;border-radius:99px;background:#d3deea;position:relative}.rp-sw i::after{content:"";position:absolute;width:20px;height:20px;border-radius:50%;background:#fff;left:3px;top:3px}.rp-sw.on i{background:var(--b)}.rp-sw.on i::after{left:23px}.rp-tools{display:flex;gap:14px;align-items:center;flex-wrap:wrap}.rp-tools .rp-find{width:min(300px,100%)}
.as{background:#fff;border:1px solid var(--l);border-radius:24px;box-shadow:0 10px 30px #1e447612;overflow:hidden}.as-scroll{overflow-x:auto}.as table{width:100%;min-width:960px;font-size:15px;border-collapse:collapse}.as th{background:none;text-transform:none;letter-spacing:0;font-size:14px;color:var(--d);font-weight:700;padding:8px 6px 12px;text-align:center;border-bottom:1px solid var(--l)}.as thead tr:first-child th{border:0;color:var(--m);font-weight:550;padding:14px 6px 0}.as td{vertical-align:middle;padding:6px;text-align:center;border-bottom:1px solid #edf2f8;color:var(--d);height:51px}.as .l{text-align:left}.as .ac{padding-left:28px}.as td.ac{font-weight:650}.as td.same{color:#7b8ca1;font-weight:400}.as tr.first td{border-top:1px solid #cbd8e6}.as tbody tr:nth-child(-n+2) td{border-top:0}.as tr:last-child td{border-bottom:0}.as .t{background:#f8fafd}.as td.out{color:#8a98aa}.as .y{background:#eef6ff;width:160px}.as thead .y{color:#1162c0}.as tr.mh{display:none}
.as input.p{width:116px;height:38px;text-align:center;border-radius:12px;border:1px solid #cfe0f2;font-weight:700;font-size:15px;padding:0 4px;color:var(--d);background:#fff}.as input.p:focus{outline:0;border:2px solid #2583eb}.as input.saving{opacity:.6}.as input.saved{border-color:#28a475}.as input.bad{border:2px solid #c33}
.rp-foot{display:flex;justify-content:space-between;gap:8px 24px;flex-wrap:wrap;margin:16px 0;font-weight:550}.rp-foot span{color:var(--m)}.rp-foot .rp-err{margin:0;color:#a32020}.rp-seg{display:none;background:#e4ecf6;border-radius:99px;padding:4px;margin-bottom:14px}.rp-seg button{flex:1;border:0;background:none;border-radius:99px;min-height:44px;font-weight:650;color:var(--m)}.rp-seg button.on{background:#fff;color:var(--d);box-shadow:0 2px 6px #1e447622}
@media(max-width:800px){.rp-line{display:block}.rp-sw{justify-content:flex-end}.rp-seg{display:flex}.as{border-radius:20px}.as table{min-width:0;font-size:14px;table-layout:fixed}.as thead tr:first-child,.as .ac,.as:not(.trade) .t,.tw,.as.trade .k{display:none}.as tr.mh{display:table-row}.as tr.mh td{background:#f6f9fd;height:46px;text-align:left;padding-left:14px;font-weight:650;font-size:15px}.as .ty{padding-left:14px;width:30%;font-size:13px;overflow-wrap:anywhere}.as td{padding:6px 2px}.as th{font-size:12px;padding:10px 0}.as .y{width:25%;background:none}.as input.p{width:78px;height:44px;font-size:16px}.as.trade .t{font-size:12.5px;background:none}.rp-tools{width:100%}}
</style>
<div class="rp wide">
<div class="rp-top"><h1>Accessory prices</h1><div class="rp-tools">@include('ra.repair-prices._drive')<form class="rp-find" method="GET" action="{{ route('ra.grid.accessories') }}" role="search"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m16.5 16.5 4 4"/></svg><input type="search" name="q" value="{{ $q }}" maxlength="80" placeholder="Search any accessory" aria-label="Search any accessory"></form></div></div>
<div class="rp-line"><nav class="rp-tabs" aria-label="Accessories">@foreach($tabs as $t)<a href="{{ route('ra.grid.accessories', array_filter(['tab' => $t, 'empty' => $empty ? 1 : null])) }}" @if($q === '' && $t === $tab) aria-current="page" @endif>{{ $t }}</a>@endforeach</nav>
<a class="rp-sw {{ $empty ? 'on' : '' }}" role="switch" aria-checked="{{ $empty ? 'true' : 'false' }}" href="{{ route('ra.grid.accessories', array_filter(['tab' => $tab, 'q' => $q, 'empty' => $empty ? null : 1])) }}">Empty only<i></i></a></div>
<div class="rp-seg" role="group" aria-label="Prices to show"><button type="button" class="on">Market prices</button><button type="button">Trade prices</button></div>
@if($rows->isEmpty())<p class="rp-card">{{ $empty ? 'Every price here is filled in.' : 'No accessory matches that. Check the spelling, or search for less of the name.' }}</p>@else
<div class="as" id="sheet"><div class="as-scroll"><table><thead><tr><th class="ac"></th><th></th><th class="k" colspan="3">Market prices</th><th class="t" colspan="4">Trade prices</th><th class="y"></th></tr>
<tr><th class="l ac">Accessory</th><th class="l ty">Type</th><th class="k">Low</th><th class="k">Medium</th><th class="k">High</th>@for($i = 0; $i < 4; $i++)<th class="t" @isset($sellers[$i]) title="{{ $sellers[$i]['name'] }}" @endisset><span class="tw">Trade </span>{{ $i + 1 }}</th>@endfor<th class="y">Your price</th></tr></thead><tbody>
@foreach($rows as $x)
@php $new = $was !== $x['accessory']; $was = $x['accessory']; @endphp
@if($new)<tr class="mh"><td colspan="5">{{ $x['accessory'] }}</td></tr>@endif
<tr @class(['first' => $new])><td class="ac l {{ $new ? '' : 'same' }}">{{ $x['accessory'] }}</td><td class="ty l">{{ $x['show'] }}</td>
<td class="k">–</td><td class="k">–</td><td class="k">–</td>
@for($i = 0; $i < 4; $i++)
@php $p = isset($sellers[$i]) && $x['match'] ? ($trade[$x['match']][$sellers[$i]['key']] ?? null) : null; @endphp
<td class="t {{ $p && $p['stock'] === 'out' ? 'out' : '' }}" @if($p) title="{{ $p['name'] }}: {{ $p['item'] }}{{ $p['stock'] === 'out' ? ', out of stock' : '' }}" @endif>{{ $gbp($p['pence'] ?? null) }}</td>
@endfor
<td class="y"><input class="p" inputmode="decimal" autocomplete="off" maxlength="12" value="{{ $x['price'] === null ? '' : $gbp($x['price']) }}" data-r="{{ $x['ref'] }}" aria-label="Your price, {{ $x['accessory'] }}, {{ $x['show'] }}"></td></tr>
@endforeach
</tbody></table></div></div>
<div class="rp-foot"><div id="say" role="status">Type a price and press Enter. It saves by itself.</div><span>Market prices are not loaded yet. {{ $sellers ? 'Grey price: out of stock' : 'Trade prices show once a parts seller is connected.' }}</span></div>
@if($rows->hasPages())<p class="rp-foot">@if($rows->previousPageUrl())<a class="rp-link" href="{{ $rows->previousPageUrl() }}">‹ Back</a>@else<i></i>@endif @if($rows->nextPageUrl())<a class="rp-link" href="{{ $rows->nextPageUrl() }}">More ›</a>@endif</p>@endif
@endif
<p><a class="rp-link" href="{{ route('ra.accessory.manage') }}">Add another accessory</a></p>
</div>
<script>
(() => {
  const URL_ = @json(route('ra.grid.accessories.price')), CSRF = @json(csrf_token()), say = document.getElementById('say'), cells = [...document.querySelectorAll('#sheet input.p')]; let open = 0;
  const tell = (t, bad) => { say.textContent = t; say.className = bad ? 'rp-err' : ''; }, gbp = p => '£' + (p % 100 ? (p / 100).toLocaleString('en-GB', {minimumFractionDigits: 2}) : (p / 100).toLocaleString('en-GB'));
  cells.forEach((c, i) => {
    let was = c.value, busy = null;
    const send = async v => {
      c.classList.remove('saved', 'bad'); c.classList.add('saving'); open++;
      try {
        let r; try { r = await fetch(URL_, {method: 'POST', credentials: 'same-origin', headers: {Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': CSRF}, body: JSON.stringify({ref: c.dataset.r, value: v})}); } catch (e) { throw 'Not saved: no connection.'; }
        const j = await r.json().catch(() => ({})); if (!r.ok) throw r.status === 419 ? 'This page is out of date. Refresh it.' : (j.errors && Object.values(j.errors)[0][0]) || j.message || 'Not saved. Try again.';
        c.dataset.r = j.ref; was = gbp(j.price); if (c.value.trim() === v) c.value = was; c.classList.add('saved'); c.removeAttribute('aria-invalid'); tell('Saved: ' + c.getAttribute('aria-label').replace('Your price, ', '') + ', ' + was);
      } catch (e) { c.classList.add('bad'); c.setAttribute('aria-invalid', 'true'); tell(String(e), true); }
      open--; c.classList.remove('saving');
    };
    const save = async () => { const v = c.value.trim(); if (v === was) return; if (!v || v.replace(/[£,]/g, '') === was.replace(/[£,]/g, '')) { c.value = was; c.classList.remove('bad'); return; } await busy; busy = send(v); };
    c.addEventListener('focus', () => c.select()); c.addEventListener('blur', save);
    c.addEventListener('keydown', e => { const to = {Enter: 1, ArrowDown: 1, ArrowUp: -1}[e.key]; if (to) { e.preventDefault(); cells[i + to] ? cells[i + to].focus() : c.blur(); } if (e.key === 'Escape') { c.value = was; c.classList.remove('bad'); } });
  });
  addEventListener('beforeunload', e => { if (open) e.preventDefault(); });
  document.querySelectorAll('.rp-seg button').forEach((b, i, all) => { b.onclick = () => { document.getElementById('sheet').classList.toggle('trade', i === 1); document.querySelectorAll('.mh td').forEach(t => { t.colSpan = 5 + i; }); all.forEach(x => x.classList.toggle('on', x === b)); }; });
})();
</script>
@endsection
