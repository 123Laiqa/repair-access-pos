@extends('ra.layout')
@section('title', 'Repair prices')
@section('topbar', 'Repair prices')
@section('content')
@include('ra.repair-prices._style')
@php
    $gbp = fn ($p) => $p === null ? '–' : '£'.($p % 100 ? number_format($p / 100, 2) : number_format($p / 100));
    $tabs = $brands->filter(fn ($b) => in_array($b, $main, true)); $rest = $brands->diff($tabs);
    if ($tabs->isEmpty()) [$tabs, $rest] = [$brands->take(8), $brands->slice(8)];
    $link = fn ($b) => route('ra.grid.repairs', array_filter(['brand' => $b, 'empty' => $empty ? 1 : null, 'add' => $add]));
@endphp
<style>
.rp.wide{max-width:1320px}.rp-line{display:flex;justify-content:space-between;align-items:center;gap:20px;margin-bottom:16px}.rp-line .rp-tabs{min-width:0}.rp-more{position:static}.rp-more div{position:absolute;z-index:9;background:#fff;border-radius:16px;box-shadow:0 14px 40px #1e447633;padding:8px;max-height:320px;overflow:auto;display:grid;min-width:190px}.rp .rp-more div a{padding:10px 14px}.rp .rp-more div a::after{display:none}
.rp-sw{display:flex;gap:10px;align-items:center;white-space:nowrap;font-weight:550;color:var(--m);font-size:15px;min-height:44px}.rp .rp-sw{color:var(--m)}.rp-sw i{width:46px;height:26px;border-radius:99px;background:#d3deea;position:relative}.rp-sw i::after{content:"";position:absolute;width:20px;height:20px;border-radius:50%;background:#fff;left:3px;top:3px;transition:.15s}.rp-sw.on i{background:var(--b)}.rp-sw.on i::after{left:23px}
.rp-sheet{background:#fff;border:1px solid var(--l);border-radius:24px;box-shadow:0 10px 30px #1e447612;overflow:hidden}.rp-scroll{overflow-x:auto}.rp-sheet table{min-width:900px;font-size:15px}.rp-sheet th{background:none;text-transform:none;letter-spacing:0;font-size:14px;color:var(--d);font-weight:700;padding:8px 6px 12px;text-align:center;border-bottom:1px solid var(--l)}.rp-sheet thead tr:first-child th{border:0;color:var(--m);font-weight:550;padding:14px 6px 0}.rp-sheet td{vertical-align:middle;padding:6px;text-align:center;border-bottom:1px solid #edf2f8;color:var(--d);height:51px}.rp-sheet td:first-child,.rp-sheet th.l{text-align:left}.rp-sheet td:first-child,.rp-sheet thead tr+tr th:first-child{padding-left:28px}.rp-sheet .t{background:#f8fafd}.rp-sheet .y{background:#eef6ff;width:160px}.rp-sheet thead .y{color:#1162c0}.rp-sheet td.out{color:#8a98aa}.rp-sheet td.rn{text-align:left;font-weight:600}.rp-sheet td.same{color:#738398}.rp-sheet td a{font-weight:650}.rp-sheet tr.last td{border-bottom:1px solid #c9d8e8}.rp-sheet tr.mh{display:none}
.rp-sheet input.p{width:116px;height:38px;text-align:center;border-radius:12px;border:1px solid #cfe0f2;font-weight:700;font-size:15px;padding:0 4px;color:var(--d);background:#fff}.rp-sheet input.p:focus{outline:0;border:2px solid #2583eb}.rp-sheet input.saving{opacity:.6}.rp-sheet input.saved{border-color:#28a475}.rp-sheet input.bad{border:2px solid #c33}
.rp-foot{display:flex;justify-content:space-between;gap:8px 24px;flex-wrap:wrap;margin:16px 0;font-weight:550}.rp-foot span{color:var(--m)}.rp-foot .rp-err{margin:0;color:#a32020}.rp-seg{display:inline-flex;background:#e4ecf6;border-radius:99px;padding:4px}.rp-seg button{border:0;background:none;border-radius:99px;min-height:40px;padding:0 20px;font-weight:650;color:var(--m)}.rp-seg button.on,.rp-seg button:hover{background:#fff;color:var(--d);box-shadow:0 2px 6px #1e447622}.rp-fill{display:flex;justify-content:space-between;align-items:center;gap:12px;padding:14px 28px;background:#f2f8ff;border-bottom:1px solid var(--l);font-weight:650}.rp-view{display:none}
@media(max-width:800px){.rp-line{display:block}.rp-sw{justify-content:flex-end}.rp-view{display:flex;margin-bottom:14px}.rp-view button{flex:1}.rp-sheet{border-radius:20px}.rp-sheet table{min-width:0;font-size:14px;table-layout:fixed}.rp-sheet thead tr:first-child,.rp-sheet .md,.rp-sheet:not(.trade) .t,.tw,.rp-fill .lg,.rp-sheet.trade .k{display:none}.rp-sheet tr.mh{display:table-row}.rp-sheet tr.mh td{background:#f6f9fd;height:50px;text-align:left}.rp-sheet tr.mh a{display:flex;justify-content:space-between;padding-right:12px;font-size:15px}.rp-sheet td.rn,.rp-sheet thead th.rn{padding-left:14px!important;width:27%;font-size:13px}.rp-sheet td{padding:6px 2px}.rp-sheet th{font-size:12px;padding-inline:0}.rp-sheet .y{background:none;width:25%}.rp-sheet input.p{width:78px;height:42px;font-size:16px}.rp-fill{padding:10px 14px}.rp-sheet tr.mh a{padding-left:14px}.rp-sheet tr.mh td{padding-left:0!important}.rp-seg button{padding:0 14px}}
</style>
<div class="rp wide">
<div class="rp-top"><h1>Repair prices</h1><div style="display:flex;gap:14px;flex-wrap:wrap;align-items:center">@include('ra.repair-prices._drive')@include('ra.repair-prices._search', ['to' => route('ra.grid.repairs')])</div></div>
@if($brands->isEmpty())<p class="rp-card">There are no devices yet. Add them in <a href="{{ route('ra.catalog2.repairs') }}">Catalogue Management</a> and they appear here.</p>@else
<div class="rp-line"><nav class="rp-tabs" aria-label="Brands">
@foreach($tabs as $b)<a href="{{ $link($b) }}" @if($q === '' && $b === $brand) aria-current="page" @endif>{{ $b }}</a>@endforeach
@if($rest->isNotEmpty())<details class="rp-more"><summary class="{{ $q === '' && $rest->contains($brand) ? 'on' : '' }}">{{ $q === '' && $rest->contains($brand) ? $brand : 'More' }}</summary><div>@foreach($rest as $b)<a href="{{ $link($b) }}">{{ $b }}</a>@endforeach</div></details>@endif
</nav><a class="rp-sw {{ $empty ? 'on' : '' }}" role="switch" aria-checked="{{ $empty ? 'true' : 'false' }}" href="{{ route('ra.grid.repairs', array_filter(['brand' => $brand, 'q' => $q, 'empty' => $empty ? null : 1])) }}">Empty only<i></i></a></div>
<div class="rp-seg rp-view" role="group" aria-label="Prices to show"><button type="button" class="on">Market prices</button><button type="button">Trade prices</button></div>
@if($models->isEmpty())<p class="rp-card">{{ $empty ? 'Every price here is filled in.' : 'No model matches that. Check the spelling, or search for less of the name.' }}</p>@else
<div class="rp-sheet" id="sheet">
@if($market && $q === '')<div class="rp-fill"><span>Fill <span class="lg">every </span>empty <span class="lg">“Your price” </span>with</span><div class="rp-seg" id="fill">@foreach(['low' => 'Low', 'medium' => 'Medium', 'high' => 'High'] as $k => $n)<button type="button" data-l="{{ $k }}">{{ $n }}</button>@endforeach</div></div>@endif
<div class="rp-scroll"><table><thead><tr><th class="md"></th><th></th><th class="k" colspan="3">Market prices</th><th class="t" colspan="4">Trade prices</th><th class="y"></th></tr>
<tr><th class="l md">Model</th><th class="l rn">Repair</th><th class="k">Low</th><th class="k">Medium</th><th class="k">High</th>@for($i = 0; $i < 4; $i++)<th class="t" @isset($sellers[$i]) title="{{ $sellers[$i]['name'] }}" @endisset><span class="tw">Trade </span>{{ $i + 1 }}</th>@endfor<th class="y">Your price</th></tr></thead><tbody>
@foreach($models as $m)
@php $url = route('ra.grid.repairs.model', $m->id); @endphp
<tr class="mh"><td colspan="5"><a href="{{ $url }}">{{ $m->model }}<span aria-hidden="true">›</span></a></td></tr>
@foreach($rows[$m->id] ?? [] as $x)
<tr @class(['last' => $loop->last])><td class="md {{ $loop->first ? '' : 'same' }}">@if($loop->first)<a href="{{ $url }}">{{ $m->model }} ›</a>@else{{ $m->model }}@endif</td><td class="rn">{{ $x['repair'] }}</td>
@for($i = 0; $i < 3; $i++)<td class="k">{{ $gbp($x['market'][$i] ?? null) }}</td>@endfor
@for($i = 0; $i < 4; $i++)
@php $p = isset($sellers[$i]) && $x['kind'] ? collect($parts[$m->id][$x['kind']] ?? [])->firstWhere('seller', $sellers[$i]['key']) : null; @endphp
<td class="t {{ $p && $p['stock'] === 'out' ? 'out' : '' }}" @if($p) title="{{ $p['name'] }}: {{ $p['part'] }}{{ $p['stock'] === 'out' ? ', out of stock' : '' }}" @endif>{{ $gbp($p['pence'] ?? null) }}</td>
@endfor
<td class="y"><input class="p" inputmode="decimal" autocomplete="off" maxlength="12" value="{{ $x['price'] === null ? '' : $gbp($x['price']) }}" @if($x['quote'] && $x['price'] === null) placeholder="Quote" @endif data-d="{{ $m->id }}" data-r="{{ $x['repair'] }}" aria-label="Your price, {{ $m->model }}, {{ $x['repair'] }}"></td></tr>
@endforeach
@endforeach
</tbody></table></div></div>
<div class="rp-foot"><div id="say" role="status">Type a price and press Enter. It saves by itself.</div><span>@if(!$market)Market prices are not loaded yet.@endif @if(!$sellers)Trade prices show once a parts seller is connected.@else Grey price: out of stock @endif</span></div>
@if($models->hasPages())<p class="rp-foot">@if($models->previousPageUrl())<a class="rp-link" href="{{ $models->previousPageUrl() }}">‹ Newer models</a>@else<i></i>@endif @if($models->nextPageUrl())<a class="rp-link" href="{{ $models->nextPageUrl() }}">Older models ›</a>@endif</p>@endif
@endif
<p style="display:flex;gap:4px 28px;flex-wrap:wrap"><a class="rp-link" href="{{ route('ra.grid.repairs.find') }}">Just one device</a><a class="rp-link" href="{{ route('ra.grid.repairs', ['grid' => 1]) }}">Add another repair</a></p>
@endif
<dialog id="ask" aria-labelledby="askh"><button type="button" class="rp-x" aria-label="Close">×</button><h2 id="askh"></h2><p class="rp-sub" id="askp"></p><button type="button" class="rp-go" id="askgo">Fill them</button></dialog>
</div>
<script>
(() => {
  const CELL = @json(route('ra.grid.repairs.cell')), FILL = @json(route('ra.grid.repairs.fill')), CSRF = @json(csrf_token()), BRAND = @json($brand), $ = i => document.getElementById(i), say = $('say');
  const post = async (url, body) => { let r; try { r = await fetch(url, {method: 'POST', credentials: 'same-origin', headers: {Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': CSRF}, body: JSON.stringify(body)}); } catch (e) { throw 'Not saved: no connection.'; } const j = await r.json().catch(() => ({})); if (!r.ok) throw r.status === 419 ? 'This page is out of date. Refresh it.' : (j.errors && Object.values(j.errors)[0][0]) || j.message || 'Not saved. Try again.'; return j; };
  const tell = (t, bad) => { say.textContent = t; say.className = bad ? 'rp-err' : ''; }, tidy = v => '£' + String(v).replace(/\.00$/, ''), cells = [...document.querySelectorAll('input.p')]; let open = 0;
  cells.forEach((c, i) => {
    let was = c.value;
    const save = async () => { const v = c.value.trim(); if (v === was) return; if (!v) { c.value = was; c.classList.remove('bad'); return; } if (v === tidy(was.slice(1)).slice(1)) { c.value = was; return; }
      c.classList.remove('saved', 'bad'); c.classList.add('saving'); open++;
      try { const j = await post(CELL, {device_id: +c.dataset.d, repair: c.dataset.r, value: v}); was = tidy(j.display); if (c.value.trim() === v) c.value = was; c.classList.add('saved'); c.removeAttribute('aria-invalid'); tell('Saved: ' + c.getAttribute('aria-label').replace('Your price, ', '') + ', ' + was); } catch (e) { c.classList.add('bad'); c.setAttribute('aria-invalid', 'true'); tell(e, true); }
      open--; c.classList.remove('saving'); };
    c.addEventListener('focus', () => c.select()); c.addEventListener('blur', save);
    c.addEventListener('keydown', e => { const to = {Enter: 1, ArrowDown: 1, ArrowUp: -1}[e.key]; if (to) { e.preventDefault(); const n = cells[i + to]; n ? n.focus() : c.blur(); } if (e.key === 'Escape') { c.value = was; c.classList.remove('bad'); } });
  });
  addEventListener('beforeunload', e => { if (open) e.preventDefault(); });
  const view = document.querySelectorAll('.rp-view button'); view.forEach((b, i) => { b.onclick = () => { $('sheet').classList.toggle('trade', i === 1); document.querySelectorAll('tr.mh td').forEach(t => { t.colSpan = 5 + i; }); view.forEach(x => x.classList.toggle('on', x === b)); }; });
  const more = document.querySelector('.rp-more'); more && document.addEventListener('click', e => { if (!more.contains(e.target)) more.open = false; });
  const ask = $('ask'); ask.querySelector('.rp-x').onclick = () => ask.close(); let level = null;
  document.querySelectorAll('#fill button').forEach(b => { b.onclick = async () => { level = b.dataset.l; try { const j = await post(FILL, {brand: BRAND, level, go: 0}); if (!j.empty) return tell('There is nothing empty to fill.'); $('askh').textContent = 'Fill ' + j.empty + ' empty ' + BRAND + (j.empty === 1 ? ' price?' : ' prices?'); $('askp').textContent = 'Each one gets the ' + level + ' price. Your till and website will use them. Prices you already have stay as they are.'; $('askgo').disabled = false; $('askgo').textContent = 'Fill them'; ask.showModal(); } catch (e) { tell(e, true); } }; });
  $('askgo').onclick = async () => { const go = $('askgo'); go.disabled = true; open++; let n = 0, skip = 0; try { for (;;) { const j = await post(FILL, {brand: BRAND, level, go: 1, skip}); n += j.done; skip = j.skip; go.textContent = n + ' filled'; if (!j.left || (!j.done && j.left === 0)) break; } open--; sessionStorage.raFilled = skip ? n + ' filled. ' + skip + ' could not be filled and are still empty.' : 'Filled for you. Change only the ones you want.'; location.reload(); } catch (e) { open--; ask.close(); tell(n + ' filled, then it stopped. ' + e, true); } };
  if (sessionStorage.raFilled) { tell(sessionStorage.raFilled); delete sessionStorage.raFilled; }
})();
</script>
@endsection
