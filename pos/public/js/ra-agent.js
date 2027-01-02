/* The Repair Agent chat, full size and as the corner window. Every answer comes from the POS; nothing changes until a button is tapped. */
(() => {
const root = document.getElementById('ra-chat'); if (!root) return;
const B = JSON.parse(document.getElementById('ra-chat-boot').textContent), full = root.dataset.size === 'full';
const $ = s => root.querySelector(s), log = $('.rc-log'), box = $('textarea'), sendBtn = $('.rc-send'), fileIn = $('.rc-file'), KEY = 'ra-agent-chat-' + B.user;
const ICONS = {box: 'M12 3l8 4.5v9L12 21l-8-4.5v-9zM4 7.5l8 4.5 8-4.5M12 12v9', image: 'M4 5h16v14H4zM4 16l5-5 4 4 3-3 4 4M9 9h.01', video: 'M3 7h12v10H3zM15 11l6-3v8l-6-3', link: 'M10 14a4 4 0 0 0 6 0l3-3a4 4 0 0 0-6-6l-1 1M14 10a4 4 0 0 0-6 0l-3 3a4 4 0 0 0 6 6l1-1',
  phone: 'M8 3h8v18H8zM11 18h2', plus: 'M12 5v14M5 12h14', search: 'M11 4a7 7 0 1 0 0 14 7 7 0 0 0 0-14M16 16l5 5', sheet: 'M4 5h16v14H4zM4 10h16M4 14.500h16M10 5v14', chat: 'M21 12a8 8 0 0 1-11.600 7.100L4 20l1-4.600A8 8 0 1 1 21 12z', tick: 'M5 12.500l4.500 4.500L19 7.500', till: 'M4 5h16v11H4zM9 20h6M12 16v4', person: 'M12 4a4 4 0 1 0 0 8 4 4 0 0 0 0-8M5 20a7 7 0 0 1 14 0', x: 'M6 6l12 12M18 6L6 18',
  gear: 'M12 9a3 3 0 1 0 0 6 3 3 0 0 0 0-6M12 3v3M12 18v3M3 12h3M18 12h3M5.600 5.600l2.200 2.200M16.200 16.200l2.200 2.200M18.400 5.600l-2.200 2.200M7.800 16.200l-2.200 2.200'};
const icon = n => { const s = document.createElementNS('http://www.w3.org/2000/svg', 'svg'), p = document.createElementNS(s.namespaceURI, 'path'); s.setAttribute('viewBox', '0 0 24 24'); s.setAttribute('aria-hidden', 'true'); p.setAttribute('d', ICONS[n]); s.append(p); return s; };
// el('button.rc-main', 'Text' or [children], {onclick, href…}): text is always text, never HTML
const el = (tag, inside, set) => { const [t, ...c] = tag.split('.'), e = document.createElement(t); if (c.length) e.className = c.join(' '); if (t === 'button') e.type = 'button'; inside != null && e.append(...(Array.isArray(inside) ? inside.filter(x => x != null) : [inside])); return Object.assign(e, set || {}); };
const many = (n, one) => n + ' ' + one + (n === 1 ? '' : 's');
let chat = null, last = 0, left = B.left, use = B.use, pick = null, photo = null, pays = B.pays || [], busy = false, resend = null, spoken = null, seen = new Map();
let work = null, turn = null, halt = false, who = 'Eva', card_ = false; // a typed job: its number, whether Stop was pressed, who is at work, and whether a card waits for a tap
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
// A slip: what it is about, and a tear-off side with the choice. yes (yellow) waits for a tap, no (pink) needs fixing, done (green), eva (blue)
const slip = (kind, inside, title, note, acts) => el('div.rc-slip.' + kind, [el('div.rc-card', inside), el('div.rc-tear', [el('div', [el('b.rc-h', title), note ? el('p', note) : null]), acts ? el('div.rc-acts', acts) : null])]);
const templates = d => [link('rc-main', 'Download template', d.stock, {download: ''}), link('rc-soft', 'New products template', d.products, {download: ''})];
const CARDS = {
  file: d => el('div.rc-filechip', [el('span.rc-xl', [icon('sheet')]), el('span', [el('b', d.name), el('small', kind(d.name))])]),
  stock(d, m) {
    if (d.issues.length) return slip('no', [el('small', 'Rows to fix'), ...d.issues.slice(0, 8).map(i => el('p.rc-need', [el('i.rc-no', [icon('x')]), el('b', 'Row ' + i.line + (i.sku ? ' · ' + i.sku : '')), el('span', i.reason)])),
      d.issues.length > 8 ? el('p.rc-tiny', 'And ' + many(d.issues.length - 8, 'more row') + '.') : null], 'Nothing was changed', 'Fix these rows and add the file again. For items not in your POS yet, use the new products template.', [link('rc-main', 'New products template', d.products, {download: ''})]);
    const n = d.rows.length, list = el('div'), row = x => el('div.rc-row', [el('span', [x.name]), el('i', String(x.now)), el('b', String(x.new))]);
    const draw = k => list.replaceChildren(...d.rows.slice(0, k).map(row)); draw(4);
    const all = n > 4 ? el('button.rc-link', 'See all ' + n + ' ›', {onclick() { draw(n); all.remove(); }}) : null;
    const go = d.ready ? el('button.rc-main', 'Load ' + many(n, 'product'), {onclick: () => tap(go, async () => { go.textContent = 'Loading…'; took(await api('/stock/' + m.id + '?after=' + last, {})); refresh(); })}) : null;
    const rows = [el('div.rc-row.rc-top', [el('span', 'Into ' + d.branch), el('i', 'Now'), el('b', 'New')]), list, all];
    if (go) { const no = el('button.rc-soft', 'Not now', {onclick() { box.replaceWith(slip('plain', rows, 'Left as it was', 'Nothing was changed. Add the file again when you are ready.')); }}), box = slip('yes', rows, 'Needs your yes', 'The new numbers replace the old ones. There is no undo.', [go, no]); return box; }
    return d.loaded ? slip('done', rows, 'Loaded', 'Your stock has the new numbers.') : d.rows.some(x => x.now !== x.new) ? slip('plain', rows, 'Out of date', 'Add the file again to load it.') : el('div.rc-card', rows);
  },
  loaded: d => slip('done', [el('div.rc-ok', [el('span.rc-tick', [icon('tick')]), el('span', [el('b', many(d.count, 'product') + ' updated'), el('small', d.branch)])])], 'All done', null, [link('rc-main', 'Open stock', d.stock), down('Receipt', d.receipt)]),
  template: d => d.missing.length ? slip('no', [el('small', 'What is missing'), ...d.missing.map(([a, b]) => el('p.rc-need', [el('i.rc-no', [icon('x')]), el('b', a), el('span', b)]))], 'Use this template', 'Fill it in and add it here.', templates(d))
    : slip('eva', [el('div.rc-get', [el('span.rc-xl', [icon('sheet')]), el('span', [el('b', 'Stock template'), el('small', 'Excel file')])])], 'Fill it in', 'Then add it here and I will check it.', templates(d)),
  // Any file: what it would change, what was corrected and what only the person can answer. Only the tap on Load changes the POS.
  upload(d, m) {
    const fileChip = el('div.rc-get', [el('span.rc-xl', [icon('sheet')]), el('span', [el('b', d.name), el('small', kind(d.name))])]), said = d.said.length ? el('p.rc-tiny', 'Loaded from this file: ' + d.said.join(', ') + '.') : null;
    if (d.stage === 'moved') return el('p.rc-tiny', 'The newest card for this file is further down.');
    if (d.stage === 'gone') return slip(said ? 'done' : 'plain', [fileChip, said], said ? 'Loaded' : 'Closed', 'I no longer have this file. Add it again to use it.');
    const send_ = (b, body, text) => tap(b, async () => {
      if (text) b.textContent = text;
      try { let j = await api('/files/' + m.id, {...body, after: last}); while (j.more) { b.textContent = 'Loading… ' + j.more + ' to go'; j = await api('/files/' + m.id, {do: 'more', after: last}); } m.data = j.card; put(m); took(j); } catch (e) { if (e.status === 409 || body.do === 'load') took(await api('/state?chat=' + chat + '&after=' + (m.id - 1)).catch(() => { throw e; })); throw e; }
    });
    const btn = (cls, text, body, wait) => { const b = el('button.' + cls, text, {onclick: e => e.isTrusted && send_(b, body, wait)}); return b; };
    const template = d.template ? down('Get the template', d.template) : null;
    if (d.stage === 'read') return slip('eva', [fileChip], 'Put it in your POS?', 'I turn it into our template and show you what would change first.', [btn('rc-main', 'Convert it', {do: 'convert'}, 'Working it out…'), template]);
    const count = k => [k.new && k.new + ' new', k.change && k.change + ' to change', k.ask && k.ask + (k.ask === 1 ? ' needs an answer' : ' need an answer'), k.same && k.same + ' already right', k.out && k.out + ' left out'].filter(Boolean).join(', ') || 'nothing to load';
    const more = (title, n, items) => n ? el('details.rc-more', [el('summary', title + ' (' + n + ')'), ...items, n > items.length ? el('p.rc-tiny', 'And ' + many(n - items.length, 'more') + '. They are all in the converted file.') : null]) : null;
    const line_ = x => el('p.rc-fline', [el('small', x.at), el('b', x.label), el('span', x.what)]);
    const ask = q => {
      const pick = q.pick.map(([v, t]) => btn('rc-chip', t, {do: 'answer', ask: q.a, value: String(v)})), put_ = [];
      if (q.type && q.type !== 'none') {
        const input = el('input', null, {type: 'text', inputMode: {money: 'decimal', count: 'numeric', imei: 'text'}[q.type] || 'text', placeholder: {money: '£', count: 'How many', imei: 'IMEI or serial'}[q.type] || 'Type it here', maxLength: 300}), ok = el('button.rc-soft', 'Save', {onclick: () => input.value.trim() && send_(ok, {do: 'answer', ask: q.a, value: input.value.trim()})});
        input.setAttribute('aria-label', q.say); input.onkeydown = e => { if (e.key === 'Enter') { e.preventDefault(); ok.click(); } }; put_.push(el('div.rc-put', [input, ok]));
      }
      return el('div.rc-q', [q.at ? el('small', q.at) : null, q.label ? el('b', q.label) : null, el('p', q.say), pick.length ? el('div.rc-chips', pick) : null, ...put_, q.at ? btn('rc-link', /rows$/.test(q.at) ? 'Leave these rows out' : 'Leave this row out', {do: 'skip', ask: q.a}) : null]);
    };
    const row = r => el('div.rc-frow' + (r.odd ? '.odd' : ''), [el('small', r.at + (r.new ? ' · New' : '')), el('b', r.label), ...r.facts.map(([n, was, now]) => el('span', [n + ' ', was ? el('s', was) : null, was ? ' ' : null, el('b', now)])), r.odd ? el('em', r.odd + '. Is this right?') : null]);
    const list = el('div'), draw = n => list.replaceChildren(...d.rows.slice(0, n).map(row)); draw(5);
    const all = d.rows.length > 5 ? el('button.rc-link', 'See ' + (d.rows_all > d.rows.length ? 'the first ' + d.rows.length : 'all ' + d.rows.length) + ' ›', {onclick() { draw(d.rows.length); all.remove(); }}) : null;
    const asks = d.needs.length ? d.needs : d.asks, inside = [el('small', d.name + (d.branch ? ' · ' + d.branch : '')), ...d.kinds.map(k => el('p.rc-kind', [el('b', k.name), el('span', count(k))])), said,
      asks.length ? el('div.rc-qs', [el('b', d.needs.length ? 'One thing first' : 'Only you can answer these'), ...asks.map(ask), !d.needs.length && d.asks_all > d.asks.length ? el('p.rc-tiny', 'And ' + many(d.asks_all - d.asks.length, 'more question') + '. It may be quicker to download the converted file, fill in the pink rows and add it again.') : null]) : null,
      d.rows.length && !d.needs.length ? el('div', [el('b', 'What changes'), list, all]) : null, more('Corrected to match your POS', d.fixed_all, d.fixed.map(line_)), more('Can\'t go in as it is', d.bad_all, d.bad.map(line_)),
      more('How I read your file', d.columns.length, d.columns.map(c => el('p.rc-fline', [c.sheet ? el('small', c.sheet) : null, el('b', c.as || 'Not used'), el('span', c.use.map(([a, b]) => a + ' → ' + b).join(', ') + (c.not.length ? '. Not used: ' + c.not.join(', ') + '.' : ''))]))), ...d.notes.map(n => el('p.rc-tiny', n))];
    const acts = [d.ready ? btn('rc-main', 'Load ' + many(d.ready, 'row'), {do: 'load', hash: d.hash}, 'Loading…') : null, d.needs.length ? null : down('Download it converted', d.download), d.answered ? btn('rc-soft', 'Clear my answers', {do: 'again'}) : null].filter(Boolean);
    const left_ = d.asks_all || d.bad_all;
    return slip((d.ready ? 'yes' : d.said.length && !left_ ? 'done' : 'plain') + '.rc-upload', inside, d.ready ? 'Needs your yes' : d.said.length && !left_ ? 'Loaded' : asks.length ? 'Waiting for your answer' : 'Nothing to load',
      d.ready ? 'This replaces what your POS has now. There is no undo.' + (left_ ? ' Rows that still need something stay out.' : '') : 'Nothing ' + (d.said.length ? 'more ' : '') + 'has changed in your POS.', acts);
  },
  filled: d => el('div.rc-acts', [...d.links.map(([t, u]) => link('rc-soft', t, u)), d.receipt ? down('Stock receipt', d.receipt) : null]),
  one_template: d => slip('eva', [el('div.rc-get', [el('span.rc-xl', [icon('sheet')]), el('span', [el('b', 'Upload template'), el('small', 'One Excel file for everything')])]), el('p.rc-tiny', d.tabs.join(', ') + '. Fill in only the tabs you need.')], 'Fill it in', 'Then add it here and I will check it.', [link('rc-main', 'Download template', d.url, {download: ''})]),
  plans: d => el('div.rc-card.rc-plans', [...d.plans.map(p => el('div.rc-plan', [el('span', [el('b', p.name), el('small', p.price)]), p.due ? link('rc-soft', 'See how to pay', p.due)
    : el('form', [['_token', B.csrf], ['kind', 'plan'], ['item', p.id], ['token', crypto.randomUUID ? crypto.randomUUID() : '']].filter(x => x[1]).map(([name, value]) => el('input', null, {type: 'hidden', name, value})).concat(el('button.rc-main', 'Choose', {type: 'submit', ariaLabel: 'Choose ' + p.name})), {method: 'post', action: d.pay})])), link('rc-link', 'See what is in each plan ›', d.more)]),
  branch: d => el('div.rc-acts', d.branches.map(b => el('button.rc-soft', b.name, {onclick() { if (!resend || resend.name !== d.name) return fail('Add the file again, then choose the branch.'); send('Load it into ' + b.name, resend, b.id); }}))),
  pages(d) {
    const q = el('input', null, {type: 'search', placeholder: 'Find any page'}), out = el('div'); q.setAttribute('aria-label', 'Find any page'); let every = null;
    const show = () => out.replaceChildren(...(B.menu.length ? [{name: 'Your menu', pages: B.menu}] : []).concat(d.groups).map(g => el('div.rc-group', [el('small', g.name), el('div.rc-chips', g.pages.map(p => link('rc-chip', p.label, p.url)))])), link('rc-link', 'More pages', B.all));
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
    const card = slip('done', [c, form, note], 'Ready to post', 'Check the words first.', [
      el('button.rc-main', 'Post it', {async onclick() { const f = new File([await blob()], name, {type: 'image/png'}); if (navigator.canShare && navigator.canShare({files: [f]})) return navigator.share({files: [f]}).catch(() => {}); await save(); note.textContent = 'The banner is saved on this device. Open Facebook or Instagram, start a new post and add it there.'; }}),
      el('button.rc-soft', 'Change it', {onclick() { form.hidden = !form.hidden; }}), el('button.rc-soft', 'Download', {onclick: save})]);
    card.classList.add('rc-banner'); return card;
  },
  video: d => el('div', [el('div.rc-vids', d.templates.map(t => link('rc-vid', [el('img', null, {src: t.image, alt: '', loading: 'lazy'}), el('span', t.name)], d.url + '?template=' + encodeURIComponent(t.key)))), el('p.rc-tiny', 'Film it now or use a clip you have. You choose on the next page.')]),
  facebook: d => el('div.rc-card', [el('div.rc-get', [el('span.rc-fb', 'f'), el('span', [el('b', d.connected || 'Facebook'), el('small', d.connected ? 'Connected' : d.connect ? 'Not connected' : 'Not open yet')]), d.connect && !d.connected ? link('rc-main', 'Connect', d.connect + '?chat=' + chat, {target: '_self'}) : null]),
    d.connected ? null : d.connect ? el('ol', ['Sign in to Facebook', "Choose your shop's page", 'Come back here, and I will check it'].map(x => el('li', x))) : el('p.rc-tiny', 'Connecting Facebook is not open on this POS yet. You can still download your banners and videos and post them yourself.'), d.page ? link('rc-link', 'Open the Marketing page', d.page) : null]),
  action(d, m) {
    const c = d.card, act = (text, cls, what) => { const b = el('button.' + cls, text, {onclick: () => tap(b, async () => { Object.assign(d, await api('/cards/' + c.id, {answer: what})); put(m); })}); return b; };
    const done = c.status === 'done', wait = c.status === 'waiting';
    const acts = wait ? [act('Yes, switch ' + (c.on ? 'on' : 'off'), 'rc-main', 'yes'), act('No', 'rc-soft', 'no'), link('rc-soft', 'Show me in Plugins', d.plugins)] : [done && c.on && d.page ? link('rc-main', 'Open ' + c.name.toLowerCase(), d.page) : link('rc-soft', 'Open Plugins', d.plugins), c.can_undo ? act('Undo', 'rc-soft', 'undo') : null];
    return slip(wait ? 'yes' : done ? 'done' : 'plain', [el('div.rc-get', [el('span.rc-sw' + (done === c.on ? '.on' : ''), el('i')), el('span', [el('b', done ? c.name + (c.on ? ': on' : ': off') : c.title), ...(done ? [] : c.lines.map(x => el('small', x)))])])],
      wait ? 'Needs your yes' : done ? 'Done' : {declined: 'Left as it was', undone: 'Undone', expired: 'This card has expired'}[c.status] || 'Closed', c.status === 'expired' ? 'Ask me again.' : null, acts);
  },
  // Models, prices and stock read back before anything is saved
  job(d, m) {
    const wait = d.status === 'waiting', stock = d.rows.some(r => r.stock !== null);
    const act = (text, cls, what) => { const b = el('button.' + cls, text, {onclick: e => e.isTrusted && tap(b, async () => { const j = await api('/jobs/' + d.id, {answer: what, chat, after: last}); Object.assign(d, j.card); put(m); took(j); bottom(); if (j.carry && what === 'yes') tapped('The person tapped Yes on the price card. It is all saved. Now carry on with the booking: call book_repair.'); })}); return b; };
    const rows = d.rows.map(r => el('div.rc-job', [el('b', r.model), r.new ? el('em', 'New') : null, el('span', r.repair || ''), el('b.rc-jp', r.price ? [r.price, r.was && r.was !== r.price ? el('small', 'was ' + r.was) : null] : ''),
      r.stock !== null ? el('small', 'Stock: ' + r.stock + (r.had ? ' (was ' + r.had + ')' : '') + (r.part_new ? '. New part “' + r.part + '”, ' + r.sells + ' if sold on its own' : '')) : null]));
    if (stock) rows.push(el('p.rc-tiny', 'Stock goes into ' + d.branch + '.'));
    const done = d.status === 'done', half = d.saved && stock && wait;
    return slip(wait ? 'yes' : done ? 'done' : 'plain', rows, wait ? (half && d.rows.some(r => r.price) ? 'Prices saved' : 'Needs your yes') : done ? 'Saved' : d.saved ? 'Prices saved' : {declined: 'Nothing was saved', expired: 'This card has expired'}[d.status] || 'Closed',
      wait ? (half ? 'Tap Yes to put the stock in as well.' : stock ? (d.rows.some(r => r.price) ? 'Tap Yes to save the prices and the stock.' : 'Tap Yes to save the stock.') : 'Tap Yes, or type yes.') : d.status === 'expired' ? 'Ask me again.' : d.saved && !done ? 'The stock was left as it was.' : null, wait ? [act(half ? 'Yes, add stock' : 'Yes, save it', 'rc-main', 'yes'), act('No', 'rc-soft', 'no')] : null);
  },
  // One section of the old dashboard as Eva's own table. The chat keeps only which section it is: the rows are read from the POS when it is shown.
  table(d, m) {
    const box = el('div.rc-tab'), q = {section: d.section, q: d.q || '', only: d.only || '', n: d.n || 1}; let t = null, shut = null;
    const load = async say => { try { t = await api('/table', q); draw(say); } catch (e) { box.replaceChildren(el('div.rc-card', [el('b.rc-h', d.section), el('p', e.say), again()])); } };
    const again = () => { const b = el('button.rc-soft', 'Show this table', {onclick: () => tap(b, () => load())}); return b; };
    const go = x => { Object.assign(q, x); box.classList.add('rc-wait'); load().then(() => box.classList.remove('rc-wait')); };
    const draw = say => {
      shut = null; const head = [el('div.rc-thead', [el('b.rc-h', d.section), el('span', t.ok ? many(t.total, 'result') : '')])];
      const find = el('input', null, {type: 'search', value: q.q, placeholder: 'Search', maxLength: 100}); find.setAttribute('aria-label', 'Search ' + d.section);
      const pick = el('select', [el('option', 'All', {value: 'all'}), ...Object.entries(t.choices).map(([v, l]) => el('option', l, {value: v}))], {onchange() { go({only: pick.value === 'all' ? '' : pick.value, n: 1}); }}); pick.value = q.only || 'all'; pick.setAttribute('aria-label', 'Which ones');
      if (t.search || Object.keys(t.choices).length) head.push(el('form.rc-tfind', [t.search ? find : null, Object.keys(t.choices).length ? pick : null, t.search ? el('button.rc-soft', 'Search', {type: 'submit'}) : null], {onsubmit(e) { e.preventDefault(); go({q: find.value, n: 1}); }}));
      if (say) { const p = el('p.rc-tsay', say); p.setAttribute('role', 'status'); head.push(p); }
      if (!t.ok) return box.replaceChildren(el('div.rc-card', [...head, el('p', t.error), again()]));
      if (t.loose) head.push(el('p.rc-tiny', 'Nothing has all of those words. These are the closest.'));
      if (t.missing) head.push(el('p.rc-tiny', 'The prices did not come through just now. Try again in a minute.'));
      const acts = t.rows.some(r => r.steps.length), body = el('tbody');
      t.rows.forEach((r, i) => {
        const tr = el('tr', [el('th', String(i + 1)), ...t.columns.map(c => { const v = r.cells[c], x = el('td', v === '' || v == null ? '–' : String(v), {dir: 'auto'}); x.dataset.l = c; return x; })]); tr.firstChild.scope = 'row';
        if (acts) tr.append(el('td.rc-tdo', r.steps.map(s => { const b = el('button.rc-soft' + (/^(delete|reject|suspend)$/.test(s) ? '.rc-bad' : ''), STEPS[s] || s, {onclick: () => tap(b, async () => {
          const f = await api('/table', {section: d.section, id: r.id, step: s}); b.disabled = false; if (f.error) throw {say: f.error}; shut && shut();
          const under = el('tr.rc-tform', el('td', null, {colSpan: t.columns.length + 2})); shut = () => { under.remove(); tr.classList.remove('on'); shut = null; };
          under.firstChild.append(rowForm(d.section, r.id, s, f, () => { shut && shut(); b.focus(); }, say => load(say))); tr.classList.add('on'); tr.after(under); under.scrollIntoView({block: 'nearest'});
        })}); return b; })));
        body.append(tr);
      });
      const pages = t.pages > 1 ? el('div.rc-tnext', [el('button.rc-soft', 'Back', {disabled: q.n < 2, onclick: () => go({n: q.n - 1})}), el('span', `Page ${q.n} of ${t.pages}`), el('button.rc-soft', 'Next', {disabled: q.n >= t.pages, onclick: () => go({n: q.n + 1})})]) : null;
      const table = el('table', [el('thead', el('tr', ['', ...t.columns, ...(acts ? [''] : [])].map(c => el('th', c, {scope: 'col'})))), body]);
      box.replaceChildren(el('div.rc-card', [...head, t.rows.length ? el('div.rc-tscroll', table) : el('p', q.q ? 'Nothing found for “' + q.q + '”.' : 'There are none.'), pages, t.note ? el('p.rc-tiny', t.note) : null])); bottom_(box);
    };
    if (window.ResizeObserver) new ResizeObserver(e => box.classList.toggle('thin', e[0].contentRect.width < 720)).observe(box);
    // An older one is not read again by itself when the chat is opened.
    if (busy || m.live) { box.append(el('div.rc-card', [el('b.rc-h', d.section), el('p', 'Opening…')])); load(); } else box.append(el('div.rc-card', [el('b.rc-h', d.section), again()]));
    return box;
  },
  // One row's form, opened by Eva with what was said in it
  table_form(d, m) {
    const box = el('div.rc-tab'), load = async () => {
      try {
        const f = await api('/table', {section: d.section, id: d.id, step: d.step, fill: d.fill}); if (f.error) throw {say: f.error};
        box.replaceChildren(rowForm(d.section, d.id, d.step, f, () => { box.replaceChildren(slip('plain', el('b', f.title), 'Nothing was changed')); telling_('The person tapped Cancel on the form. Nothing was saved.'); }, say => box.replaceChildren(slip('done', el('b', f.title), say)))); bottom_(box);
      } catch (e) { box.replaceChildren(el('div.rc-card', e.say || 'That did not open. Try again.')); }
    };
    if (busy || m.live) load(); else { const b = el('button.rc-soft', 'Show this form', {onclick: load}); box.append(el('div.rc-card', [el('b.rc-h', d.section), b])); }
    return box;
  },
  // A price that waits for one yes, spoken, typed or tapped
  price_ask(d, m) {
    const box = el('div.rc-pask'), draw = () => {
      const wait = d.status === 'waiting', act = (text, cls, yes) => { const b = el('button.' + cls, text, {onclick: e => e.isTrusted && tap(b, async () => { const j = await api('/table/save', {card: d.id, yes, chat}); Object.assign(d, j.card || {}); draw(); if (!j.ok) throw {say: j.say}; telling_(yes ? 'The person tapped Yes on the price card. It is saved. Say so in a few words.' : 'The person tapped No on the price card. Nothing was saved.'); })}); return b; };
      box.replaceChildren(slip(wait ? 'yes' : d.status === 'done' ? 'done' : d.status === 'failed' ? 'no' : 'plain', [d.name ? el('b', d.name) : null, ...d.lines.map(x => el('div.rc-job', [el('b', x.list), el('b.rc-jp', [x.price, el('small', x.was ? 'was ' + x.was : 'no price before')])]))],
        wait ? 'Needs your yes' : {done: 'Saved', declined: 'Nothing was saved', failed: 'It was not saved'}[d.status] || 'This card has expired',
        wait ? (d.app ? 'App customers get a message that prices changed.' : 'Tap Yes, or say yes.') : d.status === 'done' ? null : d.status === 'failed' ? d.say : d.status === 'declined' ? null : 'Ask me again.', wait ? [act('Yes, save it', 'rc-main', true), act('No', 'rc-soft', false)] : null));
    };
    const load = async () => { try { Object.assign(d, await api('/table', {card: d.id})); draw(); } catch (e) {} };
    if (d.lines) draw(); else load(); if (m.live) priced.add(load); return box;
  },
  usage() {
    const out = el('div.rc-use'), pick = ['today', 'month'].map(k => el('button', k === 'today' ? 'Today' : 'This month', {onclick: () => draw(k)}));
    const draw = k => {
      pick.forEach((b, i) => b.setAttribute('aria-pressed', String((i ? 'month' : 'today') === k)));
      const row = (name, x, min) => { const n = Math.max(0, (x.limit || 0) - x.used), hot = x.limit && x.used / x.limit > .8; return el('div.rc-urow' + (hot ? '.hot' : ''), [el('b', name), x.limit ? el('b', n + (min ? ' min' : '') + ' left') : el('b', x.used + (min ? ' min' : '') + ' used'), ...(x.limit ? [cells(x, 20), el('small', x.used + ' of ' + x.limit + (min ? ' min' : '') + ' used')] : [])]); }, u = use[k];
      cards.replaceChildren(el('div.rc-card', [el('b.rc-h', 'Eva'), row('Tasks', u.tasks), row('Text', u.text), row('Calls', u.live, 1), row('Push to talk', u.ptt, 1)]), el('div.rc-card', [el('div.rc-get', [el('span', [el('b.rc-h', 'James')]), el('span.rc-soon', 'Not on yet')]), el('p.rc-tiny', 'James will answer calls from your customers. Nothing is counted until James is switched on.')]));
    }, cards = el('div.rc-ucards'); out.append(el('div.rc-pick', pick), cards); draw('today'); return out;
  },
};
/* ---- Eva's own tables ---- */
const STEPS = {edit: 'Edit', delete: 'Delete', approve: 'Approve', reject: 'Reject', suspend: 'Suspend', reactivate: 'Reactivate', reply: 'Reply'}, priced = new Set(); // price cards shown in a call: drawn again when she saves one
let telling = null; const telling_ = t => { telling && eva && eva.busy() && telling(t); };
const bottom_ = e => { if (log.lastChild && log.lastChild.contains(e)) bottom(); };
// The form of one row: the boxes on the left, Save and Cancel on the yellow side. Only a real tap saves.
function rowForm(section, id, step, f, cancel, saved) {
  const was = {}, box = f.fields.map(x => { was[x.name] = x.was === undefined ? x.value : x.was; const i = x.type === 'select' ? el('select', Object.entries(x.options).map(([v, l]) => el('option', l, {value: v}))) : x.type === 'area' ? el('textarea', null, {rows: 4, maxLength: 2000}) : el('input', null, {type: x.type === 'hidden' ? 'hidden' : 'text', inputMode: x.type === 'money' ? 'decimal' : x.type === 'number' ? 'decimal' : 'text', autocomplete: 'off'}); i.name = x.name; i.value = x.value; return [x, i]; });
  const yes = el('button.rc-main', f.yes, {onclick: e => e.isTrusted && tap(yes, async () => {
    const j = await api('/table/save', {section, id, step, values: Object.fromEntries(box.map(([x, i]) => [x.name, i.value])), was, chat}); if (!j.ok) throw {say: j.say};
    telling_('The person tapped "' + f.yes + '". The POS says: ' + j.say); saved(j.say);
  })});
  const s = slip(f.danger ? 'no' : 'yes', [el('b.rc-h', f.title), ...(f.said || []).map(([w, t]) => el('p.rc-tsaid', [el('small', w), t], {dir: 'auto'})), el('div.rc-edit.rc-tedit', box.map(([x, i]) => x.type === 'hidden' ? i : el('label', [x.label, i])))], STEPS[step] + (step === 'edit' ? '' : '?'), f.note, [yes, el('button.rc-soft', 'Cancel', {onclick: cancel})]);
  s.classList.add('rc-rowform'); return s;
}
const cells = (x, n) => { const on = Math.min(n, x.used ? Math.max(1, Math.round(x.used / x.limit * n)) : 0), c = el('span.rc-cells', Array.from({length: n}, (_, i) => el(i < on ? 'i.on' : 'i'))); c.setAttribute('aria-hidden', 'true'); return c; };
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
const clocked = t => new Date(t).toLocaleTimeString('en-GB', {hour: 'numeric', minute: '2-digit'});
const day = t => { const d = new Date(t), n = new Date(); return d.toDateString() === n.toDateString() ? clocked(t) : n - d < 6 * 864e5 ? d.toLocaleDateString('en-GB', {weekday: 'short'}) : d.toLocaleDateString('en-GB', {day: 'numeric', month: 'short'}); };
const NAMES = {me: 'You', agent: 'Repair Agent', eva: 'Eva', team: 'Support team'};
// One line of the log: the time, who, and what
function line(who, inside, at) { const t = el('time', at === '' ? '' : clocked(at || Date.now())); if (at) t.dateTime = at; return el('li.rc-' + who, [el('div.rc-name', [el('b', NAMES[who]), t]), el('div.rc-body', inside)]); }
function put(m) {
  const card = m.data && CARDS[m.data.type] && !(/^table/.test(m.data.type) && seen.has(m.id)) ? CARDS[m.data.type](m.data, m) : null, mine = m.from === 'me';
  const li = line(NAMES[m.from] ? m.from : 'agent', mine ? [m.data && m.text === 'Check this file' ? null : el('p.rc-bub', m.text), m.data ? card : null] : [...words(m.text), card], m.at);
  const old = seen.get(m.id); if (old && m.data && /^table/.test(m.data.type)) return false; // it stays as the person has it
  old ? old.replaceWith(li) : log.append(li); seen.set(m.id, li); last = Math.max(last, m.id); return !old;
}
/* Shown here only: not a message, nothing is kept. The page beside it folds away so there is room to read. */
function here(card) { log.append(line('agent', card)); state(); if (work) work.fold(true); document.body.classList.remove('ap-open'); log.lastChild.scrollIntoView({block: 'start'}); }
function took(j) {
  if (j.chat && j.chat !== chat) open(j.chat);
  const at = photo; let fresh = 0;
  j.messages.forEach(m => { if (m.data && m.data.type === 'banner' && at && !seen.has(m.id)) { photos.set(m.id, at); photo = null; } fresh += put(m); });
  if ('trial' in j) trial(j.trial); if (j.use) use = j.use; if (j.left) { left = j.left; buttons(); } j.chats && chats(j.chats); web(j.web); state(); if (fresh) bottom();
}
const state = () => { const none = !log.children.length; root.classList.toggle('rc-empty', none); document.body.classList.toggle('rc-quiet', none); };
let titles = B.chats; const name = () => { const h = document.querySelector('.ap-top h1'), c = titles.find(x => x.id === chat); if (h) h.textContent = c ? c.title : (work && work.name()) || 'New chat'; };
function open(id) {
  chat = id; last = 0; seen.clear(); log.replaceChildren(); spoken = null; fail(''); try { id ? sessionStorage.setItem(KEY, id) : sessionStorage.removeItem(KEY); } catch (e) {}
  if (full) history.replaceState(null, '', B.url + (id ? '?chat=' + id : '')); document.querySelectorAll('.rc-chats [aria-current]').forEach(b => b.removeAttribute('aria-current')); state(); name();
}
async function refresh() { if (busy) return; if (!chat) { if (full) try { web((await api('/state')).web); } catch (e) {} return; } const was = chat; try { const j = await api('/state?read=1&chat=' + chat); if (was === chat) took(j); } catch (e) { if (e.status === 404) open(null); } }
function chats(list) {
  titles = list; name(); const nav = document.querySelector('.rc-mine'); if (!nav) return; document.getElementById('ap-chats').hidden = !list.length;
  nav.replaceChildren(...list.map(c => { const now = c.id === chat, b = el('button', [el('time', now ? 'Now' : c.at ? day(c.at) : ''), el('span', c.title), c.unread && !now ? el('i', String(c.unread)) : null], {onclick() { open(c.id); refresh(); work && work.fold(true); document.body.classList.remove('ap-open'); }}); if (now) b.setAttribute('aria-current', 'true'); return b; }));
}
/* Chats from the shop's own website. Each opens beside this chat, like any other POS page. */
function web(list) {
  const nav = document.querySelector('.rc-web'); if (!nav || !list) return; document.getElementById('ap-web').hidden = !list.length;
  nav.replaceChildren(...list.map(c => el('button', [el('time', c.at ? day(c.at) : ''), el('span', c.title), c.eva || c.new ? el('i', c.eva ? 'Eva' : 'New') : null], {onclick() { beside(c.url); }})));
}
/* The limited trial: what is left today, when it ends, and the way to upgrade. */
let offer = null;
function trial(t) {
  offer = t && t.offer; const p = $('.rc-trial'); if (!p) return; p.hidden = !t; if (!t) return;
  p.firstElementChild.textContent = t.over ? 'Your trial of the full chat with Eva has ended.' + (offer ? ' Pick a plan to carry on.' : '') : `Trial: ${t.left} of ${t.of} messages left today` + (t.eva == null ? '' : `, ${Math.floor(t.eva / 60)} minutes with Eva in all`) + '.' + (t.ends ? ` Ends ${t.ends}.` : '');
}
trial(B.trial); if ($('.rc-up')) $('.rc-up').onclick = () => send('Upgrade');
async function send(text, file, branch) {
  text = (text || '').trim(); if (busy || (!text && !file && !photo)) return;
  if (photo && pays.length && !/banner/i.test(text)) return fail('Press the payment this screenshot is for, or type: Make a banner.');
  if (photo && !text) text = 'Make a banner';
  if (photo && !/banner/i.test(text)) return fail('Pictures can only go on a banner for now. For example: Make a banner. 20% off screen repairs.');
  busy = true; fail(''); sendBtn.disabled = true; const token = (crypto.randomUUID ? crypto.randomUUID() : Date.now() + '-' + Math.random().toString(36).slice(2, 12));
  const wait = line('agent', el('p', file ? 'Checking your file…' : '…')); wait.classList.add('rc-wait'); const mine = line('me', [text ? el('p.rc-bub', text) : null, file ? CARDS.file({name: file.name}) : null]);
  log.append(mine, wait); state(); bottom();
  try {
    let j;
    if (file) { const f = new FormData(); f.append('file', file, file.name); f.append('token', token); text && f.append('body', text); chat && f.append('chat', chat); f.append('after', last); branch && f.append('branch_id', branch); B.typed && work && work.address() && f.append('page', work.address()); j = await api('/file', f); resend = file; }
    else {
      if (B.typed && eva && eva.busy() && !root.classList.contains('rc-oncall')) eva.stop(); // push to talk stays connected for a while: typing takes over
      j = await api('/messages', {body: text, token, chat, after: last, ...(B.typed ? {page: work ? work.address() : null, waiting: card_, call: !!(eva && eva.busy())} : {})});
    }
    mine.sent = true; mine.remove(); wait.remove(); box.value = ''; attach(null); took(j); photo = null; await carry(j); if (j.go) B.typed && full && isPage(j.go) && !/(classic|normal|old) view/i.test(text) ? beside(j.go) : setTimeout(() => leave(j.go), 700);
  } catch (e) { mine.remove(); wait.remove(); state(); fail(e.say || 'Something went wrong. Try again.'); if (!box.value && !file && !mine.sent) box.value = text; }
  busy = false; size(); if ($('.rc-job,.rc-pask')) refresh(); // an older card shows what became of it
}
if (B.typed) document.body.classList.add('rc-typed');
/* A typed job: the page beside the chat does each step, and the POS is told what it showed. */
async function carry(j) {
  // Loading Book Repair again would drop the customer already picked. And a customer typed straight into the boxes would be
  // refused when the shop has them already, so a name goes through the customer search first.
  const run_ = async (h, c) => {
    // A card waits and something new was typed, such as "they gave a tenner". The old card is put away unsaved, the box is
    // filled, and the same button brings a new card that shows it. The tap is still theirs.
    const was = h.waits && h.waits();
    if (was && /^(fill|press|open_page|show_address|booking_customer)$/.test(c.n)) {
      if (c.n === 'open_page') { const l = await h.run('look'); if (l.page && l.page === c.a.page) return {waiting: 'Nothing is saved yet. The job is still open on the page, just as it was, and its card waits. Ask them to tap Yes.', ...l}; }
      await h.run('go_ahead', {yes: false}); const r = await step_(h, c);
      if (c.n !== 'fill' || r.error || r.choose || (r.not_found || []).length) return r;
      const again = await h.run('press', {button: was}); return again.waiting ? {set: r.set, ...again} : {...r, note: `The card was put away and nothing is saved. Press "${was}" again when the page is right.`};
    }
    return step_(h, c);
  };
  const step_ = async (h, c) => {
    const p = c.a && c.a.fields, who_ = f => /^(full |customer )?name\b/i.test(f.field) ? 'name' : /^(customer )?(tele)?phone\b/i.test(f.field) ? 'phone' : '';
    if ((c.n === 'open_page' && c.a.page === 'Book Repair') || c.n === 'show_address' || (c.n === 'fill' && Array.isArray(p) && p.some(f => who_(f) === 'name'))) {
      const l = await h.run('look'), at = u => new URL(u, location.origin), here = at(h.address() || '/'), on = here.pathname === '/pos/repairs/fast/new' && l.on_the_booking;
      if (on && (c.n === 'open_page' || (c.n === 'show_address' && at(c.a.url).pathname === here.pathname && at(c.a.url).searchParams.get('add') === here.searchParams.get('add')))) return {note: 'It is open already with all this on it. Carry on from here.', ...l};
      if (on && c.n === 'fill') {
        const w = {}; p.forEach(f => { if (who_(f)) w[who_(f)] = f.value; }); const r = await h.run('booking_customer', w), rest = p.filter(f => !who_(f));
        return r.error || r.choose || !rest.length ? r : {customer: r.customer, ...await h.run('fill', {...c.a, fields: rest})};
      }
    }
    // The till opened again would lose the basket.
    if (c.n === 'open_page' && c.a.page === 'Checkout') { const l = await h.run('look'); if (l && l.in_the_basket) return {note: 'The till is open already with this in the basket. Carry on from here and do not add it again.', ...l}; }
    return h.run(c.n, c.a);
  };
  if (!j.do) { turn = null; return; } halt = false; turn = j.do.turn; if (!j.do.calls.length) return;
  who = 'Repair Agent'; const wait = line('agent', el('p', '…')); wait.classList.add('rc-wait');
  try {
    while (j.do && j.do.calls.length) {
      if (!work) work = panel(); work.hands = work.hands || work.attach(j.do.set, j.do.pages); const h = work.hands, results = []; h.start(tapped); log.append(wait); bottom();
      for (const c of j.do.calls) results.push(halt ? {error: 'Stopped.'} : await run_(h, c));
      j = await api('/messages/step', {turn, results, after: last, stop: halt}); if (!j.do || !j.do.calls.length) rest(); wait.remove(); took(j); turn = j.do ? j.do.turn : null;
    }
  } finally { wait.remove(); rest(); who = 'Eva'; }
}
/* A card was tapped. What happened goes back, so the job can carry on. */
async function tapped(text) {
  for (let i = 0; busy && i < 200; i++) await new Promise(r => setTimeout(r, 150)); if (!turn || busy) return;
  busy = true; size(); try { const j = await api('/messages/step', {turn, told: text, after: last}); took(j); turn = null; await carry(j); } catch (e) { if (e.status !== 409) fail(e.say); } busy = false; size();
}
/* A screenshot of a bank payment to us: made small enough here, then passed on by Eva. */
async function proof(pay) {
  if (busy || !photo) return; busy = true; fail(''); size();
  const token = (crypto.randomUUID ? crypto.randomUUID() : Date.now() + '-' + Math.random().toString(36).slice(2, 12)), wait = line('agent', el('p', 'Sending your screenshot…')); wait.classList.add('rc-wait'); log.append(wait); state(); bottom();
  try {
    const c = el('canvas'), k = Math.min(1, 1800 / Math.max(photo.width, photo.height)); c.width = Math.max(1, Math.round(photo.width * k)); c.height = Math.max(1, Math.round(photo.height * k));
    const g = c.getContext('2d'); g.fillStyle = '#fff'; g.fillRect(0, 0, c.width, c.height); g.drawImage(photo, 0, 0, c.width, c.height);
    const f = new FormData(); f.append('file', await new Promise(r => c.toBlob(r, 'image/jpeg', .85)), 'payment.jpg'); f.append('payment', pay.id); f.append('token', token); chat && f.append('chat', chat); f.append('after', last);
    const j = await api('/payment', f); wait.remove(); photo = null; attach(null); took(j);
  } catch (e) { wait.remove(); state(); fail(e.say || 'Your screenshot could not be sent. Try again.'); }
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
  chip.append(el('span.rc-xl' + (pick ? '' : '.pic'), [icon(pick ? 'sheet' : 'image')]), el('span', [el('b', f.name), el('small', pick ? kind(f.name) : pays.length ? 'What is this picture?' : 'Picture for a banner')]), off, ...(pick ? [] : pays.map(p => el('button.rc-soft.rc-pay', `Payment ${p.reference}, ${p.amount}`, {onclick: () => proof(p)})))); chip.hidden = false; size(); box.focus();
}
function size() { box.style.height = 'auto'; box.style.height = Math.min(160, box.scrollHeight) + 'px'; sendBtn.disabled = busy || !(box.value.trim() || pick || photo); }

/* ---- Voice ---- */
const callBtn = $('.rc-call'), mic = $('.rc-mic'), bar = $('.rc-bar'), mins = s => Math.floor(s / 60), clock = s => Math.floor(s / 60) + ':' + String(s % 60).padStart(2, '0');
const used = k => (k === 'ptt' ? 'Your push to talk minutes are used up. They come back ' : 'Your call minutes are used up. They come back ') + left[k].back + '. You can still type.';
// The trial's minutes with Eva are used up: the owner is shown the plans, anyone else is told.
function usedUp(k) { if (!offer || left[k].back !== 'when you upgrade') return fail(used(k)); fail(''); here([el('p', 'Your trial minutes with Eva are used up. Pick a plan and pay by bank transfer. It starts once we have your payment.'), CARDS.plans(offer)]); }
function buttons() {
  callBtn.hidden = !left.live.on; mic.hidden = !left.ptt.on; used_();
  $('.rc-mins').textContent = left.live.seconds < 20 ? 'used up' : mins(left.live.seconds) + ' min left'; callBtn.classList.toggle('gone', left.live.seconds < 20); mic.classList.toggle('gone', left.ptt.seconds < 20);
  $('.rc-pmins').textContent = left.ptt.seconds < 20 ? 'used up' : mins(left.ptt.seconds) + ' min left';
}
/* The small counts on the left, and the line at the top of a phone. Only real counts; a bar only where there is a real limit. */
function used_() {
  const side = document.getElementById('ap-use'), strip = document.getElementById('ap-strip'); if (!side) return;
  const u = use.today, v = {used: u.live.used + u.ptt.used, limit: u.live.limit == null || u.ptt.limit == null ? null : u.live.limit + u.ptt.limit}, hot = v.limit && v.used / v.limit > .8;
  const one = (n, x, min) => el('span' + (x === v && hot ? '.hot' : ''), [el('small', n), x.limit ? cells(x, 6) : null, el('b', x.used + (min ? ' min' : ''))]);
  side.replaceChildren(el('div.ap-uhead', [el('span', 'Used today'), el('button', 'See all', {onclick: () => here(CARDS.usage())})]), el('b', 'Eva'), el('div.ap-ucols', [one('Tasks', u.tasks), one('Text', u.text), one('Voice', v, 1)]), el('div.ap-james', [el('b', 'James'), el('small', 'Not on yet')])); side.hidden = false;
  const s = ['live', 'ptt'].reduce((n, k) => n + (left[k].on ? left[k].seconds : 0), 0), on = left.live.on || left.ptt.on;
  strip.replaceChildren(el('button' + (hot ? '.hot' : ''), [el('b', 'Eva'), el('span', [on ? mins(s) + ' min left' : 'Not on for you', v.limit ? cells(v, 8) : null])], {onclick: () => here(CARDS.usage())}), el('span', [el('b', 'James'), el('span', 'Not on yet')])); strip.hidden = false;
}
let from = 0, doing = null;
/* A POS page beside the chat: one the person opened in AI view, or the one Eva is working on. Yes only counts as a real tap by the person. */
function panel(first) {
  const frame = el('iframe', null, {title: 'POS page beside the chat'}), title = el('b'), note = el('p.rc-wnote', null, {hidden: true}), ask = el('div.rc-ask', null, {hidden: true});
  const go = el('button.rc-soft', 'Carry on here', {onclick() { const a = work.address(); if (a) location.href = a; }, hidden: full}), hide = el('button.rc-soft', 'Hide chat', {onclick() { const on = document.body.classList.toggle('rc-alone'); hide.textContent = on ? 'Show chat' : 'Hide chat'; }, hidden: !full}), back = el('button.rc-soft', 'Show page', {onclick: () => fold(false), hidden: true}), close = el('button.rc-soft', 'Close', {onclick() { show(false); }});
  const box = el('section.rc-work', [el('header', [title, back, hide, go, close]), note, frame, ask], {hidden: true}); box.setAttribute('aria-label', 'POS page'); if (first) frame.src = first; box.hidden = !first; full ? root.before(box) : document.body.append(box); document.body.classList.toggle('rc-working', !!first);
  const fold = on => { if (!full) return; on && document.body.classList.contains('rc-alone') && hide.click(); document.body.classList.toggle('rc-fold', on); back.hidden = !on; hide.hidden = on; };
  const show = on => { box.hidden = !on; document.body.classList.toggle('rc-working', on); if (on) fold(false); else { document.body.classList.remove('rc-fold', 'rc-alone'); eva && eva.stop(); halt = true; card_ = false; work = null; box.remove(); shown(''); name(); } };
  const says = t => { note.textContent = t; note.hidden = !t; };
  const real = (b, run) => { const at = performance.now(); b.onclick = e => { if (e.isTrusted && performance.now() - at > 400) run(); }; return b; };
  const card = h => {
    card_ = !!h; ask.hidden = !h; if (!h) return ask.replaceChildren(); says(''); const by = who;
    ask.setAttribute('role', 'alertdialog'); ask.setAttribute('aria-label', h.what); ask.classList.toggle('gone', h.gone);
    fold(false); root.querySelectorAll('.rc-say').forEach(x => x.textContent = by + ' is waiting for your tap');
    ask.replaceChildren(el('div.rc-slip.' + (h.gone ? 'no' : 'yes'), [el('div.rc-card', [el('small', h.page), el('b.rc-h', h.what + '?'), h.facts.length ? el('dl', h.facts.flatMap(([k, v]) => [el('dt', k), el('dd', v, {dir: 'auto'})])) : null]),
      el('div.rc-tear', [el('div', [el('b.rc-h', by + ' needs your yes'), h.ask ? el('p', h.ask) : h.gone ? el('p', 'Check this one. It may not be possible to undo it.') : null]), el('div.rc-acts', [real(el('button.rc-main', 'Yes'), () => h.yes()), real(el('button.rc-soft', 'No'), () => h.no())])])]));
  };
  const address = () => { try { const l = frame.contentWindow.location; return l.origin === location.origin ? l.pathname + l.search : null; } catch (e) { return null; } }; let was = first;
  frame.addEventListener('load', () => {
    try { if (frame.contentWindow.location.href === 'about:blank') return; } catch (e) {}
    const a = address(), d = a && frame.contentDocument;
    if (!a) { title.textContent = 'POS page'; says(''); note.replaceChildren('This page can\'t open beside the chat. ', el('button.rc-soft', 'Open it on its own', {onclick() { location.href = was; }})); note.hidden = false; return; }
    if (!isPage(a)) { location.href = a; return; } // the sign-in page, or the chat itself
    was = a; says(''); const h = d.querySelector('main h1') || d.querySelector('h1'); title.textContent = (h && h.textContent.trim()) || d.title; shown(a); name(); bottom();
    d.addEventListener('click', e => { const l = e.target.closest && e.target.closest('a[href]'); if (l && /^https?:/.test(l.href) && new URL(l.href).origin !== location.origin && !l.target) { l.target = '_blank'; l.rel = 'noopener'; } }, true);
  });
  const go_ = u => { frame.contentWindow.location.href = u; };
  const attach = (set, pages) => RaEvaHands({frame, pages, el, csrf: B.csrf, ...set, on: {show, title: t => { title.textContent = t; says(''); }, card, note: says, step, table(c) { spoken = null; if (c) { log.append(line('eva', CARDS[c.type] ? CARDS[c.type](c, {live: 1}) : el('div.rc-chips', c.links.map(([t, u]) => link('rc-chip', t, u))))); state(); bottom(); } priced.forEach(f => f()); }, did() { api('/task', {}).then(j => { use = j.use; used_(); }).catch(() => {}); }, link(l, u) { log.append(line('eva', link('rc-main', l, u, {target: '_blank', rel: 'noopener'}))); state(); bottom(); },
    print(run) { ask.hidden = false; ask.classList.remove('gone'); ask.replaceChildren(el('div.rc-slip.yes', [el('div.rc-card', el('b.rc-h', title.textContent)), el('div.rc-tear', [el('b.rc-h', 'Print this?'), el('div.rc-acts', [real(el('button.rc-main', 'Print'), () => { card(null); run(); }), real(el('button.rc-soft', 'No'), () => card(null))])])])); }}});
  return {hands: null, attach, show, fold, address, go: go_, name: () => title.textContent};
}
/* What Eva is doing, step by step, as it really happens */
function step(t) {
  if (!doing) { const list = el('ul'), li = line(who === 'Eva' ? 'eva' : 'agent', el('div.rc-doing', [el('b.rc-h', who + ' is doing this'), list, el('button.rc-soft', 'Stop', {onclick: () => { halt = true; eva && eva.stop(); }})])); log.append(li); state(); doing = {li, list}; }
  if (doing.list.lastChild && doing.list.lastChild.textContent === t) return;
  while (doing.list.children.length > 4) doing.list.firstChild.remove(); doing.list.append(el('li', [el('i', [icon('tick')]), t])); bottom();
}
function rest() { if (!doing) return; doing.li.classList.add('rc-over'); doing.li.querySelector('.rc-h').textContent = 'What ' + who + ' did'; doing.li.querySelector('button').remove(); doing = null; }
/* In AI view every POS page opens beside the chat. Only the Classic view button leaves it. */
const isPage = a => /^\/(pos|account|support)(\/|\?|$)/.test(a) && !/^\/pos\/agent(\/|\?|$)/.test(a);
function shown(a) {
  if (!full) return; const u = new URL(location.href); a ? u.searchParams.set('page', a) : u.searchParams.delete('page'); if (u.href !== location.href) history.replaceState(history.state, '', u);
  document.querySelectorAll('.ap-tiles a').forEach(l => { const on = a && new URL(l.href).pathname === a.split('?')[0]; on ? l.setAttribute('aria-current', 'page') : l.removeAttribute('aria-current'); });
  const m = document.getElementById('ap-mk'); if (!m) return; const p = (a || '').split('?')[0]; m.hidden = !p.startsWith('/pos/marketing'); // the Marketing menu shows while a Marketing page is open
  m.querySelectorAll('a').forEach(l => new URL(l.href).pathname === p ? l.setAttribute('aria-current', 'page') : l.removeAttribute('aria-current'));
}
function beside(a) { document.body.classList.remove('ap-open'); if (work) { work.fold(false); work.go(a); } else work = panel(a); }
if (full) document.addEventListener('click', e => {
  const l = e.target.closest('a[href]'); if (!l || e.defaultPrevented || e.button || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey || l.target || l.hasAttribute('download')) return;
  const u = new URL(l.href), a = u.pathname + u.search; if (u.origin !== location.origin || !isPage(a)) return;
  e.preventDefault(); beside(a);
});
let found = null;
function sources(f) {
  const box = el('div.rc-web', [f.links.size ? el('b.rc-h', 'From the web') : null, el('div.rc-chips', [...f.links].slice(0, 8).map(([u, t]) => link('rc-chip', t, u, {target: '_blank', rel: 'noopener noreferrer'})))]);
  if (f.search) { // Google's own piece of page: its look is kept to itself, and nothing in it can run here
    const d = new DOMParser().parseFromString(f.search, 'text/html'), at = el('div');
    d.querySelectorAll('script,iframe,object,embed,form,base,meta,link').forEach(x => x.remove());
    d.querySelectorAll('*').forEach(x => [...x.attributes].forEach(a => (/^on/i.test(a.name) || (/^(href|src|xlink:href|action)$/i.test(a.name) && !/^(https:|data:image\/|#)/i.test(a.value.trim()))) && x.removeAttribute(a.name)));
    d.querySelectorAll('a').forEach(a => { a.target = '_blank'; a.rel = 'noopener noreferrer'; });
    at.attachShadow({mode: 'open'}).append(...d.head.querySelectorAll('style'), ...d.body.childNodes); box.append(at);
  }
  return box;
}
const eva = window.RaEva && RaEva({...B.eva, csrf: B.csrf, on: {
  state(t, talk) { root.querySelectorAll('.rc-say').forEach(x => x.textContent = t); bar.classList.toggle('talk', !!talk); },
  clock(s) { $('.rc-time').textContent = clock(s); $('.rc-left').textContent = Math.max(0, mins(from - s)) + ' min left'; },
  words(who, t) { if (!t) return; if (!spoken || spoken.who !== who) { if (who === 'me') rest(); const p = el('p' + (who === 'me' ? '.rc-bub' : ''), null, {dir: 'auto'}); log.append(line(who === 'me' ? 'me' : 'eva', p)); spoken = {who, p}; state(); } spoken.p.textContent += t; bottom(); },
  turn() { spoken = null; if (!found) return; const f = found; found = null; log.append(line('eva', sources(f))); state(); bottom(); },
  // Google asks that its links and search buttons are shown with the answer, as they are. Shown after the answer, never kept.
  web(g) { found = found || {links: new Map(), search: ''}; (g.groundingChunks || []).forEach(c => c.web && /^https:\/\//.test(c.web.uri || '') && found.links.set(c.web.uri, c.web.title || 'Website')); found.search = (g.searchEntryPoint || {}).renderedContent || found.search; if (!found.links.size && !found.search) found = null; },
  page(label, url) { spoken = null; log.append(line('eva', link('rc-main', label, url, full ? {} : {target: '_blank', rel: 'noopener'}))); state(); bottom(); },
  hands(set, pages, tell) { work = work || panel(); work.hands = work.hands || work.attach(set, pages); work.hands.start(tell); telling = tell; return work.hands; },
  left(l) { ['live', 'ptt'].forEach(k => left[k].seconds = l[k]); buttons(); },
  ended({kind, why, mode}) {
    root.classList.remove('rc-oncall', 'rc-onptt'); mic.classList.remove('held'); spoken = null; rest();
    if (kind === 'used') usedUp(mode); else fail(kind === 'away' ? "Eva isn't available right now. Your minutes are not the problem. Try again in a few minutes, or type your question." : kind === 'off' ? 'Calls are not switched on for you. Ask the shop owner.' : kind === 'time' ? (mode === 'ptt' ? 'Hold the button again to carry on.' : 'That was the longest one call can be. Press Call to carry on.') : why);
    api('/state').then(j => { left = j.left; use = j.use; buttons(); trial(j.trial); }).catch(() => {});
  },
}});
function talk(mode) {
  fail(''); from = left[mode].seconds; if (from < 20) return usedUp(mode), false;
  root.classList.add(mode === 'ptt' ? 'rc-onptt' : 'rc-oncall'); $('.rc-time').textContent = '0:00'; $('.rc-left').textContent = mins(from) + ' min left'; $('.rc-mute').setAttribute('aria-pressed', 'false'); return true;
}
if (eva) {
  callBtn.onclick = () => { if (!eva.busy() && talk('live')) eva.call(); };
  // The phone app presses this when it goes to the back. The microphone question does that too, and must not end the call it is for.
  $('.rc-end').onclick = e => { if (e.isTrusted || !eva.asking()) eva.stop(); }; $('.rc-mute').onclick = e => e.currentTarget.setAttribute('aria-pressed', String(eva.mute()));
  const press = () => { if (eva.busy() || talk('ptt')) { mic.classList.add('held'); eva.press(); } }, letgo = () => { mic.classList.remove('held'); eva.release(); };
  mic.addEventListener('pointerdown', e => { if (e.button) return; try { mic.setPointerCapture(e.pointerId); } catch (x) {} press(); });
  ['pointerup', 'pointercancel', 'blur'].forEach(n => mic.addEventListener(n, letgo)); addEventListener('blur', letgo); mic.addEventListener('contextmenu', e => e.preventDefault());
  mic.addEventListener('keydown', e => { if (e.key === ' ' || e.key === 'Enter') { e.preventDefault(); e.repeat || press(); } }); mic.addEventListener('keyup', e => { if (e.key === ' ' || e.key === 'Enter') { e.preventDefault(); letgo(); } });
}

/* ---- The box, first buttons and opening ---- */
$('.rc-figs').append(...B.figures.map(f => link('rc-fig', [el('small', innerWidth < 500 ? f.label.replace('Ready to', 'To') : f.label), el('b', f.value)], f.url))); $('.rc-figs').hidden = !B.figures.length;
$('.rc-starts').append(...B.starters.map(([t, i, url]) => { const in_ = [el('i', [icon(i)]), el('span', t)]; return url ? link('rc-start', in_, url) : el('button.rc-start', in_, {onclick() { if (t !== 'Make a banner') return send(t); box.value = 'Make a banner. '; size(); box.focus(); box.setSelectionRange(99, 99); }}); }));
$('.rc-report').onclick = e => { box.value = e.currentTarget.dataset.start + ' '; size(); box.focus(); box.setSelectionRange(box.value.length, box.value.length); };
$('.rc-keys form').onsubmit = e => { e.preventDefault(); send(box.value, pick); };
box.addEventListener('input', size); box.addEventListener('keydown', e => { if (e.key === 'Enter' && !e.shiftKey && !e.isComposing) { e.preventDefault(); send(box.value, pick); } });
$('.rc-add').onclick = () => fileIn.click(); fileIn.onchange = () => fileIn.files[0] && attach(fileIn.files[0]);
root.addEventListener('dragover', e => e.preventDefault()); root.addEventListener('drop', e => { e.preventDefault(); e.dataTransfer.files[0] && attach(e.dataTransfer.files[0]); });
const everyPage = async () => { try { const j = await (await fetch(B.pages, {headers: {Accept: 'application/json'}})).json(); here(CARDS.pages(j.data)); } catch (e) { fail('The pages could not be listed. Try again.'); } };
// Classic view goes back to the page the person was last on.
function leave(url) { let to = url; const a = work && work.address(); if (a && isPage(a)) return void (location.href = a); try { const s = sessionStorage.getItem('ra-classic'); if (url === B.home && s && /^\/pos(\/|\?|$)/.test(s) && !s.startsWith(B.url)) to = s; } catch (e) {} location.href = to; }
document.querySelectorAll('.ra-views').forEach(f => f.addEventListener('submit', async e => { const v = e.submitter && e.submitter.value; if (!full || v !== 'classic') return; e.preventDefault(); try { await fetch(f.action, {method: 'POST', credentials: 'same-origin', redirect: 'manual', headers: {'X-CSRF-TOKEN': B.csrf, 'Content-Type': 'application/json', Accept: 'application/json'}, body: '{"view":"classic"}'}); } catch (x) {} leave(B.home); }));
const kept = () => { try { return +sessionStorage.getItem(KEY) || null; } catch (e) { return null; } };
buttons(); size(); state();
if (full) {
  document.querySelector('.ap-pages').onclick = everyPage;
  document.querySelectorAll('.rc-new').forEach(b => b.onclick = () => { work && work.show(false); open(null); document.body.classList.remove('ap-open'); box.focus(); });
  const at = new URLSearchParams(location.search).get('page'); if (at && isPage(at)) beside(at); if (/[?&]all=1/.test(location.search)) everyPage();
  const c = B.open; chats(B.chats); web(B.web); if (c) { open(c); chats(B.chats); refresh(); } setInterval(() => document.hidden || refresh(), 8000);
} else {
  try { sessionStorage.setItem('ra-classic', location.pathname + location.search); } catch (e) {}
  const btn = document.querySelector('.rc-round'), n = btn.querySelector('i'); let timer = 0;
  const show = on => { root.hidden = !on; btn.setAttribute('aria-expanded', on); clearInterval(timer); if (on) { n.hidden = true; if (!chat && kept()) open(kept()); refresh(); timer = setInterval(() => document.hidden || refresh(), 8000); bottom(); size(); box.focus(); } else { eva && eva.stop(); btn.focus(); } };
  btn.onclick = () => show(root.hidden); $('.rc-x').onclick = () => { work && work.show(false); show(false); }; root.addEventListener('keydown', e => e.key === 'Escape' && show(false));
  $('.rc-expand').onclick = () => { location.href = B.url + (chat ? '?chat=' + chat : ''); };
  const look = async () => { if (document.hidden || !root.hidden) return; try { const j = await api('/state'), c = j.chats.find(x => x.unread); const w = (j.web || []).filter(x => x.new).length; n.hidden = !c && !w; n.textContent = (c ? c.unread : 0) + w; if (c) open(c.id); visitors(w); } catch (e) {} };
  // Customers waiting on the website: one line at the top of the corner chat, opening the list.
  const visitors = w => { let a = $('.rc-visitors'); if (!w) return void (a && a.remove()); if (!a) { a = el('a.rc-visitors'); a.href = '/pos/live-chat'; $('.rc-scroll').before(a); } a.textContent = w === 1 ? '1 website chat is waiting' : w + ' website chats are waiting'; };
  setTimeout(look, 3000); setInterval(look, 60000);
}
})();
