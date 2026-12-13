@extends('ra.layout')
@section('title', 'Appearance')
@section('topbar', 'Appearance')
@section('content')
<div class="pagehead"><div><span class="eyebrow">Settings</span><h1>Appearance</h1>
<p class="sub">Choose the colours and font for your POS screens. Changes show straight away as a preview and are only kept when you save. Your customer website is not affected.</p></div></div>
@if($errors->any())<div class="notice error" role="alert"><b>⚠ Not saved.</b><ul>@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif

<p class="muted">You are seeing:
<b>{{ ['mine' => 'your own look', 'shop' => 'your shop’s default look', 'standard' => 'the standard look'][$source] }}</b>.</p>

<form method="POST" action="{{ route('ra.appearance.mine') }}" id="look-form" class="card">@csrf
<h2>Quick picks</h2>
<div class="actions" role="group" aria-label="Colour sets">
@foreach($presets as $key => [$name, $set])
<button type="button" class="btn light" data-preset='@json($set)'><span aria-hidden="true" style="display:inline-block;width:14px;height:14px;border-radius:4px;background:{{ $set['accent'] }};border:3px solid {{ $set['sidebar'] }};outline:1px solid #ccd"></span>{{ $name }}</button>
@endforeach
@if($hasLogo)<button type="button" class="btn soft" id="match-logo">Match my logo</button>@endif
</div>
<p class="tiny" id="logo-note" role="status"></p>

<h2 style="margin-top:22px">Colours</h2>
<div class="form-grid">
@foreach($colours as $key => [$label, $default])
<div class="field"><label for="c-{{ $key }}">{{ $label }}</label>
<div style="display:flex;gap:8px;align-items:center">
<input type="color" value="{{ $look['colours'][$key] }}" data-pair="{{ $key }}" aria-label="{{ $label }} picker" style="width:52px;padding:3px;min-height:41px">
<input id="c-{{ $key }}" name="colours[{{ $key }}]" value="{{ old('colours.'.$key, $look['colours'][$key]) }}" pattern="#[0-9A-Fa-f]{6}" maxlength="7" autocomplete="off" @if($key === 'text') data-text-field @endif>
</div>
@if($key === 'text')
<div class="check-row"><input type="radio" name="text_mode" value="auto" id="tm-auto" @checked(old('text_mode', $look['colours']['text_mode'] ?? 'manual') === 'auto')><label for="tm-auto" style="margin:0;font-weight:600">Pick a readable text colour for me</label></div>
<div class="check-row"><input type="radio" name="text_mode" value="manual" id="tm-manual" @checked(old('text_mode', $look['colours']['text_mode'] ?? 'manual') === 'manual')><label for="tm-manual" style="margin:0;font-weight:600">I’ll choose the text colour</label></div>
@endif
</div>
@endforeach
<div class="field"><label for="font">Font</label>
<select id="font" name="font">@foreach($fonts as $key => [$name, $stack])<option value="{{ $key }}" style="font-family:{{ $stack }}" @selected(old('font', $look['font']) === $key)>{{ $name }}</option>@endforeach</select>
<span class="field-help">Common, easy-to-read fonts only. Nothing is downloaded from other websites.</span></div>
</div>

<div id="look-errors" class="notice error" role="alert" hidden></div>
<div class="card" style="margin-top:8px;background:var(--sky2)" aria-label="Preview">
<h3>Preview</h3><p>Body text looks like this. <a href="#look-form">Links look like this.</a></p>
<div class="actions"><span class="btn">Primary button</span><span class="btn soft">Soft button</span><span class="pill approved">✓ Paid</span><span class="pill pending">⏳ Waiting</span><span class="pill rejected">✕ Refused</span></div>
<p class="tiny">Success, waiting and problem labels keep their own colours and symbols whatever you choose.</p>
</div>

<div class="actions" style="margin-top:14px">
<button class="btn">Save for me</button>
@if($canEditShop)<button class="btn light" formaction="{{ route('ra.appearance.shop') }}">Save as shop default</button>@endif
</div>
<p class="tiny">“Save for me” changes only your screens, on any device you sign in on.@if($canEditShop) “Save as shop default” changes it for staff who haven’t picked their own.@endif</p>
</form>

