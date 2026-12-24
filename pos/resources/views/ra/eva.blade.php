@extends('ra.layout')
@section('title', 'Talk to Eva')
@section('topbar', 'Talk to Eva')
@section('content')
<style>.eva{max-width:640px;margin:0 auto;text-align:center}.eva h1{margin-bottom:4px}.eva #eva-go{min-width:200px;min-height:56px;font-size:18px}.eva-face{width:112px;height:112px;border-radius:50%;margin:20px auto;display:grid;place-items:center;background:#e8eef9;color:#1f3b73;transition:box-shadow .15s}
.eva-face svg{width:48px;height:48px}.eva-face.hear{box-shadow:0 0 0 8px #d7e3f8}.eva-face.talk{box-shadow:0 0 0 14px #b9cff3}#eva-words{text-align:left;margin-top:20px;max-height:340px;overflow:auto}#eva-words p{margin:0 0 10px;overflow-wrap:anywhere}#eva-err{color:#a11d1d}@media (prefers-reduced-motion:reduce){.eva-face{transition:none}}</style>
<div class="card eva"><h1>Talk to Eva</h1><p class="muted">Voice test. Use made-up examples only: no real customer names, numbers or devices.</p>
<div class="eva-face" id="eva-face" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><path d="M4 10v4M8 7v10M12 4v16M16 7v10M20 10v4"/></svg></div>
@if($ready)
<p id="eva-state" role="status"><b>Ready when you are.</b></p>
<p><button class="btn" id="eva-go" type="button" @disabled($left < 20)>Talk to Eva</button></p>
<p class="muted" id="eva-left">{{ intdiv($left, 60) }} test minutes left today.</p>
@else
<p><b>Eva isn't connected yet.</b></p><p>In Super Admin, open Accounts and resell, then save your key under Google Gemini API.</p>
@endif
<p id="eva-err" role="alert" hidden></p>
<div id="eva-words" aria-label="What was said"></div>
<p class="tiny muted">Your voice goes to Google while you talk. The words on this page are not saved and go when you leave. Eva can't see your shop's records or change anything.</p></div>
@if($ready)
<script>
(() => {
const $ = id => document.getElementById(id), go = $('eva-go'), face = $('eva-face'), START = @json(route('ra.eva.start')), END = @json(route('ra.eva.end')), CSRF = @json(csrf_token());
let run = null;
const state = t => { $('eva-state').firstElementChild.textContent = t; };
const fail = t => { $('eva-err').textContent = t; $('eva-err').hidden = !t; };
const post = (url, body, keep) => fetch(url, {method: 'POST', keepalive: !!keep, credentials: 'same-origin', headers: {'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': CSRF}, body: JSON.stringify(body)});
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
function quiet(r) { r.playing.forEach(n => { try { n.stop(); } catch (e) {} }); r.playing.clear(); r.next = 0; face.classList.remove('talk'); }
function play(r, data) {
  const raw = atob(data), n = raw.length >> 1; if (!n) return;
  const buf = r.ctx.createBuffer(1, n, 24000), ch = buf.getChannelData(0);
  for (let i = 0; i < n; i++) { const v = raw.charCodeAt(2 * i) | raw.charCodeAt(2 * i + 1) << 8; ch[i] = (v > 32767 ? v - 65536 : v) / 32768; }
  const src = r.ctx.createBufferSource(); src.buffer = buf; src.connect(r.ctx.destination);
  r.next = Math.max(r.next, r.ctx.currentTime + 0.05); src.start(r.next); r.next += buf.duration; r.playing.add(src); face.classList.add('talk'); state('Eva is speaking');
  src.onended = () => { r.playing.delete(src); if (!r.playing.size && run === r) { face.classList.remove('talk'); state('Listening'); } };
}
async function stop(r, why, bad) {
  if (r.over) return; r.over = true; if (run === r) run = null;
  clearInterval(r.clock); quiet(r); r.mic && r.mic.getTracks().forEach(t => t.stop()); r.node && (r.node.port.onmessage = null); r.ws && r.ws.readyState < 2 && r.ws.close(1000); r.ctx && r.ctx.close().catch(() => {});
  face.classList.remove('hear', 'talk'); go.textContent = 'Talk to Eva'; go.disabled = false; state(why || 'Call ended.'); fail(bad || '');
  if (r.call) try { const j = await (await post(END, {call: r.call}, true)).json(); if ('left' in j) { $('eva-left').textContent = Math.floor(j.left / 60) + ' test minutes left today.'; if (!run) go.disabled = j.left < 20; } } catch (e) {}
}
async function start() {
  const r = run = {playing: new Set(), next: 0, line: null}; fail(''); $('eva-words').textContent = ''; go.textContent = 'Stop'; state('Allow the microphone if asked');
  try {
    if (!navigator.mediaDevices || !window.AudioWorkletNode) throw {say: "This browser can't make voice calls. Try the latest Chrome, Edge or Safari."};
    r.ctx = new (window.AudioContext || window.webkitAudioContext)(); r.ctx.resume();
    try { r.mic = await navigator.mediaDevices.getUserMedia({audio: {channelCount: 1, echoCancellation: true, noiseSuppression: true, autoGainControl: true}}); }
    catch (e) { throw {say: e.name === 'NotFoundError' ? 'No microphone was found.' : 'The microphone is blocked. Allow it for this page in your browser, then try again.'}; }
    if (r.over) { r.mic.getTracks().forEach(t => t.stop()); return; }
    const mod = URL.createObjectURL(new Blob([WORKLET], {type: 'text/javascript'})); await r.ctx.audioWorklet.addModule(mod); URL.revokeObjectURL(mod);
    state('Connecting');
    const res = await post(START, {}), j = await res.json().catch(() => ({}));
    if (!res.ok) throw {say: res.status === 419 ? 'This page is out of date. Refresh it and try again.' : j.message || 'Eva could not start. Try again.'};
    r.call = j.call; if (r.over) { post(END, {call: r.call}, true); return; }
    const ws = r.ws = new WebSocket(j.url); ws.binaryType = 'arraybuffer'; // read at once, so words and sound stay in order
    ws.onopen = () => ws.send(JSON.stringify({setup: {model: j.model}}));
    ws.onmessage = ev => {
      const m = JSON.parse(typeof ev.data === 'string' ? ev.data : new TextDecoder().decode(ev.data)); if (r.over) return;
      if (m.setupComplete) {
        const src = r.ctx.createMediaStreamSource(r.mic); r.node = new AudioWorkletNode(r.ctx, 'eva-mic');
        r.node.port.onmessage = e => ws.readyState === 1 && ws.send(JSON.stringify({realtimeInput: {audio: {data: b64(e.data), mimeType: 'audio/pcm;rate=16000'}}}));
        const mute = r.ctx.createGain(); mute.gain.value = 0; src.connect(r.node); r.node.connect(mute); mute.connect(r.ctx.destination);
        face.classList.add('hear'); state('Listening'); const end = Date.now() + j.seconds * 1000;
        r.clock = setInterval(() => { const s = Math.ceil((end - Date.now()) / 1000); if (s <= 0) stop(r, 'Time is up for this call.'); else $('eva-left').textContent = 'This call: ' + Math.floor(s / 60) + ':' + String(s % 60).padStart(2, '0') + ' left.'; }, 500);
        ws.send(JSON.stringify({realtimeInput: {text: 'Say hello in one short sentence and ask how you can help.'}}));
      }
      const c = m.serverContent; if (!c) return;
      if (c.interrupted) quiet(r);
      if (c.inputTranscription) say(r, 'You', c.inputTranscription.text);
      if (c.outputTranscription) say(r, 'Eva', c.outputTranscription.text);
      ((c.modelTurn || {}).parts || []).forEach(p => p.inlineData && play(r, p.inlineData.data));
      if (c.turnComplete) r.line = null;
    };
    ws.onclose = e => { if (!r.over) stop(r, 'Call ended.', e.code === 1000 ? '' : (r.node ? 'The line dropped' : 'Google did not start the call') + ' (code ' + e.code + '). Try again.'); };
  } catch (e) { stop(r, 'Not connected.', e.say || 'Eva could not start. Check your internet and try again.'); }
}
go.addEventListener('click', () => run ? stop(run) : start());
addEventListener('pagehide', () => run && stop(run));
})();
</script>
@endif
@endsection
