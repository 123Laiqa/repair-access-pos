@extends('ra.layout')
@section('title', 'Plugins')
@section('topbar', 'Plugins')
@section('content')
<style>
.pl-top{position:sticky;top:0;z-index:5;background:var(--bg,#f4f7fb);padding:10px 0 12px;margin-bottom:6px}
.pl-top input{width:100%;max-width:560px;font-size:16px;padding:12px 14px;border-radius:12px}
.pl-tabs{display:flex;gap:6px;flex-wrap:wrap;margin-top:10px}.pl-tabs button{border:1px solid #c9d6e3;background:#fff;color:#102641;border-radius:999px;padding:7px 14px;font-weight:700;font-size:13px;cursor:pointer}
.pl-tabs button[aria-pressed="true"]{background:#102641;border-color:#102641;color:#fff}
.pl-group h2{margin:20px 0 10px;font-size:15px}.pl-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(min(270px,100%),1fr));gap:12px}
.pl-card{border:1px solid var(--stroke,#d6e0ea);border-radius:14px;background:#fff;padding:14px;display:flex;flex-direction:column;gap:8px;color:inherit;text-decoration:none}
.pl-group[hidden],.pl-card[hidden]{display:none!important}
.pl-head{display:flex;gap:10px;align-items:flex-start}.pl-head h3{margin:0;font-size:15px;flex:1;line-height:1.3;align-self:center}
.pl-icon{flex:0 0 36px;height:36px;border-radius:10px;background:#e8f0fb;color:#12568d;display:grid;place-items:center;font-weight:800;font-size:15px}
.pl-card p{margin:0;font-size:13.5px;color:#33475b;line-height:1.45}.pl-card .pl-note{color:#7a5410;font-weight:600;font-size:12.5px}
.pl-foot{margin-top:auto;display:flex;gap:8px;align-items:center;justify-content:space-between;flex-wrap:wrap}.pl-foot details{font-size:13px;flex:1 1 auto}.pl-foot summary{cursor:pointer;color:#1668c0;font-weight:700}
.pl-foot details[open]{flex-basis:100%}.pl-foot details p{margin-top:6px}
.pl-switch{border:0;background:none;padding:6px 0;cursor:pointer;display:block}.pl-switch span{display:block;width:44px;height:26px;border-radius:13px;background:#8b98a6;position:relative}
.pl-switch span:after{content:"";position:absolute;top:3px;left:3px;width:20px;height:20px;border-radius:50%;background:#fff}.pl-switch[aria-checked="true"] span{background:#1a8a5e}.pl-switch[aria-checked="true"] span:after{left:21px}
.pl-switch:focus-visible{outline:3px solid #1668c0;outline-offset:2px;border-radius:12px}.pl-card form{margin:0}
.pl-tag{font-size:12px;font-weight:700;color:#4c5e6b;background:#eef2f6;border-radius:8px;padding:3px 8px;white-space:nowrap}
a.pl-card{flex-direction:row;align-items:center;font-weight:600}a.pl-card:hover,a.pl-card:focus-visible{border-color:#12568d}
.pl-setup{border:1px solid var(--stroke,#d6e0ea);border-radius:12px;background:#fff;padding:12px 14px;margin:12px 0}.pl-setup>summary{cursor:pointer;font-weight:700}.pl-setup form{margin:0}
.pl-row{display:flex;gap:10px;flex-wrap:wrap;align-items:center;margin-top:10px}
</style>
<h1>Plugins</h1>
<p class="sub">Switch features on, connect your apps and open any setting.@if(\App\Services\RaShopLayouts::canChoose(auth()->user())) <a href="{{ route('ra.layouts') }}">Change POS layout</a>@endif</p>
@if($errors->any())<div class="notice error" role="alert">{{ $errors->first() }}</div>@endif
<div class="pl-top">
<label for="pl-q" class="sr-only">Search plugins and settings</label>
<input id="pl-q" type="search" placeholder="Search, e.g. gift cards, card reader, staff" autocomplete="off">
<div class="pl-tabs" role="group" aria-label="Show">
@foreach(['all' => 'All features', 'on' => 'On', 'off' => 'Off', 'apps' => 'Connect apps', 'pages' => 'Pages and settings'] as $k => $l)
<button type="button" data-pl-tab="{{ $k }}" aria-pressed="{{ $k === 'all' ? 'true' : 'false' }}">{{ $l }}</button>
@endforeach
</div></div>
<div id="pl-groups">
@foreach($cards as $group => $items)
<section class="pl-group" data-pl-group><h2>{{ $group }}</h2><div class="pl-grid">
@foreach($items as $c)
<article class="pl-card" id="pl-{{ $c['key'] }}" data-pl="feature" data-name="{{ mb_strtolower($c['name']) }}" data-status="{{ $c['status'] }}" data-text="{{ mb_strtolower($group.' '.$c['name'].' '.$c['short'].' '.$c['more']) }}">
<div class="pl-head"><span class="pl-icon" aria-hidden="true">{{ mb_strtoupper(mb_substr($c['name'], 0, 1)) }}</span><h3>{{ $c['name'] }}</h3>
@if($c['entitled'])
<form method="POST" action="{{ route('ra.features.preference', $c['key']) }}">@csrf<input type="hidden" name="enabled" value="{{ $c['preferred'] ? '0' : '1' }}">
<button class="pl-switch" type="submit" role="switch" aria-checked="{{ $c['preferred'] ? 'true' : 'false' }}" aria-label="{{ $c['name'] }}"><span></span></button></form>
@endif
</div>
<p>{{ $c['short'] }}</p>
@if($c['note'])<p class="pl-note">{{ $c['note'] }}</p>@endif
@if($c['more'] || $c['connection'] || $c['settings'])
<div class="pl-foot">
@if($c['more'] || $c['connection'])<details><summary>More<span class="sr-only"> about {{ $c['name'] }}</span></summary>@if($c['more'])<p>{{ $c['more'] }}</p>@endif @if($c['connection'])<p>{{ $c['connection']['label'] }}.</p>@endif</details>@endif
@if($c['settings'])<a class="btn light small" href="{{ $c['settings'] }}">{{ $c['connection'] && !$c['connection']['connected'] ? 'Connect' : 'Set up' }}<span class="sr-only"> {{ $c['name'] }}</span></a>@endif
</div>
@endif
</article>
@endforeach
</div></section>
@endforeach
@foreach($integrations as $group => $items)
<section class="pl-group" data-pl-group><h2>{{ $group }}</h2><div class="pl-grid">
@foreach(collect($items)->sortByDesc(fn ($i) => $i['url'] !== null) as $i)
<article class="pl-card" data-pl="app" data-name="{{ mb_strtolower($i['name']) }}" data-text="{{ mb_strtolower('connect app '.$group.' '.$i['name'].' '.$i['note']) }}">
<div class="pl-head"><span class="pl-icon" aria-hidden="true">{{ mb_strtoupper(mb_substr($i['name'], 0, 1)) }}</span><h3>{{ $i['name'] }}</h3>
@if($i['url'])<a class="btn small" href="{{ $i['url'] }}">Connect<span class="sr-only"> {{ $i['name'] }}</span></a>@else<span class="pl-tag">{{ \App\Support\RaIntegrationsDirectory::LABELS[$i['state']] }}</span>@endif
</div><p>{{ $i['note'] }}</p></article>
@endforeach
</div></section>
@endforeach
@foreach(collect($pages)->groupBy('group') as $group => $items)
<section class="pl-group" data-pl-group data-pl-pages><h2>{{ $group }}</h2><div class="pl-grid">
@foreach($items as $l)<a class="pl-card" href="{{ $l['href'] }}" data-pl="page" data-name="{{ mb_strtolower($l['text']) }}" data-text="{{ mb_strtolower('settings '.$group.' '.$l['text']) }}"><span class="pl-icon" aria-hidden="true">{{ mb_strtoupper(mb_substr($l['text'], 0, 1)) }}</span>{{ $l['text'] }}</a>@endforeach
</div></section>
@endforeach
</div>
<p id="pl-none" class="muted" role="status" hidden>Nothing matches that. Try another word.</p>
<div style="margin-top:26px">
@if($presetsOn)
<details class="pl-setup"><summary>Set up for what you sell</summary>
<p class="muted">Sets the Parts, Accessories and Device sales switches in one step. Stock, prices and past sales don't change.</p>
<div class="pl-row">@foreach(\App\Services\RaTradeLines::PRESETS as $pk => $pr)
<form method="post" action="{{ route('ra.features.trade_preset') }}">@csrf<input type="hidden" name="preset" value="{{ $pk }}"><button class="btn {{ $tradePreset === $pk ? '' : 'light' }} small" type="submit" @if($tradePreset === $pk) aria-current="true" @endif>{{ $pr['name'] }}</button></form>
@endforeach</div></details>
@endif
@if($hiddenMenu)
<details class="pl-setup" open><summary>Menu buttons you switched off</summary>
@foreach($hiddenMenu as $k => $label)
<form method="POST" action="{{ route('ra.menu.show') }}" class="pl-row">@csrf<input type="hidden" name="key" value="{{ $k }}"><span>{{ $label }}</span><button class="btn light small" type="submit">Show in menu</button></form>
@endforeach</details>
@endif
@if($style !== null)
<details class="pl-setup"><summary>Sidebar size</summary>
<p class="muted">{{ $style === 'full' ? 'Your shop uses the full sidebar, with every page listed.' : 'Your shop uses the short sidebar.' }} You can switch at any time.</p>
<form method="POST" action="{{ route('ra.starter.style') }}" class="pl-row">@csrf<input type="hidden" name="starter" value="{{ $style === 'full' ? 1 : 0 }}"><button class="btn light small" type="submit">{{ $style === 'full' ? 'Use the starter sidebar' : 'Use the full sidebar' }}</button></form></details>
@endif
@if($aiFeatureChat)<p><a class="btn light small" href="{{ route('ra.ai-feature-chat.index') }}">Open POS AI chat</a></p>@endif
</div>
<script>
(() => {
  // Search and tabs only show and hide cards. They come back as they were after a switch reloads the page.
  const q = document.getElementById('pl-q'), tabs = [...document.querySelectorAll('[data-pl-tab]')], key = 'ra-plugins';
  const asked = new URLSearchParams(location.search).get('tab'), find = (new URLSearchParams(location.search).get('find') || '').slice(0, 80);
  let tab = 'all', kept = null;
  try { kept = JSON.parse(sessionStorage.getItem(key)); sessionStorage.removeItem(key); } catch (_) {}
  const box = document.getElementById('pl-groups'), order = [...box.children].map(g => [g, [...g.querySelectorAll('[data-pl]')]]);
  // Best name match first; the same order as before when nothing is typed.
  const score = (c, words) => { const n = c.dataset.name; return words.length && words.every(w => n.includes(w)) ? (n.startsWith(words[0]) ? 2 : 1) : 0; };
  const rank = words => order.map(([g, cs], i) => { const s = cs.map((c, j) => [c, c.hidden ? -1 : score(c, words), j]).sort((a, b) => b[1] - a[1] || a[2] - b[2]);
    const grid = cs[0].parentElement; s.forEach(x => grid.appendChild(x[0])); return [g, s[0][1], i]; }).sort((a, b) => b[1] - a[1] || a[2] - b[2]).forEach(x => box.appendChild(x[0]));
  // Related words too, e.g. "card machine" words find Card terminals. An exact word is enough on its own.
  const has = (t, w) => t.includes(w) || (window.RaFind?.related(w) || []).some(x => window.RaFind.like(t, x));
  const apply = () => {
    const words = q.value.trim().toLowerCase().split(/\s+/).filter(Boolean); let any = false;
    document.querySelectorAll('[data-pl-group]').forEach(g => {
      let shown = false;
      g.querySelectorAll('[data-pl]').forEach(c => {
        const t = c.dataset.pl;
        // On "All features", a search also looks through apps and settings pages.
        const inTab = tab === 'all' ? t === 'feature' || words.length > 0 : tab === 'apps' ? t === 'app' : tab === 'pages' ? t === 'page' : t === 'feature' && c.dataset.status === tab;
        const show = inTab && words.every(w => has(c.dataset.text, w));
        c.hidden = !show; shown = shown || show;
      });
      g.hidden = !shown; any = any || shown;
    });
    rank(words);
    document.getElementById('pl-none').hidden = any;
    tabs.forEach(b => b.setAttribute('aria-pressed', b.dataset.plTab === tab ? 'true' : 'false'));
  };
  if (kept) { tab = kept.tab; q.value = kept.q; } else { if (tabs.some(b => b.dataset.plTab === asked)) tab = asked; if (find) q.value = find; }
  q.addEventListener('focus', () => window.RaFind?.load?.());
  document.addEventListener('ra-find-ready', apply);
  q.addEventListener('input', apply);
  tabs.forEach(b => b.addEventListener('click', () => { tab = b.dataset.plTab; apply(); }));
  document.querySelectorAll('.pl-switch').forEach(b => b.closest('form').addEventListener('submit', () => { try { sessionStorage.setItem(key, JSON.stringify({tab, q: q.value, y: window.scrollY})); } catch (_) {} }));
  apply();
  if (kept) window.scrollTo(0, kept.y);
})();
</script>
@endsection
