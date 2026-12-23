{{-- Starter menu for new shops (17 Dec brief, item 3). Short and flat; every other page opens from Settings. --}}
@php $raMenuEdit = \App\Services\RaMenuPrefs::canEdit(auth()->user()); @endphp
<div class="nav-label" style="display:flex;justify-content:space-between;align-items:center">Workspace
@if($raMenuEdit)<button type="button" class="ra-menu-edit-btn" id="raMenuEditBtn" aria-expanded="false" aria-controls="raMenuEditPanel" title="Edit menu">✎ Edit</button>@endif
</div>
@if($raMenuEdit)
<div class="ra-menu-edit-panel" id="raMenuEditPanel" hidden>
<b>Edit your menu</b>
<ol>
<li><b>Move a button:</b> drag it up or down by its ⠿ handle (or use ▲ ▼). The new order saves straight away.</li>
<li><b>Switch a button off:</b> click its toggle. Feature buttons switch that feature off; you can turn it back on in Plugins.</li>
</ol>
<div class="ra-menu-edit-actions"><form method="POST" action="{{ route('ra.menu.reset') }}">@csrf<button type="submit" class="ra-menu-edit-link">Standard order</button></form>
<button type="button" class="ra-menu-edit-close" id="raMenuEditClose">Close</button></div>
</div>
@endif
<div id="raMenuList">
@foreach(\App\Services\RaMenuPrefs::apply(auth()->user(), \App\Services\RaStarterMenus::topItems(auth()->user())) as $i)
@php
    $on = $i['active'] === 'ra.starter.section' ? request()->routeIs('ra.starter.section') && request()->route('section') === $i['key'] : ($i['active'] !== '' && request()->routeIs($i['active']));
    // A page inside a section (e.g. Marketing Studio under Marketing) keeps that section highlighted, not Overview.
    $inside = !$on && $i['active'] === 'ra.starter.section' && isset(\App\Services\RaStarterMenus::SECTIONS[$i['key']])
        && \App\Services\RaStarterMenus::under('/'.ltrim(request()->path(), '/'), \App\Services\RaStarterMenus::paths($i['key']));
    $on = $on || $inside || ($i['active'] === '' && \App\Services\RaStarterMenus::under('/'.ltrim(request()->path(), '/'), [$i['path']]));
