/* Eva's alerts on the open POS page: a small card at the bottom, with a short chime when the person has sound on. One tab asks
   for all the open ones, and each alert is shown once in a browser. */
(() => {
const me = document.currentScript, {feed, change, csrf, who, poll} = me.dataset, K = 'ra-eva-alerts:' + who, every = Math.max(30, +poll || 60) * 1000;
if (window.top !== window) return; // inside the chat's page panel the chat's own page shows them
const get = k => { try { return JSON.parse(localStorage.getItem(K + k)); } catch (e) { return null; } }, set = (k, v) => { try { localStorage.setItem(K + k, JSON.stringify(v)); } catch (e) {} };
let box, ctx;
function chime() {
  try { const C = window.AudioContext || window.webkitAudioContext; ctx = ctx || new C(); if (ctx.state !== 'running') return;
    [[660, 0], [880, .16]].forEach(([hz, at]) => { const o = ctx.createOscillator(), g = ctx.createGain(), t = ctx.currentTime + at; o.frequency.value = hz; g.gain.setValueAtTime(.05, t); g.gain.exponentialRampToValueAtTime(.001, t + .3); o.connect(g).connect(ctx.destination); o.start(t); o.stop(t + .32); }); } catch (e) {}
}
// Browsers allow sound only after the first press on a page.
['pointerdown', 'keydown'].forEach(n => addEventListener(n, () => { try { const C = window.AudioContext || window.webkitAudioContext; ctx = ctx || new C(); ctx.resume(); } catch (e) {} }, {once: true, capture: true}));
function show(a) {
  if (!box) { const s = document.createElement('style'); s.textContent = '.ra-eva-alerts{position:fixed;left:16px;bottom:16px;z-index:900;display:grid;gap:10px;width:min(340px,calc(100vw - 32px))}.ra-eva-alerts>div{background:#fff;color:#14213d;border:1px solid #cfdae6;border-left:5px solid #ffc42e;border-radius:12px;padding:12px 14px;box-shadow:0 10px 30px #10264133;font:400 15px/1.4 system-ui,sans-serif;overflow-wrap:anywhere}.ra-eva-alerts b{display:block;font-size:16px}.ra-eva-alerts p{margin:2px 0 0}.ra-eva-alerts span{margin-top:10px}.ra-eva-alerts span{display:flex;gap:8px;flex-wrap:wrap}.ra-eva-alerts a,.ra-eva-alerts button{min-height:44px;padding:0 14px;border-radius:10px;border:1px solid #14213d;background:#fff;color:#14213d;font:700 15px system-ui,sans-serif;display:inline-flex;align-items:center;text-decoration:none;cursor:pointer}.ra-eva-alerts .go{background:#14213d;color:#fff}@media print{.ra-eva-alerts{display:none}}@media(max-width:800px){.ra-eva-alerts{bottom:84px}}'; document.head.append(s);
    box = document.createElement('div'); box.className = 'ra-eva-alerts'; box.setAttribute('role', 'status'); document.body.append(box); }
  const c = document.createElement('div'), h = document.createElement('b'), p = document.createElement('p'), s = document.createElement('span'); h.textContent = a.title; p.textContent = a.body || '';
  const button = (t, f, go) => { const b = document.createElement('button'); b.type = 'button'; b.textContent = t; if (go) b.className = 'go'; b.onclick = f; s.append(b); };
  const act = d => async () => { let ok = false; try { ok = (await fetch(change, {method: 'POST', credentials: 'same-origin', headers: {'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf}, body: JSON.stringify({do: d, id: a.reminder})})).ok; } catch (e) {} if (ok) c.remove(); else p.textContent = 'That did not save. Try again.'; };
  if (a.list) { a.list.forEach(x => { const l = document.createElement('a'); l.href = x.url; l.textContent = x.title; s.append(l); }); }
  else if (a.reminder) { button('Done', act('done'), true); button('In 1 hour', act('later')); } else { const l = document.createElement('a'); l.href = a.url; l.className = 'go'; l.textContent = 'Open'; s.append(l); }
  button('Close', () => c.remove()); c.append(h, ...(a.list || !a.body ? [] : [p]), s); box.append(c); while (box.children.length > 3) box.firstChild.remove();
}
async function ask() {
  if (document.hidden || Date.now() - (get('at') || 0) < every - 2000) return;
  set('at', Date.now());
  try { const r = await fetch(feed + '?after=' + (get('last') || 0), {credentials: 'same-origin', headers: {Accept: 'application/json'}}); if (!r.ok) return;
    const j = await r.json(); set('last', j.last); const mine = j.alerts.filter(a => a.reminder), rest = j.alerts.filter(a => !a.reminder); mine.slice(0, 2).forEach(show); if (rest.length) show(rest.length === 1 ? rest[0] : {title: 'New for you', list: rest}); if (j.alerts.length && j.sound) chime(); } catch (e) {}
}
ask(); setInterval(ask, 15000); document.addEventListener('visibilitychange', ask);
})();
