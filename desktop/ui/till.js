'use strict';
// Local till screen. Talks only to window.till (preload); no network access of its own.
const $ = id => document.getElementById(id);
const money = p => '£' + (p / 100).toFixed(2);
const pence = v => { const n = Number(String(v || '').replace(/[£,\s]/g, '')); return Number.isFinite(n) && n >= 0 ? Math.round(n * 100) : null; };
const el = (tag, attrs, ...kids) => { const e = document.createElement(tag); Object.assign(e, attrs || {}); kids.forEach(k => e.append(k)); return e; };
let products = [], basket = new Map(), pinFor = null, status = {};

function toast(msg) { const t = $('toast'); t.textContent = msg; t.hidden = false; clearTimeout(toast.t); toast.t = setTimeout(() => { t.hidden = true; }, 4500); }
function show(screen) { ['setup', 'signin', 'work'].forEach(s => { $(s).hidden = s !== screen; }); $('signout').hidden = screen !== 'work'; }

async function refresh() {
  status = await till.status();
  const conn = $('conn');
  if (status.stopped) { conn.textContent = 'Stopped'; conn.className = 'pill stopped'; }
  else if (status.canWorkOffline) { conn.textContent = 'Offline'; conn.className = 'pill offline'; }
  else { conn.textContent = status.configured ? 'Offline window ended' : 'Not set up'; conn.className = 'pill stopped'; }
  $('meta').replaceChildren(...(status.till ? [el('b', { textContent: status.till }), ' · ' + (status.branch || ''), status.staff ? ' · Signed in: ' : '', status.staff ? el('b', { textContent: status.staff.name }) : ''] : []));
  const b = $('banner');
  if (status.stopped) { b.className = 'banner bad'; b.textContent = status.stopped === 'locked' ? 'This shop is Privacy-Locked. Nothing more can be recorded; queued work is kept.' : 'This till has been removed from the shop. Queued work is kept until an owner enrols it again.'; b.hidden = false; }
  else if (status.configured && !status.canWorkOffline) { b.className = 'banner bad'; b.textContent = 'The offline window has ended. Reconnect to the internet to keep working.'; b.hidden = false; }
  else if (status.configured) {
    b.className = 'banner'; b.hidden = false;
    b.replaceChildren(el('span', { textContent: 'The POS cannot be reached. You can record cash sales and repair bookings until ' + new Date(status.offlineUntil).toLocaleString() + '. Waiting to send: ' + status.pending + '.' }),
      el('button', { className: 'btn light small', textContent: 'Try the POS again', onclick: () => till.openPos() }));
  } else b.hidden = true;
  $('qcount').textContent = status.pending;
  return status;
}

