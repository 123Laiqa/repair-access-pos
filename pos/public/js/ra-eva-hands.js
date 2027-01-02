/* Eva's hands: during a call she opens POS pages in a panel beside the chat, fills them in and presses their buttons, as the
   person who is signed in. Anything that saves waits for a real tap on Yes, unless the server lists it as routine, or it is about
   prices or products and the person said to go ahead. Google is told page, field and button names, and the shop's own selling
   prices with the model, repair or product they belong to. Everything else in the shop's records stays in this browser. */
(() => {
const norm = t => String(t || '').toLowerCase().replace(/&/g, 'and').replace(/['’]/g, '').replace(/[^\p{L}\p{N}]+/gu, ' ').trim();
const nap = ms => new Promise(r => setTimeout(r, ms));
const SECRET = /pass(word|code|phrase)|secret|token|api.?key|otp|cvv|cvc|card.?num|security.?code|recovery|sort.?code|account.?num|\bpin\b|_pin\b|pin_/i;

// o: csrf, labels (address), routine, handsOff, spoken and everyday (path patterns), tells (box names), el(), on: {show(bool), title(text), card(held), tell(text), link(label, url), step(text), did()}
window.RaEvaHands = o => {
  const frame = o.frame, known = new Map(); let ready = null, name = '', held = null, marks = [], alive = false, eva = false, said = '', writes = [], moved = 0, agreed = '', pass = null, refused = null, flying = 0, filled = [];
  const win = () => frame.contentWindow, doc = () => { try { return frame.contentDocument; } catch (e) { return null; } };
  const main = () => { const d = doc(); if (!d || !d.body) return null; const open = [...d.querySelectorAll('dialog[open],[role=dialog]:not([hidden]),[aria-modal=true]')].filter(seen).pop(); return open || d.querySelector('main') || d.body; };
  const seen = e => e.checkVisibility ? e.checkVisibility({visibilityProperty: true, checkVisibilityCSS: true}) : !!(e.offsetWidth || e.offsetHeight || e.getClientRects().length) && win().getComputedStyle(e).visibility !== 'hidden';
  const match = (list, url) => { const p = new URL(url, location.origin).pathname; return list.some(x => new RegExp('^' + x + '$').test(p)); };

  /* ---- What she may be told ---- */
  async function allowed(texts) {
    const ask = [...new Set(texts.map(t => t.replace(/\s+/g, ' ').trim()).filter(t => t.length > 1 && t.length < 81 && !/^#|\d{3}/.test(t)))].filter(t => !known.has(t)).slice(0, 200);
    if (ask.length) try {
      const r = await fetch(o.labels, {method: 'POST', credentials: 'same-origin', headers: {'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': o.csrf}, body: JSON.stringify({texts: ask})});
      if (r.ok) { const ok = new Set((await r.json()).known); ask.forEach(t => known.set(t, ok.has(t))); }
    } catch (e) {}
    return texts.map(t => t.replace(/\s+/g, ' ').trim()).filter(t => known.get(t));
  }
  const text = e => (e.getAttribute('aria-label') || e.innerText || e.value || e.title || '').replace(/\s+/g, ' ').trim();
  const plain = e => text(e).replace(/ · £[\d.,]+$/, ''); // "Complete sale · £7.99" is the button "Complete sale"
  const turned = b => { const v = b.getAttribute('aria-checked') || (b.getAttribute('role') === 'switch' ? b.getAttribute('aria-pressed') || 'false' : null); return v === null ? null : v === 'true'; };
  function label(f) {
    const by = f.getAttribute('aria-labelledby'), d = f.ownerDocument, l = f.labels && f.labels[0]; let t = f.getAttribute('aria-label') || (by && by.split(' ').map(i => (d.getElementById(i) || {}).textContent || '').join(' ')) || '';
    if (!t && l) { const c = l.cloneNode(true); c.querySelectorAll('input,select,textarea,small,option').forEach(x => x.remove()); t = c.textContent; }
    if (!t) { const p = f.closest('div,p,td'); const n = p && p.querySelector('label,legend'); t = (n && n.textContent) || f.placeholder || f.name || ''; }
    return t.replace(/[*:]+\s*$/, '').replace(/\s+/g, ' ').trim();
  }
  const private_ = f => 'person' in f.dataset || f.type === 'password' || f.type === 'file' || /^cc-|one-time-code|password/.test(f.autocomplete || '') || SECRET.test(f.name + ' ' + f.id + ' ' + label(f));
  const fields = () => [...main().querySelectorAll('input:not([type=hidden]):not([type=submit]):not([type=button]):not([type=image]),select,textarea')].filter(f => !f.disabled && !f.readOnly && !('agreed' in f.dataset) && (seen(f) || (f.labels && f.labels[0] && /radio|checkbox/.test(f.type) && seen(f.labels[0]))));
  const presses = () => [...main().querySelectorAll('button,a[href],input[type=submit],input[type=button],[role=button],[role=tab],[role=option],summary,[onclick]')].filter(b => !b.disabled && seen(b) && text(b));

  // A box whose own name is not ours to pass on is called by its place on the page.
  const column = f => { const c = f.closest('td,th[scope=row]'), t = c && c.closest('table'), h = t && t.tHead && [...t.tHead.rows].pop(); return h && h.cells[c.cellIndex] ? text(h.cells[c.cellIndex]) : ''; };
  const called = (f, i) => known.get(label(f)) ? label(f) : f.type === 'search' ? 'Search' : known.get(column(f)) ? column(f) : 'field ' + (i + 1);

  /* ---- Walking through a price sheet. Model and repair names are told, and the shop's own prices. ---- */
  const SHEET = /^\/pos\/(grids\/(repairs|devices|accessories)|prices(\/(repairs|buy|sell))?)$/, boxes = () => SHEET.test(win().location.pathname) ? (win().dispatchEvent(new (win().Event)('ra-open-types')), [...main().querySelectorAll('input.p')].filter(seen)) : [];
  const about = f => label(f).split(/,\s/).slice(1).join(', ').slice(0, 120), which = f => (label(f).match(/^Your (Sell|Buy) price/) || [])[1];
  const spot = f => ({box: about(f), ...(which(f) ? {side: which(f)} : {}), ...(f.value ? {price: f.value} : {})});
  // Brands are tabs on the older sheets and a list on the Prices page.
  const brandList = () => SHEET.test(win().location.pathname) && main().querySelector('#ppBrand'), brands = () => { const t = [...main().querySelectorAll('.rp-tabs a')], l = brandList(); return t.length || !l ? t : [...l.options].filter(x => x.value && !/^(All |Manage |\+)/.test(x.text.trim())); };
  // The shop's own selling prices on the open page, so she can say them. Never a cost, a trader's price, a stock count or a customer.
  const PRICED = /^\/pos\/(grids\/(repairs|devices|accessories)|prices(\/[a-z]+(\/check)?)?|products|phones\/prices|app-management\/spt\/(product|website)-pricing)$/, SELLING = t => /price/i.test(t) && !/cost|trade|supplier|buy.?in|paid|suggest/i.test(t);
  function prices() {
    if (!PRICED.test(win().location.pathname)) return {};
    const own = [...main().querySelectorAll('input.p')].filter(seen).filter(f => f.value); if (own.length) return {prices: own.slice(0, 40).map(f => { const r = f.closest('[data-at]'), why = r && r.querySelector('small'); return {...spot(f), ...(why && /\/check$/.test(win().location.pathname) ? {why: why.textContent.trim().slice(0, 120)} : {})}; }), ...(own.length > 40 ? {more_prices: 'There are more on this page. Search for the model to hear the others.'} : {})};
    const out = []; for (const t of main().querySelectorAll('table')) { const heads = t.tHead ? [...[...t.tHead.rows].pop().cells].map(c => text(c)) : [], col = heads.findIndex(SELLING), spt = /-pricing$/.test(win().location.pathname);
      for (const tr of t.tBodies[0] ? t.tBodies[0].rows : []) { if (!seen(tr) || tr.cells.length < 2) continue; const p = {}, set = spt ? [] : [...tr.querySelectorAll('input[name=price]')].filter(f => f.value && SELLING(label(f))); set.forEach(f => p[label(f)] = '£' + f.value); if (!set.length && col > 0 && tr.cells[col]) p.price = (tr.cells[col].innerText.match(/£[\d,.]+/) || [])[0];
        if (spt) heads.forEach((h, i) => { const x = tr.cells[i] && !tr.cells[i].querySelector('form,button') ? text(tr.cells[i]) : ''; if (h && /£/.test(x)) p[h] = x.slice(0, 80); }); // this dashboard has a column for each of its price lists
        const kind = set.length === 1 && /^Price for .+, /.test(label(set[0])); if (kind) { out.push({item: about(set[0]), price: '£' + set[0].value}); continue; } // Phone prices: a kind of phone on each line
        const c = [...tr.cells].find(x => text(x).length > 2); if (c && Object.values(p).some(Boolean)) out.push({item: (c.innerText.trim().split('\n')[0] || '').slice(0, 90), ...p}); } }
    return out.length ? {prices: out.slice(0, 12), ...(out.length > 12 ? {more_prices: 'There are more. Search for the product to hear the others.'} : {})} : {};
  }
  // The same words, whichever way they are said: "budget display price" is the box "Budget screen".
  const SAID = {display: 'screen', rear: 'back', charger: 'charging', charge: 'charging'}, key = t => [...new Set(norm(String(t).replace(/(\d)(gb|tb)\b/gi, '$1 $2')).split(' ').filter(w => w && !/^(price|prices|the|a|an|for|of|on|my|our|your|repair|repairs|replacement|replace|pounds?)$/.test(w)).map(w => SAID[w] || (w.length > 4 ? w.replace(/([^s])s$/, '$1') : w)))];
  const all_ = (a, b) => a.every(w => b.includes(w)), same = (a, b) => a.length > 0 && a.length === b.length && all_(a, b);
  const REPAIRS = /^\/pos\/(grids\/repairs|prices(\/repairs)?)$/, repair = f => about(f).split(/,\s/).pop(), repairs = () => REPAIRS.test(win().location.pathname) ? [...new Set(boxes().map(repair))].slice(0, 60) : [];
  // Book Repair: each repair found, and each one already on the booking, with the shop's own price.
  const BOOK = /^\/pos\/repairs\/fast\/new$/, FOUND = '#repair-results .rb-result, #repair-results .bk-part';
  function booking() {
    if (!BOOK.test(win().location.pathname)) return {};
    const t = (e, s) => ((e.querySelector(s) || {}).textContent || '').trim().slice(0, 90), cost = x => /£/.test(x) && x !== '£0.00' ? x : 'No price yet', out = {};
    const found = [...main().querySelectorAll(FOUND)].filter(seen).map(b => b.matches('.bk-part') ? {repair: t(b, 'small'), device: (b.querySelector('.bk-name').firstChild.textContent || '').trim().slice(0, 90), price: cost(t(b, 'b'))} : {repair: t(b, '.rb-result-name'), device: t(b, '.rb-result-model'), price: cost(t(b, '.rb-result-price'))});
    if (found.length) { out.prices = found.slice(0, 12); if (found.length > 12) out.more_prices = 'There are more. Search with the model and the repair to hear the right one.'; }
    const on = [...main().querySelectorAll('#selected-repairs .rb-selected-item')].map(r => ({repair: t(r, '.rb-selected-name'), price: cost(t(r, '.rb-selected-price'))}));
    if (on.length) out.on_the_booking = {device: t(main(), '#selected-device-name'), repairs: on, total: t(main(), '#summary-total')};
    return out;
  }
  // The search there answers a moment after the typing.
  async function searched(old) { for (let i = 0; i < 40; i++) { const b = main() && main().querySelector('#repair-results'); if (!b || (b.innerHTML !== old && (b.querySelector('.rb-result, .bk-part') || /No repairs found/.test(b.textContent)))) return; await nap(100); } }
  let at = null; // the box she did last, by name: the page may have been opened again since
  function next() {
    const all = boxes(); if (!all.length) return {}; const i = at ? all.findIndex(f => label(f) === at) : -1, side = at && (at.match(/^Your (Sell|Buy) price/) || [])[1], rest = all.slice(i + 1).filter(f => !side || which(f) === side), empty = rest.find(f => !f.value);
    if (!rest.length) return {end_of_page: [...main().querySelectorAll('a')].some(a => /^Older models/.test(text(a))) ? 'That was the last one on this page. Press "Older models ›" for more.' : 'That was the last one.'};
    return {next: spot(rest[0]), ...(rest[0].value ? {next_empty: empty ? spot(empty) : 'None left on this page.'} : {})};
  }

  // The till: what is in the basket and the cash typed in, so a sale is carried on and not started again.
  function basket() {
    if (win().location.pathname !== '/pos/checkout') return {};
    const on = [...main().querySelectorAll('#ra-cart-items .panel')].map(r => { const s = r.querySelector('.ra-product'), q = r.querySelector('.ra-qty'); return s && s.value ? {product: s.selectedOptions[0].text.split(' (')[0].split(' — ')[0].slice(0, 90), how_many: q ? q.value : '1'} : null; }).filter(Boolean), t = doc().getElementById('ra-cart-total');
    return on.length ? {in_the_basket: {products: on.slice(0, 20), total: t ? t.textContent.trim() : ''}} : {};
  }
  // The POS shows what is wrong on the page itself. Then the step was not carried out.
  const wrong = () => !!main() && [...main().querySelectorAll('.notice.error,.invalid-feedback')].some(seen);

  async function look(extra) {
    const m = main(); if (!m) return {...extra, error: 'No page is open. Use open_page first.'};
    m.querySelectorAll('[data-ours]').forEach(e => known.set(text(e), true)); // our own wording, put together from parts
    const every = fields(), fs = every.filter(f => !f.closest('tbody tr') || every.length < 25).concat(every.filter(f => f.closest('tbody tr') && every.length >= 25)).slice(0, 120), bs = presses(), heads = [...m.querySelectorAll('h1,h2,h3,legend,th')].filter(seen).map(text).slice(0, 25);
    const notes = [...m.querySelectorAll('[role=alert],[role=status],.alert,.error,.flash,.toast,.invalid-feedback')].filter(seen).map(text).filter(Boolean).slice(0, 6);
    const names = fs.map(label), opts = fs.map(f => f.localName === 'select' && f.options.length <= 15 ? [...f.options].map(x => x.text.trim()) : []);
    const ok = new Set(await allowed([...heads, ...fs.map(column), ...notes, ...names, ...opts.flat(), ...bs.map(text), ...bs.map(plain)])), clean = t => ok.has(t.replace(/\s+/g, ' ').trim());
    if (name === 'POS page') { const h = [...m.querySelectorAll('h1,h2')].filter(seen).map(text).find(clean); if (h) o.on.title(name = h); }
    const out = {...extra, page: name, headings: [...new Set(heads.filter(clean))]};
    const once = new Set(), row = f => !!f.closest('tbody tr');
    out.fields = fs.map((f, i) => { const n = called(f, every.indexOf(f)); if (private_(f) || (row(f) && (once.has(n) || /^field \d/.test(n)))) return null; once.add(n); return {field: n, ...(row(f) ? {on_each_row: true} : {}), kind: f.localName === 'select' ? 'choice' : f.type, ...(/radio|checkbox/.test(f.type) ? {ticked: f.checked} : {filled: !!f.value}), ...(f.required ? {needed: true} : {}), ...(opts[i].filter(clean).length ? {choices: opts[i].filter(clean)} : {}), ...(f.validity && f.value && !/radio|checkbox/.test(f.type) && !f.validity.valid ? {problem: true} : {})}; }).filter(Boolean).slice(0, 45);
    if (fs.some(private_)) out.typed_by_person_only = 'Some boxes here are private. The person types those.';
    out.buttons = [...new Set(bs.map(b => clean(text(b)) ? text(b) : plain(b)).filter(clean))].slice(0, 60);
    const sw = bs.filter(b => turned(b) !== null && clean(text(b))).slice(0, 60).map(b => ({name: text(b), on: turned(b)})); if (sw.length) out.switches = sw;
    const res = m.matches('[data-result]') ? m : m.querySelector('[data-result]'); if (res) out.result = res.dataset.result;
    Object.assign(out, next(), prices(), booking(), basket()); if (repairs().length) out.repairs_on_the_sheet = repairs(); if (SHEET.test(win().location.pathname)) out.brands = brands().map(a => a.textContent.trim().slice(0, 40)).slice(0, 60); const rows = [...m.querySelectorAll('tbody tr,[role=listbox] [role=option],[data-row]')].filter(seen).length; if (rows) out.rows_on_screen = rows;
    // Saved website sign-ins: she may say the website, username and email of the few she searched for. The password is not on the page until the person's own device opens it.
    const saved = /^\/pos\/logins$/.test(win().location.pathname) ? [...m.querySelectorAll('[data-login]')].filter(seen) : [];
    if (saved.length > 3) out.logins = saved.length + ' logins. Search for the one the person wants.'; else if (saved.length) out.logins = saved.map(r => { const l = JSON.parse(r.dataset.login); return {name: l.name, website: l.url, username: l.username, email: l.email, password: 'Hidden. The person presses View password and uses their fingerprint.'}; });
    if (notes.length && !out.result) out.messages = notes.map(n => clean(n) ? n : 'A message is on the screen. Ask the person to read it.');
    if (m.localName === 'dialog' || m.getAttribute('role') === 'dialog') out.in_a_box = true;
    return out;
  }

  /* ---- Finding what the person means. This happens here, so names and numbers never leave the browser. ---- */
  function rank(list, want, get) {
    const w = norm(want), words = w.split(' '); if (!w) return [];
    const s = list.map(x => { const t = norm(get(x)); return [x, !t ? 0 : t === w ? 4 : t.startsWith(w + ' ') ? 3 : (' ' + t + ' ').includes(' ' + w + ' ') ? 2 : words.every(k => t.includes(k)) ? 1 : 0]; }).filter(x => x[1]);
    const top = Math.max(0, ...s.map(x => x[1])); return s.filter(x => x[1] === top).map(x => x[0]);
  }
  function nearby(list, near) {
    if (!near) return list; const w = norm(near).split(' ');
    const within = list.map(b => { let e = b, up = 0; while (e && e !== main() && up < 9) { if (w.every(k => norm(e.textContent).includes(k))) return [b, up]; e = e.parentElement; up++; } return null; }).filter(Boolean);
    const min = Math.min(...within.map(x => x[1])); return within.filter(x => x[1] === min).map(x => x[0]);
  }
  // Its own name first, then the right row: a row can hold several buttons, and the closest one is not always the one meant.
  const beside = (list, want, get, near) => rank(near ? nearby(list.filter(x => rank([x], want, get).length), near) : list, want, get);
  // Everything written in a row, with a gap between its parts: "USB-C cable 1m" and "CABLE-C" below it are not one word.
  const words_ = e => { const w = e.ownerDocument.createTreeWalker(e, 4); let t = ''; while (w.nextNode()) t += ' ' + w.currentNode.data; return t; };
  // A box in a price sheet names its own model and repair. It is picked only when one box fits exactly: "iPhone 14" is never "iPhone 14 Pro".
  function cell(list, near) {
    const split = t => norm(String(t).replace(/(\d)(gb|tb)\b/gi, '$1 $2')).split(' '), w = split(near), has = (l, k) => l.some(t => t === k || (k.length > 3 && t.startsWith(k)));
    const all = list.map(f => { const own = label(f).replace(/\([^)]*\)/g, '').split(/,\s/).slice(1).join(' '); return [f, split(own || words_(f.closest('tr') || f)), !!own]; }).filter(x => w.every(k => has(x[1], k)));
    const exact = all.filter(x => x[2] && x[1].every(t => w.includes(t))); return (exact.length ? exact : all).map(x => x[0]);
  }
  // Phone prices has the price, its button and the trade price on each line, and near names the line.
  const LINES = /^\/pos\/phones\/prices$/, line_ = near => { const c = near && LINES.test(win().location.pathname) ? cell(fields().filter(f => f.closest('tbody tr') && /, /.test(label(f))), near) : []; const rows = new Set(c.map(f => f.closest('tr'))); return rows.size === 1 ? [...rows][0] : null; };
  function unmark() { marks.forEach(m => m.tag.remove()); marks = []; }
  function mark(list) {
    unmark(); const d = doc();
    marks = list.slice(0, 9).map((e, i) => { const r = e.getBoundingClientRect(), tag = d.createElement('b'); tag.textContent = i + 1; tag.style.cssText = `position:absolute;z-index:2147483000;left:${Math.max(2, r.left + win().scrollX - 12)}px;top:${r.top + win().scrollY - 8}px;min-width:26px;height:26px;border-radius:13px;background:#14213d;color:#fff;font:700 15px/26px system-ui;text-align:center`; d.body.append(tag); return {e, tag}; });
    list[0].scrollIntoView({block: 'center'});
  }

  /* ---- Saving waits for a tap ---- */
  // Does this save send the customer something, or say they agreed to it? What can't be read counts as yes, so it waits for the tap.
  const on_ = v => !/^(0|false|off|no|null|undefined)?$/i.test(String(v ?? '').trim());
  function tells(form, body) {
    const names = o.tells || []; if (form) return [...form.elements].some(f => names.includes(f.name) && (!/radio|checkbox/.test(f.type) || f.checked) && on_(f.value));
    try { const b = typeof body === 'string' && /^\s*\{/.test(body) ? Object.entries(JSON.parse(body)) : typeof body === 'string' ? [...new URLSearchParams(body)] : body && typeof body.entries === 'function' ? [...body.entries()] : null; return !b || b.some(([k, v]) => names.includes(k) && on_(v)); } catch (e) { return true; }
  }
  function hold(url, method, what, go, no, form, body) {
    if (match(o.handsOff, url)) { no(); said = 'off'; return; }
    if (match(o.routine, url)) { const p = go(); writes.push(Promise.resolve(p).then(x => { const ok = !x || x.ok !== false; ok && /\/(cell|price)$/.test(new URL(url, location.origin).pathname) && o.on.did(); return ok; })); return p; }
    const path = new URL(url, location.origin).pathname, voice = method !== 'DELETE' && (match(o.spoken || [], url) || (match(o.everyday || [], url) && !tells(form, body))), same = p => p && p.path === path && p.page === moved && performance.now() - p.at < 30000;
    // A long job, such as going live, is sent in parts: one go-ahead covers them all, and so does one No.
    const run = () => { if (!voice) return go(); pass = {path, page: moved, at: performance.now()}; flying++; return Promise.resolve(go()).then(x => { if (x && x.ok && said === 'refused') said = ''; return x; }).finally(() => { flying--; if (pass) pass.at = performance.now(); }); };
    if (voice && same(pass)) return run();
    if (same(refused)) { refused.at = performance.now(); no(); return; }
    if (held) { no(); said = 'busy'; return; }
    if (voice && agreed) { agreed = ''; const p = run(); writes.push(p.then(x => { const ok = !x || x.ok !== false; ok && o.on.did(); return ok; })); return p; }
    const facts = form ? [...form.elements].filter(f => f.name && f.type !== 'hidden' && f.value && !private_(f) && (!/radio|checkbox/.test(f.type) || f.checked) && !/submit|button/.test(f.type)).slice(0, 12).map(f => [label(f), f.localName === 'select' ? f.selectedOptions[0].text : /radio|checkbox/.test(f.type) ? 'Yes' : f.value]) : [];
    const gone = method === 'DELETE' || /permanent|erase|delete|remove|void|scrap|wipe|cancel/i.test(path);
    held = {what: what || 'Save this', page: name, ask, facts, gone, voice, async yes(spoke) { const h = held; if (!h || !alive) return; held = null; o.on.card(null); const was = moved, sent = run(); if (spoke) return; await sent; await settle(was); await quiet(was); const l = await look(); if (said === 'refused' || wrong()) said = 'refused'; else o.on.did(); o.on.tell(said === 'refused' ? 'The person tapped yes, but the POS did not accept it, so it is not saved. Say so, with the message if you were given one. Screen now: ' + JSON.stringify(l) : 'The person tapped yes and the POS has carried it out. Check messages for problems, then say in one short sentence what happened. Screen now: ' + JSON.stringify(l)); },
      no(spoke) { if (!held) return; held = null; refused = {path, page: moved, at: performance.now()}; o.on.card(null); no(); if (!spoke) o.on.tell('The person tapped No. Nothing was saved. Ask what they would like to change.'); }};
    said = voice ? 'ask' : 'held'; o.on.card(held);
  }
  let ask = '', pressed = '';
  function wire() {
    const w = win(), d = doc(); if (!d || w.raEvaWired) return; w.raEvaWired = true; unmark(); moved++; filled = []; pass = refused = null; agreed = ''; name = titled(d); o.on.title(name);
    ['pointerdown', 'keydown'].forEach(n => w.addEventListener(n, e => { if (e.isTrusted) eva = false; }, true));
    const F = w.fetch.bind(w), P = w.HTMLFormElement.prototype, S = P.submit, X = w.XMLHttpRequest.prototype, xo = X.open, xs = X.send, C = w.confirm.bind(w), A = w.alert.bind(w), O = w.open.bind(w);
    const safe = m => /^(GET|HEAD|OPTIONS)$/i.test(m || 'GET');
    w.fetch = (u, i) => { const m = (i && i.method) || (u && u.method) || 'GET', url = String((u && u.url) || u); if (!eva || safe(m)) return F(u, i);
      return new w.Promise((yes, no) => hold(new URL(url, w.location.href).href, m.toUpperCase(), pressed, () => { const p = F(u, i); p.then(r => { if (!r.ok) said = 'refused'; yes(r); }, no); return p.catch(() => {}); }, () => no(new w.DOMException('Not saved', 'AbortError')), null, i && i.body)); };
    X.open = function (m, u, ...r) { this.raTo = [m, new URL(u, w.location.href).href]; return xo.call(this, m, u, ...r); };
    X.send = function (b) { const [m, u] = this.raTo || ['GET', '']; if (!eva || safe(m)) return xs.call(this, b); hold(u, m.toUpperCase(), pressed, () => new Promise(r => { this.addEventListener('loadend', r); xs.call(this, b); }), () => this.dispatchEvent(new w.Event('abort')), null, b); };
    w.navigator.sendBeacon = (u, b) => { w.fetch(u, {method: 'POST', body: b, keepalive: true}).catch(() => {}); return true; };
    const go = (f, by) => { const m = ((by && by.getAttribute('formmethod')) || f.method || 'get'), u = (by && by.hasAttribute('formaction') ? by.formAction : f.getAttribute('action') ? new URL(f.getAttribute('action'), w.location.href).href : w.location.href), v = f.elements._method; f.target = ''; by && by.removeAttribute('formtarget');
      const run = () => { if (by && by.name) { const h = d.createElement('input'); h.type = 'hidden'; h.name = by.name; h.value = by.value; f.append(h); } if (by && by.hasAttribute('formaction')) f.action = by.formAction; if (by && by.hasAttribute('formmethod')) f.method = m; S.call(f); };
      safe(m) ? run() : hold(u, (v && v.value ? v.value : m).toUpperCase(), pressed, run, () => { [by, ...f.querySelectorAll('button,[type=submit]')].forEach(b => b && (b.disabled = false)); }, f); };
    P.submit = function () { eva ? go(this) : S.call(this); };
    w.addEventListener('submit', e => { if (!eva || e.defaultPrevented) return; e.preventDefault(); go(e.target, e.submitter); });
    w.confirm = t => { if (!eva) return C(t); ask = String(t || ''); return true; };
    w.alert = t => { if (!eva) return A(t); said = 'message'; o.on.note(String(t || '')); };
    const pr = w.prompt.bind(w); w.prompt = (...a) => { if (!eva) return pr(...a); said = 'person'; return null; };
    w.open = (u, ...r) => { if (!eva) return O(u, ...r); if (!u) { said = 'person'; return null; } leave(new URL(u, w.location.href).href); return null; };
    w.print = (p => () => { eva ? o.on.print(() => p()) : p(); })(w.print.bind(w));
  }
  const titled = d => { const p = win().location.pathname, n = Object.keys(o.pages).find(k => new URL(o.pages[k].url, location.origin).pathname === p); return n || (known.get(d.title) ? d.title : 'POS page'); };
  function leave(url) { const u = new URL(url, location.origin); if (u.origin === location.origin) win().location.href = u.href; else { said = 'outside'; o.on.link('Open ' + u.hostname, u.href); } }
  frame.addEventListener('load', () => { let ok = false; try { ok = !!doc() && win().location.href !== 'about:blank'; } catch (e) {} if (!ok) return; wire(); ready && ready(); ready = null; });
  const loaded = () => new Promise(r => { ready = r; setTimeout(r, 12000); });
  async function settle(was) {
    await nap(350); let left = 0; const w = win();
    try { w.addEventListener('beforeunload', () => left = 1); } catch (e) {}
    for (let i = 0; i < 40; i++) { const d = doc(); if (moved !== was) { await nap(250); return; } if (!d || d.readyState !== 'complete' || left) { await nap(250); continue; } if (i > 1) return; await nap(200); }
  }
  // Waits until a job sent in parts has finished, or the page has moved on.
  async function quiet(was) { for (let i = 0; i < 160 && pass && moved === was && (flying || performance.now() - pass.at < 1500) && !(main() && main().matches('[data-result]')); i++) await nap(250); }
  async function done(was, extra) {
    if (pass) await quiet(was);
    await settle(was); const wrote = await Promise.race([Promise.all(writes), nap(8000).then(() => null)]), sent = writes.length; writes = [];
    // A box that saves by itself: a card that waits, or a save that was held back, is told below and never as a price that was there already.
    const stopped = /^(held|ask|busy|off|person)$/.test(said), typed = extra && extra.cells;
    if (typed && sent && !stopped && moved === was) { said = ''; const warn = [...main().querySelectorAll('.rp-warn')].some(seen); return {set: extra.set, ...(wrote && wrote.every(Boolean) ? {saved: 'Saved already. Say the price back in a few words, then go straight on to the next one.', ...next()} : {problem: 'The POS did not save that price. Say so, and ask for it again.'}), ...(warn ? {note: 'The POS shows a warning about this price on the screen. Ask them to read it.'} : {})}; }
    if (typed && !stopped && moved === was) { return {set: extra.set, saved: 'It already had that price. Say so in a word or two, then go straight on to the next one.', ...next()}; }
    if (extra) delete extra.cells; const s = said; said = '';
    if (s === 'held') return {waiting: 'Nothing is saved yet. A card is on their screen with Yes and No. Say in a few words what will happen and ask them to tap Yes. A spoken yes does not count. You will be told when they tap.'};
    if (s === 'ask') return {waiting: 'Nothing is saved yet. Say in a few words what will be saved, with the price if there is one, and ask if you should go ahead. When they say yes, call go_ahead. They can also tap Yes on the card.'};
    if (s === 'busy') return {error: 'A card is already waiting for their tap. Ask them to answer that one first.'};
    if (s === 'off' && typed) return {error: 'Nothing was saved: the person saves this one themselves. The page is open. Tell them which box to type it in.'};
    if (s === 'off') return {error: 'This one is always pressed by the person themselves. The page is open: ask them to press the button.'};
    if (s === 'person') return {error: 'This step needs the person to do it on the screen. Ask them to press it.'};
    if (s === 'outside') return {result: 'That is on another website. A button to it is on their screen.'};
    return look({...extra, ...(s === 'refused' || (sent && wrong()) ? {problem: 'The POS did not accept it. See the message on the screen.'} : sent && wrote && wrote.every(Boolean) ? {saved: 'The POS has carried it out. Check messages and result, then say in one short sentence what happened.'} : {})});
  }

  /* The page names most like the one she asked for. */
  const nearest = x => { const w = v => norm(v).split(' ').map(t => t.replace(/s$/, '')), q = w(x || ''); return Object.keys(o.pages).map(k => { const n = w(k); return [k, 2 * n.filter(t => q.includes(t)).length / (n.length + q.length)]; }).filter(e => e[1] >= .4).sort((a, b) => b[1] - a[1]).slice(0, 4).map(e => e[0]); };

  /* Which price of a phone is meant: the POS asks, before the page opens. The same check is in EvaPhones::hold. */
  const place = (n, a) => {
    const w = o.which, page = w && w.pages[n], to = norm(a.place); if (!page || to === 'look') return null;
    if (to === 'trade') return page === 'stock' ? null : w.other;
    if (!['grid', 'stock'].includes(to) || !new RegExp('(^| )(' + w.words + ')( |$)').test(norm(a.place_words))) return w.ask;
    return to === page ? null : w.other;
  };

  /* ---- Her tools ---- */
  const tools = {
    async open_page(a) {
      const n = Object.keys(o.pages).find(k => norm(k) === norm(a.page)), p = n && o.pages[n]; if (!p) return {error: 'There is no page with that name in the page list. Use an exact name, or say it is not switched on for them. Never open a different page instead without asking.', closest_names: nearest(a.page)};
      const no = place(n, a); if (no) return {not_opened: no};
      o.on.show(true); name = n; if (a.search) at = null; const wait = loaded(); eva = false; win().location.href = a.search && p.find ? p.find + encodeURIComponent(String(a.search).slice(0, 60)) : p.url; await wait; await nap(300); o.on.step('Open ' + n); return look({opened: n});
    },
    // An address the POS itself made, such as Book Repair with the model filled in. Only the typed chat's server sends this.
    async show_address(a) {
      if (!/^\/pos\//.test(a.url || '')) return {error: 'That page can\'t be opened here.'};
      o.on.show(true); name = a.name || 'POS page'; at = null; const wait = loaded(); eva = false; win().location.href = a.url; await wait; await nap(300); o.on.step('Open ' + name); return look({opened: name});
    },
    // The customer on Book Repair: picked from the shop's own list when they are in it, else typed in as new. Which one it was is never sent on.
    async booking_customer(a) {
      const d = doc(), $ = i => d && d.getElementById(i), box = $('existing-customer-search'); if (!box) return {error: 'Book Repair is not open. Call book_repair first.'};
      const put = (e, v) => { e.value = v; e.dispatchEvent(new Event('input', {bubbles: true})); }, low = t => String(t || '').trim().toLowerCase(), num = t => String(t || '').replace(/\D/g, '').replace(/^(00)?44/, '0');
      put(box, a.phone || a.name || ''); await nap(700); for (let i = 0; i < 25 && !$('customer-search-status').hidden && /^Searching/.test($('customer-search-status').textContent); i++) await nap(200); await nap(200);
      const rows = [...$('customer-search-results').querySelectorAll('.rb-match')], who = r => low(r.querySelector('strong').textContent), has = r => num(a.phone) && num(r.querySelector('small').textContent.split(' · ')[0]) === num(a.phone);
      const fit = rows.filter(r => a.phone ? has(r) && (!a.name || who(r) === low(a.name)) : who(r) === low(a.name));
      if (fit.length === 1) { fit[0].click(); await nap(300); o.on.step('Pick the customer'); return {customer: 'They are in the shop\'s customer list, so that customer is on the booking.', ...look()}; }
      if (rows.length) { o.on.show(true); return {choose: 'The shop already has customers like that. They are listed on the page now. Ask the person to tap the right one, or to give another number.'}; }
      put(box, ''); if (!a.name) return {error: 'No customer like that. Ask for their name.'}; const next = [...d.querySelectorAll('button')].find(b => b.textContent.trim().startsWith('Next') && b.offsetParent); if (next && !$('customer-name').offsetParent) { next.click(); await nap(400); }
      put($('customer-name'), a.name); if (a.phone) put($('customer-phone'), a.phone); o.on.step('Add the customer to the booking'); return {customer: 'They are new, so their details are typed in and will be kept with the booking.', ...look()};
    },
    look: () => look(),
    async fill(a) {
      if (!main()) return look(); eva = true; agreed = said = ''; const was = moved, out = {set: [], not_found: []}, picked = a.number && marks[a.number - 1], found = BOOK.test(win().location.pathname) && main().querySelector('#repair-results'), old = found && found.innerHTML; unmark();
      for (const x of (a.fields || []).slice(0, 20)) {
        const s = SHEET.test(win().location.pathname) && String(x.field).match(/\b(sell|buy)\b/i), v_ = s && main().querySelector(`.rp-view button[data-v=${s[1].toLowerCase()}]`); if (v_ && seen(v_) && !v_.classList.contains('on')) { v_.click(); await allowed(fields().map(column)); } // narrow screens show one side at a time
        const all = fields(), n = String(x.field || '').match(/^field (\d+)$/), v = String(x.value ?? ''); let hit = n ? [all[n[1] - 1]].filter(Boolean) : beside(all, x.field, f => called(f, all.indexOf(f)) + '', a.near); if (!hit.length) hit = beside(all, x.field, label, a.near);
        if (a.near && (!hit.length || LINES.test(win().location.pathname))) hit = rank(all, x.field, f => called(f, all.indexOf(f))).filter(f => f.closest('tbody tr'));
        // A price box said another way: the model and repair together, or a repair called something slightly different.
        const sheet = REPAIRS.test(win().location.pathname) && !picked && (!hit.length || (!a.near && hit.some(f => f.closest('tbody tr') || f.matches('input.p')))) ? boxes().filter(f => same(key(about(f)), key(x.field + ' ' + (a.near || '')))) : [];
        if (sheet.length === 1) hit = sheet;
        if (!hit.length) { out.not_found.push(x.field); continue; }
        const rows = hit.filter(f => f.closest('tbody tr'));
        if (picked && hit.length > 1) hit = [picked.e];
        else if (rows.length && !sheet.length) {
          if (!a.near) return look({error: 'That box is on many rows. Say which one with near, such as the model and the repair.'});
          hit = cell(all.filter(f => rank([f], x.field, y => called(y, all.indexOf(y))).length || rank([f], x.field, label).length), a.near);
          if (!hit.length) { out.not_found.push(x.field + ' for ' + a.near); continue; }
          if (hit.length > 1) { mark(hit); return {choose: `${Math.min(9, hit.length)} boxes fit that. They are numbered on the screen now. Nothing was changed. Ask which number, then fill again with that number.`}; }
        }
        if (rows.length && !v.trim() && SHEET.test(win().location.pathname)) { at = label(hit[0]); out.left_as_it_is = hit[0].value ? 'That one already has a price, and it stays.' : 'Left blank.'; continue; }
        let f = hit[0]; const before = f.value; if (private_(f)) { out.person_types = 'That box is private. Ask the person to type it themselves.'; continue; }
        if (f.type === 'radio') { const g = all.filter(r => r.type === 'radio' && r.name === f.name); f = rank(g, v, label)[0] || (/^(yes|true|on)$/i.test(v) ? f : null); if (!f) { out.not_found.push(x.field); continue; } f.checked || f.click(); }
        else if (f.type === 'checkbox') { const on = !/^(no|false|off|0)$/i.test(v); if (f.checked !== on) f.click(); }
        else if (f.localName === 'select') { const c = rank([...f.options], v, q => q.text); if (!c.length) { (out.no_such_choice ||= []).push(x.field); continue; } f.value = c[0].value; f.dispatchEvent(new (win().Event)('input', {bubbles: true})); f.dispatchEvent(new (win().Event)('change', {bubbles: true})); }
        else { f.focus(); Object.getOwnPropertyDescriptor(win()[f.localName === 'textarea' ? 'HTMLTextAreaElement' : 'HTMLInputElement'].prototype, 'value').set.call(f, v); ['input', 'keyup', 'change'].forEach(k => f.dispatchEvent(k === 'keyup' ? new (win().KeyboardEvent)(k, {bubbles: true}) : new (win().Event)(k, {bubbles: true}))); if (!f.value && v) { (out.wrong_kind ||= []).push(x.field); continue; } }
        if (f.closest('tbody tr') && !/radio|checkbox/.test(f.type)) { at = label(f); let left = false; f.addEventListener('blur', () => left = true, {once: true}); f.blur(); if (!left) f.dispatchEvent(new (win().FocusEvent)('blur')); if (!f.form || SHEET.test(win().location.pathname)) out.cells = true; f.scrollIntoView({block: 'center'}); if (before !== v) o.on.note(label(f).replace(/^Your price, /, '') + ': ' + (before ? 'was ' + before + ', ' : '') + 'now ' + f.value); }
        filled.push(f); out.set.push(x.field); o.on.step('Fill in ' + (label(f) || x.field)); if (moved !== was) break;
      }
      if (!out.not_found.length) delete out.not_found; if (found && out.set.some(f => /search/i.test(f))) await searched(old); if (out.left_as_it_is && !out.set.length) { delete out.set; return {...out, ...next()}; } return done(was, out);
    },
    async add_repair(a) {
      const u = main() && new URL(win().location.href), n = String(a.name || '').replace(/\s+/g, ' ').trim().slice(0, 80); if (!u || !/^\/pos\/(grids\/repairs|prices(\/repairs)?)$/.test(u.pathname)) return look({error: 'Open Repair prices first.'}); if (n.length < 2) return {error: 'Ask what the repair is called.'};
      // Never a second one of a repair that is there already, even when it is said slightly differently.
      const k = key(n), there = boxes().find(f => same(key(repair(f)), k) || same(key(about(f)), k)); if (there) { there.scrollIntoView({block: 'center'}); return {already_there: 'Nothing was added: this repair is on the sheet already. Use fill to put the price in this box.', box: spot(there)}; }
      const like = a.is_new ? [] : repairs().filter(r => { const y = key(r), z = k.filter(w => !boxes().some(f => key(about(f).split(/,\s/).slice(0, -1).join(' ')).includes(w))); return z.length > 0 && z.length < y.length && all_(z, y); });
      if (like.length) return {maybe: like, nothing_added: 'Nothing was added. Ask if they mean one of these. If they do, use fill with that name. If they say it is another repair, call add_repair again with is_new.'};
      if (!u.searchParams.getAll('add[]').includes(n)) u.searchParams.append('add[]', n); const wait = loaded(); eva = false; win().location.href = u.href; await wait; await nap(300);
      const mine = boxes().filter(f => same(key(repair(f)), key(n)) || norm(about(f)).endsWith(norm(n))); if (!mine.length) return look({error: 'That repair could not be added here.'}); mine[0].scrollIntoView({block: 'center'});
      return {added: 'The repair is on the list now, with an empty box for each model shown. It is kept for a model once it has a price. Ask for the price.', box: spot(mine[0]), ...next()};
    },
    async press(a) {
      if (!main()) return look(); const was = moved; let hit;
      if (a.number) { const m = marks[a.number - 1]; hit = m ? [m.e] : []; } else {
        const tr = line_(a.near); hit = tr ? rank(presses().filter(b => tr.contains(b)), a.button, text) : []; if (!hit.length) hit = beside(presses(), a.button, text, a.near);
      }
      const more = !hit.length && !a.number && main().querySelector('.rp-more'); if (more) { more.open = true; hit = rank([...more.querySelectorAll('a')], a.button, text); if (!hit.length) more.open = false; }
      if (!hit.length && !a.number && brandList()) { const c = rank(brands(), a.button, x => x.text); if (c.length === 1) return tools.fill({fields: [{field: 'Brand', value: c[0].text}]}); }
      unmark(); hit = hit.filter((b, i) => !hit.some((c, j) => j !== i && c.contains(b)));
      if (!hit.length) return look({error: 'Nothing on this page matches that. Here is what is on it.'});
      const found_ = hit.length > 1 ? hit.filter(b => b.closest('#ra-cart-search-results')) : []; if (found_.length === 1) hit = found_; // the till shows one product twice: as a result and as a tile
      if (hit.length > 1) { mark(hit); return {choose: `${Math.min(9, hit.length)} things match. They are numbered on the screen now. Ask which number they want, then press with that number.`}; }
      const go_ = hit[0].closest('a[href]'), form_ = hit[0].form;
      if (go_ && !/^#/.test(go_.getAttribute('href')) && basket().in_the_basket) return look({error: 'Nothing was pressed: that opens another page and would empty the basket. To finish the sale press Complete sale. If they want to leave it, use open_page.'});
      if (form_ && hit[0].type === 'submit' && /^(save|update)\b/i.test(text(hit[0])) && !filled.some(f => f.form === form_) && filled.some(f => f.isConnected && f.form && /post/i.test(f.form.getAttribute('method') || ''))) return look({error: 'Nothing was pressed: the boxes you filled are in another form on this page, so this button would not save them. Fill them again with near, such as the product name, then press the button.'});
      const b = hit[0]; eva = true; ask = said = ''; agreed = String(a.agreed || '').trim(); refused = null; if (!flying && pass && performance.now() - pass.at > 1500) pass = null; // a new press is a new question
      const on = turned(b); pressed = on === null ? text(b) : `Switch ${on ? 'off' : 'on'} ${text(b)}`; b.scrollIntoView({block: 'center'});
      const link_ = b.closest('a[href]'); if (link_ && /^https?:/.test(link_.href) && new URL(link_.href).origin !== location.origin) { leave(link_.href); return done(was); }
      if (link_) link_.removeAttribute('target');
      // A box that stands for the person's own yes, such as "app users are told". It is ticked with their spoken go-ahead and never before.
      const f = b.form, yes = f && b.type === 'submit' && f.querySelector('[data-agreed]'); if (yes && yes.required && !yes.checked) { if (!agreed) return look({ask: 'Nothing was saved yet. App customers get a message when an App price changes. Say the prices back and ask once if they should go live. When they say yes, press again with agreed.'}); yes.checked = true; }
      if (f && b.type === 'submit' && !f.noValidate && !b.formNoValidate && !f.checkValidity()) { const bad = [...f.elements].filter(x => x.willValidate && !x.validity.valid); bad[0].focus(); return look({error: 'Some needed boxes are empty or wrong.', needs: await allowed(bad.map(label))}); }
      o.on.step('Press ' + text(b)); b.click(); const r = await done(was, {pressed: true}); agreed = ''; return r;
    },
    // Their emails: she reads and writes a draft; the page's own Send button is the only way one goes.
    async emails(a) {
      let j; try { const r = await fetch(o.emails, {method: 'POST', credentials: 'same-origin', headers: {'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': o.csrf}, body: JSON.stringify({do: a.action, id: a.id || null, reply: a.reply || null})}); j = await r.json(); if (!r.ok) return {error: Object.values(j.errors || {}).flat()[0] || j.message || 'That did not work.'}; } catch (e) { return {error: 'The emails did not open. Ask them to try again in a minute.'}; }
      if (!j.url) return j; o.on.show(true); name = 'My emails'; const wait = loaded(); eva = false; win().location.href = j.url; await wait; await nap(300); o.on.step('Write a reply'); return {result: j.result};
    },
    // A phone for Facebook: written from the POS and opened here. Posting it on Facebook is the person's own doing.
    async facebook_listing(a) {
      let j; try { const r = await fetch(o.facebook, {method: 'POST', credentials: 'same-origin', headers: {'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': o.csrf}, body: JSON.stringify({phone: a.phone || '', extra: a.extra || null})}); j = await r.json(); if (!r.ok) return {error: Object.values(j.errors || {}).flat()[0] || j.message || 'That did not work.'}; } catch (e) { return {error: 'The listing did not open. Ask them to try again in a minute.'}; }
      if (!j.url) return j; o.on.show(true); name = 'Sell on Facebook'; const wait = loaded(); eva = false; win().location.href = j.url; await wait; await nap(300); o.on.step('Write a listing'); return {result: j.result};
    },
    async shop_notes(a) {
      try { const r = await fetch(o.notes, {method: 'POST', credentials: 'same-origin', headers: {'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': o.csrf}, body: JSON.stringify({do: a.action, text: a.note || null, id: a.id || null})}), j = await r.json();
        if (r.ok && a.action === 'add') { o.on.step('Remembered: ' + a.note); o.on.did(); } return r.ok ? {result: j.message, notes: j.notes} : {error: Object.values(j.errors || {}).flat()[0] || j.message || 'That did not save.'}; } catch (e) { return {error: 'That did not save. Ask them to try again in a minute.'}; }
    },
    async reminders(a) {
      try { const r = await fetch(o.reminders, {method: 'POST', credentials: 'same-origin', headers: {'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': o.csrf}, body: JSON.stringify({do: a.action, what: a.what || null, minutes: a.minutes || null, date: a.date || null, time: a.time || null, every: a.every || '', id: a.id || null})}), j = await r.json();
        if (r.ok && a.action === 'add') { o.on.step('Reminder: ' + a.what); o.on.did(); } return r.ok ? {result: j.message, reminders: (j.reminders || []).slice(0, 15).map(x => ({id: x.id, what: x.what, when: x.due ? 'Due now' : x.when, every: x.every || 'once'}))} : {error: Object.values(j.errors || {}).flat()[0] || j.message || 'That did not save.'}; } catch (e) { return {error: 'That did not save. Ask them to try again in a minute.'}; }
    },
    // A spoken answer to a card. A yes counts for prices, products and everyday records only; a no always counts.
    async go_ahead(a) {
      const h = held; if (!h) return look({error: 'No card is waiting. Press the button first.'});
      if (!a.yes) { h.no(true); said = ''; return look({result: 'Nothing was saved. Ask what they would like to change.'}); }
      if (!h.voice) return {error: 'This one needs their tap on Yes. Ask them to tap it.'}; if (!String(a.words || '').trim()) return {error: 'Ask them if you should go ahead first.'};
      const was = moved; said = ''; await Promise.all([h.yes(true), nap(50)]); const r = await done(was, {pressed: true}); if (!r.problem) { o.on.did(); r.saved = r.saved || 'The POS has carried it out. Check messages and result, then say in one short sentence what happened.'; } return r;
    },
  };
  // Where the shop's sections are shown as tables in the chat, she has those and opens no pages (RA_EVA_TABLES_SHOPS).
  if (o.tables) {
    Object.keys(tools).forEach(k => /^(reminders|shop_notes)$/.test(k) || delete tools[k]);
    ['show_table', 'change_price', 'change_row', 'page_button'].forEach(k => tools[k] = async a => {
      let j; try { const r = await fetch(o.tables, {method: 'POST', credentials: 'same-origin', headers: {'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': o.csrf}, body: JSON.stringify({tool: k, args: a})}); j = await r.json(); if (!r.ok) return {error: 'That did not work just now. Nothing was saved. Ask them to try again in a minute.'}; } catch (e) { return {error: 'That did not work just now. Nothing was saved. Ask them to try again in a minute.'}; }
      if (j.card || k === 'change_price') o.on.table(j.card); if (j.say.saved) o.on.did(); return j.say;
    });
  }
  let line = Promise.resolve(); // one thing at a time, in the order she asked
  return {
    start(tell) { alive = true; o.on.tell = tell; said = ''; try { if (doc() && doc().readyState === 'complete' && win().location.href !== 'about:blank') wire(); } catch (e) {} }, page: () => { const d = doc(); return d && moved && win().raEvaWired ? name : ''; },
    waits: () => held && held.what, has: n => n in tools, run: (n, a) => (line = line.then(() => alive ? tools[n](a || {}) : {error: 'The call has ended.'}).catch(() => ({error: 'That did not work on this page. Tell the person, and suggest they do that step on the screen.'}))),
    end() { alive = false; held && held.no(); unmark(); eva = false; }, address: () => { try { return win().location.pathname + win().location.search; } catch (e) { return null; } },
  };
};
})();
