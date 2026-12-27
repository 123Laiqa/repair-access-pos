/* One price page: Repairs, Buy and Sell. Everything typed here waits until the shop taps "Put ... live". */
(() => {
  const boot = JSON.parse(document.getElementById('ppData').textContent), D = boot.data, $ = i => document.getElementById(i), body = $('ppBody'), dlg = $('ppDlg');
  const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));
  const money = p => p == null ? '' : '£' + (p / 100).toLocaleString('en-GB', {minimumFractionDigits: p % 100 ? 2 : 0, maximumFractionDigits: 2});
  const repairs = D.tab === 'repairs', buy = D.tab === 'buy', side = buy ? 'Buy' : 'Sell', small = matchMedia('(max-width:800px)');
  const svg = (d, w = 16) => `<svg width="${w}" height="${w}" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">${d}</svg>`;
  const I = {pen: svg('<path d="M2.500 13.500 3 10.700 10.800 3l2.200 2.200L5.300 13Z"/>', 14), down: svg('<path d="m4.500 6.500 3.500 3.500 3.500-3.500"/>', 14), plus: svg('<path d="M8 3v10M3 8h10"/>'), x: svg('<path d="m4 4 8 8M12 4l-8 8"/>'), up: svg('<path d="m4.500 9.500 3.500-3.500 3.500 3.500"/>', 14), next: svg('<path d="m6 3.500 4.500 4.500L6 12.500"/>', 14), back: svg('<path d="M10 3.500 5.500 8l4.500 4.500"/>', 14),
    eye: svg('<path d="M2 2l12 12M6.500 4A6.600 6.600 0 0 1 14.500 8a9 9 0 0 1-1.700 2.300M4 5.200A8.500 8.500 0 0 0 1.500 8a6.800 6.800 0 0 0 8.800 3.700M6.700 6.700a1.900 1.900 0 0 0 2.600 2.600"/>', 15), quote: svg('<path d="M2.500 3h11v8H7l-2.800 2.500V11H2.500ZM5.500 6h5M5.500 8.300h3"/>', 17), dots: svg('<circle cx="8" cy="5" r="2.500"/><circle cx="5" cy="10" r="2.500"/><circle cx="11" cy="10" r="2.500"/>', 17)};
  const open = new Set(); let slide = 0, waiting = D.waiting, pop = null;

  // ---- one price box
  const NONE = {p: null, q: false, h: false, ch: false, m: null};
  const find = (d, g, k) => { const m = D.rows.find(x => x.id === d), r = m && m.rows.find(x => x.g === g); return r ? (r.cells[k] || NONE) : NONE; };
  const col = k => D.columns.find(c => c.k === k) || {k, n: k, l: k};
  const about = (d, g, k, c) => { const m = D.rows.find(x => x.id === d); return [m.n, g ? m.rows.find(x => x.g === g).gl : '', col(k).l, c].filter(Boolean).join(', '); };
  const shown = (x, c) => c != null ? money((x.col[c] || {}).p) : x.q ? 'Quote' : money(x.p);
  function box(d, g, k, c) {
    const x = find(d, g, k), own = c != null, ch = own ? (x.col[c] || {}).ch : x.ch, name = about(d, g, k, c), at = `data-d="${d}" data-g="${g}" data-k="${esc(k)}"${own ? ` data-c="${esc(c)}"` : ''}`;
    return `<span class="pb${x.q && !own ? ' q' : ''}${x.h && !own ? ' h' : ''}${ch ? ' ch' : ''}" ${at}><input class="p" type="text" inputmode="decimal" autocomplete="off" maxlength="12" value="${esc(shown(x, c))}"${own ? ` placeholder="${esc(money(x.p))}"` : ''} aria-label="Your ${repairs ? '' : side + ' '}price, ${esc(name)}${x.h && !own ? ' (hidden from your website)' : ''}">${own ? '' : `<button type="button" data-act="more" aria-haspopup="dialog" aria-label="More for ${esc(name)}">${x.h ? I.eye : I.down}</button>`}</span>`;
  }
  const attrs = el => { const b = el.closest('[data-d]'); return {d: +b.dataset.d, g: +b.dataset.g, k: b.dataset.k, c: b.dataset.c}; };

  // ---- drawing the page
  const pen = k => repairs && !D.brand || !repairs && !boot.owner ? '' : `<button type="button" class="pp-pen" data-act="rename" data-k="${esc(k)}" aria-label="Change the name ${esc(col(k).l)}">${I.pen}</button>`;
  // Screens stand together: one "Screen" line with "n types", which opens to a line for each type.
  const screens = D.columns.filter(c => c.tl != null), together = screens.length > 1, typesOf = r => screens.filter(c => r.cells[c.k] || (c.own && !D.empty));
  const low = r => { if (D.empty) return ''; const x = screens.map(c => r.cells[c.k]).filter(Boolean), p = x.filter(c => c.p && !c.q).map(c => c.p); return p.length ? 'From ' + money(Math.min(...p)) : x.some(c => c.q) ? 'Quote' : ''; };
  let wide = true; try { wide = localStorage.ppTypes !== 'shut'; } catch (e) {}
  const opened = new Map(), isOpen = m => opened.has(m.id) ? opened.get(m.id) : D.view === 'table' ? wide : m === D.rows.find(x => x.rows.some(r => typesOf(r).length > 1));
  const typesBtn = (n, on, id) => `<button type="button" class="pp-types" data-act="types" data-id="${id}" aria-expanded="${on}">${n} ${n === 1 ? 'type' : 'types'} ${on ? I.up : I.down}</button>`;
  const addType = () => D.brand && !D.empty ? `<button type="button" class="pp-text" data-act="type">${I.plus}Add a type</button>` : '';
  const lineOf = k => { const c = col(k); return together && c.tl != null ? c.tl : c.l; };
  const thing = repairs ? 'repair' : buy ? 'grade' : 'condition', addCol = (text) => (repairs || boot.owner) && !D.q ? `<button type="button" class="${text ? 'pp-text' : 'pp-plus'}" data-act="column" aria-label="Add a ${thing}">${I.plus}${text ? `Add a ${thing}` : ''}</button>` : '';
  const addRow = () => D.q ? '' : `<button type="button" class="pp-text" data-act="row"><span class="pp-plus" style="width:28px;height:28px">${I.plus}</span>Add row</button>`;
  const link = m => D.model ? esc(m.n) : `<a href="${esc(boot.base)}?model=${m.id}">${esc(m.n)}</a>`;
  // A model without any price is grey with a crossed eye: customers do not see it yet.
  const nm = m => `<span class="pp-nm" data-m="${m.id}">${esc(m.n)} <i title="Not on your website yet">${I.eye}</i></span>`;
  const bare = m => !m.rows.some(r => Object.values(r.cells).some(x => x.p || x.q));
  const owners = () => { document.querySelectorAll('.pp-nm').forEach(s => { const m = D.rows.find(x => x.id === +s.dataset.m), b = bare(m); s.classList.toggle('no', b); s.querySelector('i').hidden = !b; }); if ($('ppOwn')) $('ppOwn').hidden = !D.rows.length || !D.rows.some(bare); };
  const nothing = () => `<p style="padding:30px 24px;margin:0" class="pp-none">${D.empty ? 'Every price here is filled in.' : D.q ? `No model called “${esc(D.q)}”.` : 'No models here yet.'} ${D.empty || D.q ? '' : '<button type="button" class="pp-text" data-act="model">Add a model</button>'}</p>`;

  function table() {
    if (small.matches) return D.rows.map(m => m.rows.map(r => {
      const ty = typesOf(r), many = ty.length > 1, on = many && isOpen(m), row = (c, t) => `<div class="r${t ? ' ty' : ''}"><span>${esc(t ? c.tl : c.l)} ${pen(c.k)}</span>${box(m.id, r.g, c.k)}</div>`;
      return `<h2>${nm(m)}${r.g ? ', ' + esc(r.gl) : ''}</h2>` + (many ? `<div class="r"><span><b>Screen</b> ${typesBtn(ty.length, on, m.id)}</span><b class="pp-from" data-from="${m.id}">${low(r)}</b></div>` + (on ? ty.map(c => row(c, true)).join('') + `<div class="r ty">${addType()}</div>` : '') : '') + D.columns.filter(c => c.tl == null || (!many && ty.includes(c))).map(c => row(c)).join('');
    }).join('')).join('') + `<div class="pp-foot">${addCol(true)}${addRow()}</div>`;
    // The screen types are columns side by side; "n types" folds them into one.
    const cols = together ? D.columns.filter(c => c.tl == null || wide) : D.columns, last = screens[screens.length - 1];
    const head = `<tr><th scope="col">Model</th>${repairs ? '' : '<th scope="col">Memory</th>'}${together ? `<th scope="col" class="w"><span>Screen</span><br>${typesBtn(screens.length, wide, 0)}</th>` : ''}${cols.map(c => `<th scope="col" class="w${together && c.tl != null ? ' ty' : ''}" data-col="${esc(c.k)}"><span>${esc(together && c.tl != null ? c.tl : c.l)}</span>${pen(c.k)}${together && c === last ? `<button type="button" class="pp-pen" data-act="type" title="Add a type" aria-label="Add a screen type">${I.plus}</button>` : ''}</th>`).join('')}<th scope="col" id="ppNew">${addCol(false)}</th></tr>`;
    return `<div class="pp-roll"><table class="pp-t"><thead>${head}</thead><tbody>` + D.rows.map(m => m.rows.map((r, i) => `<tr class="${i ? '' : 'go'}"><th scope="row" class="${i ? 'dim' : ''}">${i ? esc(m.n) : nm(m)}</th>${repairs ? '' : `<td>${esc(r.gl)}</td>`}${together ? `<td class="pp-from" data-from="${m.id}">${low(r)}</td>` : ''}${cols.map(c => `<td>${box(m.id, r.g, c.k)}</td>`).join('')}<td></td></tr>`).join('')).join('') + `</tbody></table></div><div class="pp-foot">${addRow()}</div>`;
  }

  const levels = ['Low', 'Medium', 'High'];
  const suggested = (x, d, g, k) => levels.map((l, i) => { const p = x.m && x.m[i]; return p ? `<button type="button" class="pp-lv${p === x.p && !x.q ? ' on' : ''}" data-act="level" data-i="${i}" data-d="${d}" data-g="${g}" data-k="${esc(k)}" aria-label="${l} ${money(p)}, use it for ${esc(about(d, g, k))}">${money(p)}</button>` : '–'; });
  const has = x => x.m && x.m.some(Boolean);
  const kindOf = (x, k) => { const c = col(k); return c.tl != null ? 'screen:' + (x.t ?? c.t ?? '') : x.k ?? c.kd; };
  const trade = (d, g, k, x) => (D.trade.prices[d] || {})[repairs ? kindOf(x, k) : g + ':' + k] || {};
  const cost = t => t ? `<span class="${t[1] ? '' : 'pp-out'}"${t[1] ? '' : ' title="Out of stock"'}>${money(t[0])}</span>` : '<span class="pp-out">–</span>';
  const keys = r => D.columns.filter(c => c.tl != null ? r.cells[c.k] || (c.own && !D.empty) : !D.empty || r.cells[c.k]).map(c => c.k);
  const dots = {black: '#22262b', midnight: '#1d2733', graphite: '#51545a', grey: '#8d9196', gray: '#8d9196', silver: '#d9dcdf', white: '#fafafa', starlight: '#f3ecdf', gold: '#e6c99a', pink: '#f3c1cb', red: '#bf1e2e', blue: '#3d78b8', green: '#4c7d5f', purple: '#a797c7', lavender: '#c6bce0', yellow: '#f4dc6b', orange: '#e0793a'};
  const dot = c => { const w = c.toLowerCase().split(/[\s-]+/).find(x => dots[x]); return `<i class="pp-dot"${w ? ` style="background:${dots[w]}"` : ''}></i>`; };

  function lines() {
    const q = `<button type="button" class="pp-q" data-act="why" aria-label="Where do the suggested prices come from?">?</button>`;
    if (small.matches) return `<div class="s hd"><span style="text-align:left">${q}</span><span>Low</span><span>Medium</span><span>High</span><span style="color:#1162c0">Your price</span></div>` + D.rows.map(m => m.rows.map(r => `<h2>${D.model || r.g ? esc(m.n) + (r.g ? ', ' + esc(r.gl) : '') : `<a href="${esc(boot.base)}?model=${m.id}">${esc(m.n)} ${I.next}</a>`}</h2>` + (typesOf(r).length > 1 ? `<div class="s gp"><span><b>Screen</b> ${typesBtn(typesOf(r).length, isOpen(m), m.id)}</span><b class="pp-from" data-from="${m.id}">${low(r)}</b></div>` : '') + keys(r).map(k => { const x = r.cells[k] || NONE, t = col(k).tl != null && typesOf(r).length > 1; return t && !isOpen(m) ? '' : `<div class="s${t ? ' ty' : ''}"><span>${esc(t ? col(k).tl : col(k).l)}</span>${has(x) ? suggested(x, m.id, r.g, k).join('') : '<span class="pp-none">No suggested price yet</span>'}${box(m.id, r.g, k)}</div>`; }).join('')).join('')).join('')
      + `<div class="pp-foot">${addCol(true)}${addRow()}${D.trade.sellers.length ? `<button type="button" class="pp-text r" data-act="trade">See trade prices ${I.next}</button>` : ''}</div>`;
    const all = D.trade.sellers, some = all.slice(slide, slide + 6), n = some.length;
    const to = `<span style="color:var(--m)">Trade prices, only you see these</span>${all.length > 6 ? ` <b style="color:#1162c0;margin-left:8px">${slide + 1} to ${slide + n} of ${all.length}</b>${slide ? `<button type="button" class="pp-pen" data-act="slide" data-n="-6" aria-label="Earlier traders">${I.back}</button>` : ''}${slide + 6 < all.length ? `<button type="button" class="pp-pen" data-act="slide" data-n="6" aria-label="More traders">${I.next}</button>` : ''}` : ''}`;
    const head = `<tr class="g"><th></th>${repairs ? '' : '<th></th>'}<th></th><th class="c" colspan="3">Suggested prices ${q}</th>${buy ? '<th></th>' : ''}${n ? `<th class="tr" colspan="${n}">${D.trade.one ? 'Only you see this' : to}</th>` : ''}<th class="yp"></th></tr><tr><th scope="col">Model</th>${repairs ? '' : '<th scope="col">Memory</th>'}<th scope="col">${repairs ? 'Repair' : buy ? 'Grade' : 'Condition'}</th>${levels.map(l => `<th scope="col" class="c">${l}</th>`).join('')}${buy ? '<th scope="col">Colour</th>' : ''}${some.map(s => `<th scope="col" class="tr" title="${esc(s.n)}">${D.trade.one ? 'Your trader’s price' : esc(s.n.length > 14 ? s.n.slice(0, 13) + '…' : s.n)}</th>`).join('')}<th scope="col" class="yp">Your price</th></tr>`;
    let out = '';
    for (const m of D.rows) m.rows.forEach((r, ri) => { const ty = typesOf(r), many = ty.length > 1, on = many && isOpen(m); keys(r).forEach((k, ki) => {
      const x = r.cells[k] || NONE, t = trade(m.id, r.g, k, x), id = [m.id, r.g, k].join('|'), names = Object.keys(x.col || {}), typed = many && col(k).tl != null, first = !ri && !ki;
      if (typed && col(k) === ty[0]) out += `<tr class="go"><th scope="row" class="${first ? '' : 'dim'}">${first ? link(m) : esc(m.n)}</th><td><b>Screen</b> ${typesBtn(ty.length, on, m.id)}</td><td colspan="3"></td>${n ? `<td class="tr" colspan="${n}"></td>` : ''}<td class="yp pp-from" data-from="${m.id}">${low(r)}</td></tr>`;
      if (typed && !on) return;
      out += `<tr class="${ki || typed ? '' : 'go'}"><th scope="row" class="${first && !typed ? '' : 'dim'}">${typed ? `<span class="pp-sr">${esc(m.n)}</span>` : first ? link(m) : esc(m.n)}</th>${repairs ? '' : `<td class="${ki ? 'dim' : ''}">${esc(r.gl)}</td>`}<td class="${typed ? 'ty' : ''}">${esc(typed ? col(k).tl : col(k).l)} ${repairs ? pen(k) : ''}</td>${has(x) ? suggested(x, m.id, r.g, k).map(b => `<td class="c">${b}</td>`).join('') : '<td class="c pp-none" colspan="3">No suggested price yet</td>'}`
        + (buy ? `<td>${x.p ? `<button type="button" class="pp-text" style="font-weight:500;min-height:36px" data-act="colours" data-id="${esc(id)}" aria-expanded="${open.has(id)}">All colours ${I.down}</button>` : ''}</td>` : '') + some.map(s => `<td class="tr">${cost(t[s.k])}</td>`).join('') + `<td class="yp">${box(m.id, r.g, k)}</td></tr>`;
      if (typed && col(k) === ty[ty.length - 1] && addType()) out += `<tr><th></th><td class="ty">${addType()}</td><td colspan="3"></td>${n ? `<td class="tr" colspan="${n}"></td>` : ''}<td class="yp"></td></tr>`;
      if (buy && x.p && open.has(id)) out += names.map(c => `<tr><th></th><td></td><td></td><td colspan="3"></td><td>${dot(c)}${esc(c)}</td>${n ? `<td class="tr" colspan="${n}"></td>` : ''}<td class="yp">${box(m.id, r.g, k, c)}</td></tr>`).join('') + `<tr><th></th><td></td><td></td><td colspan="3"></td><td><button type="button" class="pp-text" data-act="colour" data-id="${esc(id)}">${I.plus}Add a colour</button></td>${n ? `<td class="tr" colspan="${n}"></td>` : ''}<td class="yp"></td></tr>`;
    }); });
    return fill() + `<div class="pp-roll"><table class="pp-t pp-s"><thead>${head}</thead><tbody>${out}</tbody></table></div><div class="pp-foot">${addRow()}${n ? '<span class="r">Grey price: out of stock</span>' : ''}</div>`;
  }
  function fill() {
    const u = new URL(location.href); D.empty ? u.searchParams.delete('empty') : u.searchParams.set('empty', 1); u.searchParams.set('view', 'suggested'); u.searchParams.delete('page');
    return `<div class="pp-fill">Fill every empty price with <span class="pp-seg">${levels.map(l => `<button type="button" data-act="fill" data-l="${l.toLowerCase()}">${l}</button>`).join('')}</span><a class="pp-sw${D.empty ? ' on' : ''}" role="switch" aria-checked="${D.empty}" href="${esc(u)}">Empty only <i></i></a></div>`;
  }

  function draw() {
    body.className = 'pp-card' + (small.matches ? ' pp-c' : '');
    body.innerHTML = D.rows.length ? (D.view === 'suggested' ? lines() : table()) : (D.view === 'suggested' ? fill() : '') + nothing();
    pill();
  }
  function pill() {
    owners();
    const some = waiting > 0; $('ppPill').hidden = !some && !(D.fresh && D.rows.some(m => m.rows.some(r => Object.values(r.cells).some(x => x.new))));
    $('ppPill').firstElementChild.textContent = some ? waiting + (waiting === 1 ? ' price changed' : ' prices changed') : 'Not on your website yet';
  }
  function pages() {
    if (D.pages < 2) return;
    const to = n => { const u = new URL(location.href); u.searchParams.set('page', n); return esc(u); };
    $('ppPages').innerHTML = `<nav class="pp-pages" aria-label="Pages">${D.page > 1 ? `<a href="${to(D.page - 1)}">‹ Newer models</a>` : ''}<span>Page ${D.page} of ${D.pages}</span>${D.page < D.pages ? `<a href="${to(D.page + 1)}">Older models ›</a>` : ''}</nav>`;
  }

  // ---- saving
  let sayT; const say = t => { $('ppSay').textContent = t; clearTimeout(sayT); sayT = setTimeout(() => $('ppSay').textContent = '', 6000); };
  async function send(path, data) {
    let r; try { r = await fetch(boot.post + path, {method: 'POST', credentials: 'same-origin', headers: {'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': boot.csrf}, body: JSON.stringify(data)}); } catch (e) { throw Error('No connection. Nothing was saved, try again.'); }
    const j = await r.json().catch(() => ({}));
    if (!r.ok) throw Error(r.status === 419 ? 'You were signed out. Refresh the page.' : r.status === 429 ? 'That was a lot at once. Wait a minute, then go on.' : (j.errors && Object.values(j.errors).flat()[0]) || j.message || 'That did not save. Try again.');
    return j;
  }
  const where = a => ({d: a.d, ...(repairs ? {r: (find(a.d, 0, a.k).n) || col(a.k).n} : {g: a.g, key: a.k}), ...(a.c != null ? {c: a.c} : {})});
  async function save(a, what) {
    const j = await send('/cell', {...where(a), ...what}), r = D.rows.find(x => x.id === a.d).rows.find(x => x.g === a.g), was = r.cells[a.k] || {};
    r.cells[a.k] = {n: was.n || col(a.k).n, k: was.k, t: was.t, mf: was.mf, ...j.cell, m: j.cell.m || was.m || null}; waiting = j.waiting; pill(); fresh(a); if (col(a.k).tl != null) document.querySelectorAll(`[data-from="${a.d}"]`).forEach(e => e.textContent = low(r)); return r.cells[a.k];
  }
  /** Draws only the boxes of one price again, so typing in the next one is never lost. */
  function fresh(a) {
    const x = find(a.d, a.g, a.k);
    document.querySelectorAll('.pb[data-d]').forEach(b => {
      const t = attrs(b); if (t.d !== a.d || t.g !== a.g || t.k !== a.k) return;
      const i = b.querySelector('input'); if (i === document.activeElement) { b.classList.toggle('ch', !!(t.c != null ? (x.col[t.c] || {}).ch : x.ch)); return; }
      b.outerHTML = box(t.d, t.g, t.k, t.c);
    });
    document.querySelectorAll('.pp-lv[data-d]').forEach(b => { if (+b.dataset.d === a.d && +b.dataset.g === a.g && b.dataset.k === a.k) b.classList.toggle('on', !x.q && x.m && x.m[b.dataset.i] === x.p); });
  }
  document.addEventListener('focus', e => { const i = e.target; if (!i.matches || !i.matches('.pp input.p')) return; const a = attrs(i), x = find(a.d, a.g, a.k); if (x.q && a.c == null && i.value === 'Quote') i.value = money(x.p); i.dataset.was = i.value; setTimeout(() => i.select(), 0); }, true);
  document.addEventListener('blur', async e => {
    const i = e.target; if (!i.matches || !i.matches('.pp input.p')) return; const a = attrs(i), b = i.closest('.pb'), v = i.value.trim();
    if (v === (i.dataset.was ?? i.defaultValue)) { i.value = shown(find(a.d, a.g, a.k), a.c); return; }
    i.dataset.was = v;
    try { b.classList.remove('bad'); await save(a, {price: v}); if (i.isConnected && i !== document.activeElement) i.value = shown(find(a.d, a.g, a.k), a.c); } catch (x) { delete i.dataset.was; b.classList.add('bad'); say(x.message); }
  }, true);
  document.addEventListener('keydown', e => {
    if (e.key === 'Escape') { shut(); }
    if (e.key !== 'Enter' || !e.target.matches('.pp input.p')) return; e.preventDefault();
    const a = attrs(e.target), all = [...body.querySelectorAll('input.p')], down = D.view === 'table' && !small.matches ? all.filter(i => i.closest('.pb').dataset.k === a.k) : all, n = down[down.indexOf(e.target) + 1]; n ? n.focus() : e.target.blur();
  });

  // ---- the small arrow
  const shut = () => { if (pop) { pop.remove(); pop = null; } document.querySelectorAll('.pp-tip').forEach(t => t.remove()); };
  function menu(a) {
    const x = find(a.d, a.g, a.k), what = repairs ? 'repair' : 'price';
    return `<p class="pp-lh">Suggested prices <button type="button" class="pp-q" data-act="why" aria-label="Where do the suggested prices come from?">?</button></p>${has(x) ? `<div class="pp-three">${levels.map((l, i) => `<button type="button" data-act="level" data-i="${i}" class="${x.m[i] === x.p && !x.q ? 'on' : ''}"${x.m[i] ? '' : ' disabled'}><small>${l}</small>${money(x.m[i]) || '–'}</button>`).join('')}</div>` : '<p class="pp-none" style="margin:0">No suggested price yet</p>'}<div class="pp-hr"></div>
      <button type="button" class="pp-tog" role="switch" aria-checked="${!!x.q}" data-act="quote">${I.quote}<span>Ask for quote<small>Customers see “Ask for quote”, not a price</small></span><i></i></button>
      <button type="button" class="pp-tog" role="switch" aria-checked="${!!x.h}" data-act="hide" title="Hide this ${what} from my website">${I.eye}<span>Hide<small>Hide this ${what} from my website</small></span><i></i></button>${buy ? `<button type="button" class="pp-tog" data-act="bycolour">${I.dots}<span>Price by colour</span>${I.next}</button>` : ''}`;
  }
  function more(b) {
    const a = attrs(b); shut();
    if (small.matches) { dialog(`<h2 style="margin-bottom:2px">${esc(col(a.k).l)}</h2><p class="pp-none" style="margin:0 0 18px">${esc(about(a.d, a.g, a.k).split(', ').slice(0, -1).join(', '))}</p><div class="mn">${menu(a)}</div><button type="button" class="pp-go" data-act="close" style="margin-top:14px">Done</button>`); dlg.at = a; return; }
    pop = document.createElement('div'); pop.className = 'pp-pop'; pop.at = a; pop.setAttribute('role', 'dialog'); pop.setAttribute('aria-label', 'More for ' + about(a.d, a.g, a.k)); pop.innerHTML = `<div class="mn">${menu(a)}</div>`; $('pp').append(pop); place(b.closest('.pb')); const f = pop.querySelector('.pp-three button:not([disabled]),.pp-tog'); f && f.focus();
  }
  function place(b) { const r = b.getBoundingClientRect(), h = pop.offsetHeight, w = pop.offsetWidth; pop.style.left = Math.max(10, Math.min(r.left, innerWidth - w - 10)) + 'px'; pop.style.top = (r.bottom + h + 14 < innerHeight ? r.bottom + 6 : Math.max(10, r.top - h - 6)) + 'px'; }
  addEventListener('scroll', e => { if (pop && !pop.contains(e.target)) shut(); }, true);

  // ---- dialogs
  function dialog(html, big) { dlg.at = null; dlg.className = big ? 'big' : ''; dlg.innerHTML = `<button type="button" class="pp-x" data-act="close" aria-label="Close">${I.x}</button><p class="pp-err" role="alert"></p>${html}`; if (!dlg.open) dlg.showModal(); }
  const err = t => { const e = dlg.querySelector('.pp-err'); e ? e.textContent = t : say(t); };
  dlg.addEventListener('click', e => { if (e.target === dlg) dlg.close(); });
  const go = (params) => { const u = new URL(boot.base, location.href); for (const [k, v] of Object.entries(params)) if (v) u.searchParams.set(k, v); location.href = u; };
  const reload = () => location.reload();

  function columnDialog(k, type) {
    const c = k && col(k), b = (D.brands.find(x => x.id === D.brand) || {}).n;
    dialog(`<h2>${c ? 'Change the name' : type ? 'Add a screen type' : 'Add a ' + thing}</h2><form data-form="column" data-k="${esc(k || '')}"${type ? ' data-type="1"' : ''}><label for="ppName">Name</label><input class="in" id="ppName" maxlength="${repairs ? 80 : 40}" value="${esc(c ? c.l : '')}" required autocomplete="off" placeholder="${type ? 'Soft OLED' : repairs ? 'Rear camera' : buy ? 'Grade D' : 'Very good'}"><p class="pp-none">${repairs ? `For every ${esc(b)} model here.${c ? ' Past bookings and invoices keep the old name.' : ''}` : c ? 'The new name shows everywhere, on your website too.' : 'For every device type and brand.'}</p><button class="pp-go">${c ? 'Save' : 'Add'}</button></form>`);
    $('ppName').focus();
  }
  const modelForm = () => { dialog(`<h2>New model</h2><form data-form="model"><label for="ppName">${esc((D.brands.find(x => x.id === D.brand) || {}).n || '')} model</label><input class="in" id="ppName" maxlength="150" required autocomplete="off"><button class="pp-go">Add</button></form>`); $('ppName').focus(); };
  function rowDialog() {
    if (repairs) return modelForm();
    dialog(`<h2>Add row</h2><form data-form="size"><label for="ppFor">New memory size for</label><select id="ppFor">${D.rows.map(m => `<option value="${m.id}">${esc(m.n)}</option>`).join('')}</select><label for="ppSize">Memory size</label><input class="in" id="ppSize" required placeholder="512 GB or 1 TB" autocomplete="off"><button class="pp-go">Add</button></form><div class="pp-hr" style="border-top:1px solid #e8eef5;margin:18px 0 8px"></div><button type="button" class="pp-text" data-act="model">${I.plus}New model</button>`);
  }
  function colourDialog(a) {
    shut(); const x = find(a.d, a.g, a.k);
    dialog(`<h2 style="margin-bottom:4px">Price by colour</h2><p class="pp-none">${esc(about(a.d, a.g, a.k))}. All colours: <b>${money(x.p) || 'no price yet'}</b></p>${Object.keys(x.col || {}).map(c => `<div style="display:flex;justify-content:space-between;align-items:center;padding:7px 0;border-bottom:1px solid #edf2f8"><span>${dot(c)}${esc(c)}</span>${box(a.d, a.g, a.k, c)}</div>`).join('')}<form data-form="colour" style="display:flex;gap:8px;margin-top:16px"><input class="in" id="ppName" placeholder="Add a colour" aria-label="Add a colour" maxlength="80" required style="margin:0"><button class="pp-go" style="width:auto">Add</button></form>`); dlg.at = a;
  }
  function tradeDialog() {
    const s = D.trade.sellers;
    dialog(`<h2>Trade prices</h2><p class="pp-none">Only you see these. Grey price: out of stock.</p><div class="pp-roll"><table class="pp-t"><thead><tr><th></th>${s.map(x => `<th>${esc(D.trade.one ? 'Your trader’s price' : x.n)}</th>`).join('')}</tr></thead><tbody>${D.rows.map(m => m.rows.map(r => keys(r).map(k => { const t = trade(m.id, r.g, k, r.cells[k] || NONE); return Object.keys(t).length ? `<tr><th>${esc(about(m.id, r.g, k))}</th>${s.map(x => `<td>${cost(t[x.k])}</td>`).join('')}</tr>` : ''; }).join('')).join('')).join('') || ''}</tbody></table></div>`, true);
  }

  // ---- grades and the words customers read
  let W = null;
  async function words(type, brand) {
    try {
      const r = await fetch(`${boot.post}/words?type=${type}&brand=${brand}`, {headers: {Accept: 'application/json'}, credentials: 'same-origin'}); if (!r.ok) throw Error('That did not open. Try again.');
      W = {type, brand, rows: (await r.json()).rows, remove: []}; wordsDraw();
    } catch (e) { say(e.message); }
  }
  const forWho = () => { const t = D.types.find(x => x.id === W.type), b = D.brands.find(x => x.id === W.brand); return !t ? 'These words show on every device' + (buy ? ' you sell.' : ' you buy.') : `These words show ${buy ? 'on' : 'for'} every ${b ? b.n + ' device' : 'device'} in ${t.n}${b ? '' : ', all brands'}. Words for one brand come before words for all brands.`; };
  function wordsDraw() {
    dialog(`<h2>${side} ${thing}s</h2><div class="pp-line ${D.tab}"><b>${side}</b> ${buy ? 'Customers are buying from you' : 'Customers are selling to you'}</div><form data-form="words"><div class="pp-gr"><b class="nm">Name</b><div class="pp-gh">What customers read, for <select id="ppWT" aria-label="Device type">${[{id: 0, n: 'All devices'}, ...D.types].map(t => `<option value="${t.id}"${t.id === W.type ? ' selected' : ''}>${esc(t.n)}</option>`).join('')}</select>${W.type ? `<select id="ppWB" aria-label="Brand">${[{id: 0, n: 'All brands'}, ...D.brands.filter(b => b.type === W.type)].map(t => `<option value="${t.id}"${t.id === W.brand ? ' selected' : ''}>${esc(t.n)}</option>`).join('')}</select>` : ''}</div><span class="nm"></span>${W.rows.map((x, i) => `<input class="in" data-w="name" data-i="${i}" maxlength="40" value="${esc(x.name)}" required aria-label="Name ${i + 1}"><textarea class="in" data-w="words" data-i="${i}" rows="${Math.max(x.words.split('\n').length, Math.ceil(x.words.length / (small.matches ? 38 : 56)))}" maxlength="500" style="padding-top:12px;resize:vertical" aria-label="What customers read for ${esc(x.name || 'the new one')}">${esc(x.words)}</textarea><button type="button" class="x" data-act="off" data-i="${i}" aria-label="Remove ${esc(x.name)}">${I.x}</button>`).join('')}</div><button type="button" class="pp-text" data-act="addword" style="margin-top:10px"><span class="pp-plus" style="width:28px;height:28px">${I.plus}</span>Add a ${thing}</button><div class="pp-gf"><span style="flex:1;min-width:220px">${esc(forWho())}</span><button class="pp-go">Save</button></div></form>`, true);
  }

  const act = {
    more, close: () => dlg.close(), row: rowDialog, model: modelForm, column: () => columnDialog(), type: () => columnDialog(null, true),
    types: b => { const id = +b.dataset.id, on = b.getAttribute('aria-expanded') !== 'true'; if (id) opened.set(id, on); else { wide = on; try { localStorage.ppTypes = on ? 'open' : 'shut'; } catch (e) {} } draw(); const n = document.querySelector(`[data-act="types"][data-id="${id}"]`); if (n) n.focus(); }, rename: b => columnDialog(b.dataset.k), trade: tradeDialog,
    slide: b => { slide += +b.dataset.n; draw(); },
    colours: b => { const i = b.dataset.id; open.has(i) ? open.delete(i) : open.add(i); draw(); },
    colour: b => { const [d, g, k] = b.dataset.id.split('|'); colourDialog({d: +d, g: +g, k}); $('ppName').focus(); },
    bycolour: b => colourDialog((b.closest('.pp-pop') || dlg).at),
    async level(b) { const h = b.closest('.mn') && (b.closest('.pp-pop') || dlg), a = h ? h.at : attrs(b), x = find(a.d, a.g, a.k); await save(a, {price: String(x.m[b.dataset.i] / 100)}); if (h) again(h); },
    quote: b => flip(b, 'quote', 'q'), hide: b => flip(b, 'hidden', 'h'),
    why(b) { const t = document.querySelector('.pp-tip'); if (t) return t.remove(); const e = document.createElement('div'); e.className = 'pp-tip'; e.setAttribute('role', 'status'); e.innerHTML = `Suggested prices from Repair Access, based on our own UK market research.${D.checked ? `<br><b>Last checked ${esc(D.checked)}.</b>` : ''}`; (dlg.open ? dlg : $('pp')).append(e); const r = b.getBoundingClientRect(); e.style.left = Math.max(10, Math.min(r.left - 120, innerWidth - 300)) + 'px'; e.style.top = Math.max(10, r.top - e.offsetHeight - 10) + 'px'; },
    async fill(b) {
      const q = {level: b.dataset.l, type: D.type, brand: D.brand, model: D.model, q: D.q}, {count} = await send('/fill', {...q, go: false});
      if (!count) return say('No empty price here has a suggestion.');
      const who = D.q ? 'found by your search' : D.model ? 'on this model' : 'for ' + (D.brands.find(x => x.id === D.brand) || {}).n;
      dialog(`<h2>Fill ${count} empty ${count === 1 ? 'price' : 'prices'}?</h2><p class="pp-none">With the ${esc(q.level)} suggested price, on every page ${esc(who)}. Prices you already have stay as they are, and nothing goes on your website until you go live.</p><button type="button" class="pp-go" id="ppFill">Fill ${count}</button>`);
      $('ppFill').onclick = async e => { e.target.disabled = true; try { await send('/fill', {...q, go: true}); reload(); } catch (x) { e.target.disabled = false; err(x.message); } };
    },
    addword: () => { W.rows.push({key: '', name: '', words: '', count: 0}); wordsDraw(); const a = dlg.querySelectorAll('[data-w=name]'); a[a.length - 1].focus(); },
    off(b) {
      const x = W.rows[b.dataset.i]; if (W.rows.length < 2) return err('Keep at least one.');
      if (x.count && !b.dataset.sure) { b.dataset.sure = 1; b.innerHTML = 'Yes'; b.style.color = '#a32020'; b.style.fontWeight = 700; b.setAttribute('aria-label', `Yes, remove ${x.name}`); return err(`${x.name} has ${x.count} ${x.count === 1 ? 'price' : 'prices'}. Tap Yes to take the column off this page. The prices are kept, and adding the same name brings them back.`); }
      if (x.key) W.remove.push(x.key); W.rows.splice(b.dataset.i, 1); wordsDraw();
    },
  };
  const again = h => { h.querySelector('.mn').innerHTML = menu(h.at); };
  async function flip(b, field, k) { const h = b.closest('.pp-pop') || dlg, x = find(h.at.d, h.at.g, h.at.k); try { await save(h.at, {[field]: !x[k]}); again(h); } catch (e) { h === dlg ? err(e.message) : say(e.message); } }

  $('pp').addEventListener('click', async e => {
    const b = e.target.closest('[data-act]'); if (!b) { if (pop && !pop.contains(e.target)) shut(); if (!e.target.closest('.pp-tip')) document.querySelectorAll('.pp-tip').forEach(t => t.remove()); return; }
    if (b.dataset.act !== 'more' && pop && !pop.contains(b)) shut();
    try { await act[b.dataset.act](b); } catch (x) { dlg.open ? err(x.message) : say(x.message); }
  });
  document.addEventListener('click', e => { if (pop && !$('pp').contains(e.target)) shut(); });
  $('pp').addEventListener('input', e => { const i = e.target; if (i.dataset.w) W.rows[i.dataset.i][i.dataset.w] = i.value; });
  $('pp').addEventListener('change', e => { if (e.target.id === 'ppWT') words(+e.target.value, 0); if (e.target.id === 'ppWB') words(W.type, +e.target.value); });
  $('pp').addEventListener('submit', async e => {
    const f = e.target; if (!f.dataset.form) return; e.preventDefault(); const b = f.querySelector('.pp-go'); b.disabled = true;
    try {
      const n = $('ppName') ? $('ppName').value.trim() : '';
      if (f.dataset.form === 'column') { await send('/column', {name: n, brand: D.brand || null, ...(f.dataset.type ? {screen: true} : {}), ...(f.dataset.k ? {key: repairs ? col(f.dataset.k).n : f.dataset.k} : {})}); return reload(); }
      if (f.dataset.form === 'words') { await send('/words', {type: W.type, brand: W.brand, remove: W.remove, rows: W.rows}); return reload(); }
      if (f.dataset.form === 'size') {
        const m = /^(\d+(?:\.\d+)?)\s*(tb|gb)?$/i.exec($('ppSize').value.trim()); if (!m) throw Error('Write a size like 512 GB or 1 TB.');
        const g = Math.round(m[1] * (/tb/i.test(m[2] || '') ? 1024 : 1)), x = D.rows.find(r => r.id === +$('ppFor').value); if (g < 1 || g > 65535) throw Error('Write a size like 512 GB or 1 TB.');
        if (x.rows.some(r => r.g === g)) throw Error('That size is already there.');
        x.rows.push({g, gl: g >= 1024 && !(g % 1024) ? g / 1024 + ' TB' : g + ' GB', cells: Object.fromEntries(D.columns.map(c => [c.k, {...NONE, ...(buy ? {col: {}} : {})}]))}); x.rows.sort((a, z) => a.g - z.g); dlg.close(); draw();
        const i = body.querySelector(`.pb[data-d="${x.id}"][data-g="${g}"] input`); if (i) { i.scrollIntoView({block: 'center'}); i.focus(); }
      }
      if (f.dataset.form === 'colour') { const a = dlg.at, x = find(a.d, a.g, a.k); if (!x.p) throw Error('Enter the price for all colours first.'); if (!Object.keys(x.col).some(c => c.toLowerCase() === n.toLowerCase())) x.col[n] = {p: null, ch: false}; draw(); colourDialog(a); const mine = [...dlg.querySelectorAll('.pb[data-c]')].find(b => b.dataset.c.toLowerCase() === n.toLowerCase()); mine.querySelector('input').focus(); }
      if (f.dataset.form === 'model') {
        const d = new FormData(); d.append('_token', boot.csrf); d.append('device_type_id', D.type); d.append('device_brand_id', D.brand); d.append('model', n); d.append('name', n); d.append('brand', D.brand);
        const r = await fetch(boot.manage ? boot.manage + '/models/add' : boot.addModel, {method: 'POST', body: d, credentials: 'same-origin', headers: {Accept: 'application/json'}}); if (!r.ok) { const j = await r.json().catch(() => ({})); throw Error((j.errors && Object.values(j.errors).flat()[0]) || 'That did not save. Try again.'); } return go({q: n});
      }
    } catch (x) { err(x.message); }
    b.disabled = false;
  });

  // ---- the three lists at the top
  const list = (el, some, now, first) => { el.innerHTML = (first ? `<option value="0">${esc(first)}</option>` : '') + some.map(x => `<option value="${x.id}"${x.id === now ? ' selected' : ''}>${esc(x.n)}</option>`).join(''); };
  list($('ppType'), D.types, D.type, D.q && 'Search results'); if (D.q) $('ppType').value = 0;
  list($('ppBrand'), D.brands.filter(b => !D.type || b.type === D.type), D.brand, D.q && !D.brand && 'All brands');
  list($('ppModel'), D.models, D.model, 'All models');
  // Each list ends with its own page, and "Add new" last.
  const manage = (kind, add) => location.href = `${boot.manage}/${kind}?` + new URLSearchParams(Object.fromEntries(Object.entries({tab: D.tab, type: D.type, brand: D.brand, add: add ? 1 : 0}).filter(([, v]) => v)));
  if (boot.manage) for (const [id, kind, word] of [['ppType', 'types', 'device types'], ['ppBrand', 'brands', 'brands'], ['ppModel', 'models', 'models']]) if (id !== 'ppBrand' || D.type || D.types.length < 2) {
    $(id).insertAdjacentHTML('beforeend', `<optgroup label="Change this list"><option value="manage">Manage ${word}</option><option value="new">+ Add new</option></optgroup>`);
    $(id).addEventListener('change', e => { if (e.target.value !== 'manage' && e.target.value !== 'new') return; e.stopImmediatePropagation(); manage(kind, e.target.value === 'new'); });
  }
  $('ppType').onchange = e => go({type: e.target.value}); $('ppBrand').onchange = e => go({brand: e.target.value}); $('ppModel').onchange = e => +e.target.value ? go({model: e.target.value}) : go({brand: D.brand});
  if ($('ppEdit')) $('ppEdit').onclick = () => words(D.type, D.brand);
  // Eva works with the boxes she can see, so she asks for the closed ones to open.
  addEventListener('ra-open-types', () => { if (!body.querySelector('[data-act=types][aria-expanded=false]')) return; wide = true; D.rows.forEach(m => opened.set(m.id, true)); draw(); });
  small.addEventListener('change', () => { shut(); draw(); });
  draw(); pages();
})();
