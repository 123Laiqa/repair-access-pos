/* Logins: passwords are locked and opened here, in the person's own browser. The store's key is made here and leaves only
   locked: once per device (with the passkey's own secret, or a key this browser keeps and cannot show) and once with the
   recovery code. The server never gets the key, the recovery code or a password. */
(() => {
const root = document.querySelector('[data-logins]'); if (!root) return;
const $ = (q, e = root) => e.querySelector(q), base = root.dataset.logins, csrf = root.dataset.csrf, C = window.crypto && crypto.subtle, enc = new TextEncoder(), dec = new TextDecoder();
const b64 = b => btoa(String.fromCharCode(...new Uint8Array(b))).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
const un64 = s => Uint8Array.from(atob(s.replace(/-/g, '+').replace(/_/g, '/')), c => c.charCodeAt(0));
const rnd = n => crypto.getRandomValues(new Uint8Array(n));
const LETTERS = '23456789ABCDEFGHJKMNPQRSTUVWXYZ';

/* ---- Locking ---- */
const aes = (raw, uses) => C.importKey('raw', raw, 'AES-GCM', false, uses);
const lock = async (key, bytes, about) => { const iv = rnd(12), c = new Uint8Array(await C.encrypt({name: 'AES-GCM', iv, additionalData: enc.encode(about)}, key, bytes)), o = new Uint8Array(12 + c.length); o.set(iv); o.set(c, 12); return b64(o); };
const unlock = async (key, text, about) => { const a = un64(text); return new Uint8Array(await C.decrypt({name: 'AES-GCM', iv: a.slice(0, 12), additionalData: enc.encode(about)}, key, a.slice(12))); };
const derive = async (secret, salt, info) => new Uint8Array(await C.deriveBits({name: 'HKDF', hash: 'SHA-256', salt, info: enc.encode(info)}, await C.importKey('raw', secret, 'HKDF', false, ['deriveBits']), 256));
const KEY = 'ra-logins-key';

function newCode() { let c = ''; while (c.length < 28) { const b = rnd(1)[0]; if (b < 248) c += LETTERS[b % 31]; } return c.match(/.{4}/g).join('-'); }
const cleanCode = t => t.toUpperCase().replace(/[^A-Z0-9]/g, '');
async function fromCode(code) { const s = enc.encode(cleanCode(code)); return {check: b64(await derive(s, enc.encode('ra-logins'), 'check')), key: await aes(await derive(s, enc.encode('ra-logins'), 'wrap'), ['encrypt', 'decrypt'])}; }

/* ---- A key this browser keeps and never shows, for devices whose passkey has no secret of its own ---- */
const db = () => new Promise((ok, no) => { const r = indexedDB.open('ra-logins', 1); r.onupgradeneeded = () => r.result.createObjectStore('keys'); r.onsuccess = () => ok(r.result); r.onerror = () => no(r.error); });
const kept = async (mode, id, val) => { const d = await db(); return new Promise((ok, no) => { const s = d.transaction('keys', mode).objectStore('keys'), r = val ? s.put(val, id) : s.get(id); r.onsuccess = () => ok(r.result); r.onerror = () => no(r.error); }); };

async function post(path, body) {
  const r = await fetch(base + '/' + path, {method: 'POST', credentials: 'same-origin', headers: {'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf}, body: JSON.stringify(body || {})});
  let d = {}; try { d = await r.json(); } catch (e) {}
  if (!r.ok) throw new Error(d.errors ? Object.values(d.errors)[0][0] : r.status === 419 || r.status === 401 ? 'You have been signed out. Refresh the page and sign in.' : d.message || 'That did not work. Please try again.');
  return d;
}
const why = e => e && (e.name === 'NotAllowedError' || e.name === 'AbortError') ? 'Your device check was cancelled. Nothing was shown.' : e && e.name === 'InvalidStateError' ? 'This device is already added.' : (e && e.message) || 'That did not work. Please try again.';

/* ---- Your fingerprint, face or screen lock ---- */
async function makePasskey() {
  const q = await post('question'), salt = rnd(32), me = root.dataset.me;
  const c = await navigator.credentials.create({publicKey: {challenge: un64(q.challenge), rp: {id: location.hostname, name: 'POS Logins'}, user: {id: rnd(32), name: me, displayName: me},
    pubKeyCredParams: [{type: 'public-key', alg: -7}, {type: 'public-key', alg: -257}], excludeCredentials: q.devices.map(d => ({type: 'public-key', id: un64(d.id)})),
    authenticatorSelection: {userVerification: 'required', residentKey: 'preferred'}, attestation: 'none', timeout: 90000, extensions: {prf: {eval: {first: salt}}}}});
  const r = c.response, x = c.getClientExtensionResults().prf || {}, id = b64(c.rawId), out = {client: b64(r.clientDataJSON), auth: b64(r.getAuthenticatorData()), public_key: b64(r.getPublicKey()), alg: r.getPublicKeyAlgorithm(), credential_id: id, salt: b64(salt)};
  if (x.results && x.results.first) return {out: {...out, mode: 'prf'}, key: await aes(await derive(x.results.first, salt, KEY), ['encrypt'])};
  if (x.enabled) { // some devices give the secret only when the passkey is used, so use it once now
    const g = await navigator.credentials.get({publicKey: {challenge: rnd(32), rpId: location.hostname, userVerification: 'required', allowCredentials: [{type: 'public-key', id: c.rawId}], extensions: {prf: {eval: {first: salt}}}}});
    const y = (g.getClientExtensionResults().prf || {}).results; if (y && y.first) return {out: {...out, mode: 'prf'}, key: await aes(await derive(y.first, salt, KEY), ['encrypt'])};
  }
  const key = await C.generateKey({name: 'AES-GCM', length: 256}, false, ['encrypt', 'decrypt']); await kept('readwrite', id, key);
  return {out: {...out, mode: 'device'}, key};
}
async function mine() { const q = await post('question'), ok = []; for (const d of q.devices) if (d.mode === 'prf' || await kept('readonly', d.id).catch(() => null)) ok.push(d); return {q, ok}; }
// Asks the device, then gives back the store's key (as bytes) and whatever else the server handed over.
async function check() {
  const {q, ok} = await mine(); if (!ok.length) { $('[data-add-device]').open = true; $('[data-add-device]').scrollIntoView({block: 'center'}); throw new Error('This device is not added yet. Add it below with your recovery code.'); }
  const by = {}; ok.filter(d => d.mode === 'prf').forEach(d => by[d.id] = {first: un64(d.salt)});
  const ask = {publicKey: {challenge: un64(q.challenge), rpId: location.hostname, userVerification: 'required', timeout: 90000, allowCredentials: ok.map(d => ({type: 'public-key', id: un64(d.id)})), ...(Object.keys(by).length ? {extensions: {prf: {evalByCredential: by}}} : {})}};
  let g; try { g = await navigator.credentials.get(ask); } catch (e) { if (e.name === 'NotAllowedError') { $('[data-add-device]').open = true; throw new Error('Your device check did not finish, so nothing was opened. New phone or computer? Add it below with your recovery code.'); } throw e; }
  const r = g.response; return {id: b64(g.rawId), prf: ((g.getClientExtensionResults().prf || {}).results || {}).first, answer: {client: b64(r.clientDataJSON), auth: b64(r.authenticatorData), signature: b64(r.signature), credential_id: b64(g.rawId)}};
}
async function open(uid) {
  const c = await check(), d = await post('open', {...c.answer, ...(uid ? {uid} : {})});
  const key = d.mode === 'prf' ? (c.prf ? await aes(await derive(c.prf, un64(d.salt), KEY), ['decrypt']) : null) : await kept('readonly', c.id);
  if (!key) throw new Error('This device could not open your logins. Add it again with your recovery code.');
  return {raw: await unlock(key, d.wrap, KEY), secret: d.secret};
}

/* ---- Showing one password, for half a minute ---- */
let shown = null; const hide = () => { if (shown) { clearTimeout(shown.t); shown.box.remove(); shown.dots.hidden = false; shown.b.hidden = false; shown = null; } };
function show(row, text) {
  hide(); const dots = $('[data-dots]', row), b = $('[data-view]', row), box = document.createElement('span'); box.setAttribute('data-ra-sensitive', ''); dots.after(box);
  // A closed box: other scripts on this page, Eva included, can't read what is inside.
  const s = box.attachShadow({mode: 'closed'}), st = document.createElement('style'), p = document.createElement('code'), c = document.createElement('button'), h = document.createElement('button');
  st.textContent = ':host{display:inline-flex;flex-wrap:wrap;gap:8px;align-items:center}code{font:600 16px/1.5 ui-monospace,monospace;background:#eef3f8;color:#10263f;border-radius:8px;padding:8px 10px;overflow-wrap:anywhere;user-select:all}button{font:600 14px/1 inherit;font-family:inherit;min-height:44px;padding:0 14px;border:1px solid #8093a7;border-radius:10px;background:#fff;color:#10263f;cursor:pointer}button:focus-visible{outline:3px solid #1561ba;outline-offset:2px}';
  p.textContent = text; c.type = h.type = 'button'; c.textContent = 'Copy'; h.textContent = 'Hide'; s.append(st, p, c, h); dots.hidden = b.hidden = true;
  c.onclick = async () => { try { await navigator.clipboard.writeText(text); c.textContent = 'Copied'; setTimeout(() => navigator.clipboard.writeText('').catch(() => {}), 45000); } catch (e) { c.textContent = 'Select it and copy'; } };
  h.onclick = () => { hide(); b.focus(); }; shown = {box, dots, b, t: setTimeout(hide, 30000)}; h.focus();
}
document.addEventListener('visibilitychange', () => document.hidden && hide()); addEventListener('pagehide', hide);

const say = (t, bad) => { const n = $('[data-say]'); n.textContent = t; n.hidden = !t; n.classList.toggle('error', !!bad); if (t) n.scrollIntoView({block: 'nearest'}); };
async function run(b, work) { if (b.disabled) return; const was = b.textContent; b.disabled = true; b.textContent = 'One moment…'; say(''); try { await work(); } catch (e) { say(why(e), true); } finally { b.disabled = false; b.textContent = was; } }

if (!C || !window.PublicKeyCredential) { say('This browser can\'t check your fingerprint, face or screen lock, so Logins won\'t work here. Use an up-to-date Chrome, Edge or Safari.', true); root.querySelectorAll('[data-needs]').forEach(b => b.disabled = true); return; }

/* ---- Recovery code: shown, saved, typed back ---- */
let fresh = null;
function showCode(after) { const box = $('[data-code-box]'), code = newCode(), s = box._s || (box._s = $('[data-code]', box).attachShadow({mode: 'closed'}));
  s.innerHTML = '<style>code{font:700 20px/1.6 ui-monospace,monospace;user-select:all;overflow-wrap:anywhere}</style><code></code>'; s.lastChild.textContent = code; $('[data-code-again]', box).value = ''; box.hidden = false; box.scrollIntoView({block: 'center'}); fresh = {code, after};
  $('[data-code-save]', box).onclick = () => { const u = URL.createObjectURL(new Blob(['POS Logins recovery code\n\n' + code + '\n\nThis is the only way back to your saved passwords if you lose your phone or computer.\nNobody else has it, not even support. Keep it somewhere safe.\n'], {type: 'text/plain'})), a = document.createElement('a'); a.href = u; a.download = 'pos-logins-recovery-code.txt'; a.click(); URL.revokeObjectURL(u); };
}
$('[data-code-done]').onclick = e => run(e.currentTarget, async () => { if (!fresh) return; const want = cleanCode(fresh.code).slice(-4); if (cleanCode($('[data-code-again]').value) !== want) throw new Error('Type the last 4 letters of the recovery code you saved.'); await fresh.after(fresh.code); fresh = null; });
const nameOf = () => (/iPhone/.test(navigator.userAgent) ? 'iPhone' : /iPad/.test(navigator.userAgent) ? 'iPad' : /Android/.test(navigator.userAgent) ? 'Android phone' : /Mac/.test(navigator.userAgent) ? 'Mac' : /Windows/.test(navigator.userAgent) ? 'Windows computer' : 'Computer');

const start = $('[data-start]'); if (start) start.onclick = () => { start.closest('.card').hidden = true; showCode(async code => { // set up: code first, so it is saved before anything can depend on it
  const raw = rnd(32), pk = await makePasskey(), rc = await fromCode(code);
  await post('set-up', {...pk.out, name: nameOf(), wrap: await lock(pk.key, raw, KEY), recovery_check: rc.check, recovery_wrap: await lock(rc.key, raw, KEY)}); raw.fill(0); location.reload();
}); };
const again = $('[data-new-code]'); if (again) again.onclick = e => run(e.currentTarget, async () => { const o = await open(); showCode(async code => { const c = await check(), rc = await fromCode(code); await post('recovery-code', {...c.answer, recovery_check: rc.check, recovery_wrap: await lock(rc.key, o.raw, KEY)}); o.raw.fill(0); $('[data-code-box]').hidden = true; say('New recovery code saved. The old one no longer works.'); }); });
const add = $('[data-add-form]'); if (add) add.onsubmit = e => { e.preventDefault(); run($('button', add), async () => {
  const code = $('[name=recovery]', add), rc = await fromCode(code.value), w = await post('recover', {recovery_check: rc.check}), raw = await unlock(rc.key, w.wrap, KEY), pk = await makePasskey();
  await post('devices', {...pk.out, name: nameOf(), wrap: await lock(pk.key, raw, KEY), recovery_check: rc.check}); raw.fill(0); code.value = ''; location.reload(); }); };

/* ---- The list ---- */
const find = $('[data-find]'), rows = [...root.querySelectorAll('[data-login]')];
const filter = () => { const w = find.value.toLowerCase().split(/\s+/).filter(Boolean); let n = 0; rows.forEach(r => { const t = r.dataset.login.toLowerCase(); r.hidden = !w.every(k => t.includes(k)); n += !r.hidden; }); $('[data-none]').hidden = n > 0 || !rows.length; hide(); };
if (find) { find.addEventListener('input', filter); const q = new URLSearchParams(location.search).get('q'); if (q) { find.value = q; filter(); } }
rows.forEach(r => { const d = JSON.parse(r.dataset.login), v = $('[data-view]', r);
  if (v) v.onclick = () => run(v, async () => { const o = await open(d.uid), k = await aes(o.raw, ['decrypt']); o.raw.fill(0); show(r, dec.decode(await unlock(k, o.secret, d.uid))); });
  $('[data-edit]', r).onclick = () => form(d); });

const dlg = $('[data-form]'), f = dlg && $('form', dlg);
function form(d) { hide(); f.reset(); f.dataset.uid = d ? d.uid : ''; $('h2', dlg).textContent = d ? 'Change login' : 'Add a login'; ['name', 'url', 'username', 'email'].forEach(n => f.elements[n].value = d ? d[n] : ''); $('[data-keep]', dlg).hidden = !(d && d.has); $('[data-delete]', dlg).hidden = !d; $('[data-form-say]', dlg).hidden = true; f.elements.secret.type = 'password'; dlg.showModal(); }
if (dlg) {
  root.querySelectorAll('[data-add]').forEach(b => b.onclick = () => form(null)); $('[data-cancel]', dlg).onclick = () => dlg.close(); dlg.addEventListener('close', () => f.elements.secret.value = '');
  $('[data-peek]', dlg).onclick = e => { const s = f.elements.secret, on = s.type === 'password'; s.type = on ? 'text' : 'password'; e.currentTarget.textContent = on ? 'Hide' : 'Show'; };
  const inside = async (b, work) => { const n = $('[data-form-say]', dlg), was = b.textContent; b.disabled = true; b.textContent = 'One moment…'; n.hidden = true; try { await work(); location.reload(); } catch (x) { n.textContent = why(x).replace('Nothing was shown.', 'Nothing was saved.'); n.hidden = false; b.disabled = false; b.textContent = was; } };
  f.onsubmit = e => { e.preventDefault(); inside($('[type=submit]', f), async () => {
    const uid = f.dataset.uid || crypto.randomUUID(), pw = f.elements.secret.value, out = {uid}; ['name', 'url', 'username', 'email'].forEach(n => out[n] = f.elements[n].value.trim()); if (out.url && !/^https?:\/\//i.test(out.url)) out.url = 'https://' + out.url;
    if (pw) { const o = await open(), k = await aes(o.raw, ['encrypt']); o.raw.fill(0); out.secret = await lock(k, enc.encode(pw), uid); } await post('save', out); }); };
  $('[data-delete]', dlg).onclick = e => { if (confirm('Delete this login and its password? This can\'t be undone.')) inside(e.currentTarget, () => post(f.dataset.uid + '/delete')); };
}
})();