@endphp
<div class="ra-menu-row" data-key="{{ $i['key'] }}">
<span class="ra-menu-tools ra-menu-handle" aria-hidden="true" hidden>⠿</span>
<a href="{{ $i['href'] }}" title="{{ $i['label'] }}" class="nav-link {{ $on ? 'active' : '' }}" @if($on) aria-current="page" data-ra-section-active="1" @endif><span class="nav-icon" aria-hidden="true">{{ $i['icon'] }}</span> {{ $i['label'] }}</a>
@if($raMenuEdit)
<span class="ra-menu-tools" hidden>
<button type="button" data-move="-1" aria-label="Move {{ $i['label'] }} up">▲</button><button type="button" data-move="1" aria-label="Move {{ $i['label'] }} down">▼</button>
@if(\App\Services\RaMenuPrefs::switchable($i['key']))<label class="ra-menu-toggle" title="Switch off"><input type="checkbox" checked data-off="{{ $i['key'] }}" data-name="{{ $i['label'] }}" data-feature="{{ \App\Services\RaMenuPrefs::featureName($i['key']) }}" aria-label="Switch {{ $i['label'] }} off"><span></span></label>@endif
</span>
@endif
</div>
@endforeach
</div>
@if(\App\Support\RaSimpler::on() && (\App\Services\RaHelpGuides::available() || \App\Support\RaW118ModuleAccess::allows(auth()->user(), 'support')))<a href="{{ \App\Services\RaHelpGuides::available() ? route('ra.help') : route('ra.support') }}" title="Help" class="nav-link {{ request()->routeIs('ra.help*', 'ra.support') ? 'active' : '' }}"><span class="nav-icon" aria-hidden="true">?</span> Help</a>@endif
@if($raMenuEdit)
<style>
.ra-menu-edit-btn{background:transparent;border:1px solid rgba(127,127,127,.4);color:inherit;border-radius:7px;font-size:11px;padding:2px 7px;cursor:pointer}
.ra-menu-edit-panel{margin:6px 8px 10px;padding:10px 12px;border-radius:10px;background:#fff7ed;color:#1f2937;font-size:12.5px;line-height:1.4;border:1px solid #fed7aa}
.ra-menu-edit-panel ol{margin:6px 0 8px;padding-left:18px}.ra-menu-edit-panel li{margin:4px 0}
.ra-menu-edit-actions{display:flex;justify-content:space-between;align-items:center;gap:8px}.ra-menu-edit-actions form{margin:0}
.ra-menu-edit-close{background:#f97316;color:#fff;border:0;border-radius:8px;padding:6px 14px;font-weight:700;cursor:pointer}
.ra-menu-edit-link{background:none;border:0;color:#9a3412;text-decoration:underline;cursor:pointer;font-size:12px;padding:0}
.ra-menu-row{display:flex;align-items:center;gap:4px}.ra-menu-row>.nav-link{flex:1;min-width:0}
.ra-menu-row .ra-menu-tools{display:flex;align-items:center;gap:2px}.ra-menu-row .ra-menu-tools[hidden]{display:none}
.ra-menu-row .ra-menu-tools button{background:transparent;border:0;color:inherit;opacity:.7;cursor:pointer;font-size:10px;padding:2px}
.ra-menu-handle{cursor:grab;opacity:.7;padding:0 2px}
.ra-menu-editing .ra-menu-row{border:1px dashed rgba(127,127,127,.35);border-radius:8px;margin:2px 0}
.ra-menu-editing .ra-menu-row.dragging{opacity:.4}
.ra-menu-toggle{position:relative;display:inline-block;width:28px;height:16px;margin-left:2px;cursor:pointer}.ra-menu-toggle input{opacity:0;width:0;height:0;position:absolute}
.ra-menu-toggle span{position:absolute;inset:0;background:#9ca3af;border-radius:16px;transition:.15s}.ra-menu-toggle span:before{content:"";position:absolute;width:12px;height:12px;left:2px;top:2px;background:#fff;border-radius:50%;transition:.15s}
.ra-menu-toggle input:checked+span{background:#16a34a}.ra-menu-toggle input:checked+span:before{transform:translateX(12px)}
</style>
<script>
(function () {
  const btn = document.getElementById('raMenuEditBtn'), panel = document.getElementById('raMenuEditPanel'), list = document.getElementById('raMenuList');
  if (!btn || !panel || !list) return;
  const token = @json(csrf_token()), orderUrl = @json(route('ra.menu.order')), offUrl = @json(route('ra.menu.off'));
  const post = (url, body) => fetch(url, {method: 'POST', headers: {'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': token}, body: JSON.stringify(body)});
  const rows = () => Array.from(list.querySelectorAll('.ra-menu-row'));
  function setEditing(on) {
    panel.hidden = !on; btn.setAttribute('aria-expanded', on ? 'true' : 'false'); list.classList.toggle('ra-menu-editing', on);
    rows().forEach(r => { r.draggable = on; r.querySelectorAll('.ra-menu-tools').forEach(t => t.hidden = !on); });
  }
  const save = () => post(orderUrl, {keys: rows().map(r => r.dataset.key)}).catch(() => {});
  btn.addEventListener('click', () => setEditing(panel.hidden));
  document.getElementById('raMenuEditClose').addEventListener('click', () => setEditing(false));
  document.addEventListener('keydown', e => { if (e.key === 'Escape' && !panel.hidden) setEditing(false); });
  let dragged = null;
  list.addEventListener('dragstart', e => { const r = e.target.closest('.ra-menu-row'); if (!r || panel.hidden) return; dragged = r; r.classList.add('dragging'); e.dataTransfer.effectAllowed = 'move'; });
  list.addEventListener('dragover', e => {
    if (!dragged) return; e.preventDefault();
    const over = e.target.closest('.ra-menu-row'); if (!over || over === dragged) return;
    const box = over.getBoundingClientRect(); over.parentNode.insertBefore(dragged, e.clientY > box.top + box.height / 2 ? over.nextSibling : over);
  });
  list.addEventListener('dragend', () => { if (!dragged) return; dragged.classList.remove('dragging'); dragged = null; save(); });
  list.addEventListener('click', e => {
    if (panel.hidden) return;
    const m = e.target.closest('[data-move]');
    if (m) { const r = m.closest('.ra-menu-row'), sib = m.dataset.move === '-1' ? r.previousElementSibling : r.nextElementSibling;
      if (sib) { m.dataset.move === '-1' ? list.insertBefore(r, sib) : list.insertBefore(sib, r); save(); m.focus(); } return; }
    if (e.target.closest('.ra-menu-row > a.nav-link')) e.preventDefault(); // no accidental page change while editing
  });
  list.addEventListener('change', async e => {
    const t = e.target.closest('[data-off]'); if (!t) return;
    const what = t.dataset.feature ? 'This switches the ' + t.dataset.feature + ' feature off for the whole shop. Turn it back on in Plugins.' : 'This removes it from the menu. Show it again in Plugins.';
    if (!confirm('Switch "' + t.dataset.name + '" off?\n\n' + what)) { t.checked = true; return; }
    try { const res = await post(offUrl, {key: t.dataset.off}); if (!res.ok) throw 0; t.closest('.ra-menu-row').remove(); }
    catch (_) { t.checked = true; alert('Not saved. Please try again.'); }
  });
})();
</script>
@endif
