/* The Accessories tab. A price belongs to an item; one item may sit in several boxes. Prices wait until "Put Accessories live". */
(() => {
  const boot = JSON.parse(document.getElementById('ppData').textContent), D = boot.data, $ = i => document.getElementById(i), body = $('ppBody'), dlg = $('ppDlg');
  const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));
  const money = p => p == null ? '' : '£' + (p / 100).toLocaleString('en-GB', {minimumFractionDigits: p % 100 ? 2 : 0, maximumFractionDigits: 2});
  const small = matchMedia('(max-width:800px)'), svg = (d, w = 16) => `<svg width="${w}" height="${w}" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">${d}</svg>`;
  const I = {pen: svg('<path d="M2.500 13.500 3 10.700 10.800 3l2.200 2.200L5.300 13Z"/>', 14), down: svg('<path d="m4.500 6.500 3.500 3.500 3.500-3.500"/>', 14), plus: svg('<path d="M8 3v10M3 8h10"/>'), x: svg('<path d="m4 4 8 8M12 4l-8 8"/>', 14), next: svg('<path d="m6 3.500 4.500 4.500L6 12.500"/>', 14), up: svg('<path d="M8 13V3.500M4 7l4-4 4 4"/>'), list: svg('<path d="M6 4h8M6 8h8M6 12h8M2.500 4h.1M2.500 8h.1M2.500 12h.1"/>', 17),
    eye: svg('<path d="M2 2l12 12M6.500 4A6.600 6.600 0 0 1 14.500 8a9 9 0 0 1-1.700 2.300M4 5.200A8.500 8.500 0 0 0 1.500 8a6.800 6.800 0 0 0 8.800 3.700M6.700 6.700a1.900 1.900 0 0 0 2.600 2.600"/>', 15), quote: svg('<path d="M2.500 3h11v8H7l-2.800 2.500V11H2.500ZM5.500 6h5M5.500 8.300h3"/>', 17)};
  const cat = D.cats.find(c => c.id === D.cat), byModel = D.mode === 'model', grid = byModel || D.mode === 'plug';
  const subName = id => { for (const c of D.cats) { if (c.id === id) return c.n; const s = c.subs.find(x => x.id === id); if (s) return s.n; } return ''; };
  let waiting = D.waiting, pop = null;

  // ---- one price box. A cell is a list of item keys, or a draft key ("c12|34") when nothing is there yet.
  const cells = new Map(), keyOf = list => { const k = list.join(','); cells.set(k, list); return k; };
  function look(list) {
    const x = list.map(k => D.items[k]).filter(Boolean); if (!x.length) return {n: 0};
    const p = [...new Set(x.map(i => i.p))], priced = x.filter(i => i.p);
    return {n: x.length, p: priced.length ? Math.min(...priced.map(i => i.p)) : null, mixed: p.length > 1, q: x.every(i => i.q), h: x.every(i => i.h), ch: x.some(i => i.ch)};
  }
  const shown = s => s.q ? 'Quote' : (s.mixed && s.p ? 'from ' : '') + money(s.p);
  function box(list, name) {
    const s = look(list), k = keyOf(list);
    return `<span class="pb${s.q ? ' q' : ''}${s.h ? ' h' : ''}${s.ch ? ' ch' : ''}" data-l="${esc(k)}" data-n="${esc(name)}"><input class="p" type="text" inputmode="decimal" autocomplete="off" maxlength="12" value="${esc(shown(s))}" aria-label="Your price, ${esc(name)}${s.h ? ' (hidden from your website)' : ''}"><button type="button" data-act="more" aria-haspopup="dialog" aria-label="More for ${esc(name)}">${s.h ? I.eye : I.down}</button></span>`;
  }
  const real = list => list.filter(k => !String(k).startsWith('c'));
  const at = list => { const ids = real(list); if (ids.length) return {ids: ids.map(Number)}; const [c, ...r] = String(list[0]).slice(1).split('|'); return {c: +c, r: r.join('|')}; };
  const cellOf = (r, c) => r.cells[c.id] || [`c${c.id}|${r.k}`];

  // ---- drawing
  const penCol = c => `<button type="button" class="pp-pen" data-act="edit" aria-label="Change the name ${esc(c.n)}">${I.pen}</button>`;
  const addCol = text => `<button type="button" class="${text ? 'pp-text' : 'pp-plus'}" data-act="addsub" aria-label="Add a subcategory">${I.plus}${text ? 'Add a subcategory' : ''}</button>`;
  const foot = t => `<button type="button" class="pp-text" data-act="row"><span class="pp-plus" style="width:28px;height:28px">${I.plus}</span>${t}</button>`;
  const setPlug = r => r.k === '' && !byModel;
  function table() {
    if (!D.rows.length) return `<p style="padding:30px 24px;margin:0" class="pp-none">No models here yet. ${boot.addModel ? `<a href="${esc(boot.addModel)}?brand=${D.brand}&add=1">Add a model</a>` : ''}</p>`;
    const cell = (r, c) => setPlug(r) ? ((r.cells[c.id] || []).map(k => `<button type="button" class="pp-text" data-act="item" data-i="${k}">${esc(D.items[k].n)} ${I.pen}</button>`).join('<br>') || '') : box(cellOf(r, c), `${c.n}, ${r.n}`);
    if (small.matches) return D.rows.map(r => `<h2>${esc(r.n)}</h2>` + D.columns.map(c => `<div class="r"><span>${esc(c.n)}</span>${cell(r, c)}</div>`).join('')).join('') + `<div class="pp-foot">${addCol(true)}${foot('Add row')}</div>`;
    return `<div class="pp-roll"><table class="pp-t"><thead><tr><th scope="col">${byModel ? 'Model' : 'Goes with'}</th>${D.columns.map(c => `<th scope="col" class="w"><span>${esc(c.n)}</span>${penCol(c)}</th>`).join('')}<th scope="col">${addCol(false)}</th></tr></thead><tbody>${D.rows.map(r => `<tr><th scope="row">${esc(r.n)}${r.note ? `<small>${esc(r.note)}</small>` : ''}</th>${D.columns.map(c => `<td>${cell(r, c)}</td>`).join('')}<td></td></tr>`).join('')}</tbody></table></div><div class="pp-foot">${foot('Add row')}</div>`;
  }
  const lineName = k => D.items[k].n || D.items[k].r;
  const pick = (k, x) => `<select data-put="${k}" aria-label="Category for ${esc(x.n)}"><option value="">Choose a category</option>${options(0)}</select>`;
  const options = on => D.cats.map(c => `<optgroup label="${esc(c.n)}">${(c.subs.length ? c.subs : []).map(s => `<option value="${s.id}"${s.id === on ? ' selected' : ''}>${esc(s.n)}</option>`).join('')}<option value="${c.id}"${c.id === on ? ' selected' : ''}>${c.subs.length ? 'Other ' + esc(c.n.toLowerCase()) : esc(c.n)}</option></optgroup>`).join('');
  function lines(list, first) {
    const loose = D.mode === 'loose', pen = k => D.items[k].draft ? ' <span class="pa-out" style="color:var(--m)">New</span>' : `<button type="button" class="pp-pen" data-act="item" data-i="${k}" aria-label="Change ${esc(lineName(k))}">${I.pen}</button>`;
    if (!list.length) return `<p style="padding:30px 24px;margin:0" class="pp-none">${D.q ? `No accessory called “${esc(D.q)}”.` : 'Nothing here yet.'}</p>` + (D.mode === 'any' ? `<div class="pp-foot">${foot('Add an item')}</div>` : '');
    if (small.matches) return list.map(k => `<div class="r"><span class="nm">${esc(lineName(k))}${pen(k)}<small>${esc(subName(D.items[k].c))}</small>${loose ? pick(k, D.items[k]) : ''}</span>${loose ? '' : box([k], lineName(k))}</div>`).join('') + (D.mode === 'any' ? `<div class="pp-foot">${foot('Add an item')}</div>` : '');
    let last = null;
    return `<div class="pp-roll"><table class="pp-t"><thead><tr><th scope="col">${first || 'Subcategory'}</th><th scope="col">Item</th><th scope="col" class="pr">Price</th></tr></thead><tbody>${list.map(k => { const x = D.items[k], same = x.c === last; last = x.c; return `<tr class="${same ? '' : 'go'}"><th scope="row" class="${same && !loose ? 'dim' : ''}">${loose ? pick(k, x) : esc(subName(x.c)) || '–'}</th><td class="nm">${esc(lineName(k))} ${pen(k)}</td><td class="pr">${box([k], lineName(k))}</td></tr>`; }).join('')}</tbody></table></div>${D.mode === 'any' ? `<div class="pp-foot">${foot('Add an item')}</div>` : ''}`;
  }
  function draw() {
    cells.clear(); body.className = 'pp-card' + (small.matches ? ' pp-c' : '');
    body.innerHTML = grid ? table() + (D.lost.length ? `<h2 style="font-size:16px;margin:0;padding:16px 24px;background:#fff6dd;color:#7a4b00;letter-spacing:0">${D.lost.length === 1 ? 'This fits no model yet' : 'These fit no model yet'}. Tap the pencil and choose the models.</h2>` + lines(D.lost) : '') : lines(D.list);
    $('paHint').textContent = D.mode === 'model' ? 'Accessories that fit a model: one price for each type.' : D.mode === 'plug' ? 'One price covers every phone with that plug.' : D.mode === 'any' ? 'Accessories that fit any phone: a plain list, no models.' : D.mode === 'loose' ? 'Choose a category for each one. Until then your website does not show them.' : '';
    pill();
  }
  function pill() { $('ppPill').hidden = !waiting && !D.fresh; $('ppPill').firstElementChild.textContent = waiting ? waiting + (waiting === 1 ? ' price changed' : ' prices changed') : 'Not on your website yet'; }
  function pages() {
    if (D.pages < 2) return; const to = n => { const u = new URL(location.href); u.searchParams.set('page', n); return esc(u); };
    $('ppPages').innerHTML = `<nav class="pp-pages" aria-label="Pages">${D.page > 1 ? `<a href="${to(D.page - 1)}">‹ Back</a>` : ''}<span>Page ${D.page} of ${D.pages}</span>${D.page < D.pages ? `<a href="${to(D.page + 1)}">Next ›</a>` : ''}</nav>`;
  }

  // ---- saving
  let sayT; const say = t => { $('ppSay').textContent = t; clearTimeout(sayT); sayT = setTimeout(() => $('ppSay').textContent = '', 6000); };
  async function send(path, data) {
    let r; try { r = await fetch(boot.base + path, {method: 'POST', credentials: 'same-origin', headers: {'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': boot.csrf}, body: JSON.stringify(data)}); } catch (e) { throw Error('No connection. Nothing was saved, try again.'); }
    const j = await r.json().catch(() => ({}));
    if (!r.ok) throw Error(r.status === 419 ? 'You were signed out. Refresh the page.' : r.status === 429 ? 'That was a lot at once. Wait a minute, then go on.' : (j.errors && Object.values(j.errors).flat()[0]) || j.message || 'That did not save. Try again.');
    return j;
  }
  async function save(list, what) {
    const j = await send('/cell', {...at(list), ...what});
    for (const [k, v] of Object.entries(j.items)) v ? D.items[k] = v : delete D.items[k];
    waiting = j.waiting; pill();
    // Every box an item sits in is drawn again, but never the one being typed in.
    const now = new Set(Object.keys(j.items).concat(list.map(String)));
    body.querySelectorAll('.pb[data-l]').forEach(b => { const l = cells.get(b.dataset.l); if (!l.some(k => now.has(String(k)))) return; if (b.contains(document.activeElement) && document.activeElement.matches('input')) { b.classList.toggle('ch', look(l).ch); return; } b.outerHTML = box(l, b.dataset.n); });
  }
  const listOf = el => cells.get(el.closest('[data-l]').dataset.l);
  document.addEventListener('focus', e => { const i = e.target; if (!i.matches || !i.matches('.pp input.p')) return; const s = look(listOf(i)); if (s.q || s.mixed) i.value = money(s.p); i.dataset.was = i.value; setTimeout(() => i.select(), 0); }, true);
  document.addEventListener('blur', async e => {
    const i = e.target; if (!i.matches || !i.matches('.pp input.p') || !i.isConnected) return; const l = listOf(i), b = i.closest('.pb'), v = i.value.trim();
    if (v === (i.dataset.was ?? i.defaultValue)) { i.value = shown(look(l)); return; }
    i.dataset.was = v;
    try { b.classList.remove('bad'); await save(l, {price: v}); if (i.isConnected && i !== document.activeElement) i.value = shown(look(l)); } catch (x) { delete i.dataset.was; b.classList.add('bad'); say(x.message); }
  }, true);
  document.addEventListener('keydown', e => {
    if (e.key === 'Escape') shut(); if (e.key !== 'Enter' || !e.target.matches('#ppBody input.p')) return; e.preventDefault();
    const i = e.target, td = i.closest('td'), all = td && grid ? [...body.querySelectorAll(`tbody tr td:nth-child(${td.cellIndex + 1}) input.p`)] : [...body.querySelectorAll('input.p')], n = all[all.indexOf(i) + 1]; n ? n.focus() : i.blur();
  });

  // ---- the small arrow
  const shut = () => { if (pop) { pop.remove(); pop = null; } };
  function menu(list) {
    const s = look(list), n = real(list).length;
    return `<button type="button" class="pp-tog" role="switch" aria-checked="${!!s.q}" data-act="quote">${I.quote}<span>Ask for quote<small>Customers see “Ask for quote”, not a price</small></span><i></i></button><button type="button" class="pp-tog" role="switch" aria-checked="${!!s.h}" data-act="hide">${I.eye}<span>Hide<small>Hide this from my website</small></span><i></i></button>${n ? `<button type="button" class="pp-tog" data-act="items">${n > 1 ? I.list : I.pen}<span>${n > 1 ? `See items (${n})` : 'Change this item'}</span>${I.next}</button>` : ''}`;
  }
  function more(b) {
    const list = listOf(b), name = b.closest('.pb').dataset.n; shut();
    if (small.matches) { dialog(`<h2>${esc(name)}</h2><div class="mn">${menu(list)}</div><button type="button" class="pp-go" data-act="close" style="margin-top:14px">Done</button>`); dlg.at = list; dlg.nm = name; return; }
    pop = document.createElement('div'); pop.className = 'pp-pop'; pop.at = list; pop.nm = name; pop.setAttribute('role', 'dialog'); pop.setAttribute('aria-label', 'More for ' + name); pop.innerHTML = `<div class="mn">${menu(list)}</div>`; $('pp').append(pop);
    const r = b.closest('.pb').getBoundingClientRect(), h = pop.offsetHeight, w = pop.offsetWidth; pop.style.left = Math.max(10, Math.min(r.left, innerWidth - w - 10)) + 'px'; pop.style.top = (r.bottom + h + 14 < innerHeight ? r.bottom + 6 : Math.max(10, r.top - h - 6)) + 'px'; pop.querySelector('.pp-tog').focus();
  }
  addEventListener('scroll', e => { if (pop && !pop.contains(e.target)) shut(); }, true);

  // ---- dialogs
  function dialog(html, cls = '') { dlg.at = null; dlg.className = cls; dlg.innerHTML = `<button type="button" class="pp-x" data-act="close" aria-label="Close">${I.x}</button><p class="pp-err" role="alert"></p>${html}`; if (!dlg.open) dlg.showModal(); }
  const err = t => { const e = dlg.querySelector('.pp-err'); e && dlg.open ? e.textContent = t : say(t); };
  dlg.addEventListener('click', e => { if (e.target === dlg) dlg.close(); });
  const go = p => { const u = new URL(boot.base, location.href); for (const [k, v] of Object.entries(p)) if (v) u.searchParams.set(k, v); location.href = u; };
  const stay = () => location.reload();

  let edit = null;
  const tag = g => `<span class="pa-tag ${g === 'any' ? 'any' : ''}">${{model: 'By model', plug: 'By plug', any: 'Any phone'}[g]}</span>`;
  function categories(id, focusNew) {
    const c = D.cats.find(x => x.id === id); edit = c ? {id: c.id, name: c.n, goes: c.goes, subs: c.subs.map(s => ({...s})), shared: c.shared} : {id: 0, name: '', goes: 'any', subs: []};
    if (focusNew) edit.subs.push({id: 0, n: ''}); paint(focusNew ? 'last' : c ? '' : 'name');
  }
  function paint(focus) {
    dialog(`<div class="pa-two"><div class="pa-l"><h2>Accessory categories</h2>${D.cats.map((c, i) => `<div class="one${c.id === edit.id ? ' on' : ''}"><button type="button" data-act="cat" data-i="${c.id}"><span>${esc(c.n)}</span>${tag(c.goes)}</button>${i && c.id === edit.id ? `<button type="button" class="pp-pen" data-act="up" data-i="${c.id}" aria-label="Move ${esc(c.n)} up" title="Move up">${I.up}</button>` : ''}</div>`).join('')}<button type="button" class="pp-text" data-act="cat" data-i="0"><span class="pp-plus" style="width:30px;height:30px">${I.plus}</span>Add a category</button></div>
      <form class="pa-r" data-form="cat"><p class="pp-err" role="alert"></p><label for="paName">Category name</label><input class="in" id="paName" maxlength="60" required autocomplete="off" value="${esc(edit.name)}"><label>Goes with</label><div class="pp-seg pa-goes" role="radiogroup" aria-label="Goes with">${[['model', 'Phone models'], ['plug', 'Plug type'], ['any', 'Any phone']].map(([v, t]) => `<label><input type="radio" name="goes" value="${v}"${edit.goes === v ? ' checked' : ''}>${t}</label>`).join('')}</div>
      <label>Subcategories</label><div class="pa-subs">${edit.subs.map((s, i) => `<span><input maxlength="60" value="${esc(s.n)}" data-s="${i}" aria-label="Subcategory ${i + 1}" autocomplete="off"><button type="button" data-act="rmsub" data-i="${i}" aria-label="Remove ${esc(s.n)}">${I.x}</button></span>`).join('')}<button type="button" class="pp-text" style="width:auto" data-act="newsub">${I.plus}Add a subcategory</button></div>
      <p class="pp-none">${edit.shared ? 'This name is also used outside Accessories. A new name shows there too. ' : ''}Your website uses the same names and order.</p><button class="pp-go">${edit.id ? 'Done' : 'Add'}</button></form></div>`, 'pa');
    const f = focus === 'name' ? $('paName') : focus === 'last' ? [...dlg.querySelectorAll('[data-s]')].pop() : null; if (f) f.focus();
  }
  dlg.addEventListener('input', e => { if (!edit) return; if (e.target.id === 'paName') edit.name = e.target.value; else if (e.target.dataset.s) edit.subs[e.target.dataset.s].n = e.target.value; else if (e.target.name === 'goes') edit.goes = e.target.value; });
  const changed = () => { const c = D.cats.find(x => x.id === edit.id); return c ? c.n !== edit.name || c.goes !== edit.goes || JSON.stringify(c.subs) !== JSON.stringify(edit.subs) : edit.name.trim() !== ''; };

  function itemDialog(k) {
    const x = D.items[k], c = D.cats.find(c => c.id === x.c || c.subs.some(s => s.id === x.c)), goes = c ? c.goes : '', on = new Set(x.models); let last = '';
    dialog(`<h2>Change this item</h2><form data-form="item" data-i="${k}"><label for="paIn">Name</label><input class="in" id="paIn" maxlength="180" required value="${esc(x.n)}" autocomplete="off"><label for="paC">Category</label><select id="paC">${options(x.c)}</select>
      <div data-goes="plug"${goes === 'plug' ? '' : ' hidden'}><label for="paP">Plug</label><input class="in" id="paP" list="paPl" maxlength="40" value="${esc(x.plug)}" autocomplete="off"><datalist id="paPl">${boot.plugs.map(p => `<option value="${p}">`).join('')}</datalist></div>
      <div data-goes="model"${goes === 'model' ? '' : ' hidden'}><label for="paF">Fits these models</label><input class="in" id="paF" placeholder="Search models" autocomplete="off" style="margin-bottom:8px"><div class="pa-mod">${boot.models.map(m => { const h = m.b !== last ? `<b>${esc(last = m.b)}</b>` : ''; return h + `<label data-n="${esc((m.b + ' ' + m.n).toLowerCase())}"><input type="checkbox" value="${m.id}"${on.has(m.id) ? ' checked' : ''}>${esc(m.n)}</label>`; }).join('')}</div></div><button class="pp-go">Save</button></form>`);
    edit = null;
  }
  dlg.addEventListener('change', e => { if (e.target.id !== 'paC') return; const v = +e.target.value, c = D.cats.find(c => c.id === v || c.subs.some(s => s.id === v)); dlg.querySelectorAll('[data-goes]').forEach(d => d.hidden = d.dataset.goes !== c.goes); });
  dlg.addEventListener('input', e => { if (e.target.id !== 'paF') return; const w = e.target.value.toLowerCase().trim(); dlg.querySelectorAll('.pa-mod label').forEach(l => l.hidden = !l.dataset.n.includes(w)); dlg.querySelectorAll('.pa-mod label').forEach(l => l.style.display = l.hidden ? 'none' : ''); dlg.querySelectorAll('.pa-mod b').forEach(b => b.style.display = w ? 'none' : ''); });
  const itemsDialog = (list, name) => { shut(); dialog(`<h2>${esc(name)}</h2>${real(list).map(k => `<div style="display:flex;gap:12px;align-items:center;justify-content:space-between;padding:9px 0;border-bottom:1px solid #edf2f8"><span style="min-width:0;overflow-wrap:anywhere">${esc(lineName(k))} <button type="button" class="pp-pen" data-act="item" data-i="${k}" aria-label="Change ${esc(lineName(k))}">${I.pen}</button></span>${box([k], lineName(k)).replace(/<button.*<\/button>/, '')}</div>`).join('')}<button type="button" class="pp-go" data-act="close" style="margin-top:18px">Done</button>`); };
  function rowDialog() {
    edit = null;
    if (D.mode === 'model') { if (boot.addModel) location.href = `${boot.addModel}?type=${D.type}&brand=${D.brand}&add=1`; return; }
    if (D.mode === 'plug') return dialog(`<h2>Add row</h2><form data-form="plug"><label for="paIn">Goes with</label><input class="in" id="paIn" maxlength="40" required placeholder="MagSafe" autocomplete="off"><button class="pp-go">Add</button></form>`), $('paIn').focus();
    dialog(`<h2>Add an item</h2><form data-form="new"><label for="paIn">Name</label><input class="in" id="paIn" maxlength="120" required autocomplete="off">${cat.subs.length ? `<label for="paC">Subcategory</label><select id="paC">${cat.subs.map(s => `<option value="${s.id}"${s.id === D.sub ? ' selected' : ''}>${esc(s.n)}</option>`).join('')}</select>` : ''}<label for="paPr">Price</label><input class="in" id="paPr" inputmode="decimal" maxlength="12" required placeholder="£12" autocomplete="off"><button class="pp-go">Add</button></form>`); $('paIn').focus();
  }

  document.addEventListener('click', async e => {
    const b = e.target.closest('[data-act]'); if (!b) { if (pop && !pop.contains(e.target)) shut(); return; }
    const a = b.dataset.act, host = pop && pop.contains(b) ? pop : dlg.contains(b) ? dlg : null;
    try {
      if (a === 'more') return more(b);
      if (a === 'close') return dlg.close();
      if (a === 'quote' || a === 'hide') { const l = host.at, s = look(l); b.disabled = true; try { await save(l, a === 'quote' ? {quote: !s.q} : {hidden: !s.h}); host.querySelector('.mn').innerHTML = menu(l); } finally { b.disabled = false; } return; }
      if (a === 'items') { const l = host.at, n = host.nm; return real(l).length > 1 ? itemsDialog(l, n) : (shut(), itemDialog(real(l)[0])); }
      if (a === 'item') return itemDialog(b.dataset.i);
      if (a === 'edit') return categories(D.cat);
      if (a === 'addsub') return categories(D.cat, true);
      if (a === 'cat') { if (changed() && !confirm('Leave without saving the changes to this category?')) return; return categories(+b.dataset.i); }
      if (a === 'up') { if (changed() && !confirm('Leave without saving the changes to this category?')) return; await send('/categories/' + b.dataset.i + '/up', {}); const i = D.cats.findIndex(c => c.id === +b.dataset.i); D.cats.splice(i - 1, 0, D.cats.splice(i, 1)[0]); lists(); return categories(+b.dataset.i); }
      if (a === 'newsub') { edit.subs.push({id: 0, n: ''}); return paint('last'); }
      if (a === 'rmsub') { edit.subs.splice(+b.dataset.i, 1); return paint(); }
      if (a === 'row') return rowDialog();
    } catch (x) { host === pop && pop ? say(x.message) : err(x.message); }
  });
  document.addEventListener('submit', async e => {
    const f = e.target.dataset.form; if (!f) return; e.preventDefault(); const b = e.target.querySelector('.pp-go'); b.disabled = true;
    const fail = m => { const p = e.target.querySelector('.pp-err') || dlg.querySelector('.pp-err'); p.textContent = m; };
    try {
      if (f === 'cat') {
        if (edit.id && !changed()) return dlg.close();
        const j = await send('/categories', {id: edit.id || null, name: edit.name, goes: edit.goes, subs: edit.subs.filter(s => s.id || s.n.trim())}); return go({cat: j.id, brand: D.brand});
      }
      if (f === 'item') { const c = dlg.querySelector('[data-goes]:not([hidden])'); await send('/item/' + e.target.dataset.i, {name: $('paIn').value, c: +$('paC').value, ...(c && c.dataset.goes === 'plug' ? {plug: $('paP').value} : {}), ...(c && c.dataset.goes === 'model' ? {models: [...dlg.querySelectorAll('.pa-mod input:checked')].map(i => i.value).join(',')} : {})}); return stay(); }
      if (f === 'plug') { const n = $('paIn').value.trim(); if (n && !D.rows.some(r => r.k.toLowerCase() === n.toLowerCase())) D.rows.push({k: n, n, note: null, cells: {}}); dlg.close(); draw(); const i = [...body.querySelectorAll('input.p')]; return i[Math.max(0, i.length - D.columns.length)]?.focus(); }
      if (f === 'new') { await send('/cell', {c: $('paC') ? +$('paC').value : D.cat, r: $('paIn').value, new: true, price: $('paPr').value}); return stay(); }
    } catch (x) { fail(x.message); } finally { b.disabled = false; }
  });
  body.addEventListener('change', async e => { const k = e.target.dataset.put; if (!k || !e.target.value) return; e.target.disabled = true; try { await send('/item/' + k, {name: D.items[k].n, c: +e.target.value}); D.list = D.list.filter(i => String(i) !== k); D.loose--; D.list.length ? draw() : go({}); lists(); } catch (x) { e.target.disabled = false; say(x.message); } });

  // ---- the lists on top
  function lists() {
    $('paCat').innerHTML = (D.q ? '<option value="">Search results</option>' : '') + D.cats.map(c => `<option value="${c.id}">${esc(c.n)}</option>`).join('') + (D.loose ? `<option value="none">Not in a category (${D.loose})</option>` : '');
    $('paCat').value = D.q ? '' : D.mode === 'loose' ? 'none' : D.cat;
    const subs = !D.q && D.mode !== 'loose' && cat ? cat.subs : []; $('paSub').hidden = !subs.length; $('paSub').innerHTML = '<option value="">All subcategories</option>' + subs.map(s => `<option value="${s.id}">${esc(s.n)}</option>`).join(''); $('paSub').value = D.sub || '';
    if (byModel) { $('paType').hidden = D.types.length < 2; $('paBrand').hidden = false; $('paType').innerHTML = D.types.map(t => `<option value="${t.id}">${esc(t.n)}</option>`).join(''); $('paType').value = D.type; $('paBrand').innerHTML = D.brands.filter(x => x.type === D.type).map(x => `<option value="${x.id}">${esc(x.n)}</option>`).join(''); $('paBrand').value = D.brand; }
  }
  $('paCat').onchange = e => go({cat: e.target.value, brand: D.brand}); $('paSub').onchange = e => go({cat: D.cat, sub: e.target.value, brand: D.brand}); $('paType').onchange = e => go({cat: D.cat, sub: D.sub, type: e.target.value}); $('paBrand').onchange = e => go({cat: D.cat, sub: D.sub, brand: e.target.value});
  $('paEdit').onclick = () => categories(D.cat || (D.cats[0] || {}).id);
  small.addEventListener('change', () => { shut(); draw(); });
  lists(); draw(); pages();
})();
