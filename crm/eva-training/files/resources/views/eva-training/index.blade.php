@extends('layout')
@section('title', 'Train Eva')
@section('content')
<style>
.ev-top{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:18px;align-items:stretch}.ev-top .card{margin:0;display:flex;flex-direction:column}
.ev-btns[hidden]{display:none!important}.ev-btns{display:flex;gap:10px;flex-wrap:wrap}.ev-btns .btn{min-height:44px}#ev-ptt{touch-action:none;user-select:none;-webkit-user-select:none}#ev-ptt.on{background:var(--ink);color:#fff}
#ev-log{flex:1;min-height:150px;max-height:300px;overflow:auto;margin:12px 0;border-top:1px solid var(--line);border-bottom:1px solid var(--line);padding:10px 0}
#ev-log p{margin:0 0 8px;overflow-wrap:anywhere}#ev-log b{display:block;font-size:12px;color:var(--muted)}#ev-log .saved{color:var(--ok);font-weight:600}
#ev-text{flex:1;min-height:190px;margin-bottom:12px}.ev-l{border-top:1px solid var(--line);padding:14px 0;display:grid;grid-template-columns:minmax(0,1fr) auto;gap:8px 18px}
.ev-l:first-child{border:0}.ev-l p{margin:0;white-space:pre-wrap;overflow-wrap:anywhere}.ev-l .ev-btns{justify-content:flex-end;align-content:start}.ev-l textarea{grid-column:1/-1}
@media(max-width:900px){.ev-top,.ev-l{grid-template-columns:minmax(0,1fr)}.ev-l .ev-btns{justify-content:flex-start}}
</style>
<h1>Train Eva</h1>
<p class="sub">Talk to her or paste text. New lessons are used in calls on this page only, until you press "Use in all shops".</p>
@if(!$state)
<div class="card"><p style="margin:0 0 12px">Eva's training can't be reached right now. Nothing is lost.</p><a class="btn" href="{{ route('eva-training') }}">Try again</a></div>
@else
<div class="ev-top">
  <section class="card" aria-labelledby="ev-h1">
    <h2 id="ev-h1">Talk to Eva</h2>
    <div class="ev-btns" id="ev-idle"><button class="btn" id="ev-call" type="button">Call Eva</button><button class="btn ghost" id="ev-ptt" type="button">Hold to talk</button></div>
    <div class="ev-btns" id="ev-on" hidden><button class="btn ghost" id="ev-mute" type="button">Mute</button><button class="btn danger" id="ev-stop" type="button">End call</button></div>
    <div id="ev-log" aria-live="polite"><p class="muted">Try "When someone asks for a refund, ask for the receipt first. Remember that."</p></div>
    <div class="small muted" style="display:flex;flex-wrap:wrap;justify-content:space-between;gap:2px 16px"><span id="ev-state" role="status"></span><span id="ev-left"></span></div>
  </section>
  <form class="card" id="ev-paste">
    <h2><label for="ev-text" style="font-size:16px;margin:0">Paste a lesson</label></h2>
    <textarea id="ev-text" maxlength="4000" placeholder="One subject at a time, up to 4,000 letters"></textarea>
    <div class="ev-btns"><button class="btn">Save lesson</button></div>
  </form>
