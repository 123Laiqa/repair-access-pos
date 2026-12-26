/* Stock beside the Prices page: IMEIs for devices, a number for accessories. Prices are read only here. */
(() => {
  const boot = JSON.parse(document.getElementById('ppData').textContent), D = boot.data, $ = i => document.getElementById(i), body = $('psBody'), dlg = $('ppDlg');
  const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));
  const money = p => '£' + (p / 100).toLocaleString('en-GB', {minimumFractionDigits: p % 100 ? 2 : 0, maximumFractionDigits: 2}), price = r => r.q ? 'Quote' : money(r.p);
  const small = matchMedia('(max-width:800px)'), X = '<svg width="14" height="14" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" aria-hidden="true"><path d="m4 4 8 8M12 4l-8 8"/></svg>', dev = D.tab === 'devices';
  let sayT; const say = t => { $('ppSay').textContent = t; clearTimeout(sayT); sayT = setTimeout(() => $('ppSay').textContent = '', 7000); };
  async function send(path, data) {
    let r; try { r = await fetch(boot.post + path, {method: 'POST', credentials: 'same-origin', headers: {'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': boot.csrf}, body: JSON.stringify({branch: D.branch, ...data})}); } catch (e) { throw Error('No connection. Check the number before you try again.'); }
    const j = await r.json().catch(() => ({}));
    if (!r.ok) throw Error(r.status === 419 ? 'You were signed out. Refresh the page.' : r.status === 429 ? 'That was a lot at once. Wait a minute, then go on.' : (j.errors && Object.values(j.errors).flat()[0]) || j.message || 'That did not save. Try again.');
    return j;
  }
  const grade = g => /^[A-Z]$/.test(g) ? 'Grade ' + g : g, num = (r, i) => `<button type="button" class="ps-n${r.st ? '' : ' z'}" data-act="units" data-i="${i}" ${r.st ? '' : 'disabled'} aria-label="${r.st} in stock, ${esc(r.n)} ${esc(r.gl)} ${esc(r.grade)}">${r.st}</button>`;
  const add = (r, i) => `<button type="button" class="ps-add${small.matches ? ' i' : ''}" data-act="add" data-i="${i}" aria-label="Add IMEI, ${esc(r.n)} ${esc(r.gl)} ${esc(r.grade)}"><span aria-hidden="true">+</span>${small.matches ? '' : 'Add IMEI'}</button>`;
  const step = (r, i) => `<span class="ps-step${r.st ? '' : ' z'}" data-i="${i}"><button type="button" data-act="less" aria-label="One less, ${esc(r.a + ' ' + r.n)}">−</button><input type="text" inputmode="numeric" maxlength="6" autocomplete="off" value="${r.st}" aria-label="In stock, ${esc(r.a + ' ' + r.n)}"><button type="button" data-act="more" aria-label="One more, ${esc(r.a + ' ' + r.n)}">+</button></span>`;
  function draw() {
    const R = D.rows; body.className = 'pp-card' + (small.matches ? ' pp-c' : '');
    if (!D.branch) { body.innerHTML = '<p style="padding:30px 24px;margin:0" class="pp-none">You are not on a branch yet. Ask the owner to add you to one.</p>'; return; }
    if (!R.length) { body.innerHTML = `<p style="padding:30px 24px;margin:0" class="pp-none">${D.q ? `Nothing here called “${esc(D.q)}”.` : `No live prices here yet. <a href="${esc(boot.prices)}">Put your prices in first</a>`}</p>`; return; }
    let last = null;
    if (small.matches) {
      body.innerHTML = R.map((r, i) => { const h = dev ? r.n + (r.gl ? ', ' + r.gl : '') : r.a, head = h !== last ? `<h2>${esc(last = h)}</h2>` : ''; return head + `<div class="r"><span class="g"><b>${esc(dev ? grade(r.grade) : r.n)}</b><small>${price(r)}</small></span>${dev ? num(r, i) + add(r, i) : step(r, i)}</div>`; }).join('');
      return;
    }
    const first = {model: 'Model', plug: 'Goes with', any: 'Subcategory', search: 'Category'}[D.goes];
    body.innerHTML = `<div class="pp-roll"><table class="pp-t"><thead><tr>${dev ? '<th scope="col">Model</th><th scope="col">Memory</th><th scope="col">Grade</th><th scope="col">Price</th><th scope="col">In stock</th><th></th>' : `<th scope="col">${first}</th><th scope="col">Accessory</th><th scope="col">Price</th><th scope="col">In stock</th>`}</tr></thead><tbody>${R.map((r, i) => { const h = dev ? r.n : r.a, same = h === last; last = h; return `<tr class="${same ? '' : 'go'}"><th scope="row" class="${same ? 'dim' : ''}">${esc(h) || '–'}</th>${dev ? `<td>${esc(r.gl) || '–'}</td><td>${esc(r.grade)}</td>` : `<td style="white-space:normal">${esc(r.n)}</td>`}<td class="pr">${price(r)}</td><td>${dev ? num(r, i) : step(r, i)}</td>${dev ? `<td>${add(r, i)}</td>` : ''}</tr>`; }).join('')}</tbody></table></div>`;
  }

  // ---- accessories: taps are gathered for a moment, then saved as one change against the number that was seen
  const jobs = new Map();
  function show(id) { const j = jobs.get(id); body.querySelectorAll('.ps-step').forEach(s => { const r = D.rows[s.dataset.i]; if (r.i !== id) return; const v = j ? j.to : r.st, n = s.querySelector('input'); s.classList.toggle('z', !v); if (n !== document.activeElement) n.value = v; }); }
  function set(r, to, received) {
    const j = jobs.get(r.i) || {to: r.st, received: true, busy: false, t: 0}; if (to === j.to && !jobs.has(r.i)) return;
    j.to = Math.max(0, to); j.received = j.received && received; jobs.set(r.i, j); clearTimeout(j.t); j.t = setTimeout(() => flush(r), 600); show(r.i);
  }
  async function flush(r) {
    const j = jobs.get(r.i); if (!j) return; if (j.busy) { j.t = setTimeout(() => flush(r), 200); return; }
    const to = j.to, same = D.rows.filter(x => x.i === r.i); if (to === r.st) { jobs.delete(r.i); show(r.i); return; }
    j.busy = true;
    try { const n = (await send('/accessories/' + r.i, {to, was: r.st, received: j.received})).st; same.forEach(x => x.st = n); j.busy = false; if (j.to === to) { jobs.delete(r.i); show(r.i); } }
    catch (e) {
      clearTimeout(j.t); jobs.delete(r.i); say(e.message);
      // Somebody sold one meanwhile, or the answer got lost: show the real number.
      try { const now = await (await fetch(location.href, {headers: {Accept: 'application/json'}, credentials: 'same-origin'})).json(); const x = now.rows.find(x => x.i === r.i); if (x) same.forEach(y => y.st = x.st); } catch (_) {}
      show(r.i);
    }
  }
  addEventListener('beforeunload', e => { if (jobs.size) e.preventDefault(); });
  body.addEventListener('change', e => { const s = e.target.closest('.ps-step'); if (!s) return; const v = e.target.value.trim(), r = D.rows[s.dataset.i], ok = /^\d{1,6}$/.test(v) && +v <= 100000; s.classList.toggle('bad', !ok); if (ok) set(r, +v, false); else say('Type a whole number.'); });
  body.addEventListener('focusin', e => { if (e.target.matches('.ps-step input')) setTimeout(() => e.target.select(), 0); });
  body.addEventListener('focusout', e => { const s = e.target.closest('.ps-step'); if (s && e.target.matches('input') && !s.classList.contains('bad')) show(D.rows[s.dataset.i].i); });

  // ---- devices
  const dialog = html => { dlg.innerHTML = `<button type="button" class="pp-x" data-act="close" aria-label="Close">${X}</button>${html}`; if (!dlg.open) dlg.showModal(); };
  dlg.addEventListener('click', e => { if (e.target === dlg && !filled().length) dlg.close(); });
  const chips = r => `<div class="ps-chips">${r.gl ? `<span>${esc(r.gl)}</span>` : ''}<span>${esc(grade(r.grade))}</span><span>${price(r)}</span></div>`;
  let row = null, anyway = false;
  const line = r => `<div class="ps-u"><input class="in" data-u="imei" inputmode="${r.t === 'phone' ? 'numeric' : 'text'}" maxlength="60" autocomplete="off" placeholder="${r.t === 'phone' ? 'Scan or type an IMEI' : 'IMEI or serial number'}" aria-label="IMEI"><select data-u="colour" aria-label="Colour"><option value="">Any colour</option>${r.cols.map(c => `<option>${esc(c)}</option>`).join('')}<option value="+">Other…</option></select></div>`;
  const filled = () => [...dlg.querySelectorAll('.ps-u')].filter(u => u.querySelector('[data-u=imei]').value.trim());
  function addBox(i) { row = D.rows[i]; anyway = false; dialog(`<h2>${esc(row.n)}</h2><div class="pp-line buy" style="margin-bottom:12px"><b>Buy</b> Customers are buying from you</div>${chips(row)}<div class="ps-uh"><span>${row.t === 'phone' ? 'IMEI' : 'IMEI or serial'}</span><span>Colour</span></div><form id="psForm"><div id="psUnits">${line(row)}</div><p class="pp-err" role="alert"></p><div id="psAsk"></div><button class="pp-go" disabled>Add</button></form>`); dlg.querySelector('[data-u=imei]').focus(); }
  function tidy() { const all = [...dlg.querySelectorAll('.ps-u')], n = filled().length; if (all.length === n && n < 50) $('psUnits').insertAdjacentHTML('beforeend', line(row)); const b = dlg.querySelector('.pp-go'), what = row.t === 'phone' ? ['phone', 'phones'] : ['device', 'devices']; b.disabled = !n; b.textContent = n ? `Add ${n} ${what[n > 1 ? 1 : 0]}${anyway ? ' anyway' : ''}` : 'Add'; }
  const calm = () => { anyway = false; $('psAsk').innerHTML = ''; dlg.querySelector('.pp-err').textContent = ''; };
  dlg.addEventListener('input', e => { if (e.target.dataset.u !== 'imei') return; e.target.classList.remove('bad'); calm(); tidy(); });
  dlg.addEventListener('change', e => { if (e.target.dataset.u !== 'colour' || e.target.value !== '+') return; const c = (prompt('Colour') || '').trim().slice(0, 80); if (c && !row.cols.some(x => x.toLowerCase() === c.toLowerCase())) { row.cols.push(c); dlg.querySelectorAll('[data-u=colour]').forEach(s => s.querySelector('[value="+"]').insertAdjacentHTML('beforebegin', `<option>${esc(c)}</option>`)); } e.target.value = c ? row.cols.find(x => x.toLowerCase() === c.toLowerCase()) : ''; });
  // A scanner ends with Enter: go to the next empty line, never send half a list.
  dlg.addEventListener('keydown', e => { if (e.key !== 'Enter' || e.target.dataset.u !== 'imei') return; e.preventDefault(); tidy(); const all = [...dlg.querySelectorAll('[data-u=imei]')], n = all.find(i => !i.value.trim()); if (n) n.focus(); });
  dlg.addEventListener('submit', async e => {
    e.preventDefault(); const b = dlg.querySelector('.pp-go'), u = filled(); b.disabled = true;
    try {
      const j = await send('/devices', {d: row.d, g: row.g, key: row.key, anyway, units: u.map(x => ({imei: x.querySelector('[data-u=imei]').value.trim(), colour: x.querySelector('[data-u=colour]').value}))});
      if (j.ask.length) { anyway = true; $('psAsk').innerHTML = `<div class="ps-ask" role="alert">${j.ask.map(t => `<p>${esc(t)}</p>`).join('')}</div>`; return tidy(); }
      row.st = j.st; dlg.close(); draw();
    } catch (x) { dlg.querySelector('.pp-err').textContent = x.message; u.forEach(l => { const i = l.querySelector('[data-u=imei]'); i.classList.toggle('bad', x.message.includes(i.value.trim())); }); tidy(); }
  });
  async function units(i) { const r = D.rows[i], j = await send('/devices/units', {d: r.d, g: r.g, key: r.key}); row = r; dialog(`<h2>${esc(r.n)}</h2>${chips(r)}${j.units.map(u => `<div style="display:flex;justify-content:space-between;gap:12px;padding:11px 0;border-bottom:1px solid #edf2f8"><b>${esc(u.imei)}</b><span class="pp-none">${esc(u.colour) || 'Any colour'}</span></div>`).join('') || '<p class="pp-none">These are counted without IMEIs.</p>'}<p style="margin:16px 0 0"><a href="${esc(boot.inventory)}">Take one out in Inventory</a></p>`); }

  document.addEventListener('click', async e => {
    const b = e.target.closest('[data-act]'); if (!b) return; const a = b.dataset.act, s = b.closest('.ps-step');
    if (a === 'close') return dlg.close(); if (a === 'add') return addBox(b.dataset.i);
    if (a === 'units') { try { await units(b.dataset.i); } catch (x) { say(x.message); } return; }
    if (s) { const r = D.rows[s.dataset.i], j = jobs.get(r.i), v = j ? j.to : r.st; s.classList.remove('bad'); if (a === 'less' && !v) return; set(r, v + (a === 'more' ? 1 : -1), a === 'more'); }
  });

  // ---- the lists on top
  const go = p => { const u = new URL(boot.base, location.href); u.searchParams.set('branch', D.branch); for (const [k, v] of Object.entries(p)) if (v) u.searchParams.set(k, v); location.href = u; };
  const fill = (id, list, v, fn) => { const s = $(id); s.hidden = false; s.innerHTML = list.map(x => `<option value="${x.id || ''}">${esc(x.n)}</option>`).join(''); s.value = v || ''; s.onchange = () => fn(s.value); };
  if (!dev && D.cats.length) { const c = D.cats.find(c => c.id === D.cat); fill('psCat', D.cats, D.cat, v => go({cat: v, brand: D.brand})); if (c.subs.length) fill('psSub', [{id: '', n: 'All subcategories'}, ...c.subs], D.sub, v => go({cat: D.cat, sub: v, brand: D.brand})); }
  if (dev || D.goes === 'model') { if (D.types.length > 1) fill('psType', D.types, D.type, v => go({cat: D.cat, sub: D.sub, type: v})); if (D.brands.length) fill('psBrand', D.brands.filter(b => b.type === D.type), D.brand, v => go({cat: D.cat, sub: D.sub, brand: v})); }
  if (D.branches.length > 1) { $('psBr').hidden = false; fill('psBranch', D.branches, D.branch, v => { D.branch = +v; go({cat: D.cat, sub: D.sub, brand: D.brand, q: D.q}); }); }
  if (D.pages > 1) { const to = n => { const u = new URL(location.href); u.searchParams.set('page', n); return esc(u); }; $('psPages').innerHTML = `<nav class="pp-pages" aria-label="Pages">${D.page > 1 ? `<a href="${to(D.page - 1)}">‹ Back</a>` : ''}<span>Page ${D.page} of ${D.pages}</span>${D.page < D.pages ? `<a href="${to(D.page + 1)}">Next ›</a>` : ''}</nav>`; }
  small.addEventListener('change', draw); draw();
})();
