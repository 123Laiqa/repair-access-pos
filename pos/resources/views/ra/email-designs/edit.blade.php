@extends('ra.layout')
@section('title', $template['name'].' email')
@section('topbar', 'Customer emails')
@section('content')
@php $custom = $setting['color'] !== null; $current = $setting['color'] ?? $brand; @endphp
<style>.ed-wrap{display:grid;grid-template-columns:minmax(280px,380px) 1fr;gap:18px;align-items:start}@media(max-width:900px){.ed-wrap{grid-template-columns:1fr}}
.ed-designs{display:grid;grid-template-columns:repeat(2,1fr);gap:8px}.ed-design{border:2px solid #d6e0ea;border-radius:12px;padding:6px;cursor:pointer;display:flex;flex-direction:column;gap:4px;background:#fff}
.ed-design:has(input:checked){border-color:#1668c0;box-shadow:0 0 0 3px #1668c033}.ed-design img{width:100%;height:120px;object-fit:cover;object-position:top;border-radius:8px;background:#eef2f6}
.ed-design input{position:absolute;opacity:0}.ed-swatches{display:flex;gap:6px;flex-wrap:wrap;margin:6px 0}.ed-swatch{width:28px;height:28px;border-radius:50%;border:2px solid #fff;box-shadow:0 0 0 1px #0003;cursor:pointer}
.ed-frame{background:#eef2f6;border-radius:14px;padding:12px;display:flex;flex-direction:column;align-items:center;gap:8px}.ed-frame iframe{border:0;background:#fff;width:600px;max-width:100%;height:900px;border-radius:8px;transition:width .2s}
.ed-frame.mobile iframe{width:375px}
.ed-thumb{display:block;position:relative;width:100%;height:150px;overflow:hidden;border-radius:6px;background:#fff;pointer-events:none}.ed-thumb iframe{position:absolute;left:0;top:0;width:640px;height:900px;border:0;transform:scale(.3);transform-origin:0 0}.ed-toggle{display:flex;gap:6px}</style>
<div class="pagehead"><div><span class="eyebrow"><a href="{{ route('ra.email-designs.index') }}">Customer emails</a></span><h1>{{ $template['name'] }}</h1>
<p class="sub">Subject: {{ $template['subject'] }}</p></div></div>
@if($errors->any())<div class="notice error" role="alert">{{ $errors->first() }}</div>@endif
@if($template['marketing'])<div class="notice" role="note">Marketing email: it is only sent to customers who agreed to marketing, and always has an unsubscribe link.</div>@endif
<div class="ed-wrap">
<form method="POST" action="{{ route('ra.email-designs.save', $key) }}" class="card" id="ed-form">@csrf
<h2>Design</h2>
<div class="ed-designs" role="radiogroup" aria-label="Design">
@foreach($designs as $dk => $dn)
<label class="ed-design"><input type="radio" name="design" value="{{ $dk }}" @checked($setting['design'] === $dk)>
{{-- The preview is an HTML page, so it shows in a small scaled frame (an <img> of it never loaded). --}}
<span class="ed-thumb" aria-hidden="true"><iframe title="" tabindex="-1" sandbox="allow-same-origin" loading="lazy" src="{{ route('ra.email-designs.preview', $key) }}?design={{ $dk }}"></iframe></span><b>{{ $dn }}</b></label>
@endforeach
</div>
<h2 style="margin-top:16px">Colour</h2>
<label style="display:flex;gap:8px;align-items:center"><input type="radio" name="color_mode" value="brand" @checked(!$custom)> Use my brand colour <span class="ed-swatch" style="display:inline-block;background:{{ $brand }};width:18px;height:18px"></span></label>
<label style="display:flex;gap:8px;align-items:center"><input type="radio" name="color_mode" value="custom" @checked($custom)> Custom colour</label>
<div class="ed-swatches">@foreach($swatches as $sw)<button type="button" class="ed-swatch" style="background:{{ $sw }}" data-swatch="{{ $sw }}" aria-label="Use {{ $sw }}"></button>@endforeach</div>
<div style="display:flex;gap:8px;align-items:center"><input type="color" id="ed-picker" value="{{ $current }}" aria-label="Pick a colour"><input id="ed-color" name="color" value="{{ $custom ? $current : '' }}" placeholder="{{ $brand }}" maxlength="7" style="width:110px"></div>
<label style="display:flex;gap:8px;align-items:center;margin-top:14px"><input type="hidden" name="enabled" value="0"><input type="checkbox" name="enabled" value="1" @checked($setting['enabled'])> Send this email</label>
<div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:14px"><button class="btn primary" type="submit">Save</button><a class="btn light" href="{{ route('ra.email-designs.index') }}">Cancel</a></div>
</form>
<div>
<div class="ed-frame" id="ed-frame">
<div class="ed-toggle"><button type="button" class="btn small" data-view="desktop" aria-pressed="true">Desktop</button><button type="button" class="btn small light" data-view="mobile" aria-pressed="false">Mobile</button></div>
<iframe id="ed-preview" title="Email preview" src="{{ route('ra.email-designs.preview', $key) }}?design={{ $setting['design'] }}&color={{ urlencode($current) }}" sandbox="allow-same-origin"></iframe>
</div>
<div class="card" style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">
<form method="POST" action="{{ route('ra.email-designs.test', $key) }}" id="ed-test">@csrf<input type="hidden" name="design" value="{{ $setting['design'] }}"><input type="hidden" name="color" value="{{ $current }}">
<button class="btn light" type="submit">Send a test email to {{ auth()->user()->email }}</button></form>
<form method="POST" action="{{ route('ra.email-designs.reset', $key) }}">@csrf<button class="btn light" type="submit">Reset this email to default</button></form>
</div>
</div>
</div>
<script>
(() => {
  const f = document.getElementById('ed-form'), frame = document.getElementById('ed-preview'), box = document.getElementById('ed-frame');
  const picker = document.getElementById('ed-picker'), color = document.getElementById('ed-color'), test = document.getElementById('ed-test');
  const base = @json(route('ra.email-designs.preview', $key)), brand = @json($brand);
  const current = () => {
    const design = (f.querySelector('input[name=design]:checked') || {}).value || 'classic';
    const custom = f.querySelector('input[name=color_mode]:checked').value === 'custom';
    const c = custom && /^#[0-9a-fA-F]{6}$/.test(color.value) ? color.value : brand;
    return {design, c};
  };
  let t;
  const refresh = () => { clearTimeout(t); t = setTimeout(() => { const {design, c} = current();
    frame.src = base + '?design=' + encodeURIComponent(design) + '&color=' + encodeURIComponent(c);
    test.design.value = design; test.color.value = c; }, 150); };
  const custom = () => { f.querySelector('input[name=color_mode][value=custom]').checked = true; };
  f.addEventListener('change', refresh);
  picker.addEventListener('input', () => { color.value = picker.value.toUpperCase(); custom(); refresh(); });
  color.addEventListener('input', () => { if (/^#[0-9a-fA-F]{6}$/.test(color.value)) picker.value = color.value; custom(); refresh(); });
  document.querySelectorAll('[data-swatch]').forEach(b => b.addEventListener('click', () => { color.value = b.dataset.swatch; picker.value = b.dataset.swatch; custom(); refresh(); }));
  document.querySelectorAll('[data-view]').forEach(b => b.addEventListener('click', () => {
    box.classList.toggle('mobile', b.dataset.view === 'mobile');
    document.querySelectorAll('[data-view]').forEach(o => { const on = o === b; o.setAttribute('aria-pressed', on); o.classList.toggle('light', !on); });
  }));
})();
</script>
@endsection
