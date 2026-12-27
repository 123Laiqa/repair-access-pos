/* The Accessories tab. A price belongs to an item; one item may sit in several boxes. Prices wait until "Put Accessories live". */
(() => {
  const boot = JSON.parse(document.getElementById('ppData').textContent), D = boot.data, $ = i => document.getElementById(i), body = $('ppBody'), dlg = $('ppDlg');
  const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));
  const money = p => p == null ? '' : '£' + (p / 100).toLocaleString('en-GB', {minimumFractionDigits: p % 100 ? 2 : 0, maximumFractionDigits: 2});
  const small = matchMedia('(max-width:800px)'), svg = (d, w = 16) => `<svg width="${w}" height="${w}" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">${d}</svg>`;
  const levels = ['Low', 'Medium', 'High'], WHY = '<button type="button" class="pp-q" data-act="why" aria-label="Where do the suggested prices come from?">?</button>', I = {back: svg('<path d="M10 3.500 5.500 8l4.500 4.500"/>', 14), tick: svg('<path d="m3 8.500 3.200 3L13 4.500"/>'), pen: svg('<path d="M2.500 13.500 3 10.700 10.800 3l2.200 2.200L5.300 13Z"/>', 14), down: svg('<path d="m4.500 6.500 3.500 3.500 3.500-3.500"/>', 14), plus: svg('<path d="M8 3v10M3 8h10"/>'), x: svg('<path d="m4 4 8 8M12 4l-8 8"/>', 14), next: svg('<path d="m6 3.500 4.500 4.500L6 12.500"/>', 14), up: svg('<path d="M8 13V3.500M4 7l4-4 4 4"/>'), list: svg('<path d="M6 4h8M6 8h8M6 12h8M2.500 4h.1M2.500 8h.1M2.500 12h.1"/>', 17),
    eye: svg('<path d="M2 2l12 12M6.500 4A6.600 6.600 0 0 1 14.500 8a9 9 0 0 1-1.700 2.300M4 5.200A8.500 8.500 0 0 0 1.500 8a6.800 6.800 0 0 0 8.800 3.700M6.700 6.700a1.900 1.900 0 0 0 2.600 2.600"/>', 15), quote: svg('<path d="M2.500 3h11v8H7l-2.800 2.500V11H2.500ZM5.500 6h5M5.500 8.300h3"/>', 17)};
  const cat = D.cats.find(c => c.id === D.cat), byModel = D.mode === 'model', grid = byModel || D.mode === 'plug';
  const subName = id => { for (const c of D.cats) { if (c.id === id) return c.n; const s = c.subs.find(x => x.id === id); if (s) return s.n; } return ''; };
  let waiting = D.waiting, pop = null, slide = 0;

  // ---- one price box. A cell is a list of item keys, or a draft key ("c12|34") when nothing is there yet.
  const cells = new Map(), keyOf = list => { const k = list.join(','); cells.set(k, list); return k; };
  function look(list) {
    const x = list.map(k => D.items[k]).filter(Boolean); if (!x.length) return {n: 0};
    const p = [...new Set(x.map(i => i.p))], priced = x.filter(i => i.p);
    return {n: x.length, p: priced.length ? Math.min(...priced.map(i => i.p)) : null, mixed: p.length > 1, q: x.every(i => i.q), h: x.every(i => i.h), ch: x.some(i => i.ch)};
  }
  const shown = s => s.q ? 'Quote' : (s.mixed && s.p ? 'from ' : '') + money(s.p);
  function box(list, name, mk) {
    const s = look(list), k = keyOf(list);
    return `<span class="pb${s.q ? ' q' : ''}${s.h ? ' h' : ''}${s.ch ? ' ch' : ''}" data-l="${esc(k)}" data-n="${esc(name)}"${mk ? ` data-m="${esc(mk)}"` : ''}><input class="p" type="text" inputmode="decimal" autocomplete="off" maxlength="12" value="${esc(shown(s))}" aria-label="Your price, ${esc(name)}${s.h ? ' (hidden from your website)' : ''}"><button type="button" data-act="more" aria-haspopup="dialog" aria-label="More for ${esc(name)}">${s.h ? I.eye : I.down}</button></span>`;
  }
  const real = list => list.filter(k => !String(k).startsWith('c'));
  const at = list => { const ids = real(list); if (ids.length) return {ids: ids.map(Number)}; const [c, ...r] = String(list[0]).slice(1).split('|'); return {c: +c, r: r.join('|')}; };
  const cellOf = (r, c) => r.cells[c.id] || [`c${c.id}|${r.k}`], off = (r, c) => (r.off || []).includes(c.id), markOf = (r, c) => `c${c.id}|${r.k}`;

  // ---- drawing
  const penCol = c => `<button type="button" class="pp-pen" data-act="edit" aria-label="Change the name ${esc(c.n)}">${I.pen}</button>`;
  const addCol = text => `<button type="button" class="${text ? 'pp-text' : 'pp-plus'}" data-act="addsub" aria-label="Add a subcategory">${I.plus}${text ? 'Add a subcategory' : ''}</button>`;
  const foot = t => `<button type="button" class="pp-text" data-act="row"><span class="pp-plus" style="width:28px;height:28px">${I.plus}</span>${t}</button>`;
  const setPlug = r => r.k === '' && !byModel;
  function table() {
    if (!D.rows.length) return `<p style="padding:30px 24px;margin:0" class="pp-none">No models here yet. ${boot.addModel ? `<a href="${esc(boot.addModel)}?brand=${D.brand}&add=1">Add a model</a>` : ''}</p>`;
    const cell = (r, c) => setPlug(r) ? ((r.cells[c.id] || []).map(k => `<button type="button" class="pp-text" data-act="item" data-i="${k}">${esc(D.items[k].n)} ${I.pen}</button>`).join('<br>') || '') : off(r, c) ? '<span class="pp-none">–</span>' : box(cellOf(r, c), `${c.n}, ${r.n}`, markOf(r, c));
    if (small.matches) return D.rows.map(r => `<h2>${esc(r.n)}</h2>` + D.columns.filter(c => !off(r, c)).map(c => `<div class="r"><span>${esc(c.n)}</span>${cell(r, c)}</div>`).join('')).join('') + `<div class="pp-foot">${addCol(true)}${foot('Add row')}</div>`;
    return `<div class="pp-roll"><table class="pp-t"><thead><tr><th scope="col">${byModel ? 'Model' : 'Goes with'}</th>${D.columns.map(c => `<th scope="col" class="w"><span>${esc(c.n)}</span>${penCol(c)}</th>`).join('')}<th scope="col">${addCol(false)}</th></tr></thead><tbody>${D.rows.map(r => `<tr><th scope="row">${esc(r.n)}${r.note ? `<small>${esc(r.note)}</small>` : ''}</th>${D.columns.map(c => `<td>${cell(r, c)}</td>`).join('')}<td></td></tr>`).join('')}</tbody></table></div><div class="pp-foot">${foot('Add row')}</div>`;
  }
  // "Common" and "More": only on the lists for any phone, and only when there is some of each.
  const isCommon = k => !!D.common[D.items[k].c];
  function bands(list, row, span) {
    if (D.mode !== 'any' || !list.some(isCommon) || list.every(isCommon)) return list.map(row).join('');
    return list.map((k, i) => (!i || isCommon(k) !== isCommon(list[i - 1]) ? (small.matches ? `<h2 class="pa-band">${isCommon(k) ? 'Common' : 'More'}</h2>` : `<tr><th class="pa-band" colspan="${span}" scope="colgroup">${isCommon(k) ? 'Common' : 'More'}</th></tr>`) : '') + row(k, i)).join('');
  }

  // ---- the Suggested prices view: one line for each type of a model, or each item that fits any phone
  const three = (mk, s, tag) => { const m = D.m[mk]; return m && m.some(Boolean) ? levels.map((l, i) => `<${tag} class="c">${m[i] ? `<button type="button" class="pp-lv${m[i] === s.p && !s.q && !s.mixed ? ' on' : ''}" data-act="level" data-i="${i}" aria-label="${l} ${money(m[i])}, use it">${money(m[i])}</button>` : '–'}</${tag}>`).join('') : `<${tag} class="c pp-none"${tag === 'td' ? ' colspan="3"' : ''}>No suggested price yet</${tag}>`; };
  const cost = t => t ? `<span class="${t[1] ? '' : 'pp-out'}"${t[1] ? '' : ' title="Out of stock"'}>${money(t[0])}</span>` : '<span class="pp-out">–</span>';
  function fillBar() {
    const u = new URL(location.href); D.empty ? u.searchParams.delete('empty') : u.searchParams.set('empty', 1); u.searchParams.set('view', 'suggested'); u.searchParams.delete('page');
    return D.mode === 'loose' || D.mode === 'search' ? '' : `<div class="pp-fill">Fill every empty price with <span class="pp-seg">${levels.map(l => `<button type="button" data-act="fill" data-l="${l.toLowerCase()}">${l}</button>`).join('')}</span><a class="pp-sw${D.empty ? ' on' : ''}" role="switch" aria-checked="${D.empty}" href="${esc(u)}">Empty only <i></i></a></div>`;
  }
  function suggest() {
    // each line: its box, its name, what it is matched by, and what stands in front of it
    const out = []; let last = null;
    if (grid) for (const r of D.rows) { if (setPlug(r)) continue; for (const c of D.columns) if (!off(r, c) && !(D.empty && look(cellOf(r, c)).p)) { out.push({l: cellOf(r, c), n: `${c.n}, ${r.n}`, k: markOf(r, c), a: r.n, b: c.n, same: last === r.k, pen: '<button type="button" class="pp-pen" data-act="edit" aria-label="Change the name ' + esc(c.n) + '">' + I.pen + '</button>'}); last = r.k; } }
    else for (const k of D.list) { const x = D.items[k]; out.push({l: [k], n: lineName(k), k, a: subName(x.c) || '–', b: lineName(k), id: k, pen: penItem(k)}); }
    const add = foot(D.mode === 'any' ? 'Add an item' : 'Add row'), adds = grid || D.mode === 'any';
    if (!out.length) return fillBar() + `<p style="padding:30px 24px;margin:0" class="pp-none">${D.empty ? 'Every price here is filled in.' : 'Nothing here yet.'}</p>` + (adds ? `<div class="pp-foot">${add}</div>` : '');
    const by = new Map(out.map(x => [x.id, x])), all = D.trade.sellers, some = all.slice(slide, slide + 6), n = some.length, span = 6 + n;
    if (small.matches) {
      const row = x => `${grid && !x.same ? `<h2>${esc(x.a)}</h2>` : ''}<div class="s" data-l="${esc(keyOf(x.l))}" data-m="${esc(x.k)}"><span>${esc(x.b)}</span>${three(x.k, look(x.l), 'span')}${box(x.l, x.n, x.k)}</div>`;
      return `<div class="s hd"><span style="text-align:left">${WHY}</span><span>Low</span><span>Medium</span><span>High</span><span style="color:#1162c0">Your price</span></div>` + (grid ? out.map(row).join('') : bands(D.list, k => row(by.get(k)))) + `<div class="pp-foot">${byModel || D.mode === 'plug' ? addCol(true) : ''}${adds ? add : ''}${n ? `<button type="button" class="pp-text r" data-act="trade">See trade prices ${I.next}</button>` : ''}</div>`;
    }
    const to = `<span style="color:var(--m)">Trade prices, only you see these</span>${all.length > 6 ? ` <b style="color:#1162c0;margin-left:8px">${slide + 1} to ${slide + n} of ${all.length}</b>${slide ? `<button type="button" class="pp-pen" data-act="slide" data-s="-6" aria-label="Earlier traders">${I.back}</button>` : ''}${slide + 6 < all.length ? `<button type="button" class="pp-pen" data-act="slide" data-s="6" aria-label="More traders">${I.next}</button>` : ''}` : ''}`;
    const head = `<tr class="g"><th></th><th></th><th class="c" colspan="3">Suggested prices ${WHY}</th>${n ? `<th class="tr" colspan="${n}">${D.trade.one ? 'Only you see this' : to}</th>` : ''}<th class="yp"></th></tr><tr><th scope="col">${byModel ? 'Model' : grid ? 'Goes with' : 'Subcategory'}</th><th scope="col">${grid ? 'Accessory' : 'Item'}</th>${levels.map(l => `<th scope="col" class="c">${l}</th>`).join('')}${some.map(s => `<th scope="col" class="tr" title="${esc(s.n)}">${D.trade.one ? 'Your trader’s price' : esc(s.n.length > 14 ? s.n.slice(0, 13) + '…' : s.n)}</th>`).join('')}<th scope="col" class="yp">Your price</th></tr>`;
    const row = x => `<tr class="${x.same ? '' : 'go'}" data-l="${esc(keyOf(x.l))}" data-m="${esc(x.k)}"><th scope="row" class="${x.same || !grid ? 'dim' : ''}">${esc(x.a)}</th><td class="nm">${esc(x.b)} ${x.pen}</td>${three(x.k, look(x.l), 'td')}${some.map(s => `<td class="tr">${cost((D.trade.prices[x.k] || {})[s.k])}</td>`).join('')}<td class="yp">${box(x.l, x.n, x.k)}</td></tr>`;
    return fillBar() + `<div class="pp-roll"><table class="pp-t pp-s"><thead>${head}</thead><tbody>${grid ? out.map(row).join('') : bands(D.list, k => row(by.get(k)), span)}</tbody></table></div><div class="pp-foot">${adds ? add : ''}${n ? '<span class="r">Grey price: out of stock</span>' : ''}</div>`;
  }
  function tradeDialog() {
    const s = D.trade.sellers, rows = grid ? D.rows.flatMap(r => D.columns.map(c => [markOf(r, c), `${r.n}, ${c.n}`])) : D.list.map(k => [k, lineName(k)]);
    dialog(`<h2>Trade prices</h2><p class="pp-none">Only you see these. Grey price: out of stock.</p><div class="pp-roll"><table class="pp-t"><thead><tr><th></th>${s.map(x => `<th>${esc(D.trade.one ? 'Your trader’s price' : x.n)}</th>`).join('')}</tr></thead><tbody>${rows.filter(([k]) => D.trade.prices[k]).map(([k, n]) => `<tr><th>${esc(n)}</th>${s.map(x => `<td>${cost(D.trade.prices[k][x.k])}</td>`).join('')}</tr>`).join('')}</tbody></table></div>`, 'big');
  }
  const penItem = k => D.items[k].draft ? ' <span class="pa-out" style="color:var(--m)">New</span>' : `<button type="button" class="pp-pen" data-act="item" data-i="${k}" aria-label="Change ${esc(lineName(k))}">${I.pen}</button>`;
  const lineName = k => D.items[k].n || D.items[k].r;
  const pick = (k, x) => `<select data-put="${k}" aria-label="Category for ${esc(x.n)}"><option value="">Choose a category</option>${options(0)}</select>`;
  const options = on => D.cats.map(c => `<optgroup label="${esc(c.n)}">${(c.subs.length ? c.subs : []).map(s => `<option value="${s.id}"${s.id === on ? ' selected' : ''}>${esc(s.n)}</option>`).join('')}<option value="${c.id}"${c.id === on ? ' selected' : ''}>${c.subs.length ? 'Other ' + esc(c.n.toLowerCase()) : esc(c.n)}</option></optgroup>`).join('');
  function lines(list, first) {
    const loose = D.mode === 'loose', pen = penItem;
    if (!list.length) return `<p style="padding:30px 24px;margin:0" class="pp-none">${D.q ? `No accessory called “${esc(D.q)}”.` : 'Nothing here yet.'}</p>` + (D.mode === 'any' ? `<div class="pp-foot">${foot('Add an item')}</div>` : '');
    if (small.matches) return bands(list, k => `<div class="r"><span class="nm">${esc(lineName(k))}${pen(k)}<small>${esc(subName(D.items[k].c))}</small>${loose ? pick(k, D.items[k]) : ''}</span>${loose ? '' : box([k], lineName(k), k)}</div>`) + (D.mode === 'any' ? `<div class="pp-foot">${foot('Add an item')}</div>` : '');
    let last = null;
    return `<div class="pp-roll"><table class="pp-t"><thead><tr><th scope="col">${first || 'Subcategory'}</th><th scope="col">Item</th><th scope="col" class="pr">Price</th></tr></thead><tbody>${bands(list, k => { const x = D.items[k], same = x.c === last; last = x.c; return `<tr class="${same ? '' : 'go'}"><th scope="row" class="${same && !loose ? 'dim' : ''}">${loose ? pick(k, x) : esc(subName(x.c)) || '–'}</th><td class="nm">${esc(lineName(k))} ${pen(k)}</td><td class="pr">${box([k], lineName(k), k)}</td></tr>`; }, 3)}</tbody></table></div>${D.mode === 'any' ? `<div class="pp-foot">${foot('Add an item')}</div>` : ''}`;
  }
  function draw() {
    cells.clear(); body.className = 'pp-card' + (small.matches ? ' pp-c' : '');
    body.innerHTML = D.view === 'suggested' && D.mode !== 'loose' && (!grid || D.rows.length || D.empty) ? suggest() : grid ? table() + (D.lost.length ? `<h2 style="font-size:16px;margin:0;padding:16px 24px;background:#fff6dd;color:#7a4b00;letter-spacing:0">${D.lost.length === 1 ? 'This fits no model yet' : 'These fit no model yet'}. Tap the pencil and choose the models.</h2>` + lines(D.lost) : '') : lines(D.list);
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
    body.querySelectorAll('.pb[data-l]').forEach(b => { const l = cells.get(b.dataset.l); if (!l.some(k => now.has(String(k)))) return; if (b.contains(document.activeElement) && document.activeElement.matches('input')) { b.classList.toggle('ch', look(l).ch); return; } b.outerHTML = box(l, b.dataset.n, b.dataset.m); });
    if (D.view === 'suggested') body.querySelectorAll('[data-l]:not(.pb)').forEach(r => { const l = cells.get(r.dataset.l), m = D.m[r.dataset.m], s = look(l); if (l.some(k => now.has(String(k)))) r.querySelectorAll('.pp-lv').forEach(b => b.classList.toggle('on', m[b.dataset.i] === s.p && !s.q && !s.mixed)); });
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
  function menu(list, mk) {
    const s = look(list), n = real(list).length, m = D.m[mk];
    return `<p class="pp-lh">Suggested prices ${WHY}</p>${m && m.some(Boolean) ? `<div class="pp-three">${levels.map((l, i) => `<button type="button" data-act="level" data-i="${i}" class="${m[i] && m[i] === s.p && !s.q && !s.mixed ? 'on' : ''}"${m[i] ? '' : ' disabled'}><small>${l}</small>${money(m[i]) || '–'}</button>`).join('')}</div>` : '<p class="pp-none" style="margin:0">No suggested price yet</p>'}<div class="pp-hr"></div><button type="button" class="pp-tog" role="switch" aria-checked="${!!s.q}" data-act="quote">${I.quote}<span>Ask for quote<small>Customers see “Ask for quote”, not a price</small></span><i></i></button><button type="button" class="pp-tog" role="switch" aria-checked="${!!s.h}" data-act="hide">${I.eye}<span>Hide<small>Hide this from my website</small></span><i></i></button>${n ? `<button type="button" class="pp-tog" data-act="items">${n > 1 ? I.list : I.pen}<span>${n > 1 ? `See items (${n})` : 'Change this item'}</span>${I.next}</button>` : ''}`;
  }
  function more(b) {
    const list = listOf(b), {n: name, m: mk} = b.closest('.pb').dataset; shut();
    if (small.matches) { dialog(`<h2>${esc(name)}</h2><div class="mn">${menu(list, mk)}</div><button type="button" class="pp-go" data-act="close" style="margin-top:14px">Done</button>`); dlg.at = list; dlg.nm = name; dlg.mk = mk; return; }
    pop = document.createElement('div'); pop.className = 'pp-pop'; pop.at = list; pop.nm = name; pop.mk = mk; pop.setAttribute('role', 'dialog'); pop.setAttribute('aria-label', 'More for ' + name); pop.innerHTML = `<div class="mn">${menu(list, mk)}</div>`; $('pp').append(pop);
    const r = b.closest('.pb').getBoundingClientRect(), h = pop.offsetHeight, w = pop.offsetWidth; pop.style.left = Math.max(10, Math.min(r.left, innerWidth - w - 10)) + 'px'; pop.style.top = (r.bottom + h + 14 < innerHeight ? r.bottom + 6 : Math.max(10, r.top - h - 6)) + 'px'; pop.querySelector('.pp-three button:not([disabled]),.pp-tog').focus();
  }
  addEventListener('scroll', e => { if (pop && !pop.contains(e.target)) shut(); }, true);

  // ---- dialogs
  function dialog(html, cls = '') { dlg.at = null; dlg.className = cls; dlg.innerHTML = `<button type="button" class="pp-x" data-act="close" aria-label="Close">${I.x}</button><p class="pp-err" role="alert"></p>${html}`; if (!dlg.open) dlg.showModal(); }
  const err = t => { const e = dlg.querySelector('.pp-err'); e && dlg.open ? e.textContent = t : say(t); };
  dlg.addEventListener('click', e => { if (e.target === dlg) dlg.close(); });
  const go = p => { const u = new URL(boot.base, location.href); for (const [k, v] of Object.entries(p)) if (v) u.searchParams.set(k, v); location.href = u; };
  const stay = () => location.reload();

  let edit = null;
  const split = D.cats.some(c => c.common) && D.cats.some(c => !c.common), ordered = () => [...D.cats.filter(c => c.common), ...D.cats.filter(c => !c.common)];
  const tag = g => `<span class="pa-tag ${g === 'any' ? 'any' : ''}">${{model: 'By model', plug: 'By plug', any: 'Any phone'}[g]}</span>`;
  function categories(id, focusNew) {
    const c = D.cats.find(x => x.id === id); edit = c ? {id: c.id, name: c.n, goes: c.goes, subs: c.subs.map(s => ({...s})), shared: c.shared} : {id: 0, name: '', goes: 'any', subs: []};
    if (focusNew) edit.subs.push({id: 0, n: ''}); paint(focusNew ? 'last' : c ? '' : 'name');
  }
  function paint(focus) {
    dialog(`<div class="pa-two"><div class="pa-l"><h2>Accessory categories</h2>${ordered().map((c, i, o) => (split && (!i || c.common !== o[i - 1].common) ? `<h3 class="pa-h">${c.common ? 'Common' : 'More'}</h3>` : '') + `<div class="one${c.id === edit.id ? ' on' : ''}"><button type="button" data-act="cat" data-i="${c.id}"><span>${esc(c.n)}</span>${tag(c.goes)}</button>${i && c.common === o[i - 1].common && c.id === edit.id ? `<button type="button" class="pp-pen" data-act="up" data-i="${c.id}" aria-label="Move ${esc(c.n)} up" title="Move up">${I.up}</button>` : ''}</div>`).join('')}<button type="button" class="pp-text" data-act="cat" data-i="0"><span class="pp-plus" style="width:30px;height:30px">${I.plus}</span>Add a category</button></div>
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
      if (a === 'why') return window.RaPriceSearch.why(b, {search: D.search, checked: D.checked, tab: 'Accessories', post: boot.search, csrf: boot.csrf});
      if (a === 'level') { const at = host ? {l: host.at, m: host.mk} : {l: listOf(b), m: b.closest('[data-m]').dataset.m}, p = D.m[at.m][b.dataset.i]; b.disabled = true; try { await save(at.l, {price: String(p / 100)}); if (host) host.querySelector('.mn').innerHTML = menu(at.l, at.m); } finally { b.disabled = false; } return; }
      if (a === 'slide') { slide += +b.dataset.s; return draw(); }
      if (a === 'trade') return tradeDialog();
      if (a === 'fill') {
        const q = {level: b.dataset.l, cat: D.cat, sub: D.sub || null, brand: byModel ? D.brand : null, model: D.model || null}, {count} = await send('/fill', {...q, go: false});
        if (!count) return say('No empty price here has a suggestion.');
        dialog(`<h2>Fill ${count} empty ${count === 1 ? 'price' : 'prices'}?</h2><p class="pp-none">With the ${esc(q.level)} suggested price, on every page of ${esc(cat.n)}${byModel ? ' for ' + esc((D.models.find(m => m.id === D.model) || D.brands.find(x => x.id === D.brand) || {}).n) : ''}. Prices you already have stay as they are, and nothing goes on your website until you go live.</p><button type="button" class="pp-go" id="paFill">Fill ${count}</button>`);
        $('paFill').onclick = async e => { e.target.disabled = true; try { await send('/fill', {...q, go: true}); stay(); } catch (x) { e.target.disabled = false; err(x.message); } }; return;
      }
      if (a === 'quote' || a === 'hide') { const l = host.at, s = look(l); b.disabled = true; try { await save(l, a === 'quote' ? {quote: !s.q} : {hidden: !s.h}); host.querySelector('.mn').innerHTML = menu(l, host.mk); } finally { b.disabled = false; } return; }
      if (a === 'items') { const l = host.at, n = host.nm; return real(l).length > 1 ? itemsDialog(l, n) : (shut(), itemDialog(real(l)[0])); }
      if (a === 'item') return itemDialog(b.dataset.i);
      if (a === 'edit') return categories(D.cat);
      if (a === 'addsub') return categories(D.cat, true);
      if (a === 'cat') { if (changed() && !confirm('Leave without saving the changes to this category?')) return; return categories(+b.dataset.i); }
      if (a === 'up') { if (changed() && !confirm('Leave without saving the changes to this category?')) return; await send('/categories/' + b.dataset.i + '/up', {}); const i = D.cats.findIndex(c => c.id === +b.dataset.i); let to = i - 1; while (to > 0 && D.cats[to].common !== D.cats[i].common) to--; D.cats.splice(to, 0, D.cats.splice(i, 1)[0]); lists(); return categories(+b.dataset.i); }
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
    $('paCat').querySelector('b').textContent = D.q ? 'Search results' : D.mode === 'loose' ? 'Not in a category' : cat ? cat.n : 'Choose'; $('paCat').querySelector('i').hidden = D.mode !== 'any';
    const one = c => `<button type="button" role="option" data-c="${c.id}" aria-selected="${c.id === D.cat && !D.q}">${window.raAccessoryIcon(c.n, '')}<span>${esc(c.n)}</span>${c.id === D.cat && !D.q ? I.tick : ''}</button>`, o = ordered(), some = [[split ? 'Common' : '', o.filter(c => !split || c.common)], ['More', split ? o.filter(c => !c.common) : []]];
    $('paCats').innerHTML = some.map(([t, l]) => l.length ? `${t ? `<p>${t}</p>` : ''}${l.map(one).join('')}<hr>` : '').join('') + (D.loose ? `<button type="button" role="option" data-c="none" aria-selected="${D.mode === 'loose'}">${window.raAccessoryIcon('', '')}<span>Not in a category (${D.loose})</span></button><hr>` : '') + `<button type="button" class="new" data-c="new"><span class="pp-plus">${I.plus}</span><span>Add new</span></button>`;
    const subs = !D.q && D.mode !== 'loose' && cat ? cat.subs : []; $('paSubP').hidden = !subs.length; $('paSubP').querySelector('span').hidden = grid; $('paSub').innerHTML = `<option value="">${grid ? 'All types' : 'All'}</option>` + subs.map(s => `<option value="${s.id}">${esc(s.n)}</option>`).join(''); $('paSub').value = D.sub || '';
    if (byModel) { $('paType').hidden = D.types.length < 2; $('paBrand').hidden = false; $('paType').innerHTML = D.types.map(t => `<option value="${t.id}">${esc(t.n)}</option>`).join(''); $('paType').value = D.type; $('paBrand').innerHTML = D.brands.filter(x => x.type === D.type).map(x => `<option value="${x.id}">${esc(x.n)}</option>`).join(''); $('paBrand').value = D.brand; $('paModel').hidden = !D.models.length; $('paModel').innerHTML = '<option value="0">All models</option>' + D.models.map(m => `<option value="${m.id}">${esc(m.n)}</option>`).join(''); $('paModel').value = D.model; }
  }
  const catList = on => { $('paCats').hidden = !on; $('paCat').setAttribute('aria-expanded', on); if (on) ($('paCats').querySelector('[aria-selected=true]') || $('paCats').querySelector('button')).focus(); };
  $('paCat').onclick = () => catList($('paCats').hidden);
  $('paCats').onclick = e => { const b = e.target.closest('[data-c]'); if (!b) return; catList(false); b.dataset.c === 'new' ? categories(0) : go({cat: b.dataset.c, brand: D.brand}); };
  $('paCats').onkeydown = e => { const l = [...$('paCats').querySelectorAll('button')], i = l.indexOf(document.activeElement), n = {ArrowDown: i + 1, ArrowUp: i - 1, Home: 0, End: l.length - 1}[e.key]; if (e.key === 'Escape') { catList(false); $('paCat').focus(); } else if (n !== undefined) { e.preventDefault(); (l[n] || l[i]).focus(); } };
  document.addEventListener('click', e => { if (!$('paCats').hidden && !e.target.closest('.pa-drop')) catList(false); });
  $('paModel').onchange = e => go({cat: D.cat, sub: D.sub, brand: D.brand, model: e.target.value}); $('paSub').onchange = e => go({cat: D.cat, sub: e.target.value, brand: D.brand, model: D.model}); $('paType').onchange = e => go({cat: D.cat, sub: D.sub, type: e.target.value}); $('paBrand').onchange = e => go({cat: D.cat, sub: D.sub, brand: e.target.value});
  $('paEdit').onclick = () => categories(D.cat || (ordered()[0] || {}).id);
  small.addEventListener('change', () => { shut(); draw(); });
  lists(); draw(); pages();
})();
