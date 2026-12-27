{{-- Video maker: five steps, one thing on each screen (design approved 24 Dec 2026). --}}
@include('ra.videos._head', ['title' => 'Make a video'])
<style>
.top{position:relative;z-index:30;display:grid;grid-template-columns:1fr auto 1fr;align-items:center;padding:18px max(24px,3vw);padding-top:max(18px,env(safe-area-inset-top))}.top button,.top a{border:0;background:none;color:inherit;font-weight:600;font-size:16px;min-height:44px;padding:0 8px;text-decoration:none;display:inline-flex;align-items:center;gap:8px}.top svg{width:20px;height:20px}.top a{justify-self:end}.bars{display:flex;gap:8px;list-style:none;margin:0;padding:0}.bars li{width:38px;height:5px;border-radius:9px;background:#dfe3ea}.bars .on{background:#1b6fdb}.x{display:none}
.dark{color:#fff}.dark .bars li{background:#ffffff66}.dark .bars .on{background:#fff}
main{max-width:940px;margin:0 auto;padding:14px 24px 48px}h1{font-size:clamp(28px,4.4vw,42px);line-height:1.12;letter-spacing:-.02em}h1:focus{outline:0}
.row{display:flex;align-items:center;justify-content:space-between;gap:12px}.filter{border:1.5px solid #c9d0dd;background:#fff;border-radius:99px;min-height:44px;padding:0 18px;font-weight:600;display:inline-flex;gap:8px;align-items:center}.filter svg{width:19px}
.tabs{display:flex;gap:28px;margin:16px 0 20px;overflow-x:auto}.tabs button{border:0;border-bottom:3px solid transparent;background:none;padding:8px 0;min-height:44px;color:#5a6376;white-space:nowrap}.tabs [aria-selected=true]{color:#111827;font-weight:700;border-color:#1b6fdb}
.cards{display:grid;grid-template-columns:repeat(4,1fr);gap:26px}.card{border:0;background:none;padding:0;text-align:left;display:block}.card img,.card video{display:block;width:100%;aspect-ratio:391/612;object-fit:cover;border-radius:22px;background:#e6eaf1;box-shadow:0 8px 22px #1118271f}.card:disabled{cursor:default}.card:disabled img{opacity:.45}.card b{display:block;margin:12px 2px 4px;font-size:18px}.card span{display:flex;justify-content:space-between;margin:0 2px;color:#5a6376}.card strong{color:#111827;margin-left:auto}.star{color:#eaa200;margin-right:4px}
.two{display:grid;grid-template-columns:300px 1fr;gap:clamp(32px,8vw,92px);align-items:center;max-width:800px;margin:0 auto}.screen{position:relative;border-radius:26px;overflow:hidden;box-shadow:0 12px 30px #11182724;aspect-ratio:9/16;background:#e6eaf1}.screen canvas,.screen video{display:block;width:100%;height:100%;object-fit:cover}.play{position:absolute;left:50%;top:62%;translate:-50% -50%;width:76px;height:76px;border:0;border-radius:50%;background:#fffffff2;display:grid;place-items:center}.play svg{width:32px;margin-left:5px}
.about{color:#5a6376;font-size:19px;margin:14px 0 26px}.pay{font-weight:700;margin-bottom:26px}.acts{display:flex;flex-direction:column;align-items:flex-start;gap:10px}.acts .main{min-width:270px}.acts .link{padding-left:0}
.mid{text-align:center;max-width:620px;margin:0 auto}.qr{width:260px;height:260px;margin:26px auto;border:1.5px solid #dfe3ea;border-radius:26px;padding:22px;display:grid;place-items:center}.qr svg{width:100%;height:100%;display:block}.mid b{display:block;margin-bottom:14px}
.parts{list-style:none;margin:30px 0;padding:0;display:grid;gap:18px}.parts li{border-left:7px solid #f5b301;border-radius:4px;padding-left:18px}.parts li:nth-child(2){border-color:#1b6fdb}.parts li:nth-child(3){border-color:#111827}.parts b,.parts span{display:block}.parts span{color:#5a6376;font-size:15px}
.rows{margin:24px 0}.rows p{display:flex;justify-content:space-between;padding:14px 0;border-bottom:1.5px solid #e4e8ef;font-weight:600}.rows p:last-child{border:0}
.stars{display:flex;justify-content:center;gap:4px;margin:16px 0 28px}.stars button{border:0;background:none;font-size:42px;line-height:1;width:54px;height:54px;color:#cfd5e0;padding:0}.stars .on{color:#eaa200}
dialog{border:0;border-radius:24px;padding:26px;width:min(400px,calc(100vw - 32px));box-shadow:0 24px 70px #11182755}dialog::backdrop{background:#0b132799}dialog h2{font-size:24px;margin-bottom:14px}dialog label{display:block;font-weight:600;margin-bottom:14px}dialog input:not([type=radio]){display:block;width:100%;margin-top:6px;border:1.5px solid #c9d0dd;border-radius:12px;padding:13px;font-weight:400;font-size:17px}.pick{display:flex!important;gap:12px;align-items:center;min-height:44px;margin:0!important}.pick input{width:20px;height:20px}dialog .main{width:100%;margin-top:10px}dialog .link{width:100%}
@media(max-width:760px){.top{padding-inline:14px}.t{position:absolute;width:1px;height:1px;overflow:hidden;clip-path:inset(50%)}.x{display:block}.bars li{width:34px}main{padding:8px 20px 36px}.cards{grid-template-columns:1fr 1fr;gap:22px 18px}.tabs{gap:22px}.two{grid-template-columns:1fr;gap:22px;text-align:center}.screen{width:min(58vw,240px);margin:0 auto}.s5 .screen{width:min(40vw,150px)}.acts{align-items:stretch}.acts .link{padding:12px}.about{margin:10px 0 18px}.pay{margin-bottom:18px}.parts{grid-template-columns:1fr 2fr 1fr;gap:8px;margin:18px 0}.parts li{border-left:0;border-top:7px solid #f5b301;padding:8px 0 0;border-radius:4px}.parts b{font-size:15px}.two>div>h1{margin-top:4px}}
</style></head><body>
<header class="top" id="top"><button type="button" id="back"><svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M13 3 6 10l7 7"/></svg><span class="t">Back</span></button>
<ol class="bars" id="bars" role="img" aria-label="Step 1 of 5"><li></li><li></li><li></li><li></li><li></li></ol>
<a href="{{ route('ra.pos') }}" id="close"><span class="t">Close</span><svg class="x" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><path d="m3 3 14 14M17 3 3 17"/></svg></a></header>
<main>
<section data-step="1"><div class="row"><h1 tabindex="-1">Choose a video</h1><button type="button" class="filter" id="filter"><svg viewBox="0 0 20 14" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><path d="M1 3h9M16 3h3M1 11h3M10 11h9"/><circle cx="13" cy="3" r="2.4"/><circle cx="7" cy="11" r="2.4"/></svg>Filter</button></div>
<div class="tabs" role="tablist" id="tabs"></div><div class="cards" id="cards"></div></section>

<section data-step="2" hidden><div class="two"><div class="screen"><canvas id="c2"></canvas><button type="button" class="play" id="play2" aria-label="Play the example"><svg viewBox="0 0 20 20" aria-hidden="true"><path fill="#111827" d="M3 2v16l15-8z"/></svg></button></div>
<div><h1 tabindex="-1" id="name"></h1><p class="about" id="about"></p><p class="pay">Free</p><div class="acts"><button type="button" class="main" id="use">Use this video</button></div></div></div></section>

<section data-step="3" hidden><div class="mid" id="desk"><h1 tabindex="-1">Film with your phone</h1><p class="about" style="margin:10px 0 0" id="point">Point your phone camera at this square.</p><div class="qr" id="qr"></div>
<b id="askline"></b><p class="soft" id="okline">Only film a customer who has said yes.</p><label class="link" style="display:inline-block;cursor:pointer">Or choose a video from this computer<input type="file" id="file" accept="video/*" style="position:absolute;opacity:0;width:1px;height:1px"></label></div>
<div class="cam" id="cam" hidden><video playsinline muted></video><div class="cam-top"><span id="ask"></span><b id="say"></b></div><div class="cam-low"><button type="button" class="rec-b" data-rec aria-label="Start filming"></button><span data-say role="status" id="tap"></span></div></div></section>

<section data-step="4" hidden><div class="two"><div class="screen"><canvas id="c4"></canvas><button type="button" class="play" id="play4" aria-label="Play your video"><svg viewBox="0 0 20 20" aria-hidden="true"><path fill="#111827" d="M3 2v16l15-8z"/></svg></button></div>
<div><h1 tabindex="-1">Here’s your video</h1><ul class="parts"><li><b>Start</b><span>3 seconds</span></li><li><b>Your clip</b><span id="cliplen"></span></li><li><b>Your logo</b><span>4 seconds</span></li></ul>
<div class="acts"><button type="button" class="main" id="good">Looks good</button><button type="button" class="link" id="change">Change something</button></div></div></div></section>

<section data-step="5" class="s5" hidden><div class="two"><div class="screen"><video id="final" playsinline controls></video></div>
<div><h1 tabindex="-1" id="h5">Where should it go?</h1><p class="about" id="how"></p><div class="rows" id="total"><p><span>Total</span><span>Free</span></p></div>
<div class="acts"><button type="button" class="main" id="share">Share it</button><button type="button" class="main" id="save">Save to this computer</button><button type="button" class="link" id="keep">Just save it</button>@if($store !== null)<button type="button" class="link" id="offer" hidden>Share with other shops</button><p id="offered" role="status" hidden>Thank you. It goes in the store when our team has checked it.</p>@endif<button type="button" class="link" id="del" style="color:#a11a1a" hidden>Delete this video</button></div></div></div></section>

<section data-step="6" hidden><div class="mid" style="padding-top:8vh"><h1 tabindex="-1">Saved in My videos</h1><p class="about">How was it to make?</p><div class="stars" id="stars">@for($i = 1; $i <= 5; $i++)<button type="button" aria-label="{{ $i }} {{ $i === 1 ? 'star' : 'stars' }}">&#9733;</button>@endfor</div><button type="button" class="main" id="more">Make another</button></div></section>
<p class="err mid" id="err" role="alert" style="margin-top:18px" hidden></p>
</main>

<dialog id="dfilter" aria-labelledby="df"><form method="dialog"><h2 id="df">Show first</h2>@foreach(['made' => 'Most used', 'stars' => 'Best rated', 'name' => 'A to Z'] as $k => $n)<label class="pick"><input type="radio" name="sort" value="{{ $k }}" @checked($k === 'made')>{{ $n }}</label>@endforeach<button class="main">Done</button></form></dialog>
<dialog id="dchange" aria-labelledby="dc"><form method="dialog"><h2 id="dc">Change something</h2><label>First words<input name="start" maxlength="40" required></label><label>Line at the bottom<input name="line" maxlength="34" required></label><label>Phone number<input name="phone" maxlength="20" inputmode="tel"></label><button class="main">Done</button><button type="button" class="link" id="refilm">Film it again</button></form></dialog>

@if($store !== null)<dialog id="doffer" aria-labelledby="dof"><form><h2 id="dof">Share it with other shops</h2><p>They get the clip without your name, logo or phone number, and put their own on it. Our team checks it first.</p><label>What is it?<input name="title" maxlength="80" required></label><label class="pick"><input type="checkbox" name="agreed" value="1" required style="width:20px;flex:none">Everyone in this video has agreed that other shops can use it</label><button class="main">Share it</button><button type="button" class="link" onclick="this.closest('dialog').close()">Not now</button></form></dialog>@endif
<script src="{{ asset('js/qrcode.js') }}"></script>
<script src="{{ asset('js/ra-videos.js') }}?v={{ @filemtime(public_path('js/ra-videos.js')) }}"></script>
@php
    $data = ['templates' => $templates, 'shop' => $shop, 'csrf' => csrf_token(), 'url' => route('ra.videos'), 'seconds' => (int) config('ra_videos.clip_seconds'),
        'store' => $store, 'mine' => $mine->map(fn ($m) => ['id' => $m->id, 'name' => config("ra_videos.templates.{$m->template}.name", 'Video'), 'on' => \Illuminate\Support\Carbon::parse($m->created_at)->format('j M')])->values()];
@endphp
<script>
(() => {
  const D = @json($data), $ = i => document.getElementById(i), phone = matchMedia('(pointer:coarse)').matches && innerWidth < 900 && !!(navigator.mediaDevices && window.MediaRecorder);
  let step = 1, tab = 'trending', sort = 'made', t = null, id = null, clip = null, media = null, player = null, cam = null, poll = null, made = null, text = {}, logo = null, busy = false, old = false;
  if (D.shop.logo) { const i = new Image(); i.onload = () => { logo = i; }; i.src = D.shop.logo; }
  const fail = m => { $('err').textContent = m || ''; $('err').hidden = !m; };
  const api = async (path, method = 'POST', body = null) => {
    let r; try { r = await fetch(D.url + path, {method, credentials: 'same-origin', headers: {Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': D.csrf}, body: body && JSON.stringify(body)}); } catch (e) { throw {say: 'No connection. Check your internet and try again.'}; }
    const j = await r.json().catch(() => ({})); if (!r.ok) throw {say: r.status === 419 ? 'This page is out of date. Refresh it and try again.' : (j.errors && Object.values(j.errors)[0][0]) || 'That did not work. Try again.'}; return j;
  };
  function quiet() { player && player.stop(); player = null; cam && cam.stop(); cam = null; clearInterval(poll); $('final').pause(); }
  function show(n) {
    quiet(); fail(''); step = n; document.querySelectorAll('[data-step]').forEach(s => { s.hidden = +s.dataset.step !== n; });
    $('top').classList.toggle('dark', n === 3 && phone); $('back').style.visibility = n === 1 || n === 6 ? 'hidden' : ''; $('bars').style.visibility = n === 6 ? 'hidden' : '';
    [...$('bars').children].forEach((b, i) => b.classList.toggle('on', i < n)); $('bars').setAttribute('aria-label', 'Step ' + Math.min(n, 5) + ' of 5'); scrollTo(0, 0);
    const h = document.querySelector('[data-step="' + n + '"] h1'); h && h.focus({preventScroll: true}); ({1: list, 2: see, 3: film, 4: check, 5: post})[n]?.();
  }
  const go = n => { history.pushState({n}, ''); show(n); };
  // The browser's own Back button moves one step. A step whose video is gone falls back to the first.
  addEventListener('popstate', e => { const n = (e.state && e.state.n) || 1; if (busy) { history.pushState({n: step}, ''); return; } show(n === 1 || (n <= 3 && t && !old) || (n === 4 && media) || (n === 5 && made) ? n : 1); });
  history.replaceState({n: 1}, '');
  addEventListener('beforeunload', e => { if (busy || (clip && !made)) e.preventDefault(); });
  $('back').onclick = () => !busy && history.back();

  // 1. Choose
  function list() {
    const tabs = [['trending', 'Trending'], ['customers', 'Customers'], ['repairs', 'Repairs'], ['tips', 'Tips']]; if (D.store) tabs.push(['store', 'From other shops']); if (D.mine.length) tabs.push(['mine', 'My videos']); if (tab === 'mine' && !D.mine.length) tab = 'trending';
    $('tabs').replaceChildren(...tabs.map(([k, n]) => { const b = document.createElement('button'); b.type = 'button'; b.role = 'tab'; b.textContent = n; b.setAttribute('aria-selected', k === tab); b.onclick = () => { tab = k; list(); }; return b; }));
    $('filter').style.visibility = tab === 'mine' || tab === 'store' ? 'hidden' : '';
    const card = (name, pic, low, price, pick) => { const b = document.createElement('button'), h = document.createElement('b'), s = document.createElement('span'); b.type = 'button'; b.className = 'card'; h.textContent = name; if (low) s.append(...low); if (price) { const p = document.createElement('strong'); p.textContent = price; s.append(p); } b.append(pic, h, s); pick ? b.onclick = pick : b.disabled = true; return b; };
    if (tab === 'mine') return $('cards').replaceChildren(...D.mine.map(m => { const v = document.createElement('video'); v.src = D.url + '/' + m.id + '/final#t=4'; v.preload = 'metadata'; v.muted = true; v.playsInline = true; return card(m.name, v, [m.on], '', () => mine(m)); }));
    if (tab === 'store') return D.store.length ? $('cards').replaceChildren(...D.store.map(s => { const v = document.createElement('video'); v.src = D.url + '/store/' + s.id + '#t=1'; v.preload = 'metadata'; v.muted = true; v.playsInline = true; return card(s.title, v, [s.mine ? (s.waiting ? 'Yours, waiting to be checked' : 'Yours') : (s.uses ? 'Used ' + s.uses + (s.uses === 1 ? ' time' : ' times') : 'New')], s.mine ? '' : 'Free for now', () => s.mine ? takeDown(s) : borrow(s)); }))
      : $('cards').replaceChildren(Object.assign(document.createElement('p'), {textContent: 'No shared videos yet. Make one, then press Share with other shops.', style: 'grid-column:1/-1'}));
    const by = {made: (a, b) => b.made - a.made, stars: (a, b) => (b.stars || 0) - (a.stars || 0), name: (a, b) => a.name.localeCompare(b.name)}[sort];
    $('cards').replaceChildren(...D.templates.filter(x => tab === 'trending' || x.group === tab).sort((a, b) => a.soon - b.soon || by(a, b)).map(x => { const i = new Image(); i.src = x.image; i.alt = ''; const st = document.createElement('i'); st.className = 'star'; st.style.fontStyle = 'normal'; st.textContent = '★'; return card(x.name, i, x.stars ? [Object.assign(document.createElement('em'), {style: 'font-style:normal'}), ...[st, x.stars.toFixed(1)]].slice(1) : null, x.soon ? 'Coming soon' : 'Free', x.soon ? null : () => { t = x; old = false; reset(); go(2); }); }));
  }
  // One click: another shop's clip opens with this shop's own logo, name and phone number on it.
  let from = 0;
  async function borrow(s) {
    if (busy) return; busy = true; fail('');
    try { const x = D.templates.find(x => x.key === s.template && !x.soon); if (!x) throw {}; const r = await fetch(D.url + '/store/' + s.id, {credentials: 'same-origin'}); if (!r.ok) throw {}; const b = await r.blob(); t = x; old = false; reset(); from = s.id; const m = await RaVideo.open(b); clip = b; media = m; busy = false; go(4); }
    catch (e) { busy = false; from = 0; fail(e.say || 'That video did not open. Try another one.'); }
  }
  async function takeDown(s) { if (!confirm('Take this out of the store? Shops that already made a copy keep it.')) return; fail(''); try { await api('/store/' + s.id, 'DELETE'); } catch (e) { return fail(e.say); } D.store = D.store.filter(x => x.id !== s.id); list(); }
  function reset() { from = 0; media && media.close(); media = clip = made = id = null; text = {start: t.start, line: t.line, phone: D.shop.phone}; }
  $('filter').onclick = () => $('dfilter').showModal();
  $('dfilter').addEventListener('close', () => { sort = $('dfilter').querySelector(':checked').value; list(); });

  // 2. See it first: the same start and end every shop gets, with this shop's own name and number.
  let sample = null;
  async function see() { const x = t; $('name').textContent = x.name; $('about').textContent = x.about; $('play2').hidden = false; try { sample = await RaVideo.open(x.image); if (t === x && step === 2) RaVideo.still($('c2'), sample, D.shop, text, logo); } catch (e) {} }
  async function play(canvas, m, button) { if (player || !m) return; button.hidden = true; fail(''); const p = player = RaVideo.show(canvas, m, D.shop, text, {seconds: D.seconds, logo}); try { await p.promise; } catch (e) { fail(e.say); } if (player === p) player = null; button.hidden = false; if (step === 2 || step === 4) RaVideo.still(canvas, m, D.shop, text, logo); }
  $('play2').onclick = () => play($('c2'), sample, $('play2')); $('play4').onclick = () => play($('c4'), media, $('play4'));
  ['c2', 'c4'].forEach(c => $(c).onclick = () => player && player.stop());
  $('use').onclick = () => go(3);

  // 3. Film: with this phone's camera, or by showing a square for the phone to open.
  async function film() {
    const ask = t.ask, say = t.say; $('ask').textContent = ask; $('say').textContent = say; $('tap').textContent = t.person ? 'Customer OK with filming? Tap to start.' : 'Tap to start.'; $('askline').textContent = t.group === 'customers' ? 'Then ' + ask.toLowerCase() + ': “' + say + '”' : ask + ': ' + say.toLowerCase(); $('okline').hidden = t.group !== 'customers';
    $('desk').hidden = phone; $('cam').hidden = !phone;
    if (phone) { const c = cam = RaVideo.camera($('cam'), D.seconds); try { const b = await c.clip; cam = null; await got(b); } catch (e) { if (cam !== c && cam) return; c.stop(); cam = null; $('cam').hidden = true; $('desk').hidden = false; $('top').classList.remove('dark'); $('point').textContent = 'Choose a video from this phone instead.'; $('qr').hidden = true; fail(e.say); } return; }
    square();
  }
  async function square() {
    clearInterval(poll); $('point').textContent = 'Point your phone camera at this square.'; $('qr').hidden = false; $('qr').textContent = '';
    try { const j = id ? await api('/' + id + '/link') : await api('', 'POST', {template: t.key}); id = j.id; if (step !== 3) return; const q = qrcode(0, 'M'); q.addData(j.film); q.make(); $('qr').innerHTML = q.createSvgTag({scalable: true, margin: 0}); } catch (e) { return fail(e.say); }
    poll = setInterval(async () => {
      let s; try { s = await api('/' + id, 'GET'); } catch (e) { return; } if (step !== 3 || !poll) return;
      if (s.clip) { clearInterval(poll); poll = null; $('point').textContent = 'Your clip is here. Opening it.'; try { const r = await fetch(D.url + '/' + id + '/clip', {credentials: 'same-origin'}); if (!r.ok) throw {}; await got(await r.blob()); } catch (e) { fail(e.say || 'The clip did not open. Film it again.'); square(); } }
      else if (s.expired) { clearInterval(poll); poll = null; const b = document.createElement('button'); b.type = 'button'; b.className = 'main'; b.textContent = 'Show a new square'; b.onclick = square; $('qr').replaceChildren(b); $('point').textContent = 'This square has run out.'; }
      else if (s.opened) $('point').textContent = 'Your phone is ready. Press the red button on it.';
    }, 2500);
  }
  async function got(b) { const m = await RaVideo.open(b); media && media.close(); clip = b; media = m; made = null; if (step === 3) go(4); }
  $('file').onchange = async e => { const f = e.target.files[0]; e.target.value = ''; if (!f) return; fail(''); try { await got(f); } catch (x) { fail(x.say); } };

  // 4. Check
  function check() { const v = media.vid, n = isFinite(v.duration) ? Math.min(D.seconds, Math.max(1, Math.round(v.duration))) : D.seconds; $('cliplen').textContent = n + ' seconds'; $('play4').hidden = false; RaVideo.still($('c4'), media, D.shop, text, logo); }
  $('change').onclick = () => { if (busy) return; player && player.stop(); const f = $('dchange').querySelector('form'); ['start', 'line', 'phone'].forEach(k => { f[k].value = text[k]; }); $('dchange').showModal(); };
  $('dchange').addEventListener('close', () => { const f = $('dchange').querySelector('form'), n = {start: f.start.value.trim() || text.start, line: f.line.value.trim() || text.line, phone: f.phone.value.trim()}; if (['start', 'line', 'phone'].some(k => n[k] !== text[k])) made = null; text = n; if (step === 4) RaVideo.still($('c4'), media, D.shop, text, logo); });
  $('refilm').onclick = () => { $('dchange').close(); history.back(); };
  $('good').onclick = async () => {
    if (busy) return; if (made) return go(5); player && player.stop(); await 0; busy = true; fail(''); const b = $('good'); b.disabled = true; $('change').hidden = $('play4').hidden = true;
    try {
      const p = player = RaVideo.show($('c4'), media, D.shop, text, {seconds: D.seconds, logo, record: true, onTime: x => { b.textContent = 'Making it… ' + Math.round(x * 90) + '%'; }});
      const file = await p.promise; player = null; if (!file) throw {say: 'It stopped before it was finished. Try again.'};
      if (!id) id = (await api('', 'POST', {template: t.key})).id;
      await RaVideo.send(D.url + '/' + id + '/final', D.csrf, file, x => { b.textContent = 'Saving it… ' + Math.round(90 + x * 10) + '%'; });
      made = file; D.mine = D.mine.filter(m => m.id !== id); D.mine.unshift({id, name: t.name, on: 'Today'}); busy = false; if (from) { const s = D.store.find(x => x.id === from); api('/store/' + from + '/used', 'POST', {video: id}).then(() => { if (s) s.uses++; }).catch(() => {}); } go(5);
    } catch (e) { fail(e.say || 'The video could not be made. Try again.'); RaVideo.still($('c4'), media, D.shop, text, logo); }
    player = null; busy = false; b.disabled = false; b.textContent = 'Looks good'; $('change').hidden = $('play4').hidden = false;
  };

  // 5. Post: the phone's own share sheet reaches TikTok, Instagram and Facebook without connecting any account here.
  let link = null; const offered = {};
  if ($('offer')) {
    $('offer').onclick = () => { const f = $('doffer').querySelector('form'); f.reset(); f.title.value = t ? t.name : ''; $('doffer').showModal(); };
    $('doffer').querySelector('form').onsubmit = async e => {
      e.preventDefault(); const f = e.target, b = f.querySelector('.main'); if (busy) return; busy = true; b.disabled = true; fail('');
      try { await RaVideo.send(D.url + '/' + id + '/offer', D.csrf, clip, x => { b.textContent = 'Sending… ' + Math.round(x * 100) + '%'; }, {title: f.title.value.trim(), agreed: 1}); offered[id] = 1; $('offer').hidden = true; $('offered').hidden = false; } catch (x) { fail(x.say || 'It could not be sent. Try again.'); }
      busy = false; b.disabled = false; b.textContent = 'Share it'; $('doffer').close();
    };
  }
  const file = () => new File([made], ((t && t.key) || 'video') + '.' + (made.type.includes('webm') ? 'webm' : 'mp4'), {type: made.type});
  function post() {
    link && URL.revokeObjectURL(link); $('final').src = link = URL.createObjectURL(made); const can = !!(navigator.canShare && navigator.canShare({files: [file()]})) && matchMedia('(pointer:coarse)').matches;
    $('share').hidden = !can; $('save').hidden = can; $('del').hidden = !old; if ($('offer')) $('offer').hidden = old || !!from || !clip || !id || !!offered[id]; if ($('offered')) $('offered').hidden = !offered[id]; $('keep').hidden = old; $('total').hidden = old;
    $('how').textContent = can ? 'Press Share it, then choose TikTok, Instagram or Facebook.' : 'Save it, then add it to TikTok, Instagram or Facebook. Or open My videos on your phone and share it from there.';
  }
  const done = () => old || (id && show(6));
  $('share').onclick = async () => { try { await navigator.share({files: [file()]}); done(); } catch (e) { if (e.name !== 'AbortError') fail('This phone could not share it. Press Just save it, then try from My videos.'); } };
  $('save').onclick = () => { const a = document.createElement('a'); a.href = link; a.download = file().name; a.click(); done(); };
  $('keep').onclick = done;
  async function mine(m) { fail(''); try { const r = await fetch(D.url + '/' + m.id + '/final', {credentials: 'same-origin'}); if (!r.ok) throw {}; made = await r.blob(); } catch (e) { return fail('That video did not open. Try again.'); } old = true; id = m.id; t = null; go(5); }
  $('del').onclick = async () => { if (!confirm('Delete this video for good?')) return; try { await api('/' + id, 'DELETE'); } catch (e) { return fail(e.say); } D.mine = D.mine.filter(m => m.id !== id); made = null; history.back(); };
  [...$('stars').children].forEach((b, i, all) => { b.onclick = async () => { all.forEach((x, k) => x.classList.toggle('on', k <= i)); try { await api('/' + id + '/stars', 'POST', {stars: i + 1}); } catch (e) { fail(e.say); } }; });
  $('more').onclick = () => { [...$('stars').children].forEach(x => x.classList.remove('on')); t && reset(); tab = 'trending'; history.pushState({n: 1}, ''); show(1); };
  show(1);
  // A template already chosen in the Repair Agent chat opens at once.
  { const x = D.templates.find(x => x.key === new URLSearchParams(location.search).get('template') && !x.soon); if (x) { t = x; reset(); go(2); } }
})();
</script>
</body></html>
