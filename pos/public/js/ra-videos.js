/* Video maker: films a clip, sends it in small pieces, and puts the finished video together in this browser. No outside service. */
window.RaVideo = (() => {
  const W = 720, H = 1280, FONT = 'Inter, system-ui, -apple-system, "Segoe UI", Arial, sans-serif', BLUE = '#1b6fdb', INK = '#111827';
  const START = 3, END = 4;
  // MP4 first: every social app takes it. Older browsers only make WebM.
  const type = () => ['video/mp4;codecs=avc1.42E01F,mp4a.40.2', 'video/mp4;codecs=avc1.42E01E,mp4a.40.2', 'video/mp4', 'video/webm;codecs=vp8,opus', 'video/webm'].find(t => window.MediaRecorder && MediaRecorder.isTypeSupported(t)) || '';
  const wait = ms => new Promise(r => setTimeout(r, ms));

  /** Sends a file in 1 MB pieces. A lost piece is tried again; the server says where to carry on from. */
  async function send(url, csrf, blob, onPart = () => {}, more = {}) {
    const SIZE = 1048576; let at = 0, bad = 0;
    while (at < blob.size) {
      const end = Math.min(at + SIZE, blob.size), f = new FormData();
      f.append('piece', blob.slice(at, end), 'piece'); f.append('at', at); f.append('last', end === blob.size ? 1 : 0); Object.entries(more).forEach(([k, v]) => f.append(k, v));
      let r = null, j = {};
      try { r = await fetch(url, {method: 'POST', body: f, credentials: 'same-origin', headers: {Accept: 'application/json', 'X-CSRF-TOKEN': csrf}}); j = await r.json().catch(() => ({})); } catch (e) {}
      if (r && r.ok && Number.isInteger(j.have) && j.have !== at) { at = j.have; bad = 0; onPart(at / blob.size); continue; }
      if (r && [403, 404, 410, 419, 422].includes(r.status)) throw {say: r.status === 419 ? 'This page is out of date. Refresh it and try again.' : (j.errors && Object.values(j.errors)[0][0]) || j.message || 'Could not send the video.'};
      if (++bad > 6) throw {say: 'The connection keeps dropping. Check your internet and try again.'};
      await wait(700 * bad);
    }
  }

  /** The camera screen: one round button. Resolves with the filmed clip. */
  function camera(box, seconds) {
    const v = box.querySelector('video'), b = box.querySelector('[data-rec]'), say = box.querySelector('[data-say]'), first = say.textContent;
    let stream = null, rec = null, clock = null, over = false, done;
    const stop = () => { over = true; clearInterval(clock); if (rec && rec.state !== 'inactive') { rec.onstop = null; rec.stop(); } stream && stream.getTracks().forEach(t => t.stop()); stream = null; v.srcObject = null; box.classList.remove('rec'); say.textContent = first; b.onclick = null; };
    const clip = new Promise((ok, no) => {
      done = ok; b.disabled = true;
      if (!navigator.mediaDevices || !window.MediaRecorder) return no({say: 'This browser cannot film here.'});
      navigator.mediaDevices.getUserMedia({video: {facingMode: 'environment', width: {ideal: 1280}, height: {ideal: 720}, frameRate: {ideal: 30, max: 30}}, audio: {echoCancellation: true, noiseSuppression: true}}).then(s => {
        if (over) return s.getTracks().forEach(t => t.stop());
        stream = s; v.muted = true; v.srcObject = s; v.play().catch(() => {}); b.disabled = false;
      }, e => no({say: e.name === 'NotFoundError' ? 'No camera was found.' : 'The camera is blocked. Allow the camera and microphone for this page, then try again.'}));
      b.onclick = () => {
        if (rec) { if (performance.now() - rec.t0 > 2000) rec.stop(); return; }
        const parts = [], t = type(); rec = new MediaRecorder(stream, {mimeType: t || undefined, videoBitsPerSecond: 5e6}); rec.t0 = performance.now();
        rec.ondataavailable = e => e.data.size && parts.push(e.data);
        rec.onstop = () => { const c = new Blob(parts, {type: (rec.mimeType || t || 'video/mp4').split(';')[0]}); stop(); ok(c); };
        rec.start(1000); box.classList.add('rec'); b.setAttribute('aria-label', 'Stop filming');
        const tick = () => { const s = (performance.now() - rec.t0) / 1000; box.style.setProperty('--p', Math.min(1, s / seconds)); say.textContent = Math.max(0, Math.ceil(seconds - s)) + ' seconds left. Tap to stop.'; if (s >= seconds) rec.stop(); };
        tick(); clock = setInterval(() => rec.state === 'recording' && tick(), 200);
      };
    });
    return {clip, stop};
  }

  /** Opens a clip (or a sample picture) so it can be drawn. */
  async function open(src) {
    if (typeof src === 'string') { const i = new Image(); i.src = src; await i.decode(); return {pic: i, w: i.naturalWidth, h: i.naturalHeight, length: 5, close() {}}; }
    const v = document.createElement('video'); v.playsInline = true; v.preload = 'auto'; v.src = URL.createObjectURL(src); v.style.cssText = 'position:fixed;left:0;top:0;width:1px;height:1px;opacity:0;pointer-events:none'; document.body.append(v);
    const close = () => { v.pause(); URL.revokeObjectURL(v.src); v.remove(); };
    const ok = await Promise.race([new Promise(r => { v.onloadeddata = () => r(true); v.onerror = () => r(false); v.load(); }), wait(15000).then(() => false)]);
    if (!ok || !v.videoWidth) { close(); throw {say: 'This video cannot be opened here. Film it with your phone instead.'}; }
    return {vid: v, w: v.videoWidth, h: v.videoHeight, length: null, close};
  }

  /** Draws any moment of the video: the start, the clip with the shop's name and phone, or the end. */
  function painter(canvas, media, shop, text, logo) {
    if (canvas.width !== W) { canvas.width = W; canvas.height = H; }
    const g = canvas.getContext('2d'), v = media.vid;
    const words = (s, size, max, weight = 800) => { const lines = []; let l = ''; g.font = `${weight} ${size}px ${FONT}`; for (const w of s.split(/\s+/)) { const n = l ? l + ' ' + w : w; if (g.measureText(n).width > max && l) { lines.push(l); l = w; } else l = n; } if (l) lines.push(l); return lines; };
    const fit = (s, size, max, weight) => { do { g.font = `${weight} ${size}px ${FONT}`; if (g.measureText(s).width <= max) break; } while ((size -= 2) > 18); };
    const box = (x, y, w, h, r) => { g.beginPath(); g.roundRect ? g.roundRect(x, y, w, h, r) : g.rect(x, y, w, h); g.fill(); };
    const picture = zoom => { const w = media.w, h = media.h, s = Math.max(W / w, H / h) * zoom; g.drawImage(media.pic || v, (W - w * s) / 2, (H - h * s) / 2, w * s, h * s); };
    const mark = (x, y, s) => { if (logo) { const k = Math.min(s / logo.naturalWidth, s / logo.naturalHeight), w = logo.naturalWidth * k, h = logo.naturalHeight * k; g.drawImage(logo, x + (s - w) / 2, y + (s - h) / 2, w, h); return; } g.fillStyle = BLUE; box(x, y, s, s, s * .24); g.fillStyle = '#fff'; g.textAlign = 'center'; g.font = `800 ${s * .6}px ${FONT}`; g.fillText((shop.name || '?')[0].toUpperCase(), x + s / 2, y + s * .53); };
    return (phase, t) => {
      g.fillStyle = INK; g.fillRect(0, 0, W, H); g.textBaseline = 'middle'; g.textAlign = 'center';
      if (phase === 'start') {
        picture((media.pic ? 1.22 : 1) + .16 * (1 - t / START)); g.fillStyle = 'rgba(10,18,40,.58)'; g.fillRect(0, 0, W, H);
        const lines = words(text.start, 104, W - 110); let n = 0; const top = H / 2 - (lines.length - 1) * 62;
        lines.forEach((l, i) => { const p = Math.max(0, Math.min(1, (t - .1 - i * .45) / .22)); if (!p) return; n++; g.save(); g.translate(W / 2, top + i * 124); g.scale(1.5 - .5 * p, 1.5 - .5 * p); g.globalAlpha = p; g.fillStyle = i % 2 ? '#ffd23f' : '#fff'; fit(l, 104, W - 110, 800); g.fillText(l, 0, 0); g.restore(); });
      } else if (phase === 'clip') {
        picture(media.pic ? 1.22 + .02 * t : 1);
        g.font = `700 34px ${FONT}`; const name = shop.name.length > 26 ? shop.name.slice(0, 25) + '…' : shop.name, w = g.measureText(name).width; g.fillStyle = '#fff'; box(44, 52, w + 112, 92, 24); mark(62, 68, 60); g.textAlign = 'left'; g.fillStyle = INK; g.font = `700 34px ${FONT}`; g.fillText(name, 136, 99);
        const up = 160 * Math.min(1, t / .35); g.fillStyle = BLUE; g.fillRect(0, H - up, W, up); g.fillStyle = '#fff'; g.textAlign = 'center'; const y = H - up; fit(text.line, 50, W - 80, 800); g.fillText(text.line, W / 2, text.phone ? y + 58 : y + 80); if (text.phone) { g.font = `500 38px ${FONT}`; g.fillText(text.phone, W / 2, y + 114); }
      } else {
        g.fillStyle = BLUE; g.fillRect(0, 0, W, H); const p = Math.min(1, t / .4); g.globalAlpha = p; g.fillStyle = '#fff'; box(W / 2 - 130, 380 - 30 * (1 - p), 260, 260, 56); mark(W / 2 - 100, 410 - 30 * (1 - p), 200); g.fillStyle = '#fff'; g.textAlign = 'center'; fit(shop.name, 76, W - 90, 800); g.fillText(shop.name, W / 2, 740); g.font = `500 42px ${FONT}`; g.fillText(text.line, W / 2, 820); if (text.phone) { fit(text.phone, 84, W - 90, 800); g.fillText(text.phone, W / 2, 940); } g.globalAlpha = 1;
      }
    };
  }

  /** Plays the whole video on a canvas; with record: true it also returns the finished file. */
  function show(canvas, media, shop, text, {seconds, logo, record = false, onTime = () => {}}) {
    const v = media.vid, paint = painter(canvas, media, shop, text, logo); let phase = 'start', t0 = performance.now(), over = false, frame = 0, finish, failed;
    const promise = new Promise((ok, no) => { finish = ok; failed = no; });
    const AC = window.AudioContext || window.webkitAudioContext, ac = media.ac || (media.ac = new AC()); ac.resume();
    const out = ac.createGain(), tap = record ? ac.createMediaStreamDestination() : null; out.connect(record ? tap : ac.destination);
    if (v) { media.sound = media.sound || ac.createMediaElementSource(v); media.sound.disconnect(); media.sound.connect(out); v.pause(); v.currentTime = 0; v.play().then(() => phase === 'start' && !over && (v.pause(), v.currentTime = 0)).catch(() => {}); }
    const note = (at, f, len, vol, kind = 'sine', to = f) => { const o = ac.createOscillator(), n = ac.createGain(), s = ac.currentTime + at; o.type = kind; o.frequency.setValueAtTime(f, s); o.frequency.exponentialRampToValueAtTime(to, s + len); n.gain.setValueAtTime(vol, s); n.gain.exponentialRampToValueAtTime(0.001, s + len); o.connect(n); n.connect(out); o.start(s); o.stop(s + len); };
    [0, .75, 1.5, 2.25].forEach((s, i) => { note(s, 150, .3, .7, 'sine', 45); note(s + .375, 330 * [1, 1.12, 1.26, 1.5][i], .22, .12, 'triangle'); }); note(2.6, 200, .4, .12, 'sawtooth', 1200);
    const draw = t => paint(phase, t);
    let rec = null; const parts = [];
    if (record) {
      const s = canvas.captureStream(30); s.addTrack(tap.stream.getAudioTracks()[0]); const t = type();
      if (!t) { over = true; failed({say: 'This browser cannot make videos. Try the latest Chrome, Edge or Safari.'}); }
      else { draw(0); rec = new MediaRecorder(s, {mimeType: t, videoBitsPerSecond: 5e6, audioBitsPerSecond: 128e3}); rec.ondataavailable = e => e.data.size && parts.push(e.data); rec.onstop = () => { s.getTracks().forEach(x => x.stop()); failed ? finish(new Blob(parts, {type: t.split(';')[0]})) : 0; }; rec.start(1000); }
    }
    const close = () => { over = true; cancelAnimationFrame(frame); v && v.pause(); out.disconnect(); document.removeEventListener('visibilitychange', hidden); };
    const stop = why => { if (over) return; close(); if (rec) { rec.onstop = null; rec.state !== 'inactive' && rec.stop(); } why ? failed(why) : finish(null); };
    const hidden = () => document.hidden && stop(record ? {say: 'The page was left while the video was being made. Keep it open and try again.'} : null);
    document.addEventListener('visibilitychange', hidden);
    const length = v ? Math.min(seconds, isFinite(v.duration) ? v.duration : seconds) : media.length, total = START + length + END; let clipEnd = 0;
    (function loop() {
      if (over) return; const now = performance.now(); let t = (now - t0) / 1000;
      if (phase === 'start' && t >= START) { phase = 'clip'; t0 = now; t = 0; if (v) { v.currentTime = 0; v.play().catch(() => stop({say: 'The clip did not play. Try again.'})); } }
      if (phase === 'clip') { const at = v ? v.currentTime : t; if (v ? v.ended || at >= seconds || t > seconds + 5 : t >= length) { phase = 'end'; clipEnd = at; t0 = now; t = 0; v && v.pause(); [392, 494, 587, 784].forEach((f, i) => note(i * .11, f, 1.2, .14, 'triangle')); } else t = at; }
      if (phase === 'end' && t >= END) { draw(t); if (rec) { close(); rec.stop(); } else { close(); finish(null); } return; }
      draw(t); onTime(Math.min(1, (phase === 'start' ? t : phase === 'clip' ? START + t : START + clipEnd + t) / total)); frame = requestAnimationFrame(loop);
    })();
    return {promise, stop: () => stop(null)};
  }
  /** One still frame, for before Play is pressed. */
  const still = (canvas, media, shop, text, logo) => painter(canvas, media, shop, text, logo)('clip', 1);
  return {send, camera, open, show, still, type, START, END};
})();
