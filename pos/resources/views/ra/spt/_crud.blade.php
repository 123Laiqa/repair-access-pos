{{-- Add / edit / delete / drag-to-reorder for SPT's catalogue, the same calls SPT admin makes. Needs RA_SPT_WRITES_ENABLED. --}}
@php
$cat = \App\Services\Spt\RaSptDashboard::CATALOGUE[$crud];
$sel = $result['filters'] ?? [];
@endphp
<dialog class="spt-modal" id="spt-form" aria-labelledby="spt-form-title">
<header><h2 id="spt-form-title">Add {{ $kindLabel }}</h2><button type="button" class="spt-icon" data-close aria-label="Close">✕</button></header>
<form method="POST" data-base="{{ route('ra.spt.do', $crud.'-save') }}" action="{{ route('ra.spt.do', $crud.'-save') }}">@csrf
<label>{{ $kindLabel }} name *<input name="name" required minlength="2" maxlength="200"></label>
@if(in_array($crud, ['device', 'model'], true))
<label>Brand *<select name="brand" required data-brand><option value="">Select brand</option>@foreach($refs['brands'] as $b)<option value="{{ $b['id'] }}" @selected(($sel['brand'] ?? '') === $b['id'])>{{ $b['name'] }}</option>@endforeach</select></label>
@endif
@if($crud === 'model')
<label>Device *<select name="device" required data-device><option value="">Select device</option>@foreach($refs['devices'] as $d)<option value="{{ $d['id'] }}" data-brand="{{ $d['brand'] }}" @selected(($sel['device'] ?? '') === $d['id'])>{{ $d['name'] }}</option>@endforeach</select></label>
@endif
@if($crud === 'product')
<label>Model *<select name="model" required><option value="">Select model</option>
@php $dn = collect($refs['devices'])->pluck('name', 'id'); $bn = collect($refs['brands'])->pluck('name', 'id'); @endphp
@foreach($refs['models'] as $m)<option value="{{ $m['id'] }}" @selected(($sel['model'] ?? '') === $m['id'])>{{ $bn[$m['brand']] ?? '' }} · {{ $dn[$m['device']] ?? '' }} · {{ $m['name'] }}</option>@endforeach</select></label>
<label>Category *<select name="category" required><option value="Parts">Parts</option><option value="Display">Display</option></select></label>
<div class="row" style="gap:12px"><label style="flex:1;display:grid">SKU<input name="sku" maxlength="100" placeholder="Left blank: SPT makes one"></label><label style="width:130px;display:grid">Stock *<input name="stock" type="number" min="0" max="999999" value="0" required></label></div>
@endif
@if(in_array($crud, ['brand', 'device', 'model'], true))
<div><span style="font-size:13.5px;font-weight:600;color:#374151">Categories *</span><div class="row" style="margin-top:6px">
<label><input type="checkbox" name="categories[]" value="Display" checked> Display</label><label><input type="checkbox" name="categories[]" value="Parts" checked> Parts</label></div></div>
@endif
@if($crud === 'model')<label>Release year<input name="release_year" type="number" min="1990" max="2099" placeholder="e.g. 2024"></label>@endif
@if(in_array($crud, ['brand', 'category', 'product'], true))<label>Description<textarea name="description" rows="3" maxlength="2000"></textarea></label>@endif
<label>{{ $crud === 'brand' ? 'Logo' : 'Image' }} link<input name="image" type="url" maxlength="500" placeholder="https://…"></label>
<label class="chk"><input type="checkbox" name="active" value="1" checked> Active (shown in the app and website)</label>
@if($crud === 'product')<label class="chk" style="align-items:flex-start;background:#fffbeb;padding:10px;border-radius:10px"><input type="checkbox" name="confirm" data-person value="1" required> SPT sends "New product available" to every app user when a product is added. Send it.</label>@endif
<input type="hidden" name="active" value="0" disabled data-inactive>
<footer><button type="button" class="spt-btn ghost" data-close>Cancel</button><button class="spt-btn" data-submit>Save</button></footer>
</form>
</dialog>

<dialog class="spt-modal" id="spt-del" aria-labelledby="spt-del-title">
<header><h2 id="spt-del-title">Delete {{ $cat['label'] }}</h2><button type="button" class="spt-icon" data-close aria-label="Close">✕</button></header>
<form method="POST" data-base="{{ route('ra.spt.do', $crud.'-delete') }}">@csrf
<p style="margin:0">This deletes <b data-del-name></b> in SPT, for the app and website too.@if($cat['cascade']) SPT also deletes <b>{{ $cat['cascade'] }}</b>.@endif This can't be undone. The POS keeps its own copy, which stops syncing.</p>
<label>Type the name to confirm<input name="confirm_name" data-person required autocomplete="off"></label>
<footer><button type="button" class="spt-btn ghost" data-close>Cancel</button><button class="spt-btn bad">Delete</button></footer>
</form>
</dialog>

<script>
(() => {
  const form = document.getElementById('spt-form'), del = document.getElementById('spt-del');
  const f = form.querySelector('form'), df = del.querySelector('form');
  const title = document.getElementById('spt-form-title'), label = @json($kindLabel);
  document.querySelectorAll('dialog.spt-modal [data-close]').forEach(b => b.onclick = () => b.closest('dialog').close());
  const brandSel = f.querySelector('[data-brand]'), devSel = f.querySelector('[data-device]');
  const narrow = () => { if (!brandSel || !devSel) return; [...devSel.options].forEach(o => { if (o.value) o.hidden = brandSel.value !== '' && o.dataset.brand !== brandSel.value; }); if (devSel.selectedOptions[0]?.hidden) devSel.value = ''; };
  brandSel?.addEventListener('change', narrow); narrow();
  const active = f.querySelector('input[type=checkbox][name=active]'), inactive = f.querySelector('[data-inactive]');
  f.addEventListener('submit', () => { inactive.disabled = active.checked; });
  document.querySelector('[data-spt-add]')?.addEventListener('click', () => {
    f.reset(); f.action = f.dataset.base; title.textContent = 'Add New ' + label;
    const c = f.querySelector('[name=confirm]'); if (c) { c.closest('label').hidden = false; c.required = true; }
    narrow(); form.showModal();
  });
  document.querySelectorAll('[data-spt-edit]').forEach(b => b.addEventListener('click', () => {
    const r = JSON.parse(b.dataset.sptEdit); f.reset();
    f.action = f.dataset.base + '/' + r.id; title.textContent = 'Edit ' + label;
    const set = (n, v) => { const el = f.querySelector('[name="' + n + '"]'); if (el && v !== null && v !== undefined) el.value = v; };
    set('name', r.name); set('description', r.description); set('image', r.image); set('release_year', r.releaseYear);
    if (brandSel) { set('brand', r.brand); narrow(); } set('device', r.device);
    f.querySelectorAll('[name="categories[]"]').forEach(c => c.checked = Array.isArray(r.categories) && r.categories.includes(c.value));
    active.checked = r.isActive !== false; form.showModal();
  }));
  document.querySelectorAll('[data-spt-del]').forEach(b => b.addEventListener('click', () => {
    df.reset(); df.action = df.dataset.base + '/' + b.dataset.sptDel;
    del.querySelector('[data-del-name]').textContent = b.dataset.name;
    del.querySelector('[name=confirm_name]').placeholder = b.dataset.name; del.showModal();
  }));

  // Drag and drop: the new order is saved in SPT as soon as a row is dropped.
  const body = document.querySelector('[data-spt-sortable]');
  if (!body) return;
  const toast = (msg, bad) => { const t = document.createElement('div'); t.className = 'spt-toast' + (bad ? ' err' : ''); t.setAttribute('role', 'status'); t.textContent = msg; document.body.append(t); setTimeout(() => t.remove(), 3500); };
  let saving = false;
  const save = async (group) => {
    if (saving) return; saving = true;
    const ids = [...body.querySelectorAll('tr[data-id]')].filter(tr => tr.dataset.group === group).map(tr => tr.dataset.id);
    const data = new FormData(); data.append('_token', @json(csrf_token())); data.append('kind', body.dataset.kind); data.append('group', group);
    ids.forEach(id => data.append('ids[]', id));
    try {
      const r = await fetch(@json(route('ra.spt.do', 'reorder')), { method: 'POST', body: data, headers: { Accept: 'application/json' }, credentials: 'same-origin' });
      const j = await r.json().catch(() => ({})); toast(j.message || (r.ok ? 'Saved' : 'Not saved'), !r.ok); if (!r.ok) setTimeout(() => location.reload(), 2500);
    } catch { toast('Not saved: check your connection.', true); setTimeout(() => location.reload(), 2500); }
    saving = false;
  };
  // Pointer dragging (mouse, touch and pen): hold the handle and move the row within its own group; it saves when let go.
  // Listeners sit on the window, so letting go anywhere (even outside the table) still saves.
  let dragged = null, before = '';
  const order = () => [...body.querySelectorAll('tr[data-id]')].map(tr => tr.dataset.id).join();
  body.addEventListener('pointerdown', e => {
    const g = e.target.closest('.spt-grip'); if (!g || e.button > 0) return;
    const tr = g.closest('tr'); if (!tr || !tr.dataset.id) return;
    before = order(); dragged = tr; dragged.classList.add('spt-dragging'); e.preventDefault();
  });
  window.addEventListener('pointermove', e => {
    if (!dragged) return;
    const rows = [...body.querySelectorAll('tr[data-id]')].filter(tr => tr !== dragged && tr.dataset.group === dragged.dataset.group);
    if (!rows.length) return;
    const next = rows.find(tr => e.clientY < tr.getBoundingClientRect().top + tr.offsetHeight / 2);
    if (next) { if (dragged.nextElementSibling !== next) body.insertBefore(dragged, next); }
    else { const last = rows[rows.length - 1]; if (last.nextElementSibling !== dragged) last.after(dragged); }
  });
  const drop = () => { if (!dragged) return; const group = dragged.dataset.group; dragged.classList.remove('spt-dragging'); dragged = null;
    if (order() !== before) save(group); };
  window.addEventListener('pointerup', drop); window.addEventListener('pointercancel', drop);
  // Keyboard: focus a handle and use the arrow keys.
  body.querySelectorAll('.spt-grip').forEach(g => { g.tabIndex = 0; g.addEventListener('keydown', e => {
    const tr = g.closest('tr'), prev = tr.previousElementSibling, next = tr.nextElementSibling;
    if (e.key === 'ArrowUp' && prev && prev.dataset.group === tr.dataset.group) { tr.parentNode.insertBefore(tr, prev); g.focus(); save(tr.dataset.group); e.preventDefault(); }
    if (e.key === 'ArrowDown' && next && next.dataset.group === tr.dataset.group) { tr.parentNode.insertBefore(next, tr); g.focus(); save(tr.dataset.group); e.preventDefault(); } }); });
})();
</script>
