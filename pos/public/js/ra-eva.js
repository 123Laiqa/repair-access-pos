/* Voice for the Repair Agent chat: a live call or push to talk with Google, from the browser. The server gives a one-use pass,
   counts the minutes per person and shop, and lists the pages Eva may offer. Words are shown, and saved only in a shop that keeps its chats. */
(() => {
const WORKLET = `registerProcessor('eva-mic', class extends AudioWorkletProcessor {
 constructor(){super();this.step=sampleRate/16000;this.at=0;this.sum=0;this.n=0;this.out=new Int16Array(1600);this.i=0}
 process(inp){const c=inp[0][0];if(c)for(const v of c){this.sum+=v;this.n++;this.at++;if(this.at>=this.step){this.at-=this.step;const s=Math.max(-1,Math.min(1,this.sum/this.n));this.sum=0;this.n=0;
 this.out[this.i++]=s<0?s*32768:s*32767;if(this.i===1600){this.port.postMessage(this.out.buffer,[this.out.buffer]);this.out=new Int16Array(1600);this.i=0}}}return true}})`;
const b64 = buf => { let s = ''; const b = new Uint8Array(buf); for (let i = 0; i < b.length; i++) s += String.fromCharCode(b[i]); return btoa(s); };
const plain = t => String(t || '').toLowerCase().replace(/&/g, 'and').replace(/[^a-z0-9]+/g, ' ').trim();
const IDLE = 60;

// hands(settings, pages, tell) gives her the POS to work with, where the shop has that switched on
// on: state(text, speaking), words(who, text), turn(), page(label, url), clock(seconds left), left(what is left), ended({why, kind, mode})
window.RaEva = ({start: START, end: END, press: PRESS, csrf, on}) => {
  let run = null, held = false;
  const post = (url, body, keep) => fetch(url, {method: 'POST', keepalive: !!keep, credentials: 'same-origin', headers: {'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf}, body: JSON.stringify(body)});
  const waiting = r => r.ptt ? 'Hold the button to speak' : r.muted ? 'You are on mute' : 'Eva is listening';
  function quiet(r) { r.playing.forEach(n => { n.onended = null; try { n.stop(); } catch (e) {} }); r.playing.clear(); r.next = 0; }
  // Eva can only offer a page from the list the server sent for this person.
  function offer(r, args) {
    const name = Object.keys(r.pages || {}).find(k => plain(k) === plain((args || {}).page)), p = name && r.pages[name];
    if (!p) return {error: 'There is no page with that name in the page list. Say it is not switched on for them, or use an exact name.'};
    const find = p.find && args.search ? String(args.search).slice(0, 60) : '';
    on.page('Open ' + name + (find ? ': ' + find : ''), find ? p.find + encodeURIComponent(find) : p.url);
    return {result: 'The button is on their screen now.'};
  }
  async function use(r, f) { if (r.hands && r.hands.has(f.name)) { on.state('Eva is working on it'); const a = await r.hands.run(f.name, f.args); r.busy = performance.now(); if (!r.playing.size && !r.held) on.state(a.waiting ? 'Tap Yes or No' : 'Eva is thinking'); return a; } return f.name === 'show_page' ? offer(r, f.args) : {error: 'Not available.'}; }
  // News from the screen, such as a tap on Yes, goes to her as a short note.
  function tell(r, text) { if (r.over || r.held) return; r.busy = performance.now(); r.ptt && send(r, {activityStart: {}}); send(r, {text}); r.ptt && send(r, {activityEnd: {}}); }
  // If she says there is a button but sent none, the page she named is offered all the same. The longest name wins.
  function promised(r) {
    const t = ' ' + plain(r.told) + ' '; if (r.hands || r.offered || !(/button on your screen/.test(t) || /[\u0590-\u0dff]/.test(r.told))) return; // the second: Urdu, Hindi, Punjabi, Arabic and the like
    const name = Object.keys(r.pages || {}).filter(k => t.includes(' ' + plain(k) + ' ')).sort((a, b) => b.length - a.length)[0]; if (name) offer(r, {page: name});
  }
  // Only where the server says so (r.keep): the words, a line at a time, for the shop's own folder. Sent again if the first try fails.
  function note(r, who, t) { if (!r.keep || !t) return; if (r.line && r.line.who !== who) cut(r); r.line = r.line || {who, text: ''}; r.line.text += t; }
  function cut(r) { const l = r.line; r.line = null; if (l && l.text.trim()) r.said.push({n: r.n++, who: l.who, text: l.web ? 'Looked this up on the web.' : l.text.trim().slice(0, 4000)}); } // Google's web answers are not ours to keep
  async function flush(r, last) {
    if (!r.said.length || (r.sending && !last)) return; const lines = r.said.slice(0, 40); r.sending = true; let ok = false;
    try { const a = await post(r.keep, {call: r.call, lines}, last); ok = a.ok || a.status === 404 || a.status === 422; } catch (e) {}
    r.sending = false; if (ok) r.said = r.said.filter(l => !lines.includes(l));
    if (r.over && r.said.length && (ok || r.again++ < 2)) setTimeout(() => flush(r, true), ok ? 0 : 3000);
  }
  function play(r, data) {
    const raw = atob(data), n = raw.length >> 1; if (!n) return;
    const buf = r.ctx.createBuffer(1, n, 24000), ch = buf.getChannelData(0);
    for (let i = 0; i < n; i++) { const v = raw.charCodeAt(2 * i) | raw.charCodeAt(2 * i + 1) << 8; ch[i] = (v > 32767 ? v - 65536 : v) / 32768; }
    const src = r.ctx.createBufferSource(); src.buffer = buf; src.connect(r.ctx.destination);
    r.next = Math.max(r.next, r.ctx.currentTime + 0.05); src.start(r.next); r.next += buf.duration; r.talked += buf.duration; r.playing.add(src); on.state('Eva is speaking', true);
    src.onended = () => { r.playing.delete(src); if (!r.playing.size && run === r) { r.busy = performance.now(); if (!r.held) on.state(waiting(r)); } };
  }
  // kind: '' ended normally, 'used' the minutes are gone, 'away' Eva or Google can't be reached, 'mic' or 'say' for the rest
  async function stop(r, kind = '', why = '') {
    if (r.over) return; r.hands && r.hands.end(); if (r.held) r.talked += (performance.now() - r.held) / 1000; r.held = 0; r.over = true; if (run === r) run = null;
    clearInterval(r.clock); quiet(r); r.mic && r.mic.getTracks().forEach(t => t.stop()); r.node && (r.node.port.onmessage = null); r.ws && r.ws.readyState < 2 && r.ws.close(1000); r.ctx && r.ctx.close().catch(() => {});
    cut(r); flush(r, true);
    on.ended({kind, why, mode: r.ptt ? 'ptt' : 'live'});
    if (r.call) try { const j = await (await post(END, {call: r.call, talked: r.ptt ? Math.ceil(r.talked) : null}, true)).json(); j.left && on.left(j.left); } catch (e) {}
  }
  // While still connecting, the first words wait their turn so none are lost.
  function send(r, input) { const t = JSON.stringify({realtimeInput: input}); r.ready ? r.ws.readyState === 1 && r.ws.send(t) : r.wait.push(t); }
  function speak(r) {
    if (r.held) return clearTimeout(r.tail); // pressed again straight away: the same turn carries on
    r.skip = r.answering; quiet(r); on.turn(); r.held = performance.now(); send(r, {activityStart: {}}); on.state('Listening');
  }
  function release() {
    if (!held) return; held = false; const r = run; if (!r || !r.held) return;
    const from = r.held; // a breath of extra sound, so the last word is not cut off
    r.tail = setTimeout(() => { if (r.over || r.held !== from) return; r.talked += (performance.now() - from) / 1000; r.held = 0; r.busy = performance.now(); send(r, {activityEnd: {}}); if (!r.playing.size) on.state('Eva is thinking'); }, 250);
  }
  async function start(mode) {
    const r = run = {ptt: mode === 'ptt', playing: new Set(), wait: [], next: 0, held: 0, talked: 0, told: '', said: [], n: 0, again: 0, busy: performance.now()}; on.state('Allow the microphone if asked');
    try {
      if (!navigator.mediaDevices || !window.AudioWorkletNode) throw {kind: 'say', say: "This browser can't make voice calls. Try the latest Chrome, Edge or Safari."};
      r.ctx = new (window.AudioContext || window.webkitAudioContext)(); r.ctx.resume();
      try { r.mic = await navigator.mediaDevices.getUserMedia({audio: {channelCount: 1, echoCancellation: true, noiseSuppression: true, autoGainControl: true}}); }
      catch (e) { throw {kind: 'say', say: e.name === 'NotFoundError' ? 'No microphone was found.' : 'The microphone is blocked. Allow it for this page in your browser, then try again.'}; }
      if (r.over) { r.mic.getTracks().forEach(t => t.stop()); return; }
      // The permission question took the finger off the button: nothing was said yet, so nothing is started or counted.
      if (r.ptt && !held) return stop(r, 'say', 'Hold the button while you speak, then let go.');
      const mod = URL.createObjectURL(new Blob([WORKLET], {type: 'text/javascript'})); await r.ctx.audioWorklet.addModule(mod); URL.revokeObjectURL(mod); if (r.over) return;
      r.node = new AudioWorkletNode(r.ctx, 'eva-mic'); r.node.port.onmessage = e => !r.muted && (r.ptt ? r.held : r.ready) && send(r, {audio: {data: b64(e.data), mimeType: 'audio/pcm;rate=16000'}});
      const mute = r.ctx.createGain(); mute.gain.value = 0; r.ctx.createMediaStreamSource(r.mic).connect(r.node); r.node.connect(mute); mute.connect(r.ctx.destination);
      if (r.ptt && !held) return stop(r, 'say', 'Hold the button while you speak, then let go.');
      if (r.ptt) speak(r); else on.state('Connecting');
      const res = await post(START, {mode}), j = await res.json().catch(() => ({}));
      if (!res.ok) throw res.status === 419 ? {kind: 'say', say: 'This page is out of date. Refresh it and try again.'} : {kind: res.status === 429 && !/Google|Too Many/i.test(j.message || '') ? 'used' : res.status === 403 ? 'off' : 'away'};
      r.call = j.call; r.keep = j.keep; r.pages = j.pages; r.hands = j.hands && on.hands ? on.hands(j.hands, j.pages, t => tell(r, t)) : null; if (r.over) { post(END, {call: r.call, talked: r.ptt ? 0 : null}, true); return; }
      const ws = r.ws = new WebSocket(j.url); ws.binaryType = 'arraybuffer'; // read at once, so words and sound stay in order
      ws.onopen = () => ws.send(JSON.stringify({setup: {model: j.model}}));
      ws.onmessage = ev => {
        const m = JSON.parse(typeof ev.data === 'string' ? ev.data : new TextDecoder().decode(ev.data)); if (r.over) return;
        if (m.setupComplete) {
          r.ready = true; r.wait.forEach(t => ws.send(t)); r.wait = []; if (!r.ptt) on.state(waiting(r));
          const began = performance.now(), end = began + (r.ptt ? j.open : j.seconds) * 1000;
          r.clock = setInterval(() => {
            const now = performance.now(), s = Math.ceil((end - now) / 1000);
            if (!r.ptt) return s <= 0 ? stop(r, 'time') : on.clock(Math.floor((now - began) / 1000));
            if (j.seconds - r.talked - (r.held ? (now - r.held) / 1000 : 0) <= 0) return stop(r, 'time');
            if (r.held && now - r.held > PRESS * 1000) release();
            if (!r.held && !r.playing.size && (s <= 0 || now - r.busy > IDLE * 1000)) stop(r);
          }, 250);
          if (!r.ptt) send(r, {text: r.hands && r.hands.page() ? 'The page ' + r.hands.page() + ' is still open from before. Say in one short sentence that you can carry on there.' : j.hello || 'Say hello in one short sentence and ask how you can help.'});
        }
        if (m.toolCall) { r.offered = true; Promise.all((m.toolCall.functionCalls || []).map(async f => ({id: f.id, name: f.name, response: await use(r, f)}))).then(a => r.over || ws.readyState !== 1 || ws.send(JSON.stringify({toolResponse: {functionResponses: a}}))); }
        const c = m.serverContent; if (!c) return;
        if (c.interrupted) { quiet(r); r.answering = r.skip = false; if (!r.held) on.state(waiting(r)); }
        if (c.inputTranscription) { on.words('me', c.inputTranscription.text); note(r, 'me', c.inputTranscription.text); }
        // After a new press, the rest of the old answer is dropped.
        if (!r.skip) { if (c.outputTranscription) { r.told += c.outputTranscription.text || ''; on.words('agent', c.outputTranscription.text); note(r, 'eva', c.outputTranscription.text); } ((c.modelTurn || {}).parts || []).forEach(p => p.inlineData && play(r, p.inlineData.data)); }
        if (c.groundingMetadata && r.line && r.line.who === 'eva') r.line.web = true;
        if (c.groundingMetadata && !r.skip && on.web) on.web(c.groundingMetadata);
        if (c.modelTurn) r.answering = true;
        if (c.turnComplete) { cut(r); flush(r); promised(r); r.told = ''; r.offered = false; r.answering = r.skip = false; on.turn(); r.busy = performance.now(); if (r.ptt && !r.held && !r.playing.size) on.state(waiting(r)); }
      };
      ws.onclose = e => { if (!r.over) stop(r, e.code === 1000 ? '' : 'away'); };
    } catch (e) { stop(r, e.kind || 'away', e.say); }
  }
  addEventListener('pagehide', () => run && stop(run));
  return {
    call: () => run || start('live'), stop: () => run && stop(run), release, busy: () => !!run, asking: () => !!run && !run.mic,
    press() { if (held) return; held = true; if (!run) start('ptt'); else if (run.ptt && run.mic) speak(run); },
    mute() { if (!run) return false; run.muted = !run.muted; if (!run.playing.size) on.state(waiting(run)); return run.muted; },
  };
};
})();