</div>
<p class="small muted" style="margin:12px 0 18px">What you say and save here goes to Google. Don't include passwords or customers' details.</p>
<div class="errors" id="ev-err" role="alert" hidden></div>
<section class="card"><h2>Eva's lessons</h2><div id="ev-list"></div></section>
<script>{!! file_get_contents(resource_path('eva/ra-eva.js')) !!}</script>
<script>
(() => {
const $ = id => document.getElementById('ev-' + id), BASE = @json(route('eva-training', [], false)), csrf = @json(csrf_token());
const NAMES = {trying: ['On trial', 'b-high'], live: ['In all shops', 'b-resolved'], off: ['Off', 'b-closed']};
let state = @json($state), last = null, ptt = false, edit = null; // edit: the lesson being changed, kept if Eva saves one meanwhile
const el = (tag, text, cls) => { const e = document.createElement(tag); if (text) e.textContent = text; if (cls) e.className = cls; return e; };
const fail = m => { $('err').textContent = m; $('err').hidden = !m; };
async function post(path, body) {
  let r, j; try { r = await fetch(BASE + path, {method: 'POST', credentials: 'same-origin', headers: {'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf}, body: JSON.stringify(body || {})}); j = await r.json(); }
  catch (e) { return {error: 'No answer. Check your connection and try again.'}; }
  if (!r.ok) return {error: r.status === 419 || r.status === 401 ? 'This page is out of date. Refresh it and try again.' : Object.values(j.errors || {}).flat()[0] || j.message || 'That did not work. Try again.'};
  state = j; draw(); return j;
}
async function act(path, body, b) { fail(''); if (b) b.disabled = true; const j = await post(path, body); if (b) b.disabled = false; if (j.error) fail(j.error); return !j.error; }
function draw() {
  const list = $('list'); list.replaceChildren();
  if (!state.lessons.length) list.append(el('p', 'No lessons yet.', 'muted'));
  state.lessons.forEach(l => {
    const row = el('div', '', 'ev-l'), words = el('div'), btns = el('div', '', 'ev-btns'), n = NAMES[l.status];
    const p = el('p', l.text); if (l.status === 'off') p.className = 'muted';
    const m = el('div', '', 'small muted'); m.style.marginTop = '6px';
    m.append(el('span', n[0], 'badge ' + n[1]), ' ' + (l.source === 'said' ? 'Said' : 'Pasted') + ' by ' + l.by_name + ', ' + new Date(l.created_at.replace(' ', 'T') + (/Z|\+/.test(l.created_at) ? '' : 'Z')).toLocaleDateString('en-GB', {day: 'numeric', month: 'short'}));
    words.append(p, m);
    const add = (label, cls, go) => { const b = el('button', label, 'btn sm ' + cls); b.type = 'button'; b.onclick = () => go(b); btns.append(b); return b; };
    if (edit && edit.id === l.id) {
      const t = el('textarea'); t.id = 'ev-edit'; t.value = edit.text; t.maxLength = 4000; t.setAttribute('aria-label', 'Lesson'); t.oninput = () => { edit.text = t.value; }; p.hidden = true;
      add('Save', '', async b => { const was = edit; edit = null; if (!await act('/lessons/' + l.id, {text: was.text}, b)) { edit = was; draw(); } }); add('Cancel', 'ghost', () => { edit = null; draw(); });
      row.append(t, words, btns); return list.append(row);
    }
    if (l.status !== 'live') add('Use in all shops', '', b => act('/lessons/' + l.id, {status: 'live'}, b)); else add('Stop using', 'ghost', b => act('/lessons/' + l.id, {status: 'off'}, b));
    add('Change', 'ghost', () => { edit = {id: l.id, text: l.text}; draw(); $('edit').focus(); });
    add('Delete', 'ghost', () => { btns.replaceChildren(el('span', 'Delete it for good?', 'small')); add('Delete', 'danger', b => act('/lessons/' + l.id + '/delete', {}, b)); add('Keep', 'ghost', draw); });
    row.append(words, btns); list.append(row);
  });
  left(state.left);
}
const left = s => { const none = s < 20; $('left').textContent = none ? "Today's training minutes are used up." : Math.floor(s / 60) + ' min left today.'; $('call').disabled = $('ptt').disabled = none || !state.connected; if (!state.connected) $('left').textContent = 'Eva is not connected. Save the Google Gemini key in Super Admin.'; };
const line = (who, cls) => { const p = el('p', '', cls); if (who) p.append(el('b', who)); $('log').append(p); $('log').scrollTop = 1e6; return p; };
const talking = (on, mode) => { $('on').hidden = !on; $('mute').hidden = mode === 'ptt'; $('call').hidden = on; $('idle').hidden = on && mode !== 'ptt'; };
const eva = RaEva({start: BASE + '/start', end: BASE + '/end', press: 60, csrf, on: {
  state: t => { $('state').textContent = t; }, page() {}, left() {},
  words(who, text) { if (!text) return; if (!last || last.who !== who) last = {who, p: line(who === 'me' ? 'You' : 'Eva')}; last.p.append(text); $('log').scrollTop = 1e6; },
  turn() { last = null; }, clock: s => { $('state').textContent = $('state').textContent.replace(/^\d+:\d\d /, ''); $('state').textContent = Math.floor(s / 60) + ':' + String(s % 60).padStart(2, '0') + ' ' + $('state').textContent; },
  hands: () => ({has: n => n === 'save_lesson', page: () => '', end() {}, async run(name, a) {
    const j = await post('/lessons', {text: String((a || {}).lesson || ''), source: 'said'}); last = null;
    line('', j.error ? '' : 'saved').append(j.error ? 'Not saved: ' + j.error : 'Lesson saved'); return j.error ? {error: 'Not saved. ' + j.error} : {result: 'Saved, on trial.'};
  }}),
  ended({kind, why}) { talking(false); $('mute').textContent = 'Mute'; $('ptt').classList.remove('on'); last = null;
    $('state').textContent = why || {used: "Today's training minutes are used up.", away: "Eva can't be reached. Google's free limit may be used up; it starts again at about 8am.", time: 'Call ended: five minutes is the most for one call.'}[kind] || 'Call ended.';
    setTimeout(async () => { try { const r = await fetch(BASE + '/state', {headers: {Accept: 'application/json'}}); if (r.ok) { const j = await r.json(); state.left = j.left; left(j.left); } } catch (e) {} }, 1500); },
}});
const begin = mode => { fail(''); if (!eva.busy()) { $('log').replaceChildren(); talking(true, mode); } };
$('call').onclick = () => { begin('live'); eva.call(); }; $('stop').onclick = () => eva.stop(); $('mute').onclick = () => { $('mute').textContent = eva.mute() ? 'Unmute' : 'Mute'; };
const down = () => { if (ptt || $('ptt').disabled) return; ptt = true; $('ptt').classList.add('on'); begin('ptt'); eva.press(); }, up = () => { if (!ptt) return; ptt = false; $('ptt').classList.remove('on'); eva.release(); };
$('ptt').onpointerdown = e => { e.preventDefault(); $('ptt').setPointerCapture(e.pointerId); down(); }; $('ptt').onpointerup = $('ptt').onpointercancel = up; $('ptt').oncontextmenu = e => e.preventDefault();
$('ptt').onkeydown = e => { if (e.key === ' ' || e.key === 'Enter') { e.preventDefault(); if (!e.repeat) down(); } }; $('ptt').onkeyup = $('ptt').onblur = up;
$('paste').onsubmit = async e => { e.preventDefault(); if (await act('/lessons', {text: $('text').value, source: 'pasted'}, e.submitter)) { $('text').value = ''; } };
draw();
})();
</script>
@endif
@endsection
