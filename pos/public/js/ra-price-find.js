/* Find accessories: our catalogue with a tick for what the shop sells. Nothing changes until Save. */
(() => {
  const boot = JSON.parse(document.getElementById('pfData').textContent), D = boot.data, $ = i => document.getElementById(i), body = $('pfBody'), small = matchMedia('(max-width:800px)');
  const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));
  const money = p => p == null ? '–' : '£' + (p / 100).toLocaleString('en-GB', {minimumFractionDigits: p % 100 ? 2 : 0});
  const was = new Map(D.rows.map(r => [r.k, r.on])), now = new Map(was), icon = window.raAccessoryIcon;
  const brand = (D.brands.find(b => b.id === D.brand) || {}).n, model = (D.models.find(m => m.id === D.model) || {}).n;
  const fits = r => r.goes === 'model' ? model || (brand ? `All ${brand} models` : 'All models') : r.goes === 'plug' ? r.n.replace(' ' + r.sub.toLowerCase(), '') + ' phones' : 'Any phone';
  const changed = () => D.rows.filter(r => was.get(r.k) !== now.get(r.k));
  let shown = [];
  const none = r => r.goes === 'model' && !model ? 'Choose a model to see prices' : 'No suggested price yet';
  function draw() {
    const w = $('pfQ').value.toLowerCase().trim().split(/\s+/).filter(Boolean), c = $('pfCat').value, s = $('pfSub').value;
    shown = D.rows.filter(r => (!c || r.cat === c) && (!s || r.sub === s) && w.every(x => (r.n + ' ' + r.cat).toLowerCase().includes(x)));
    const n = shown.filter(r => now.get(r.k)).length, box = (on, part, attr) => `<input type="checkbox" class="pf-c" ${attr}${on ? ' checked' : ''}${part ? ' data-part="1"' : ''}>`;
    const all = `<label class="pf-all">${box(shown.length && n === shown.length, n && n < shown.length, 'id="pfAll"')}<b>Select all</b> <span>${n} ticked</span></label>`, why = '<button type="button" class="pp-q" data-act="why" aria-label="Where do the suggested prices come from?">?</button>';
    const row = r => small.matches ? `<label class="pf-r">${box(now.get(r.k), 0, `data-k="${esc(r.k)}"`)}${icon(r.cat, r.n)}<span><b>${esc(r.n)}</b><small>${r.m ? ['Low', 'Medium', 'High'].map((l, i) => `${l} <b>${money(r.m[i])}</b>`).join(' &nbsp;') : none(r)}</small></span></label>`
      : `<tr><td class="pf-n"><label>${box(now.get(r.k), 0, `data-k="${esc(r.k)}"`)}${icon(r.cat, r.n)}<b>${esc(r.n)}</b><small>${esc(r.cat)}</small></label></td><td>${esc(fits(r))}</td>${r.m ? r.m.map(p => `<td class="c">${money(p)}</td>`).join('') : `<td class="c pp-none" colspan="3">${none(r)}</td>`}</tr>`;
    const band = (t, some) => !some.length ? '' : (small.matches ? `<h2 class="pa-band">${t}</h2>` : `<tr><th class="pa-band" colspan="5" scope="colgroup">${t}</th></tr>`) + some.map(row).join('');
    const rows = band('Common', shown.filter(r => r.common)) + band('More', shown.filter(r => !r.common));
    body.innerHTML = !shown.length ? '<p class="pp-none" style="padding:30px 24px;margin:0">No accessory like that in our catalogue.</p>' : small.matches ? `<div class="pf-h">${all}${why}</div>${rows}`
      : `<div class="pp-roll"><table class="pp-t pp-s pf-t"><thead><tr class="g"><th></th><th></th><th class="c" colspan="3">Suggested prices ${why}</th></tr><tr><th scope="col">${all}</th><th scope="col">Fits</th><th class="c" scope="col">Low</th><th class="c" scope="col">Medium</th><th class="c" scope="col">High</th></tr></thead><tbody>${rows}</tbody></table></div>`;
    body.querySelectorAll('[data-part]').forEach(i => i.indeterminate = true);
    document.querySelectorAll('.pf-save').forEach(b => b.disabled = !changed().length);
    document.querySelectorAll('.pa-pl').forEach(p => p.classList.toggle('on', !!p.querySelector('select').value));
  }
  const every = n => small.matches ? n : 'All'; // a phone has no room for the label beside it
  const opt = (some, first, on) => `<option value="">${first}</option>` + some.map(([v, t]) => `<option value="${esc(v)}"${String(v) === String(on) ? ' selected' : ''}>${esc(t)}</option>`).join('');
  const subs = () => { const c = D.cats.find(c => c.n === $('pfCat').value); $('pfSub').innerHTML = opt((c ? c.subs : [...new Set(D.cats.flatMap(c => c.subs))]).map(s => [s, s]), every('Subcategory'), D.sub); D.sub = ''; };
  $('pfCat').innerHTML = opt(D.cats.map(c => [c.n, c.n]), every('Category'), D.cat); subs();
  $('pfBrand').innerHTML = opt(D.brands.map(b => [b.id, b.n]), every('Brand'), D.brand); $('pfModel').innerHTML = opt(D.models.map(m => [m.id, m.n]), every('Model'), D.model); $('pfModel').disabled = !D.brand;
  let leaving = false; const leave = () => leaving || !changed().length || confirm('Leave without saving your ticks?');
  const go = p => { if (!leave()) { $('pfBrand').value = D.brand || ''; $('pfModel').value = D.model || ''; return; } leaving = true; const u = new URL(boot.base, location.href); for (const [k, v] of Object.entries({cat: $('pfCat').value, sub: $('pfSub').value, ...p})) if (v) u.searchParams.set(k, v); location.href = u; };
  $('pfCat').onchange = () => { subs(); draw(); }; $('pfSub').onchange = draw; $('pfQ').oninput = draw;
  $('pfBrand').onchange = e => go({brand: e.target.value}); $('pfModel').onchange = e => go({brand: D.brand, model: e.target.value});
  body.addEventListener('change', e => { const t = e.target; if (t.id === 'pfAll') shown.forEach(r => now.set(r.k, t.checked)); else if (t.dataset.k) now.set(t.dataset.k, t.checked); else return; const id = t.id, k = t.dataset.k; draw(); const f = id ? $(id) : [...body.querySelectorAll('[data-k]')].find(i => i.dataset.k === k); if (f) f.focus(); });
  document.addEventListener('click', e => { const b = e.target.closest('[data-act=why]'); if (b) window.RaPriceSearch.why(b, {search: D.search, checked: D.checked, tab: 'Accessories', post: boot.search, csrf: boot.csrf}); });
  addEventListener('beforeunload', e => { if (!leaving && changed().length) e.preventDefault(); });
  let t; const say = m => { $('ppSay').textContent = m; clearTimeout(t); t = setTimeout(() => $('ppSay').textContent = '', 6000); };
  document.querySelectorAll('.pf-save').forEach(b => b.onclick = async () => {
    const c = changed(); document.querySelectorAll('.pf-save').forEach(x => x.disabled = true);
    try {
      const r = await fetch(boot.base, {method: 'POST', credentials: 'same-origin', headers: {'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': boot.csrf}, body: JSON.stringify({on: c.filter(r => now.get(r.k)).map(r => r.k), off: c.filter(r => !now.get(r.k)).map(r => r.k), brand: D.brand || null, model: D.model || null})}), j = await r.json().catch(() => ({}));
      if (!r.ok) throw Error(r.status === 419 ? 'You were signed out. Refresh the page.' : (j.errors && Object.values(j.errors).flat()[0]) || 'That did not save. Try again.');
      leaving = true; location.href = boot.back;
    } catch (x) { say(x instanceof TypeError ? 'No connection. Nothing was saved, try again.' : x.message); document.querySelectorAll('.pf-save').forEach(x => x.disabled = false); }
  });
  small.addEventListener('change', draw); draw();
})();
