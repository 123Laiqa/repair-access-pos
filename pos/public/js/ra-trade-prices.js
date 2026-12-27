/* Trade prices, for traders: each price saves when you leave its box. */
(() => {
  const root = document.getElementById('pt'); if (!root) return;
  const boot = JSON.parse(document.getElementById('ptData').textContent), dlg = document.getElementById('ptDlg'), sayBox = document.getElementById('ptSay');
  const money = p => p == null ? '' : '£' + (p % 100 ? (p / 100).toLocaleString('en-GB', {minimumFractionDigits: 2}) : (p / 100).toLocaleString('en-GB'));
  let sayT; const say = t => { sayBox.textContent = t; clearTimeout(sayT); sayT = setTimeout(() => sayBox.textContent = '', 6000); };
  async function send(path, data) {
    let r; try { r = await fetch(boot.base + '/' + path, {method: 'POST', credentials: 'same-origin', headers: {'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': boot.csrf}, body: JSON.stringify(data)}); } catch { throw Error('No connection. Nothing was saved. Try again.'); }
    const j = await r.json().catch(() => ({}));
    if (!r.ok) throw Error(r.status === 419 ? 'You were signed out. Refresh the page.' : r.status === 429 ? 'That was a lot at once. Wait a minute, then go on.' : (j.errors && Object.values(j.errors).flat()[0]) || j.message || 'It was not saved. Try again.');
    return j;
  }
  document.getElementById('ptPick').addEventListener('change', e => {
    const f = e.currentTarget, after = {type: ['brand', 'model'], brand: ['model']}[e.target.name] || [];
    after.forEach(n => f.elements[n].value = ''); f.submit();
  });
  root.addEventListener('focusin', e => { if (e.target.matches('input.p')) { e.target.dataset.was = e.target.value; e.target.select(); } });
  root.addEventListener('keydown', e => { if (e.key === 'Enter' && e.target.matches('input.p')) { e.preventDefault(); e.target.blur(); } });
  root.addEventListener('focusout', async e => {
    const i = e.target; if (!i.matches('input.p') || i.readOnly) return; const v = i.value.trim(), b = i.closest('.pb'), p = i.closest('[data-p]').dataset.p;
    if (v === i.dataset.was) return;
    try {
      const j = await send('cell', {product: +p, column: i.dataset.c, value: v});
      // The table and the phone's cards show the same price.
      root.querySelectorAll(`[data-p="${p}"] input[data-c="${i.dataset.c}"]`).forEach(x => { if (x === document.activeElement) return; x.value = money(j.own); x.placeholder = j.now ? money(j.now) : 'No price'; });
      i.dataset.was = i.value; b.classList.remove('bad'); b.classList.add('ok'); setTimeout(() => b.classList.remove('ok'), 1500);
    } catch (x) { b.classList.add('bad'); i.dataset.was = null; say(x.message); }
  });
  const open = html => { dlg.innerHTML = '<button type="button" class="pp-x" data-act="shut" aria-label="Close">✕</button>'; dlg.append(html); dlg.showModal(); const f = dlg.querySelector('input:not([type=hidden])'); if (f) f.focus(); };
  const from = id => document.getElementById(id).content.cloneNode(true);
  let picked = false; dlg.addEventListener('close', () => { if (picked) location.reload(); });
  root.addEventListener('click', e => {
    const b = e.target.closest('[data-act]'); if (!b) return; const a = b.dataset.act;
    if (a === 'shut') dlg.close();
    else if (a === 'part') open(from('ptPart'));
    else if (a === 'level') open(from('ptLevel'));
    else if (a === 'shops') open(from('ptShops'));
    else if (a === 'name') {
      const r = b.closest('[data-p]'), t = document.createElement('template');
      t.innerHTML = '<h2>Change the name</h2><form data-to="name"><input type="hidden" name="product"><label>Name<input class="in" name="part" maxlength="60" required></label><button class="pp-go">Save</button></form>';
      open(t.content); dlg.querySelector('[name=product]').value = r.dataset.p; const n = dlg.querySelector('[name=part]'); n.value = r.dataset.n; n.select();
    }
  });
  dlg.addEventListener('submit', async e => {
    e.preventDefault(); const f = e.target, go = f.querySelector('.pp-go'); go.disabled = true;
    try {
      const d = Object.fromEntries(new FormData(f)); for (const k of ['model', 'product', 'app']) if (k in d) d[k] = +d[k];
      await send(f.dataset.to, d); location.reload();
    } catch (x) { go.disabled = false; let m = f.querySelector('.err'); if (!m) { m = document.createElement('p'); m.className = 'err'; m.setAttribute('role', 'alert'); m.style.cssText = 'color:#a32020;font-weight:600;margin:0 0 12px'; go.before(m); } m.textContent = x.message; }
  });
  dlg.addEventListener('change', async e => {
    const s = e.target; if (!s.dataset.shop || !s.value) return; s.disabled = true;
    try { await send('pick', {shop: +s.dataset.shop, level: +s.value}); picked = true; s.style.borderColor = '#12805a'; } catch (x) { say(x.message); }
    s.disabled = false;
  });
})();
