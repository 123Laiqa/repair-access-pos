@extends('ra.layout')
@section('title','Repair prices')
@section('topbar','Repair prices')
@section('content')
<style>
.rg-bar{display:flex;flex-wrap:wrap;gap:8px;align-items:center;justify-content:space-between;margin:10px 0}
.rg-wrap{overflow:auto;max-height:70vh;border:1px solid #dfe3ea;border-radius:10px;background:#fff}
.rg{border-collapse:separate;border-spacing:0;font-size:14px;min-width:100%}
.rg th,.rg td{border-bottom:1px solid #eef0f4;border-right:1px solid #eef0f4;padding:0;white-space:nowrap}
.rg thead th{position:sticky;top:0;background:#f6f7f9;z-index:2;padding:8px 10px;text-align:left;font-weight:600}
.rg tbody th{position:sticky;left:0;background:#fbfbfc;z-index:1;padding:6px 10px;text-align:left;font-weight:500}
.rg thead th:first-child{left:0;z-index:3}
.rg-cell{display:flex;align-items:center;gap:2px;padding:2px 4px}
.rg-cell input{width:78px;border:1px solid transparent;border-radius:6px;padding:5px 6px;text-align:right;background:transparent}
.rg-cell input:hover,.rg-cell input:focus{border-color:#c7cdd8;background:#fff}
.rg-cell select{width:22px;border:0;background:transparent;cursor:pointer;color:#6b7280}
.rg-cell.ask input{color:#6b7280;font-style:italic;text-align:left}
.rg-cell.changed{background:#fff8e1}
.rg-cell .rg-save{display:none;border:0;background:#1f6feb;color:#fff;border-radius:5px;font-size:11px;padding:3px 6px;cursor:pointer}
.rg-cell.changed .rg-save{display:inline-block}
.rg-cell.saved{background:#e9f7ef}
</style>
<div class="pagehead"><div><div class="eyebrow">REPAIRS</div><h1>Manage repair prices</h1>
<p class="sub">Models down the side, repairs across the top. Click a price to change it. Use the small arrow in a cell to choose “Ask for quote”: your website then shows an Ask for quote card for that repair instead of a price.</p></div>
<div style="display:flex;gap:8px"><a class="btn light" href="{{ route('ra.catalog2.repairs') }}">← Repair services</a>
@if($canEdit)<button type="button" class="btn" id="rg-save-all" disabled>Save all</button>@endif</div></div>
@if(session('message'))<div class="notice">{{ session('message') }}</div>@endif
<div class="notice" id="rg-msg" hidden></div>
<form method="get" class="rg-bar">@if(request()->boolean('classic'))<input type="hidden" name="classic" value="1">@endif
  <div style="display:flex;gap:8px;flex-wrap:wrap">
    <select name="brand" aria-label="Brand"><option value="">All brands</option>@foreach($brands as $b)<option value="{{ $b }}" @selected($b===$brand)>{{ $b }}</option>@endforeach</select>
    <input name="q" value="{{ $q }}" placeholder="Find a model" aria-label="Find a model">
    <button class="btn light">Show</button>
  </div>
  @if($canEdit)<div style="display:flex;gap:8px"><input id="rg-new-col" placeholder="New repair, e.g. Back glass" maxlength="160" aria-label="New repair column"><button type="button" class="btn light" id="rg-add-col">Add repair column</button></div>@endif
</form>
@if($total > $max)<p class="sub">Showing the first {{ $max }} of {{ $total }} models. Pick a brand or search to see the rest.</p>@endif
@if($models->isEmpty())
<div class="notice">No device models yet. Add models in the catalogue first.</div>
@else
<div class="rg-wrap"><table class="rg" id="rg" data-save="{{ route('ra.repair-grid.save') }}" data-edit="{{ $canEdit ? 1 : 0 }}">
<thead><tr><th scope="col">Model</th>@foreach($repairs as $key => $name)<th scope="col" data-repair="{{ $name }}">{{ $name }}</th>@endforeach</tr></thead>
<tbody>
@foreach($models as $m)
<tr data-device="{{ $m->id }}"><th scope="row">{{ $m->brand }} {{ $m->model }}</th>
@foreach($repairs as $key => $name)
@php($c = $cells[$m->id][$key] ?? ['price' => '', 'ask' => false])
<td><div class="rg-cell {{ $c['ask'] ? 'ask' : '' }}">
  <input inputmode="decimal" value="{{ $c['ask'] ? 'Ask for quote' : $c['price'] }}" data-price="{{ $c['price'] }}" aria-label="{{ $m->model }} {{ $name }} price" @disabled(!$canEdit || $c['ask'])>
  @if($canEdit)<select aria-label="{{ $m->model }} {{ $name }} options" title="Price or Ask for quote"><option value="price" @selected(!$c['ask'])>£ Price</option><option value="ask" @selected($c['ask'])>Ask for quote</option></select>
  <button type="button" class="rg-save" title="Save this price">Save</button>@endif
</div></td>
@endforeach
</tr>
@endforeach
</tbody></table></div>
@endif
@if($canEdit)
<script>
(() => {
  const t = document.getElementById('rg'); if (!t) return;
  const all = document.getElementById('rg-save-all'), msg = document.getElementById('rg-msg');
  const token = document.querySelector('meta[name="csrf-token"]')?.content || '{{ csrf_token() }}';
  const repairOf = td => t.tHead.rows[0].cells[td.cellIndex].dataset.repair;
  const cellData = cell => { const td = cell.closest('td'), ask = cell.querySelector('select').value === 'ask', inp = cell.querySelector('input');
    return {device_id: +td.parentElement.dataset.device, repair: repairOf(td), price: ask ? null : inp.value.trim().replace('£',''), ask_quote: ask}; };
  const refresh = () => { all.disabled = !t.querySelector('.rg-cell.changed'); };
  const mark = cell => { cell.classList.add('changed'); cell.classList.remove('saved'); refresh(); };
  const wire = cell => {
    const inp = cell.querySelector('input'), sel = cell.querySelector('select');
    inp.addEventListener('input', () => mark(cell));
    sel.addEventListener('change', () => { const ask = sel.value === 'ask'; cell.classList.toggle('ask', ask); inp.disabled = ask;
      inp.value = ask ? 'Ask for quote' : (inp.dataset.price || ''); if (!ask) inp.focus(); mark(cell); });
    cell.querySelector('.rg-save').addEventListener('click', () => save([cell]));
  };
  t.querySelectorAll('.rg-cell').forEach(wire);
  const save = async cells => {
    const body = {cells: cells.map(cellData).filter(c => c.ask_quote || (c.price !== '' && c.price !== null))};
    if (!body.cells.length) { cells.forEach(c => c.classList.remove('changed')); refresh(); return; }
    const r = await fetch(t.dataset.save, {method: 'POST', headers: {'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': token}, body: JSON.stringify(body)});
    const j = await r.json().catch(() => ({}));
    msg.hidden = false; msg.className = r.ok ? 'notice' : 'notice error';
    msg.textContent = r.ok ? j.message : (j.message || 'Prices were not saved. Check the numbers and try again.');
    if (r.ok) cells.forEach(c => { c.classList.remove('changed'); c.classList.add('saved'); const i = c.querySelector('input'); if (!i.disabled) i.dataset.price = i.value; });
    refresh();
  };
  all.addEventListener('click', () => save([...t.querySelectorAll('.rg-cell.changed')]));
  document.getElementById('rg-add-col')?.addEventListener('click', () => {
    const name = document.getElementById('rg-new-col').value.trim(); if (!name) return;
    const th = document.createElement('th'); th.scope = 'col'; th.dataset.repair = name; th.textContent = name; t.tHead.rows[0].appendChild(th);
    const tpl = t.querySelector('.rg-cell');
    for (const row of t.tBodies[0].rows) { const td = document.createElement('td'); const cell = tpl.cloneNode(true);
      cell.className = 'rg-cell'; const i = cell.querySelector('input'); i.value = ''; i.dataset.price = ''; i.disabled = false;
      cell.querySelector('select').value = 'price'; td.appendChild(cell); row.appendChild(td); wire(cell); }
    document.getElementById('rg-new-col').value = '';
  });
  window.addEventListener('beforeunload', e => { if (t.querySelector('.rg-cell.changed')) e.preventDefault(); });
})();
</script>
@endif
@endsection
