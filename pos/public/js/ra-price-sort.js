/* Sort your accessories: what was found by name, and a question for each one the name does not explain. Nothing moves until the button. */
(() => {
  const boot = JSON.parse(document.getElementById('psData').textContent), D = boot.data, $ = i => document.getElementById(i);
  const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c])), icon = window.raAccessoryIcon;
  const next = '<svg width="14" height="14" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 3.500 4.500 4.500L6 12.500"/></svg>', tick = '<svg width="16" height="16" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m3 8.500 3.200 3L13 4.500"/></svg>';
  const items = n => n.toLocaleString('en-GB') + (n === 1 ? ' item' : ' items'), CABLES = 'Chargers and cables', answers = new Map(D.ask.map(x => [x.id, {c: x.cat || '', v: ''}])), goes = c => (D.cats.find(x => x.k === c) || {}).goes;
  const group = (n, opts) => opts ? `<optgroup label="${esc(n)}">${opts}</optgroup>` : '', opt = (v, n) => `<option value="${esc(v)}">${esc(n)}</option>`;
  const phones = () => { const by = new Map(); boot.models.forEach(m => by.set(m.b, (by.get(m.b) || '') + opt(m.id, m.n))); return [...by].map(([b, o]) => group(b, o)).join(''); };
  let all; // built once: a shop can have hundreds of models
  function boxes(f, x) {
    const same = x.ask === (f === 'cable' ? 'cable' : 'charger') ? x.box : [null, null], by = new Map();
    // What the name does say is not asked again.
    D.boxes[f].filter(b => (!same[0] || b.row === same[0]) && (!same[1] || b.col === same[1])).forEach(b => by.set(b.row, (by.get(b.row) || '') + opt(`${f}:${b.row}|${b.col}`, `${b.row}, ${b.n}`)));
    return [...by].map(([r, o]) => group((f === 'cable' ? '' : 'Plug charger ') + r, o)).join('');
  }
  function second(x) {
    const a = answers.get(x.id), g = goes(a.c); if (!a.c || g === 'any') return '';
    const ask = x.cat === a.c ? x.ask : '', first = g === 'model' ? 'Which phone?' : ask === 'cable' ? 'Which cable?' : ask === 'charger' ? 'Which charger?' : 'Which one?';
    const list = g === 'model' ? (all ??= phones()) : ask === 'charger' ? boxes('power', x) + (x.fixed ? '' : boxes('cable', x)) : boxes('cable', x) + (x.fixed ? '' : boxes('power', x));
    return `<select class="v no" data-v="${x.id}" aria-label="${first} ${esc(x.n)}"><option value="">${first}</option>${list}${g !== 'model' && !x.fixed ? group('Other chargers', opt('type:Wireless charger', 'Wireless charger') + opt('type:Car charger', 'Car charger')) : ''}</select>`;
  }
  const row = x => `<div class="ps-a${x.cat ? ' known' : ''}" data-i="${x.id}"><b>${esc(x.n)}</b><select class="c${x.cat ? '' : ' no'}" data-c="${x.id}" aria-label="Category for ${esc(x.n)}"${x.fixed ? ' disabled' : ''}><option value="">Choose</option>${D.cats.map(c => `<option value="${esc(c.k)}"${c.k === x.cat ? ' selected' : ''}>${esc(c.n)}</option>`).join('')}</select>${second(x)}</div>`;
  const ready = () => D.ask.filter(x => { const a = answers.get(x.id); return a.c && (goes(a.c) === 'any' || a.v); });
  function count() { const n = D.found + ready().length; $('psGo').disabled = !n; $('psGo').textContent = n ? 'Sort ' + items(n) : 'Sort'; }
  const found = D.found ? `<section class="pp-card"><div class="ps-h"><h2>Found by name</h2><span>${items(D.found)}</span></div>${D.groups.map(g => `<details class="ps-g"><summary>${icon(g.n, '')}<span>${esc(g.n)}</span>${g.items.length.toLocaleString('en-GB')} ${next}</summary><ul>${g.items.map(i => `<li>${esc(i)}</li>`).join('')}</ul></details>`).join('')}</section>` : '';
  const ask = D.ask.length ? `<section class="pp-card"><div class="ps-h"><h2>${D.ask.length === 1 ? 'Where does this one go?' : `Where do these ${D.ask.length.toLocaleString('en-GB')} go?`}</h2><span>You can leave ${D.ask.length === 1 ? 'it' : 'them'}</span></div>${D.ask.map(row).join('')}</section>` : '';
  $('psBody').innerHTML = found || ask ? `<div class="ps-two${found && ask ? '' : ' one'}">${found}<div>${ask}<ul class="ps-ok">${['Your prices stay the same.', 'Your website shows the same groups.', 'You can undo it.'].map(t => `<li>${tick}${t}</li>`).join('')}</ul></div></div>` : '<div class="pp-card" style="padding:30px 26px">Everything is sorted.</div>';
  if (!found && !ask) $('ps').classList.add('none'); count();
  $('psBody').addEventListener('change', e => {
    const {c, v} = e.target.dataset, x = D.ask.find(x => x.id === +(c || v)); if (!x) return; const a = answers.get(x.id);
    if (c) { a.c = e.target.value; a.v = ''; const r = e.target.closest('.ps-a'), old = r.querySelector('.v'); old && old.remove(); r.insertAdjacentHTML('beforeend', second(x)); } else a.v = e.target.value;
    e.target.classList.toggle('no', !e.target.value); count();
  });
  let t; const say = m => { $('ppSay').textContent = m; clearTimeout(t); t = setTimeout(() => $('ppSay').textContent = '', 8000); };
  $('psGo').onclick = async e => {
    e.target.disabled = true;
    try {
      const r = await fetch(boot.base + '/sort', {method: 'POST', credentials: 'same-origin', headers: {'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': boot.csrf}, body: JSON.stringify({mark: D.mark, answers: Object.fromEntries(ready().map(x => [x.id, answers.get(x.id)]))})});
      const j = await r.json().catch(() => ({})); if (!r.ok) throw Error(r.status === 419 ? 'You were signed out. Refresh the page.' : (j.errors && Object.values(j.errors).flat()[0]) || 'That did not work. Nothing was moved, try again.');
      location.href = boot.base;
    } catch (x) { e.target.disabled = false; say(x instanceof TypeError ? 'No connection. Refresh the page to see if it was sorted.' : x.message); }
  };
})();
