/* Seller ID and photo: the same steps on the computer and on the phone. Pictures are made smaller here, then sent; none is kept on the device. */
window.RaSellerId = o => {
  const $ = s => document.querySelector(s), says = (t, bad) => { const e = $('#sid-say'); e.textContent = t || ''; e.className = 'sid-say' + (bad ? ' bad' : ''); };
  async function send(url, body) {
    let r; try { r = await fetch(url, {method: 'POST', credentials: 'same-origin', headers: {Accept: 'application/json', 'X-CSRF-TOKEN': o.csrf, ...(body instanceof FormData ? {} : {'Content-Type': 'application/json'})}, body: body instanceof FormData ? body : JSON.stringify(body || {})}); } catch (e) { throw 'No internet just now. Try again.'; }
    const j = await r.json().catch(() => ({})); if (!r.ok) throw r.status === 419 ? 'This page is out of date. Refresh it.' : (j.errors && Object.values(j.errors)[0][0]) || j.message || 'Not saved. Try again.'; return j;
  }

  /* ---- Telling the seller ---- */
  const pad = $('#sid-pad'), ok = $('#sid-ok'), next = $('#sid-next'); let drawn = false;
  const ready = () => { if (next) next.disabled = !(drawn || ok.checked); };
  if (pad) {
    const c = pad.getContext('2d'); let on = false;
    const fit = () => { const r = pad.getBoundingClientRect(), k = Math.min(2, devicePixelRatio || 1); if (!r.width || drawn) return; pad.width = r.width * k; pad.height = r.height * k; c.scale(k, k); c.lineWidth = 2.5; c.lineCap = c.lineJoin = 'round'; c.strokeStyle = '#132c4c'; };
    const at = e => { const r = pad.getBoundingClientRect(); return [e.clientX - r.left, e.clientY - r.top]; };
    fit(); addEventListener('resize', fit);
    pad.addEventListener('pointerdown', e => { on = true; pad.setPointerCapture(e.pointerId); c.beginPath(); c.moveTo(...at(e)); e.preventDefault(); });
    pad.addEventListener('pointermove', e => { if (!on) return; c.lineTo(...at(e)); c.stroke(); if (!drawn) { drawn = true; pad.parentNode.classList.add('on'); ready(); } });
    ['pointerup', 'pointercancel'].forEach(n => pad.addEventListener(n, () => { on = false; }));
    $('#sid-clear').onclick = () => { c.clearRect(0, 0, pad.width, pad.height); drawn = false; pad.parentNode.classList.remove('on'); fit(); ready(); };
    ok.onchange = ready; ready();
    next.onclick = async () => { next.disabled = true; says(''); try { await send(o.told, drawn ? {signature: pad.toDataURL('image/png')} : {ok: true}); told(); } catch (e) { says(e, true); ready(); } };
  }
  function told() { $('#sid-told').hidden = true; $('#sid-pics').hidden = false; o.onTold && o.onTold(); }

  /* ---- Pictures ---- */
  async function smaller(file) {
    const u = URL.createObjectURL(file);
    try {
      const i = await new Promise((y, n) => { const x = new Image(); x.onload = () => y(x); x.onerror = n; x.src = u; }), k = Math.min(1, 1800 / Math.max(i.naturalWidth, i.naturalHeight)), c = document.createElement('canvas');
      c.width = Math.round(i.naturalWidth * k); c.height = Math.round(i.naturalHeight * k); c.getContext('2d').drawImage(i, 0, 0, c.width, c.height);
      const b = await new Promise(y => c.toBlob(y, 'image/jpeg', .88)); return b || file;
    } catch (e) { return file; } finally { URL.revokeObjectURL(u); }
  }
  async function add(kind, file) {
    const t = $(`[data-kind=${kind}]`), b = t.querySelector('.sid-state'); t.classList.add('busy'); b.textContent = 'Saving'; says('');
    try { const f = new FormData(); f.append('picture', await smaller(file), 'picture.jpg'); await send(o.put[kind], f); done(kind); } catch (e) { b.textContent = t.classList.contains('has') ? 'Added' : 'Not added'; says(e, true); }
    t.classList.remove('busy');
  }
  function done(kind) { const t = $(`[data-kind=${kind}]`); t.classList.add('has'); t.querySelector('.sid-state').textContent = 'Added'; t.querySelector('.sid-take').textContent = 'Take again'; o.onAdded && o.onAdded(kind); }
  document.querySelectorAll('[data-kind] input[type=file]').forEach(i => i.onchange = () => { if (i.files[0]) add(i.closest('[data-kind]').dataset.kind, i.files[0]); i.value = ''; });

  /* ---- The laptop's own camera ---- */
  const cam = $('#sid-cam');
  if (cam) {
    const v = cam.querySelector('video'), shot = cam.querySelector('canvas'), b = n => cam.querySelector('[data-b=' + n + ']'); let stream = null, kind = '';
    const stop = () => { stream && stream.getTracks().forEach(t => t.stop()); stream = null; v.srcObject = null; shot.width = shot.height = 0; };
    const live = on => { v.hidden = !on; shot.hidden = on; b('take').hidden = !on; b('use').hidden = b('again').hidden = on; };
    document.querySelectorAll('.sid-take').forEach(t => t.onclick = async () => {
      kind = t.closest('[data-kind]').dataset.kind; says('');
      try { stream = await navigator.mediaDevices.getUserMedia({video: {width: {ideal: 1920}, height: {ideal: 1080}}, audio: false}); } catch (e) { return says(e && e.name === 'NotAllowedError' ? 'The camera is blocked. Allow it in the browser, use a phone, or choose a picture.' : 'No camera was found on this computer. Use a phone, or choose a picture.', true); }
      cam.querySelector('h2').textContent = kind !== 'person' ? 'Hold the ID close to the camera' : 'Photo of the seller'; v.srcObject = stream; live(true); cam.showModal(); v.play().catch(() => {});
    });
    b('take').onclick = () => { if (!v.videoWidth) return; shot.width = v.videoWidth; shot.height = v.videoHeight; shot.getContext('2d').drawImage(v, 0, 0); live(false); };
    b('again').onclick = () => live(true);
    b('use').onclick = () => shot.toBlob(f => { cam.close(); add(kind, f); }, 'image/jpeg', .92);
    b('close').onclick = () => cam.close(); cam.addEventListener('close', stop); addEventListener('pagehide', stop);
  }
  return {says, send, told, done};
};
