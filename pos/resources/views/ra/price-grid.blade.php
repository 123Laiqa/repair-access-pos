@extends('ra.layout')
@section('title', 'Price grid')
@section('topbar', 'Price grid')
@section('content')
<style>
.pg{--o:#f97316;--line:#e5e7eb;--mut:#6b7280}
.pg-head{display:flex;justify-content:space-between;align-items:flex-end;gap:12px;flex-wrap:wrap;margin-bottom:12px}
.pg-head h1{margin:0;font-size:22px}.pg-head p{margin:4px 0 0;color:var(--mut);font-size:13.5px}
.pg-bar{display:flex;gap:8px;flex-wrap:wrap;align-items:center;background:#fff;border:1px solid var(--line);border-radius:12px;padding:10px;margin-bottom:12px}
.pg .pg-bar select,.pg .pg-bar input{width:auto;min-width:0;margin:0;height:auto;padding:7px 9px;border:1px solid var(--line);border-radius:8px;font:inherit;font-size:13.5px}
.pg-bar label{display:flex;flex-direction:column;gap:2px;font-size:11.5px;color:var(--mut);font-weight:600}
.pg-bar button{background:var(--o);color:#fff;border:0;border-radius:8px;padding:8px 14px;font-weight:600;cursor:pointer}
.pg-wrap{overflow:auto;max-height:72vh;border:1px solid var(--line);border-radius:12px;background:#fff}
.pg table{border-collapse:separate;border-spacing:0;font-size:13px;min-width:100%}
.pg th,.pg td{border-bottom:1px solid var(--line);border-right:1px solid var(--line);padding:0;white-space:nowrap}
.pg thead th{position:sticky;top:0;background:#fff7ed;z-index:2;padding:8px 10px;text-align:center;font-weight:700;color:#9a3412}
.pg tbody th{position:sticky;left:0;background:#fafafa;z-index:1;padding:8px 10px;text-align:left;font-weight:600;min-width:170px}
.pg thead th:first-child{left:0;z-index:3;text-align:left}
.pg-cell{display:block;width:100%;min-width:84px;border:0;background:transparent;padding:8px 10px;text-align:right;font:inherit;cursor:text}
.pg-cell:hover{background:#fff7ed}.pg-cell:focus{outline:2px solid var(--o);outline-offset:-2px;background:#fff}
.pg-cell.saving{background:#fef9c3}.pg-cell.saved{background:#dcfce7}.pg-cell.bad{background:#fee2e2}
.pg-cell.off{color:#9ca3af;text-decoration:line-through}
.pg td.none{background:repeating-linear-gradient(45deg,#fafafa,#fafafa 6px,#f3f4f6 6px,#f3f4f6 12px)}
.pg-note{font-size:12.5px;color:var(--mut);margin:8px 0}
.pg-msg{position:fixed;right:18px;bottom:18px;background:#111827;color:#fff;padding:10px 14px;border-radius:10px;font-size:13px;display:none;z-index:50}
</style>
<div class="pg">
@if(\App\Support\RaSimpler::on())@include('ra.simpler.prices')@endif
<div class="pg-head"><div><h1>{{ \App\Support\RaSimpler::on() ? 'Parts prices' : 'Price grid' }}</h1><p>Pick a brand, then a device{{ \App\Support\RaSimpler::on() ? '' : ' (as in SPT admin)' }}. Models are down the left, parts across the top. Click a cell, type, press Enter to save. Tab moves to the next cell.</p></div>
@if($sync)<p class="pg-note">Changes also reach SPT admin and the SPT apps within 5 minutes (POS ⇄ SPT sync).</p>@endif</div>

@include('ra.catalog.cards', ['context' => 'parts'])
<form method="GET" class="pg-bar" action="{{ route('ra.price-grid') }}">
<label>Brand<select name="brand" onchange="if(this.form.device)this.form.device.value='';this.form.submit()">@foreach($brands as $k => $n)<option value="{{ $k }}" @selected($k === $brandKey)>{{ $n }}</option>@endforeach</select></label>
@if($series->isNotEmpty())<label>Device<select name="device" onchange="this.form.submit()">@foreach($series as $k => $s)<option value="{{ $k }}" @selected($k === $seriesKey)>{{ $s['name'] }}</option>@endforeach</select></label>@endif
<label>Show<select name="show" onchange="this.form.submit()"><option value="till" @selected($mode === 'till')>Till price</option>@foreach($lists as $id => $n)<option value="list:{{ $id }}" @selected($mode === 'list:'.$id)>{{ $n }} price</option>@endforeach<option value="stock" @selected($mode === 'stock')>Stock</option></select></label>
@if($mode !== 'stock')<label style="flex-direction:row;align-items:center;gap:6px;margin-top:14px"><input type="checkbox" name="empty" value="1" @checked($empty) onchange="this.form.submit()"> Only models with empty prices</label>@endif
<label>Find a model<input name="q" value="{{ $q }}" placeholder="e.g. 15 Pro" aria-label="Find a model"></label>
<button>Show</button>
</form>

@if(session('error'))<div class="notice error" role="alert">{{ session('error') }}</div>@endif
@if($zeroTill > 0)
<div class="pg-bar" style="justify-content:space-between">
<span class="pg-note" style="margin:0"><b>{{ number_format($zeroTill) }}</b> products have a £0.00 till price. Tick "Only models with empty prices" to find them.</span>
@if(auth()->user()->ra_role === 'owner' && $lists->isNotEmpty())
<form method="POST" action="{{ route('ra.price-grid.fill') }}" style="display:flex;gap:8px;align-items:center;flex-wrap:wrap">@csrf
<label>Fill £0.00 till prices from<select name="list_id">@foreach($lists as $id => $n)<option value="{{ $id }}">{{ $n }} price</option>@endforeach</select></label>
<label style="flex-direction:row;align-items:center;gap:6px;margin-top:14px"><input type="checkbox" name="confirm" value="1" required> Only £0.00 ones, with a price in that list</label>
<button>Fill</button></form>
@endif
</div>
@endif
@if($brands->isEmpty())
<p class="pg-note">No brands yet. Add models in the catalogue (or copy them from SPT) to fill the grid.</p>
@elseif(empty($models->items()))
<p class="pg-note">No models for this choice.</p>
@else
<div class="pg-wrap"><table>
<thead><tr><th>Model</th>@foreach($parts as $part)<th>{{ $part }}</th>@endforeach</tr></thead>
<tbody>
@foreach($models->items() as $m)
<tr><th>{{ $m->model }}</th>
@foreach($parts as $part)
@php $c = $grid[$m->id][$part] ?? null; @endphp
@if($c)
<td><input class="pg-cell {{ $c['active'] ? '' : 'off' }}" data-id="{{ $c['id'] }}" inputmode="decimal" title="{{ $c['sku'] }} · {{ $c['name'] }}{{ $c['active'] ? '' : ' (hidden)' }}" aria-label="{{ $m->model }} {{ $part }}"
 value="{{ $c['value'] === null ? '' : ($mode === 'stock' ? (int) $c['value'] : number_format($c['value'] / 100, 2, '.', '')) }}" data-was="{{ $c['value'] === null ? '' : ($mode === 'stock' ? (int) $c['value'] : number_format($c['value'] / 100, 2, '.', '')) }}"></td>
@else<td class="none" aria-label="No product"></td>@endif
@endforeach
</tr>
@endforeach
</tbody></table></div>
@include('ra.grids._columns', ['gridKey' => 'parts'])
<div style="margin-top:10px">{{ $models->links() }}</div>
<details class="pg-bar" style="display:block" @if($errors->any()) open @endif><summary style="cursor:pointer;font-weight:700">Add a part to a model</summary>
<form method="POST" action="{{ route('ra.price-grid.add') }}" style="display:flex;gap:8px;flex-wrap:wrap;align-items:flex-end;margin-top:10px">@csrf
<label>Model<select name="device_id">@foreach($models->items() as $m)<option value="{{ $m->id }}" @selected(old('device_id') == $m->id)>{{ $m->model }}</option>@endforeach</select></label>
<label>Part<input name="part" value="{{ old('part') }}" placeholder="e.g. Screen" required maxlength="60"></label>
<label>SKU<input name="sku" value="{{ old('sku') }}" required maxlength="100"></label>
<label>Category<select name="category"><option>Parts</option><option @selected(old('category') === 'Display')>Display</option></select></label>
<label>Till price £<input name="price" value="{{ old('price') }}" inputmode="decimal" placeholder="0.00" style="width:90px"></label>
<label>Stock<input name="stock" value="{{ old('stock', 0) }}" inputmode="numeric" style="width:70px"></label>
@if($sync)<label style="flex-direction:row;align-items:center;gap:6px"><input type="checkbox" name="to_spt" value="1"> Also add to SPT (SPT tells every app user about a new product)</label>@endif
<button>Add part</button></form>
<p class="pg-note">Added to the POS only, unless you tick "Also add to SPT".</p>
</details>
@endif
</div>
<div class="pg-msg" id="pgMsg" role="status"></div>
<script>
(function () {
  const url = @json(route('ra.price-grid.cell')), mode = @json($mode), token = @json(csrf_token());
  const words = @json(\App\Support\RaSimpler::on()); // say Saving and Saved in words, not only in colour
  const msg = document.getElementById('pgMsg');
  const say = (t) => { msg.textContent = t; msg.style.display = 'block'; clearTimeout(say.t); say.t = setTimeout(() => msg.style.display = 'none', 3500); };
  async function save(el) {
    const v = el.value.trim();
    if (v === el.dataset.was) return;
    el.classList.remove('saved', 'bad'); el.classList.add('saving'); el.removeAttribute('aria-invalid'); if (words) say('Saving…');
    try {
      const res = await fetch(url, {method: 'POST', headers: {'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': token},
        body: JSON.stringify({product_id: Number(el.dataset.id), mode: mode, value: v})});
      const j = await res.json().catch(() => ({}));
      el.classList.remove('saving');
      if (res.ok && j.ok) { el.value = j.display; el.dataset.was = j.display; el.classList.add('saved'); if (mode === 'till' && window.raGridPhones) raGridPhones.product(Number(el.dataset.id)); if (words) say('Saved: ' + (el.getAttribute('aria-label') || 'price') + (j.display === '' ? ', no price' : ' ' + (typeof mode !== 'undefined' && mode === 'stock' ? '' : '£') + j.display)); setTimeout(() => el.classList.remove('saved'), 1200); }
      else { el.classList.add('bad'); el.setAttribute('aria-invalid', 'true'); say(j.message || 'Not saved. Check the value and try again.'); }
    } catch (e) { el.classList.remove('saving'); el.classList.add('bad'); el.setAttribute('aria-invalid', 'true'); say('Not saved: no connection.'); }
  }
  document.querySelectorAll('.pg-cell').forEach(el => {
    el.addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); save(el); } if (e.key === 'Escape') { el.value = el.dataset.was; el.classList.remove('bad'); el.removeAttribute('aria-invalid'); el.blur(); } });
    el.addEventListener('blur', () => save(el));
  });
})();
</script>
@if($mode === 'till')@include('ra.phones._grid')@endif
@endsection