// ---- setup ---------------------------------------------------------------------
async function setupScreen() {
  show('setup');
  if (status.serverUrl) $('server').value = status.serverUrl;
  if (status.pairingCode) { $('pairing').hidden = false; $('code').textContent = status.pairingCode; poll(); }
}
$('getcode').onclick = async () => {
  try { const code = await till.setup($('server').value, $('tillname').value); $('pairing').hidden = false; $('code').textContent = code; poll(); }
  catch (e) { toast(e.message.replace(/^Error invoking remote method '[^']+': (Error: )?/, '')); }
};
function poll() {
  clearInterval(poll.t);
  poll.t = setInterval(async () => {
    const r = await till.claim().catch(() => 'offline');
    if (r === 'active') { clearInterval(poll.t); toast('Till approved.'); till.openPos(); }
    else if (r !== 'pending' && r !== 'offline') { clearInterval(poll.t); $('pairmsg').textContent = 'That code is no longer valid (' + r + '). Get a new one.'; }
  }, 4000);
}

// ---- sign in -----------------------------------------------------------------
const clean = e => String(e && e.message || e).replace(/^Error invoking remote method '[^']+': (Error: )?/, '');
async function signinScreen() {
  show('signin');
  const staff = await till.staff();
  $('nostaff').hidden = staff.length > 0;
  $('staff').replaceChildren(...staff.map(s => el('button', { className: 'staff', disabled: !status.canWorkOffline, onclick: () => openPin(s) },
    el('span', { className: 'avatar', textContent: s.name.split(/\s+/).map(w => w[0]).join('').slice(0, 2).toUpperCase() }),
    el('span', {}, el('b', { textContent: s.name }), el('small', { textContent: s.locked_until ? 'Locked until ' + new Date(s.locked_until).toLocaleTimeString() : s.role[0].toUpperCase() + s.role.slice(1) })))));
}
function dots() { $('dots').replaceChildren(...[0, 1, 2, 3, 4, 5].map(i => el('span', { className: i < $('pin').value.length ? 'on' : '' }))); }
function openPin(s) { pinFor = s; $('pinwho').textContent = s.name; $('pin').value = ''; $('pinerr').textContent = ''; dots(); $('pindlg').showModal(); $('pin').focus(); }
$('pad').replaceChildren(...['1', '2', '3', '4', '5', '6', '7', '8', '9', 'Clear', '0', '⌫'].map(k => el('button', { type: 'button', textContent: k, onclick: () => {
  const p = $('pin');
  if (k === 'Clear') p.value = ''; else if (k === '⌫') p.value = p.value.slice(0, -1); else if (p.value.length < 6) p.value += k;
  dots(); p.focus(); if (p.value.length === 6) $('pinform').requestSubmit();
} })));
$('pin').addEventListener('input', () => { $('pin').value = $('pin').value.replace(/\D/g, '').slice(0, 6); dots(); if ($('pin').value.length === 6) $('pinform').requestSubmit(); });
$('pincancel').onclick = () => $('pindlg').close();
$('pinform').addEventListener('submit', async e => {
  e.preventDefault();
  try { await till.signIn(pinFor.user_id, $('pin').value); $('pindlg').close(); await refresh(); workScreen(); }
  catch (err) { $('pinerr').textContent = clean(err); $('pin').value = ''; dots(); signinScreen(); }
});
$('signout').onclick = async () => { await till.signOut(); await refresh(); signinScreen(); };

// ---- work --------------------------------------------------------------------
async function workScreen() {
  show('work');
  products = await till.catalogue();
  renderProducts(); renderBasket();
}
document.querySelectorAll('.tab').forEach(t => t.onclick = () => {
  document.querySelectorAll('.tab').forEach(x => x.classList.toggle('active', x === t));
  ['sale', 'repair', 'queue'].forEach(n => { $('tab-' + n).hidden = n !== t.dataset.tab; });
  if (t.dataset.tab === 'queue') renderQueue();
});
function renderProducts() {
  const q = $('search').value.trim().toLowerCase();
  const list = products.filter(p => !q || [p.name, p.sku, p.barcode].some(v => v && String(v).toLowerCase().includes(q))).slice(0, 120);
  $('products').replaceChildren(...list.map(p => el('button', { className: 'product', onclick: () => add(p) },
    el('b', { textContent: p.name }), el('span', { textContent: money(p.price_pence) }), el('small', { textContent: (p.sku || '') + (p.branch_quantity != null ? ' · ' + p.branch_quantity + ' in stock' : '') }))));
  if (!list.length) $('products').replaceChildren(el('p', { className: 'empty', textContent: products.length ? 'No item matches.' : 'No items can be sold offline.' }));
}
$('search').addEventListener('input', renderProducts);
$('search').addEventListener('keydown', e => { // a barcode scanner types the code and presses Enter
  if (e.key !== 'Enter') return;
  const code = $('search').value.trim(); const hit = products.find(p => p.barcode === code || p.sku === code);
  if (hit) { add(hit); $('search').value = ''; renderProducts(); }
});
function add(p) { const l = basket.get(p.id) || { p, qty: 0 }; if (l.qty < 100) l.qty += 1; basket.set(p.id, l); renderBasket(); }
function total() { let t = 0; basket.forEach(l => { t += l.p.price_pence * l.qty; }); return t; }
function renderBasket() {
  $('lines').replaceChildren(...[...basket.values()].map(l => el('div', { className: 'line' },
    el('span', { className: 'n', textContent: l.p.name }),
    el('button', { textContent: '−', ariaLabel: 'One fewer', onclick: () => { l.qty -= 1; if (!l.qty) basket.delete(l.p.id); renderBasket(); } }),
    el('b', { textContent: String(l.qty) }),
    el('button', { textContent: '+', ariaLabel: 'One more', onclick: () => add(l.p) }),
    el('span', { textContent: money(l.p.price_pence * l.qty) }))));
  if (!basket.size) $('lines').replaceChildren(el('p', { className: 'tiny', textContent: 'Tap an item to add it.' }));
  const t = total(); $('total').textContent = money(t);
  $('quick').replaceChildren(...[t, Math.ceil(t / 500) * 500, Math.ceil(t / 1000) * 1000, Math.ceil(t / 2000) * 2000].filter((v, i, a) => v > 0 && a.indexOf(v) === i)
    .map(v => el('button', { textContent: money(v), onclick: () => { $('tendered').value = (v / 100).toFixed(2); renderChange(); } })));
  renderChange();
}
function renderChange() {
  const t = total(), cash = pence($('tendered').value);
  $('change').textContent = cash != null && cash >= t ? money(cash - t) : '—';
  $('takecash').disabled = !basket.size || cash == null || cash < t;
}
$('tendered').addEventListener('input', renderChange);
$('clear').onclick = () => { basket.clear(); $('tendered').value = ''; renderBasket(); };
$('takecash').onclick = async () => {
  try {
    const cash = pence($('tendered').value), t = total();
    const ref = await till.sale([...basket.values()].map(l => ({ productId: l.p.id, quantity: l.qty })), cash);
    toast('Sale recorded. Change ' + money(cash - t) + '. Reference ' + ref.slice(0, 8).toUpperCase() + '.');
    basket.clear(); $('tendered').value = ''; renderBasket(); refresh();
  } catch (e) { toast(clean(e)); if (/Sign in/.test(clean(e))) { await refresh(); signinScreen(); } }
};
$('repairform').addEventListener('submit', async e => {
  e.preventDefault();
  const quote = pence($('qt').value);
  if (quote == null) return toast('Enter the quote in pounds, for example 79.99.');
  const intake = { customer: { name: $('cn').value.trim(), phone: $('cp').value.trim() },
    device_brand: $('db').value.trim(), device_model: $('dm').value.trim(), imei_serial: $('im').value.trim() || null,
    fault: $('ft').value.trim(), quote_pence: quote };
  try { const ref = await till.repair(intake); toast('Booking saved. Reference ' + ref.slice(0, 8).toUpperCase() + '. The ticket number follows when the till reconnects.'); $('repairform').reset(); refresh(); }
  catch (err) { toast(clean(err)); if (/Sign in/.test(clean(err))) { await refresh(); signinScreen(); } }
});
const LABEL = { waiting: 'Waiting to send', posted: 'Sent', needs_review: 'Held for a manager', rejected: 'Not accepted', conflict: 'Not accepted', resolved: 'Resolved' };
async function renderQueue() {
  const rows = await till.history();
  $('qsub').textContent = status.lastSyncAt ? 'Last sent ' + new Date(status.lastSyncAt).toLocaleString() + '.' : 'Nothing sent yet.';
  $('qrows').replaceChildren(...rows.map(r => el('tr', {},
    el('td', { textContent: new Date(r.at).toLocaleString() }), el('td', { textContent: r.kind === 'cash_sale' ? 'Cash sale' : 'Repair booking' }),
    el('td', { textContent: r.sale_id ? 'Receipt #RA-' + String(r.sale_id).padStart(6, '0') : r.repair_id ? 'Ticket #' + r.repair_id : r.client_uuid.slice(0, 8).toUpperCase() }),
    el('td', {}, el('span', { className: 'st-' + r.status, textContent: LABEL[r.status] || r.status }), r.message ? el('div', { className: 'tiny', textContent: r.message }) : ''))));
  if (!rows.length) $('qrows').replaceChildren(el('tr', {}, el('td', { colSpan: 4, className: 'empty', textContent: 'No offline work yet.' })));
}
$('syncnow').onclick = async () => { const r = await till.sync(); toast(r === 'sent' ? 'Queued work sent.' : r === 'stopped' ? 'This till is stopped.' : 'Still offline. Work stays queued.'); await refresh(); renderQueue(); };

// ---- start -------------------------------------------------------------------
(async () => {
  await refresh();
  if (location.hash === '#setup' || !status.configured) return setupScreen();
  if (status.staff) return workScreen();
  return signinScreen();
})();
setInterval(async () => { const before = status.staff; await refresh(); if (before && !status.staff && !$('work').hidden) signinScreen(); }, 15000);
