{{-- Talk to Eva: shared by her own page and the Repair Agent chat window. --}}
<style>.eva{max-width:640px;margin:0 auto;text-align:center}.eva h1{margin-bottom:4px}.eva #eva-go{min-width:220px;min-height:56px;font-size:18px;touch-action:none;user-select:none;-webkit-user-select:none;-webkit-touch-callout:none}.eva #eva-go.held{background:#0b3f86;color:#fff}.eva-limits{display:grid;grid-template-columns:repeat(auto-fit,minmax(190px,1fr));gap:10px;margin:18px 0 0;text-align:left}.eva-limits>div{border:1px solid #dce5f4;border-radius:12px;padding:12px 14px}.eva-limits b,.eva-limits span{display:block}.eva-limits progress{width:100%;height:8px;margin:8px 0 4px;accent-color:#0b6bd3}.eva-limits .off span{color:#a11a1a;font-weight:600}.eva-how{display:inline-flex;flex-wrap:wrap;justify-content:center;gap:4px;padding:4px;margin:16px 0 0;border:0;border-radius:12px;background:#e8eef9}.eva-how label{position:relative;cursor:pointer;margin:0}.eva-how input{position:absolute;opacity:0;inset:0;margin:0;cursor:pointer}.eva-how span{display:block;padding:11px 18px;border-radius:9px;font-weight:600;color:#1f3b73}.eva-how input:checked+span{background:#fff;box-shadow:0 1px 3px #0b1f4433}.eva-how input:focus-visible+span{outline:3px solid #0b6bd3}.eva-face{width:112px;height:112px;border-radius:50%;margin:20px auto;display:grid;place-items:center;background:#e8eef9;color:#1f3b73;transition:box-shadow .15s}
.eva-face svg{width:48px;height:48px}.eva-face.hear{box-shadow:0 0 0 8px #d7e3f8}.eva-face.talk{box-shadow:0 0 0 14px #b9cff3}#eva-pages{display:flex;flex-wrap:wrap;justify-content:center;gap:8px;margin-top:12px}#eva-words{text-align:left;margin-top:20px;max-height:340px;overflow:auto}#eva-words p{margin:0 0 10px;overflow-wrap:anywhere}#eva-err{color:#a11d1d}@media (prefers-reduced-motion:reduce){.eva-face{transition:none}}</style>
<div class="card eva"><h1>Talk to Eva</h1><p class="muted">Voice test. Use made-up examples only: no real customer names, numbers or devices.</p>
@if($ready)
<fieldset class="eva-how" id="eva-how"><legend class="sr-only" style="position:absolute;width:1px;height:1px;overflow:hidden;clip-path:inset(50%)">How do you want to talk?</legend>
<label><input type="radio" name="eva-mode" value="live" checked><span>Live call</span></label><label><input type="radio" name="eva-mode" value="ptt"><span>Push to talk</span></label></fieldset>
@endif
<div class="eva-face" id="eva-face" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><path d="M4 10v4M8 7v10M12 4v16M16 7v10M20 10v4"/></svg></div>
@if($ready)
<p id="eva-state" role="status"><b>Ready when you are.</b></p>
<p><button class="btn" id="eva-go" type="button">Start call</button></p>
<p class="muted" id="eva-left"></p>
<div class="eva-limits" id="eva-limits" aria-label="This shop's limits"></div>
@if(\App\Services\RaBankTransfer::topupsOpen((int) auth()->user()->ra_shop_id))<p class="tiny"><a href="{{ route('ra.billing.bank') }}#top-up">Top up Eva’s minutes</a></p>@endif
@else
<p><b>Eva isn't connected yet.</b></p><p>In Super Admin, open Accounts and resell, then save your key under Google Gemini API.</p>
@endif
<div id="eva-pages" role="status" aria-label="Pages Eva found"></div>
<p id="eva-err" role="alert" hidden></p>
<div id="eva-words" aria-label="What was said"></div>
<p class="tiny muted">Your voice goes to Google while you talk. The words on this page are not saved and go when you leave. Eva can't see your shop's records or change anything.</p></div>
@if($ready)
<script>
(() => {
const $ = id => document.getElementById(id), go = $('eva-go'), face = $('eva-face'), START = @json(route('ra.eva.start')), END = @json(route('ra.eva.end')), CSRF = @json(csrf_token());
const PRESS = {{ (int) config('ra_agent_pro.ptt_press_seconds') }}, IDLE = 60;
let run = null, left = @json($left), limits = @json($limits), mode = 'live', held = false;
const state = t => { $('eva-state').firstElementChild.textContent = t; };
const fail = t => { $('eva-err').textContent = t; $('eva-err').hidden = !t; };
const post = (url, body, keep) => fetch(url, {method: 'POST', keepalive: !!keep, credentials: 'same-origin', headers: {'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': CSRF}, body: JSON.stringify(body)});
function meters() {
  $('eva-limits').replaceChildren(...[['ptt', 'Push to talk'], ['live', 'Live voice call']].map(([k, name]) => {
    const l = limits[k], box = document.createElement('div'), b = document.createElement('b'), p = document.createElement('progress'), s = document.createElement('span');
    b.textContent = name; p.max = Math.max(1, l.limit); p.value = l.used; p.setAttribute('aria-label', name + ' minutes used today'); box.classList.toggle('off', l.off);
    s.textContent = l.off ? (l.limit ? 'Limit reached. Off until ' + l.back + '.' : 'Not in this plan.') : l.used + ' of ' + l.limit + ' minutes used today';
    box.append(b, p, s); if (l.month) { const m = document.createElement('span'); m.className = 'tiny muted'; m.textContent = l.month.used + ' of ' + l.month.limit + ' this month'; box.append(m); } return box;
  }));
}
function idle(text) {
  const n = left[mode]; go.disabled = n < 20; go.classList.remove('held'); go.textContent = mode === 'ptt' ? 'Hold to talk' : 'Start call';
  $('eva-left').textContent = n < 20 ? 'No ' + (mode === 'ptt' ? 'push to talk' : 'live call') + ' minutes left for now.' : Math.floor(n / 60) + (mode === 'ptt' ? ' push to talk' : ' live call') + ' minutes left today.';
  state(text || (mode === 'ptt' ? 'Hold the button while you speak, then let go.' : 'Ready when you are.'));
}
// Turns the microphone into the 16,000 samples a second Google asks for.
const WORKLET = `registerProcessor('eva-mic', class extends AudioWorkletProcessor {
 constructor(){super();this.step=sampleRate/16000;this.at=0;this.sum=0;this.n=0;this.out=new Int16Array(1600);this.i=0}
 process(inp){const c=inp[0][0];if(c)for(const v of c){this.sum+=v;this.n++;this.at++;if(this.at>=this.step){this.at-=this.step;const s=Math.max(-1,Math.min(1,this.sum/this.n));this.sum=0;this.n=0;
 this.out[this.i++]=s<0?s*32768:s*32767;if(this.i===1600){this.port.postMessage(this.out.buffer,[this.out.buffer]);this.out=new Int16Array(1600);this.i=0}}}return true}})`;
const b64 = buf => { let s = ''; const b = new Uint8Array(buf); for (let i = 0; i < b.length; i++) s += String.fromCharCode(b[i]); return btoa(s); };
function say(r, who, text) {
  if (!text) return;
  if (!r.line || r.line.who !== who) { const p = document.createElement('p'), b = document.createElement('b'), s = document.createElement('span'); b.textContent = who + ': '; p.append(b, s); $('eva-words').append(p); r.line = {who, s}; }
  r.line.s.textContent += text; $('eva-words').scrollTop = 1e9;
}
// Eva can only offer a page from the list the server sent for this person. The button opens it in a new tab, so the call goes on.
const plain = t => String(t || '').toLowerCase().replace(/&/g, 'and').replace(/[^a-z0-9]+/g, ' ').trim();
function offer(r, args) {
  const name = Object.keys(r.pages || {}).find(k => plain(k) === plain((args || {}).page)), p = name && r.pages[name]; if (!p) return {error: 'There is no page with that name in the page list. Say it is not switched on for them, or use an exact name.'};
  const find = p.find && args.search ? String(args.search).slice(0, 60) : '', a = document.createElement('a'), box = $('eva-pages'); a.className = 'btn'; a.target = '_blank'; a.rel = 'noopener'; a.href = find ? p.find + encodeURIComponent(find) : p.url; a.textContent = 'Open ' + name + (find ? ': ' + find : '');
  [...box.children].filter(x => x.href === a.href).forEach(x => x.remove()); box.prepend(a); while (box.children.length > 3) box.lastChild.remove(); return {result: 'The button is on their screen now.'};
}
// If she says there is a button but sent none, the page she named is offered all the same. The longest name wins.
function promised(r) {
  const t = ' ' + plain(r.told) + ' '; if (r.offered || !/button on your screen/.test(t)) return;
  const name = Object.keys(r.pages || {}).filter(k => t.includes(' ' + plain(k) + ' ')).sort((a, b) => b.length - a.length)[0]; if (name) offer(r, {page: name});
}
const waiting = r => r.ptt ? 'Hold the button to speak' : 'Listening';
function quiet(r) { r.playing.forEach(n => { n.onended = null; try { n.stop(); } catch (e) {} }); r.playing.clear(); r.next = 0; face.classList.remove('talk'); }
function play(r, data) {
  const raw = atob(data), n = raw.length >> 1; if (!n) return;
  const buf = r.ctx.createBuffer(1, n, 24000), ch = buf.getChannelData(0);
  for (let i = 0; i < n; i++) { const v = raw.charCodeAt(2 * i) | raw.charCodeAt(2 * i + 1) << 8; ch[i] = (v > 32767 ? v - 65536 : v) / 32768; }
  const src = r.ctx.createBufferSource(); src.buffer = buf; src.connect(r.ctx.destination);
  r.next = Math.max(r.next, r.ctx.currentTime + 0.05); src.start(r.next); r.next += buf.duration; r.talked += buf.duration; r.playing.add(src); face.classList.add('talk'); state('Eva is speaking');
  src.onended = () => { r.playing.delete(src); if (!r.playing.size && run === r) { face.classList.remove('talk'); r.busy = performance.now(); if (!r.held) state(waiting(r)); } };
}
async function stop(r, why, bad) {
  if (r.over) return; if (r.held) r.talked += (performance.now() - r.held) / 1000; r.held = 0; r.over = true; if (run === r) run = null;
  clearInterval(r.clock); quiet(r); r.mic && r.mic.getTracks().forEach(t => t.stop()); r.node && (r.node.port.onmessage = null); r.ws && r.ws.readyState < 2 && r.ws.close(1000); r.ctx && r.ctx.close().catch(() => {});
  face.classList.remove('hear', 'talk'); idle(why || 'Call ended.'); fail(bad || '');
  if (r.call) try { const j = await (await post(END, {call: r.call, talked: r.ptt ? Math.ceil(r.talked) : null}, true)).json(); if (j.left) { left = j.left; if (j.limits) { limits = j.limits; meters(); } if (!run) idle($('eva-state').textContent); } } catch (e) {}
}
// Sent at once when connected; while still connecting it waits its turn, so the first words are not lost.
function send(r, input) { const t = JSON.stringify({realtimeInput: input}); r.ready ? r.ws.readyState === 1 && r.ws.send(t) : r.wait.push(t); }
function press() {
  if (held || go.disabled) return; held = true; go.classList.add('held'); go.textContent = 'Let go to send';
  if (!run) return start(); if (run.mic) speak(run);
}
function speak(r) {
  if (r.held) return clearTimeout(r.tail); // pressed again straight away: the same turn carries on
  r.skip = r.answering; quiet(r); r.line = null; r.held = performance.now(); send(r, {activityStart: {}}); face.classList.add('hear'); state('Listening'); fail('');
}
function release() {
  if (!held) return; held = false; go.classList.remove('held'); if (mode === 'ptt') go.textContent = 'Hold to talk';
  const r = run; if (!r || !r.held) return;
  // A breath of extra sound, so the last word is not cut off.
  const from = r.held; r.tail = setTimeout(() => { if (r.over || r.held !== from) return; r.talked += (performance.now() - from) / 1000; r.held = 0; r.busy = performance.now(); send(r, {activityEnd: {}}); face.classList.remove('hear'); if (!r.playing.size) state('Eva is thinking'); }, 250);
}
async function start() {
  const r = run = {ptt: mode === 'ptt', playing: new Set(), wait: [], next: 0, line: null, held: 0, talked: 0, busy: performance.now()}; fail(''); $('eva-words').textContent = ''; $('eva-pages').textContent = ''; r.told = ''; if (!r.ptt) go.textContent = 'Stop'; state('Allow the microphone if asked');
  try {
    if (!navigator.mediaDevices || !window.AudioWorkletNode) throw {say: "This browser can't make voice calls. Try the latest Chrome, Edge or Safari."};
    r.ctx = new (window.AudioContext || window.webkitAudioContext)(); r.ctx.resume();
    try { r.mic = await navigator.mediaDevices.getUserMedia({audio: {channelCount: 1, echoCancellation: true, noiseSuppression: true, autoGainControl: true}}); }
    catch (e) { throw {say: e.name === 'NotFoundError' ? 'No microphone was found.' : 'The microphone is blocked. Allow it for this page in your browser, then try again.'}; }
    if (r.over) { r.mic.getTracks().forEach(t => t.stop()); return; }
    // The permission question took the finger off the button: nothing was said yet, so nothing is started or counted.
    if (r.ptt && !held) return stop(r, 'Microphone ready. Hold the button and speak.');
    const mod = URL.createObjectURL(new Blob([WORKLET], {type: 'text/javascript'})); await r.ctx.audioWorklet.addModule(mod); URL.revokeObjectURL(mod); if (r.over) return;
    r.node = new AudioWorkletNode(r.ctx, 'eva-mic'); r.node.port.onmessage = e => (r.ptt ? r.held : r.ready) && send(r, {audio: {data: b64(e.data), mimeType: 'audio/pcm;rate=16000'}});
    const mute = r.ctx.createGain(); mute.gain.value = 0; r.ctx.createMediaStreamSource(r.mic).connect(r.node); r.node.connect(mute); mute.connect(r.ctx.destination);
    if (r.ptt && !held) return stop(r, 'Hold the button while you speak, then let go.');
    if (r.ptt) speak(r); else state('Connecting');
    const res = await post(START, {mode}), j = await res.json().catch(() => ({}));
    if (!res.ok) throw {say: res.status === 419 ? 'This page is out of date. Refresh it and try again.' : j.message || 'Eva could not start. Try again.'};
    r.call = j.call; r.pages = j.pages; if (r.over) { post(END, {call: r.call, talked: r.ptt ? 0 : null}, true); return; }
    const ws = r.ws = new WebSocket(j.url); ws.binaryType = 'arraybuffer'; // read at once, so words and sound stay in order
    ws.onopen = () => ws.send(JSON.stringify({setup: {model: j.model}}));
    ws.onmessage = ev => {
      const m = JSON.parse(typeof ev.data === 'string' ? ev.data : new TextDecoder().decode(ev.data)); if (r.over) return;
      if (m.setupComplete) {
        r.ready = true; r.wait.forEach(t => ws.send(t)); r.wait = [];
        if (!r.ptt) { face.classList.add('hear'); state('Listening'); }
        const end = performance.now() + (r.ptt ? j.open : j.seconds) * 1000;
        r.clock = setInterval(() => {
          const now = performance.now(), s = Math.ceil((end - now) / 1000);
          if (!r.ptt) { if (s <= 0) return stop(r, 'Time is up for this call.'); $('eva-left').textContent = 'This call: ' + Math.floor(s / 60) + ':' + String(s % 60).padStart(2, '0') + ' left.'; return; }
          const n = j.seconds - r.talked - (r.held ? (now - r.held) / 1000 : 0);
          if (n <= 0) return stop(r, 'Your push to talk minutes are used up for now.');
          if (r.held && now - r.held > PRESS * 1000) { release(); fail('That was ' + PRESS + ' seconds, the most for one go. Hold the button again to carry on.'); }
          if (!r.held && !r.playing.size && (s <= 0 || now - r.busy > IDLE * 1000)) return stop(r, 'Eva has gone quiet. Hold the button to start again.');
          $('eva-left').textContent = 'Talking time: ' + Math.floor(n / 60) + ':' + String(Math.floor(n % 60)).padStart(2, '0') + ' left before Eva starts afresh.';
        }, 250);
        if (!r.ptt) send(r, {text: 'Say hello in one short sentence and ask how you can help.'});
      }
      if (m.toolCall) { r.offered = true; ws.send(JSON.stringify({toolResponse: {functionResponses: (m.toolCall.functionCalls || []).map(f => ({id: f.id, name: f.name, response: f.name === 'show_page' ? offer(r, f.args) : {error: 'Not available.'}}))}})); }
      const c = m.serverContent; if (!c) return;
      if (c.interrupted) { quiet(r); r.answering = r.skip = false; if (!r.held) state(waiting(r)); }
      if (c.inputTranscription) say(r, 'You', c.inputTranscription.text);
      // After a new press, the rest of the old answer is dropped.
      if (!r.skip) { if (c.outputTranscription) { r.told += c.outputTranscription.text || ''; say(r, 'Eva', c.outputTranscription.text); } ((c.modelTurn || {}).parts || []).forEach(p => p.inlineData && play(r, p.inlineData.data)); }
      if (c.modelTurn) r.answering = true;
      if (c.turnComplete) { promised(r); r.told = ''; r.offered = false; r.answering = r.skip = false; r.line = null; r.busy = performance.now(); if (r.ptt && !r.held && !r.playing.size) state(waiting(r)); }
    };
    ws.onclose = e => { if (!r.over) stop(r, 'Call ended.', e.code === 1000 ? '' : /quota/i.test(e.reason) ? "Google's free allowance for Eva is used up for now. Wait a few minutes, then try again." : (r.ready ? 'The line dropped' : 'Google did not start the call') + ' (code ' + e.code + '). Try again.'); };
  } catch (e) { stop(r, 'Not connected.', e.say || 'Eva could not start. Check your internet and try again.'); }
}
go.addEventListener('click', () => { if (mode === 'live') run ? stop(run) : start(); });
go.addEventListener('pointerdown', e => { if (mode === 'ptt' && e.button === 0) { try { go.setPointerCapture(e.pointerId); } catch (x) {} press(); } });
['pointerup', 'pointercancel', 'blur'].forEach(n => go.addEventListener(n, release)); addEventListener('blur', release);
go.addEventListener('contextmenu', e => mode === 'ptt' && e.preventDefault());
go.addEventListener('keydown', e => { if (mode === 'ptt' && (e.key === ' ' || e.key === 'Enter')) { e.preventDefault(); if (!e.repeat) press(); } });
go.addEventListener('keyup', e => { if (mode === 'ptt' && (e.key === ' ' || e.key === 'Enter')) { e.preventDefault(); release(); } });
document.querySelectorAll('[name=eva-mode]').forEach(i => { if (i.checked) mode = i.value; i.addEventListener('change', () => { mode = i.value; held = false; fail(''); run ? stop(run, mode === 'ptt' ? 'Hold the button while you speak, then let go.' : 'Ready when you are.') : idle(); }); });
addEventListener('pagehide', () => run && stop(run));
window.evaStop = () => run && stop(run); // the chat window hangs up when it is closed
meters(); idle();
})();
</script>
@endif