<div class="card"><h2>Reset</h2><div class="actions">
@if($hasMine)<form method="POST" action="{{ route('ra.appearance.mine.reset') }}">@csrf<button class="btn light">Reset mine to {{ $hasShop ? 'the shop default' : 'standard' }}</button></form>@endif
@if($canEditShop && $hasShop)<form method="POST" action="{{ route('ra.appearance.shop.reset') }}" onsubmit="return confirm('Reset the shop default for everyone who uses it?')">@csrf<button class="btn danger">Reset shop default to standard</button></form>@endif
@if(!$hasMine && !($canEditShop && $hasShop))<p class="muted">Nothing to reset.</p>@endif
</div></div>

@if($owner)
<form method="POST" action="{{ route('ra.appearance.editors') }}" class="card">@csrf
<h2>Who can change the shop default</h2><p class="muted">You always can. Tick staff you trust to change it too. Everyone can still choose their own look.</p>
@forelse($staff as $s)<div class="check-row"><input type="checkbox" name="editors[]" value="{{ $s->id }}" id="ed-{{ $s->id }}" @checked($editors->has($s->id))><label for="ed-{{ $s->id }}" style="margin:0;font-weight:600">{{ $s->name }} <span class="muted">· {{ ucwords(str_replace('_', ' ', $s->ra_role)) }}</span></label></div>
@empty<p class="muted">No other staff yet.</p>@endforelse
@if($staff->isNotEmpty())<p><button class="btn light">Save</button></p>@endif
</form>
@endif

<script>
(() => {
  const form = document.getElementById('look-form'), style = document.getElementById('ra-look'), errBox = document.getElementById('look-errors');
  const token = form.querySelector('input[name=_token]').value;
  const textField = form.querySelector('[data-text-field]');
  let timer;
  const syncPickers = () => form.querySelectorAll('input[type=color]').forEach(p => { const t = document.getElementById('c-' + p.dataset.pair); if (/^#[0-9a-f]{6}$/i.test(t.value)) p.value = t.value.toLowerCase(); });
  const fill = look => { Object.entries(look.colours || look).forEach(([k, v]) => { const f = document.getElementById('c-' + k); if (f) f.value = v; }); if (look.font) form.font.value = look.font; syncPickers(); };
  const preview = () => { clearTimeout(timer); timer = setTimeout(async () => {
    textField.readOnly = form.querySelector('#tm-auto').checked;
    const r = await fetch(@json(route('ra.appearance.preview')), { method: 'POST', headers: { 'X-CSRF-TOKEN': token, 'Accept': 'application/json' }, body: new FormData(form) });
    if (!r.ok) return;
    const d = await r.json(); const errs = Object.values(d.errors || {});
    errBox.hidden = !errs.length; errBox.textContent = errs.length ? '⚠ ' + errs.join(' ') : '';
    if (d.look && form.querySelector('#tm-auto').checked) textField.value = d.look.colours.text;
    if (style && !errs.length) style.textContent = d.css;
  }, 200); };
  form.querySelectorAll('input[type=color]').forEach(p => p.addEventListener('input', () => { document.getElementById('c-' + p.dataset.pair).value = p.value; preview(); }));
  form.addEventListener('input', e => { if (e.target.type !== 'color') { syncPickers(); preview(); } });
  form.addEventListener('change', preview);
  form.querySelectorAll('[data-preset]').forEach(b => b.addEventListener('click', () => { fill(JSON.parse(b.dataset.preset)); form.querySelector('#tm-manual').checked = true; preview(); }));
  const logo = document.getElementById('match-logo');
  if (logo) logo.addEventListener('click', async () => {
    const note = document.getElementById('logo-note');
    const r = await fetch(@json(route('ra.appearance.logo')), { headers: { 'Accept': 'application/json' } });
    const d = await r.json();
    if (!r.ok) { note.textContent = d.message; return; }
    fill(d.look); form.querySelector('#tm-auto').checked = true; preview();
    note.textContent = 'Suggested from your logo. Check the preview, then save if you like it.';
  });
  textField.readOnly = form.querySelector('#tm-auto').checked;
})();
</script>
@endsection
