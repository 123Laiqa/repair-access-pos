/* The Repair Agent chat, full size and as the corner window. Every answer comes from the POS; nothing changes until a button is tapped. */
(() => {
const root = document.getElementById('ra-chat'); if (!root) return;
const B = JSON.parse(document.getElementById('ra-chat-boot').textContent), full = root.dataset.size === 'full';
const $ = s => root.querySelector(s), log = $('.rc-log'), box = $('textarea'), sendBtn = $('.rc-send'), fileIn = $('.rc-file'), KEY = 'ra-agent-chat-' + B.user;
const ICONS = {box: 'M12 3l8 4.5v9L12 21l-8-4.5v-9zM4 7.5l8 4.5 8-4.5M12 12v9', image: 'M4 5h16v14H4zM4 16l5-5 4 4 3-3 4 4M9 9h.01', video: 'M3 7h12v10H3zM15 11l6-3v8l-6-3', link: 'M10 14a4 4 0 0 0 6 0l3-3a4 4 0 0 0-6-6l-1 1M14 10a4 4 0 0 0-6 0l-3 3a4 4 0 0 0 6 6l1-1',
  phone: 'M8 3h8v18H8zM11 18h2', plus: 'M12 5v14M5 12h14', search: 'M11 4a7 7 0 1 0 0 14 7 7 0 0 0 0-14M16 16l5 5', sheet: 'M4 5h16v14H4zM4 10h16M4 14.500h16M10 5v14', chat: 'M21 12a8 8 0 0 1-11.600 7.100L4 20l1-4.600A8 8 0 1 1 21 12z', tick: 'M5 12.500l4.500 4.500L19 7.500', right: 'M9 6l6 6-6 6'};
const icon = n => { const s = document.createElementNS('http://www.w3.org/2000/svg', 'svg'), p = document.createElementNS(s.namespaceURI, 'path'); s.setAttribute('viewBox', '0 0 24 24'); s.setAttribute('aria-hidden', 'true'); p.setAttribute('d', ICONS[n]); s.append(p); return s; };
// el('button.rc-main', 'Text' or [children], {onclick, href…}): text is always text, never HTML
const el = (tag, inside, set) => { const [t, ...c] = tag.split('.'), e = document.createElement(t); if (c.length) e.className = c.join(' '); if (t === 'button') e.type = 'button'; inside != null && e.append(...(Array.isArray(inside) ? inside.filter(x => x != null) : [inside])); return Object.assign(e, set || {}); };
const many = (n, one) => n + ' ' + one + (n === 1 ? '' : 's');
let chat = null, last = 0, left = B.left, pick = null, photo = null, busy = false, resend = null, spoken = null, seen = new Map();
const photos = new Map(); // message id => the picture chosen for its banner; it stays in this browser

async function api(path, body, method) {
  let r; try { r = await fetch(B.url + path, {method: method || (body ? 'POST' : 'GET'), credentials: 'same-origin', headers: {Accept: 'application/json', 'X-CSRF-TOKEN': B.csrf, ...(body && !(body instanceof FormData) ? {'Content-Type': 'application/json'} : {})}, body: body instanceof FormData ? body : body && JSON.stringify(body)}); }
  catch (e) { throw {say: 'No internet just now. Try again.', again: true}; }
  const j = await r.json().catch(() => ({}));
  if (!r.ok) throw {say: r.status === 419 ? 'This page is out of date. Refresh it and try again.' : r.status === 429 ? 'Please wait a moment, then try again.' : (j.errors && Object.values(j.errors)[0][0]) || (r.status < 500 && j.message) || 'Something went wrong. Try again.', status: r.status};
  return j;
}
const fail = t => { const e = $('.rc-err'); e.textContent = t || ''; e.hidden = !t; if (t) bottom(); };
const bottom = () => { const s = $('.rc-scroll'); s.scrollTop = s.scrollHeight; };

/* ---- Cards ---- */
const link = (cls, text, href, set) => el('a.' + cls, text, Object.assign({href}, set));
const down = (text, href) => link('rc-soft', text, href, {download: ''});
async function tap(b, work) { const t = b.textContent; b.disabled = true; fail(''); try { await work(); } catch (e) { fail(e.say || 'Something went wrong. Try again.'); b.disabled = false; b.textContent = t; if (e.status === 409) refresh(); } }
const CARDS = {
  file: d => el('div.rc-filechip', [el('span.rc-xl', [icon('sheet')]), el('span', [el('b', d.name), el('small', kind(d.name))])]),
  stock(d, m) {
    if (d.issues.length) return el('div.rc-card', [el('b.rc-h', 'Rows to fix'), ...d.issues.slice(0, 8).map(i => el('p.rc-need', [el('b', 'Row ' + i.line + (i.sku ? ' · ' + i.sku : '')), el('span', i.reason)])),
      d.issues.length > 8 ? el('p.rc-tiny', 'And ' + many(d.issues.length - 8, 'more row') + '.') : null, el('p.rc-tiny', ['Items not in your POS yet? ', link('rc-link', 'Get the new products template', d.products, {download: ''})])]);
    const n = d.rows.length, list = el('div'), row = x => el('div.rc-row', [el('span', [x.name]), el('i', String(x.now)), el('b', String(x.new))]);
    const draw = k => list.replaceChildren(...d.rows.slice(0, k).map(row)); draw(4);
    const all = n > 4 ? el('button.rc-link', 'See all ' + n + ' ›', {onclick() { draw(n); all.remove(); }}) : null;
    const go = d.ready ? el('button.rc-main', 'Load ' + many(n, 'product'), {onclick: () => tap(go, async () => { go.textContent = 'Loading…'; took(await api('/stock/' + m.id + '?after=' + last, {})); refresh(); })}) : null;
    const card = el('div.rc-card', [el('div.rc-row.rc-top', [el('span', 'Into ' + d.branch), el('i', 'Now'), el('b', 'New')]), list, all, go, d.loaded ? el('p.rc-done', [icon('tick'), 'Loaded']) : null]);
    return el('div', [card, go ? el('p.rc-tiny', 'The new numbers replace the old ones. There is no undo.') : !d.loaded && d.rows.some(x => x.now !== x.new) ? el('p.rc-tiny', 'This check is out of date. Add the file again to load it.') : null]);
  },
  loaded: d => el('div', [el('div.rc-card.rc-ok', [el('span.rc-tick', [icon('tick')]), el('span', [el('b', many(d.count, 'product') + ' updated'), el('small', d.branch)])]), el('div.rc-acts', [link('rc-main', 'Open stock', d.stock), down('Receipt', d.receipt)])]),
  template: d => el('div', [d.missing.length ? el('div.rc-card', [el('b.rc-h', 'What is missing'), ...d.missing.map(([a, b]) => el('p.rc-need', [el('b', a), el('span', b)]))]) : null, d.missing.length ? el('p', 'Fill in this one and add it here.') : null,
    el('div.rc-card.rc-get', [el('span.rc-xl', [icon('sheet')]), el('span', [el('b', 'Stock template'), el('small', 'Excel file')]), link('rc-main', 'Download', d.stock, {download: ''})]),
    el('p.rc-tiny', ['Items not in your POS yet? ', link('rc-link', 'Get the new products template', d.products, {download: ''})])]),
  branch: d => el('div.rc-acts', d.branches.map(b => el('button.rc-soft', b.name, {onclick() { if (!resend || resend.name !== d.name) return fail('Add the file again, then choose the branch.'); send('Load it into ' + b.name, resend, b.id); }}))),
  pages(d) {
    const q = el('input', null, {type: 'search', placeholder: 'Find any page'}), out = el('div'); q.setAttribute('aria-label', 'Find any page'); let every = null;
    const show = () => out.replaceChildren(...d.groups.map(g => el('div.rc-group', [el('small', g.name), el('div.rc-chips', g.pages.map(p => link('rc-chip', p.label, p.url)))])), link('rc-link', 'More pages', B.all));
    q.oninput = async () => {
      const w = q.value.toLowerCase().trim(); if (!w) return show();
      try { every = every || (await (await fetch(B.find, {headers: {Accept: 'application/json'}})).json()).items.filter(i => !i.state); } catch (e) { return; }
      if (q.value.toLowerCase().trim() !== w) return;
      const hit = every.filter(i => w.split(/\s+/).every(x => (i.label + ' ' + i.words).toLowerCase().includes(x))).sort((a, b) => b.label.toLowerCase().startsWith(w) - a.label.toLowerCase().startsWith(w)).slice(0, 12);
      out.replaceChildren(hit.length ? el('div.rc-chips', hit.map(i => link('rc-chip', i.label, i.url))) : el('p.rc-tiny', 'No page with that name.'));
    }; show();
    return el('div.rc-card', [q, out]);
  },
  banner(d, m) {
    const c = el('canvas', null, {width: 1200, height: 628}), v = {...d}; c.setAttribute('role', 'img');
    const draw = () => { banner(c, v, photos.get(m.id)); c.setAttribute('aria-label', 'Banner: ' + [v.big, v.line, v.tag, v.shop].filter(Boolean).join('. ')); }; draw();
    const blob = () => new Promise(r => c.toBlob(r, 'image/png')), name = 'banner.png';
    const save = async () => { const a = link('x', '', URL.createObjectURL(await blob()), {download: name}); a.click(); setTimeout(() => URL.revokeObjectURL(a.href), 5000); };
    const form = el('div.rc-edit', [['big', 'Big words', 40], ['line', 'Next line', 60], ['tag', 'Yellow label', 30]].map(([k, t, most]) => el('label', [t, el('input', null, {value: v[k], maxLength: most, oninput(e) { v[k] = e.target.value; draw(); }})])), {hidden: true});
    const pic = el('input', null, {type: 'file', accept: 'image/*', async onchange(e) { const p = e.target.files[0] && await picture(e.target.files[0]); if (p) { photos.set(m.id, p); draw(); } }}); form.append(el('label', ['Photo', pic]));
    const note = el('p.rc-tiny', 'The photo and your changes stay on this device. Download the banner to keep it.');
    return el('div.rc-banner', [c, el('div.rc-acts', [
      el('button.rc-main', 'Post it', {async onclick() { const f = new File([await blob()], name, {type: 'image/png'}); if (navigator.canShare && navigator.canShare({files: [f]})) return navigator.share({files: [f]}).catch(() => {}); await save(); note.textContent = 'The banner is saved on this device. Open Facebook or Instagram, start a new post and add it there.'; }}),
      el('button.rc-soft', 'Change it', {onclick() { form.hidden = !form.hidden; }}), el('button.rc-soft', 'Download', {onclick: save})]), form, note]);
  },
  video: d => el('div', [el('div.rc-vids', d.templates.map(t => link('rc-vid', [el('img', null, {src: t.image, alt: '', loading: 'lazy'}), el('span', t.name)], d.url + '?template=' + encodeURIComponent(t.key)))), el('p.rc-tiny', 'Film it now or use a clip you have. You choose on the next page.')]),
  facebook: d => el('div.rc-card', [el('div.rc-get', [el('span.rc-fb', 'f'), el('span', [el('b', d.connected || 'Facebook'), el('small', d.connected ? 'Connected' : d.connect ? 'Not connected' : 'Not open yet')]), d.connect && !d.connected ? link('rc-main', 'Connect', d.connect + '?chat=' + chat, {target: '_self'}) : null]),
    d.connected ? null : d.connect ? el('ol', ['Sign in to Facebook', "Choose your shop's page", 'Come back here, and I will check it'].map(x => el('li', x))) : el('p.rc-tiny', 'Connecting Facebook is not open on this POS yet. You can still download your banners and videos and post them yourself.'), d.page ? link('rc-link', 'Open the Marketing page', d.page) : null]),
  action(d, m) {
    const c = d.card, act = (text, cls, what) => { const b = el('button.' + cls, text, {onclick: () => tap(b, async () => { Object.assign(d, await api('/cards/' + c.id, {answer: what})); put(m); })}); return b; };
    const done = c.status === 'done', wait = c.status === 'waiting';
    return el('div.rc-card', [el('div.rc-get', [el('span.rc-sw' + (done === c.on ? '.on' : ''), el('i')), el('span', [el('b', done ? c.name + (c.on ? ': on' : ': off') : c.title), ...(done ? [] : c.lines.map(x => el('small', x)))])]),
      el('div.rc-acts', wait ? [act('Yes, switch ' + (c.on ? 'on' : 'off'), 'rc-main', 'yes'), act('No', 'rc-soft', 'no'), link('rc-soft', 'Show me in Plugins', d.plugins)] : [done && c.on && d.page ? link('rc-main', 'Open ' + c.name.toLowerCase(), d.page) : link('rc-soft', 'Open Plugins', d.plugins), c.can_undo ? act('Undo', 'rc-soft', 'undo') : null]),
      wait || done ? null : el('p.rc-tiny', {declined: 'Left as it was.', undone: 'Undone.', expired: 'This card has expired. Ask me again.'}[c.status] || '')]);
  },
};
const kind = n => /\.csv$/i.test(n) ? 'CSV file' : /\.xlsx?$/i.test(n) ? 'Excel file' : 'File';

/* The banner: drawn here from the shop's own words, so nothing is sent anywhere and nothing is charged. */
async function picture(f) { try { return await createImageBitmap(f); } catch (e) { fail('That picture could not be opened. Try a JPG or PNG.'); } }
function banner(c, v, pic) {
  const g = c.getContext('2d'), W = 1200, H = 628, F = 'Inter, system-ui, "Segoe UI", Arial, sans-serif', wide = pic ? 640 : 1060;
  const bg = g.createLinearGradient(0, 0, W, H); bg.addColorStop(0, '#1b6fd8'); bg.addColorStop(1, '#0d3f86'); g.fillStyle = bg; g.fillRect(0, 0, W, H);
  if (pic) { const w = 460, k = Math.max(w / pic.width, H / pic.height); g.save(); g.beginPath(); g.rect(W - w, 0, w, H); g.clip(); g.drawImage(pic, W - w + (w - pic.width * k) / 2, (H - pic.height * k) / 2, pic.width * k, pic.height * k); g.restore(); }
  else { g.fillStyle = '#ffffff14'; g.beginPath(); g.arc(1080, 90, 230, 0, 7); g.fill(); g.beginPath(); g.arc(1010, 600, 150, 0, 7); g.fill(); }
  // Words wrap, and get smaller until they fit.
  const fit = (text, weight, most, least, lines) => { for (let s = most; ; s -= 4) { g.font = weight + ' ' + s + 'px ' + F; const out = ['']; for (const w of text.split(/\s+/)) { const t = (out[out.length - 1] + ' ' + w).trim(); g.measureText(t).width > wide && out[out.length - 1] ? out.push(w) : out[out.length - 1] = t; } if ((out.length <= lines && out.every(l => g.measureText(l).width <= wide)) || s <= least) return [out.slice(0, lines), s]; } };
  g.textBaseline = 'alphabetic'; let y = 70; g.fillStyle = '#fff';
  const [big, bs] = fit(v.big || ' ', 800, 124, 48, 2); big.forEach(l => { y += bs; g.fillText(l, 70, y, wide); y += bs * .08; });
  if (v.line) { y += 24; const [line, ls] = fit(v.line, 500, 50, 28, 2); g.font = '500 ' + ls + 'px ' + F; line.forEach(l => { y += ls; g.fillText(l, 70, y, wide); y += ls * .2; }); }
  if (v.tag) { g.font = '700 32px ' + F; const w = Math.min(wide, g.measureText(v.tag).width + 48); y += 34; g.fillStyle = '#ffd43b'; g.beginPath(); g.roundRect ? g.roundRect(70, y, w, 62, 31) : g.rect(70, y, w, 62); g.fill(); g.fillStyle = '#132c4c'; g.fillText(v.tag, 94, y + 42, w - 48); }
  g.fillStyle = '#fff'; g.font = '600 32px ' + F; g.fillText(v.shop || '', 70, H - 56, wide);
}

/* ---- Messages ---- */
// "Checkout: /pos/checkout" on a line of its own becomes a button.
function words(t) {
  const out = []; let at = null;
  for (const l of t.split('\n')) { const m = l.match(/^(.{1,80}): (\/pos[\w\/?=&.#%-]*)$/), k = m ? 'div' : 'p'; if (!at || at.localName !== k) out.push(at = el(m ? 'div.rc-chips' : 'p')); m ? at.append(link('rc-chip', m[1], m[2])) : at.append((at.textContent ? '\n' : '') + l); }
  return out;
}
function put(m) {
  const card = m.data && CARDS[m.data.type] ? CARDS[m.data.type](m.data, m) : null, mine = m.from === 'me';
  const li = el('li.rc-' + m.from, mine ? [m.data ? card : null, m.data && m.text === 'Check this file' ? null : el('p.rc-bub', m.text)] : [el('span.rc-face', [icon('chat')]), el('div.rc-body', [m.from === 'team' ? el('small', 'Support team') : null, ...words(m.text), card])]);
  const old = seen.get(m.id); old ? old.replaceWith(li) : log.append(li); seen.set(m.id, li); last = Math.max(last, m.id); return !old;
}
function took(j) {
  if (j.chat && j.chat !== chat) open(j.chat);
  const at = photo; let fresh = 0;
  j.messages.forEach(m => { if (m.data && m.data.type === 'banner' && at && !seen.has(m.id)) { photos.set(m.id, at); photo = null; } fresh += put(m); });
  if (j.left) { left = j.left; buttons(); } j.chats && chats(j.chats); state(); if (fresh) bottom();
}
const state = () => root.classList.toggle('rc-empty', !log.children.length);
function open(id) {
  chat = id; last = 0; seen.clear(); log.replaceChildren(); spoken = null; fail(''); try { id ? sessionStorage.setItem(KEY, id) : sessionStorage.removeItem(KEY); } catch (e) {}
  if (full) history.replaceState(null, '', B.url + (id ? '?chat=' + id : '')); document.querySelectorAll('.rc-chats [aria-current]').forEach(b => b.removeAttribute('aria-current')); state();
}
async function refresh() { if (!chat || busy) return; const was = chat; try { const j = await api('/state?read=1&chat=' + chat); if (was === chat) took(j); } catch (e) { if (e.status === 404) open(null); } }
function chats(list) {
  const nav = document.querySelector('.rc-chats'); if (!nav) return;
  nav.replaceChildren(...list.map(c => { const b = el('button', [el('span', c.title), c.unread && c.id !== chat ? el('i', String(c.unread)) : null], {onclick() { open(c.id); refresh(); document.body.classList.remove('ap-open'); }}); if (c.id === chat) b.setAttribute('aria-current', 'true'); return b; }));
}
async function send(text, file, branch) {
  text = (text || '').trim(); if (busy || (!text && !file && !photo)) return;
  if (photo && !text) text = 'Make a banner';
  if (photo && !/banner/i.test(text)) return fail('Pictures can only go on a banner for now. For example: Make a banner. 20% off screen repairs.');
  busy = true; fail(''); sendBtn.disabled = true; const token = (crypto.randomUUID ? crypto.randomUUID() : Date.now() + '-' + Math.random().toString(36).slice(2, 12));
  const wait = el('li.rc-agent.rc-wait', [el('span.rc-face', [icon('chat')]), el('div.rc-body', el('p', file ? 'Checking your file…' : '…'))]); const mine = el('li.rc-me', [file ? CARDS.file({name: file.name}) : null, text ? el('p.rc-bub', text) : null]);
  log.append(mine, wait); state(); bottom();
  try {
    let j;
    if (file) { const f = new FormData(); f.append('file', file, file.name); f.append('token', token); text && f.append('body', text); chat && f.append('chat', chat); f.append('after', last); branch && f.append('branch_id', branch); j = await api('/file', f); resend = file; }
    else j = await api('/messages', {body: text, token, chat, after: last});
    mine.remove(); wait.remove(); box.value = ''; attach(null); took(j); photo = null; if (j.go) setTimeout(() => leave(j.go), 700);
  } catch (e) { mine.remove(); wait.remove(); state(); fail(e.say || 'Something went wrong. Try again.'); if (!box.value && !file) box.value = text; }
  busy = false; size();
}
/* A file waiting in the message box */
async function attach(f) {
  const chip = $('.rc-chosen'); chip.replaceChildren(); pick = null; fileIn.value = '';
  if (!f) { chip.hidden = true; return size(); }
  if (f.type.startsWith('image/')) { photo = await picture(f); if (!photo) return; }
  else if (!/\.(xlsx|xls|csv)$/i.test(f.name)) return fail('I can read Excel and CSV files, and pictures for a banner.');
  else if (f.size > 2097152) return fail('That file is over 2 MB. Split it into smaller files.');
  else pick = f;
  fail(''); const off = el('button', '×', {onclick() { photo = null; attach(null); }}); off.setAttribute('aria-label', 'Take off ' + f.name);
  chip.append(el('span.rc-xl' + (pick ? '' : '.pic'), [icon(pick ? 'sheet' : 'image')]), el('span', [el('b', f.name), el('small', pick ? kind(f.name) : 'Picture for a banner')]), off); chip.hidden = false; size(); box.focus();
}
function size() { box.style.height = 'auto'; box.style.height = Math.min(160, box.scrollHeight) + 'px'; sendBtn.disabled = busy || !(box.value.trim() || pick || photo); }

/* ---- Voice ---- */
const callBtn = $('.rc-call'), mic = $('.rc-mic'), bar = $('.rc-bar'), mins = s => Math.floor(s / 60), clock = s => Math.floor(s / 60) + ':' + String(s % 60).padStart(2, '0');
const used = k => (k === 'ptt' ? 'Your push to talk minutes are used up. They come back ' : 'Your call minutes are used up. They come back ') + left[k].back + '. You can still type.';
function buttons() {
  callBtn.hidden = !left.live.on; mic.hidden = !left.ptt.on; root.classList.toggle('rc-hold', left.ptt.on && !left.live.on);
  $('.rc-mins').textContent = left.live.seconds < 20 ? 'used up' : mins(left.live.seconds) + ' min'; callBtn.classList.toggle('gone', left.live.seconds < 20); mic.classList.toggle('gone', left.ptt.seconds < 20);
  $('.rc-pmins').textContent = left.ptt.seconds < 20 ? 'used up' : mins(left.ptt.seconds) + ' min';
}
let from = 0, work = null;
/* A POS page beside the chat: one the person opened in AI view, or the one Eva is working on. Yes only counts as a real tap by the person. */
function panel(first) {
  const frame = el('iframe', null, {title: 'POS page beside the chat'}), title = el('b'), note = el('p.rc-wnote', null, {hidden: true}), ask = el('div.rc-ask', null, {hidden: true});
  const go = el('button.rc-soft', 'Carry on here', {onclick() { const a = work.address(); if (a) location.href = a; }, hidden: full}), close = el('button.rc-soft', 'Close', {onclick() { show(false); }});
  const box = el('section.rc-work', [el('header', [title, go, close]), note, frame, ask], {hidden: true}); box.setAttribute('aria-label', 'POS page'); if (first) frame.src = first; box.hidden = !first; document.body.append(box); document.body.classList.toggle('rc-working', !!first);
  const show = on => { box.hidden = !on; document.body.classList.toggle('rc-working', on); if (!on) { eva && eva.stop(); work = null; box.remove(); shown(''); } };
  const says = t => { note.textContent = t; note.hidden = !t; };
  const real = (b, run) => { const at = performance.now(); b.onclick = e => { if (e.isTrusted && performance.now() - at > 400) run(); }; return b; };
  const card = h => {
    ask.hidden = !h; if (!h) return ask.replaceChildren(); says('');
    ask.setAttribute('role', 'alertdialog'); ask.setAttribute('aria-label', h.what); ask.classList.toggle('gone', h.gone);
    ask.replaceChildren(...[el('small', h.page), el('b', h.what + '?'), h.ask ? el('p', h.ask) : null, h.facts.length ? el('dl', h.facts.flatMap(([k, v]) => [el('dt', k), el('dd', v, {dir: 'auto'})])) : null, h.gone && !h.ask ? el('p', 'Check this one. It may not be possible to undo it.') : null,
      el('div', [real(el('button.rc-main', 'Yes'), () => h.yes()), real(el('button.rc-soft', 'No'), () => h.no())])].filter(Boolean));
  };
  const address = () => { try { const l = frame.contentWindow.location; return l.origin === location.origin ? l.pathname + l.search : null; } catch (e) { return null; } }; let was = first;
  frame.addEventListener('load', () => {
    try { if (frame.contentWindow.location.href === 'about:blank') return; } catch (e) {}
    const a = address(), d = a && frame.contentDocument;
    if (!a) { title.textContent = 'POS page'; says(''); note.replaceChildren('This page can\'t open beside the chat. ', el('button.rc-soft', 'Open it on its own', {onclick() { location.href = was; }})); note.hidden = false; return; }
    if (!isPage(a)) { location.href = a; return; } // the sign-in page, or the chat itself
    was = a; says(''); const h = d.querySelector('main h1') || d.querySelector('h1'); title.textContent = (h && h.textContent.trim()) || d.title; shown(a); bottom();
    d.addEventListener('click', e => { const l = e.target.closest && e.target.closest('a[href]'); if (l && /^https?:/.test(l.href) && new URL(l.href).origin !== location.origin && !l.target) { l.target = '_blank'; l.rel = 'noopener'; } }, true);
  });
  const go_ = u => { frame.contentWindow.location.href = u; };
  const attach = (set, pages) => RaEvaHands({frame, pages, el, csrf: B.csrf, ...set, on: {show, title: t => { title.textContent = t; says(''); }, card, note: says, link(l, u) { log.append(el('li.rc-agent', [el('div.rc-body', link('rc-main', l, u, {target: '_blank', rel: 'noopener'}))])); bottom(); },
    print(run) { ask.hidden = false; ask.classList.remove('gone'); ask.replaceChildren(el('b', 'Print this?'), el('div', [real(el('button.rc-main', 'Print'), () => { card(null); run(); }), real(el('button.rc-soft', 'No'), () => card(null))])); }}});
  return {hands: null, attach, show, address, go: go_};
}
/* In AI view every POS page opens beside the chat. Only the Classic view button leaves it. */
const isPage = a => /^\/(pos|account|support)(\/|\?|$)/.test(a) && !/^\/pos\/agent(\/|\?|$)/.test(a);
function shown(a) {
  if (!full) return; const u = new URL(location.href); a ? u.searchParams.set('page', a) : u.searchParams.delete('page'); if (u.href !== location.href) history.replaceState(history.state, '', u);
  document.querySelectorAll('.ap-side nav a').forEach(l => { const on = a && new URL(l.href).pathname === a.split('?')[0]; on ? l.setAttribute('aria-current', 'page') : l.removeAttribute('aria-current'); });
}
function beside(a) { document.body.classList.remove('ap-open'); if (work) work.go(a); else work = panel(a); }
if (full) document.addEventListener('click', e => {
  const l = e.target.closest('a[href]'); if (!l || e.defaultPrevented || e.button || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey || l.target || l.hasAttribute('download')) return;
  const u = new URL(l.href), a = u.pathname + u.search; if (u.origin !== location.origin || !isPage(a)) return;
  e.preventDefault(); beside(a);
});
const eva = window.RaEva && RaEva({...B.eva, csrf: B.csrf, on: {
  state(t, talk) { root.querySelectorAll('.rc-say').forEach(x => x.textContent = t); bar.classList.toggle('talk', !!talk); },
  clock(s) { $('.rc-time').textContent = clock(s); $('.rc-left').textContent = Math.max(0, mins(from - s)) + ' min left'; },
  words(who, t) { if (!t) return; if (!spoken || spoken.who !== who) { const p = el('p' + (who === 'me' ? '.rc-bub' : ''), null, {dir: 'auto'}); log.append(el('li.rc-' + who, who === 'me' ? p : [el('span.rc-face', [icon('chat')]), el('div.rc-body', p)])); spoken = {who, p}; state(); } spoken.p.textContent += t; bottom(); },
  turn() { spoken = null; },
  page(label, url) { spoken = null; log.append(el('li.rc-agent', [el('span.rc-face', [icon('chat')]), el('div.rc-body', link('rc-main', label, url, full ? {} : {target: '_blank', rel: 'noopener'}))])); state(); bottom(); },
  hands(set, pages, tell) { work = work || panel(); work.hands = work.hands || work.attach(set, pages); work.hands.start(tell); return work.hands; },
  left(l) { ['live', 'ptt'].forEach(k => left[k].seconds = l[k]); buttons(); },
  ended({kind, why, mode}) {
    root.classList.remove('rc-oncall', 'rc-onptt'); mic.classList.remove('held'); spoken = null;
    fail(kind === 'used' ? used(mode) : kind === 'away' ? "Eva isn't available right now. Your minutes are not the problem. Try again in a few minutes, or type your question." : kind === 'off' ? 'Calls are not switched on for you. Ask the shop owner.' : kind === 'time' ? (mode === 'ptt' ? 'Hold the button again to carry on.' : 'That was the longest one call can be. Press Call to carry on.') : why);
    api('/state').then(j => { left = j.left; buttons(); }).catch(() => {});
  },
}});
function talk(mode) {
  fail(''); from = left[mode].seconds; if (from < 20) return fail(used(mode)), false;
  root.classList.add(mode === 'ptt' ? 'rc-onptt' : 'rc-oncall'); $('.rc-time').textContent = '0:00'; $('.rc-left').textContent = mins(from) + ' min left'; $('.rc-mute').setAttribute('aria-pressed', 'false'); return true;
}
if (eva) {
  callBtn.onclick = () => { if (!eva.busy() && talk('live')) eva.call(); };
  $('.rc-end').onclick = () => eva.stop(); $('.rc-mute').onclick = e => e.currentTarget.setAttribute('aria-pressed', String(eva.mute()));
  const press = () => { if (eva.busy() || talk('ptt')) { mic.classList.add('held'); eva.press(); } }, letgo = () => { mic.classList.remove('held'); eva.release(); };
  mic.addEventListener('pointerdown', e => { if (e.button) return; try { mic.setPointerCapture(e.pointerId); } catch (x) {} press(); });
  ['pointerup', 'pointercancel', 'blur'].forEach(n => mic.addEventListener(n, letgo)); addEventListener('blur', letgo); mic.addEventListener('contextmenu', e => e.preventDefault());
  mic.addEventListener('keydown', e => { if (e.key === ' ' || e.key === 'Enter') { e.preventDefault(); e.repeat || press(); } }); mic.addEventListener('keyup', e => { if (e.key === ' ' || e.key === 'Enter') { e.preventDefault(); letgo(); } });
}

/* ---- The box, first buttons and opening ---- */
root.querySelectorAll('.rc-starts').forEach(b => b.append(...B.starters.map(([t, i, url]) => url ? link('rc-start', [icon(i), t], url) : el('button.rc-start', [icon(i), t], {onclick() { if (t !== 'Make a banner') return send(t); box.value = 'Make a banner. '; size(); box.focus(); box.setSelectionRange(99, 99); }}))));
$('form').onsubmit = e => { e.preventDefault(); send(box.value, pick); };
box.addEventListener('input', size); box.addEventListener('keydown', e => { if (e.key === 'Enter' && !e.shiftKey && !e.isComposing) { e.preventDefault(); send(box.value, pick); } });
$('.rc-add').onclick = () => fileIn.click(); fileIn.onchange = () => fileIn.files[0] && attach(fileIn.files[0]);
root.addEventListener('dragover', e => e.preventDefault()); root.addEventListener('drop', e => { e.preventDefault(); e.dataTransfer.files[0] && attach(e.dataTransfer.files[0]); });
$('.rc-grid').onclick = () => send('Show me all the pages');
// Classic view goes back to the page the person was last on.
function leave(url) { let to = url; const a = work && work.address(); if (a && isPage(a)) return void (location.href = a); try { const s = sessionStorage.getItem('ra-classic'); if (url === B.home && s && /^\/pos(\/|\?|$)/.test(s) && !s.startsWith(B.url)) to = s; } catch (e) {} location.href = to; }
document.querySelectorAll('.ra-views').forEach(f => f.addEventListener('submit', async e => { const v = e.submitter && e.submitter.value; if (!full || v !== 'classic') return; e.preventDefault(); try { await fetch(f.action, {method: 'POST', credentials: 'same-origin', redirect: 'manual', headers: {'X-CSRF-TOKEN': B.csrf, 'Content-Type': 'application/json', Accept: 'application/json'}, body: '{"view":"classic"}'}); } catch (x) {} leave(B.home); }));
const kept = () => { try { return +sessionStorage.getItem(KEY) || null; } catch (e) { return null; } };
buttons(); size(); state();
if (full) {
  document.querySelectorAll('.rc-new').forEach(b => b.onclick = () => { open(null); document.body.classList.remove('ap-open'); box.focus(); });
  const at = new URLSearchParams(location.search).get('page'); if (at && isPage(at)) beside(at);
  const c = B.open; chats(B.chats); if (c) { open(c); chats(B.chats); refresh(); } setInterval(() => document.hidden || refresh(), 8000);
} else {
  try { sessionStorage.setItem('ra-classic', location.pathname + location.search); } catch (e) {}
  const btn = document.querySelector('.rc-round'), n = btn.querySelector('i'); let timer = 0;
  const show = on => { root.hidden = !on; btn.setAttribute('aria-expanded', on); clearInterval(timer); if (on) { n.hidden = true; if (!chat && kept()) open(kept()); refresh(); timer = setInterval(() => document.hidden || refresh(), 8000); bottom(); size(); box.focus(); } else { eva && eva.stop(); btn.focus(); } };
  btn.onclick = () => show(root.hidden); $('.rc-x').onclick = () => { work && work.show(false); show(false); }; root.addEventListener('keydown', e => e.key === 'Escape' && show(false));
  $('.rc-expand').onclick = () => { location.href = B.url + (chat ? '?chat=' + chat : ''); };
  const look = async () => { if (document.hidden || !root.hidden) return; try { const j = await api('/state'), c = j.chats.find(x => x.unread); n.hidden = !c; if (c) { n.textContent = c.unread; open(c.id); } } catch (e) {} };
  setTimeout(look, 3000); setInterval(look, 60000);
}
})();
