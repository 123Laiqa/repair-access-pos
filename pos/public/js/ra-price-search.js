/* The question mark by "Suggested prices", and "My own price search" behind it. Used by every tab of the Prices page. */
window.RaPriceSearch = (() => {
  const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));
  const svg = (d, w = 16) => `<svg width="${w}" height="${w}" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">${d}</svg>`;
  const X = svg('<path d="m4 4 8 8M12 4l-8 8"/>', 14), PLUS = svg('<path d="M8 3v10M3 8h10"/>'), TICK = svg('<path d="m3 8.500 3.200 3L13 4.500"/>', 14), NEXT = svg('<path d="m6 3.500 4.500 4.500L6 12.500"/>', 14), BACK = svg('<path d="M10 3.500 5.500 8l4.500 4.500"/>', 18), STAR = svg('<path d="M8 2.200 9.600 6.400 13.800 8 9.600 9.600 8 13.800 6.400 9.600 2.200 8 6.400 6.400Z"/>', 18);
  let tip = null;
  const gone = () => { if (tip) { tip.remove(); tip = null; } };
  addEventListener('scroll', gone, true); addEventListener('keydown', e => e.key === 'Escape' && gone());
  document.addEventListener('click', e => { if (tip && !tip.contains(e.target) && !e.target.closest('[data-act=why]')) gone(); });

  /** o: {search, checked, tab: 'Repairs', post: address, csrf, owner: may change it} */
  function why(b, o) {
    if (tip && tip.isConnected) return gone();
    const s = o.search || {}, words = s.shown ? `Suggested prices from the websites you chose. <b>Checked every ${esc(s.shown)}.</b>${s.last ? `<br>Last checked ${esc(s.last)}.` : ''}` : `Suggested prices from Repair Access, based on our own UK market research. <b>Updated every 3 weeks.</b>${o.checked ? `<br>Last checked ${esc(o.checked)}.` : ''}`;
    tip = document.createElement('div'); tip.className = 'pp-tip'; tip.setAttribute('role', 'dialog'); tip.setAttribute('aria-label', 'About suggested prices');
    tip.innerHTML = words + (s.can ? `<button type="button" class="pp-own">Set my own price search ${NEXT}</button>` : '');
    (b.closest('dialog') || document.querySelector('.pp')).append(tip);
    const r = b.getBoundingClientRect(), h = tip.offsetHeight; tip.style.left = Math.max(10, Math.min(r.left - 120, innerWidth - tip.offsetWidth - 10)) + 'px'; tip.style.top = (r.top - h - 10 > 10 ? r.top - h - 10 : r.bottom + 10) + 'px';
    const go = tip.querySelector('.pp-own'); if (go) { go.onclick = () => { const d = b.closest('dialog'); gone(); if (d) d.close(); open(o); }; go.focus(); }
  }

  function open(o) {
    const s = o.search, dlg = document.createElement('dialog'); dlg.className = 'pq'; dlg.setAttribute('aria-label', 'My own price search'); document.querySelector('.pp').append(dlg);
    let sites = s.sites.map(x => ({...x})), adding = !sites.some(x => x.ok), typed = '', every = s.every, fill = s.fill, eva = null, busy = false, done = null;
    const seg = (name, some, now) => `<div class="pp-seg pq-seg" role="radiogroup" aria-label="${name === 'every' ? 'How often' : 'When I have the prices'}">${some.map(([v, t, small]) => `<label><input type="radio" name="${name}" value="${v}"${v === now ? ' checked' : ''}><span>${t}</span><span class="sm">${small}</span></label>`).join('')}</div>`;
    function draw(focus) {
      const ok = sites.some(x => x.ok);
      dlg.innerHTML = `<div class="pq-h"><button type="button" class="pq-b" data-q="close" aria-label="Back to prices">${BACK}</button><h2>My own price search</h2></div><button type="button" class="pp-x" data-q="close" aria-label="Close">${X}</button>` + (done ? `<div class="pq-e yes">${STAR}<p><b>Eva</b>${esc(done)}</p></div><div class="pq-f"><button type="button" class="pp-go" data-q="close">Done</button></div>` : `
        <p class="pp-none">For ${esc(o.tab)}. Give Eva a website, like a local shop.</p><p class="pp-err" role="alert"></p>
        ${sites.map((x, i) => `<div class="pq-s"><span>${esc(x.n)}</span>${x.ok ? `<b>${TICK}Eva can use it</b>` : '<b class="no">Eva can’t use it</b>'}<button type="button" data-q="rm" data-i="${i}" aria-label="Remove ${esc(x.n)}">${X}</button></div>`).join('')}
        ${adding ? `<form><label for="pqW">Website</label><input class="in" id="pqW" maxlength="300" inputmode="url" autocapitalize="off" autocomplete="off" spellcheck="false" placeholder="localshop.co.uk" value="${esc(typed)}"></form>` : sites.length < s.most ? `<button type="button" class="pp-text pq-a" data-q="add"><span class="pp-plus" style="width:28px;height:28px">${PLUS}</span>Add another website</button>` : `<p class="pp-none">That is the most: ${s.most} websites.</p>`}
        <div aria-live="polite">${eva ? `<div class="pq-e ${eva.ok ? 'yes' : 'no'}">${STAR}<p><b>Eva</b>${esc(eva.say)}</p></div>` : ''}</div>
        ${adding ? '' : seg('every', [['week', 'Every week', 'Week'], ['month', 'Every month', 'Month'], ['quarter', 'Every 3 months', '3 months']], every) + '<p class="pq-l">When I have the prices</p>' + seg('fill', [['0', 'Let me choose', 'Let me choose'], ['1', 'Fill in the average for me', 'Fill in average']], fill ? '1' : '0') + `<p class="pp-none">New prices wait until you press Go live.</p>`}
        <div class="pq-f">${adding ? `<button type="button" class="pp-go" data-q="ask">Check this website</button>${ok ? '<button type="button" class="pp-text" data-q="back">Back</button>' : ''}` : `<button type="button" class="pp-go" data-q="start">${s.on ? 'Save' : 'Start'}</button>`}${s.on && !adding ? '<button type="button" class="pp-text" data-q="stop">Use Repair Access prices instead</button>' : ''}</div>`);
      if (busy) dlg.querySelectorAll('.pq-f button').forEach(b => b.disabled = true);
      if (focus) { const w = dlg.querySelector('#pqW'); if (w) w.focus(); }
    }
    async function send(path, data) {
      let r; try { r = await fetch(o.post + path, {method: 'POST', credentials: 'same-origin', headers: {'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': o.csrf}, body: JSON.stringify(data)}); } catch (e) { throw Error('No connection. Try again.'); }
      const j = await r.json().catch(() => ({}));
      if (!r.ok) throw Error(r.status === 419 ? 'You were signed out. Refresh the page.' : r.status === 429 ? 'Eva is checking a lot at once. Wait a minute, then try again.' : (j.errors && Object.values(j.errors).flat()[0]) || 'That did not work. Try again.');
      return j;
    }
    const wrong = t => { dlg.querySelector('.pp-err').textContent = t; };
    async function ask() {
      typed = dlg.querySelector('#pqW').value.trim(); if (!typed) { wrong('Type a website first.'); return dlg.querySelector('#pqW').focus(); }
      busy = true; eva = {ok: true, say: 'I’m reading this website’s rules…'}; draw();
      try {
        const j = await send('/ask', {website: typed}); eva = j;
        if (j.ok) { sites = sites.filter(x => x.n !== j.host).concat({n: j.host, ok: true}); typed = ''; adding = false; }
      } catch (x) { eva = null; busy = false; draw(); return wrong(x.message); }
      busy = false; draw(!eva.ok);
    }
    const act = {
      close: () => dlg.close(), ask, back() { adding = false; eva = null; draw(); }, add() { adding = true; eva = null; draw(true); },
      rm(b) { sites.splice(+b.dataset.i, 1); eva = null; if (!sites.some(x => x.ok)) adding = true; draw(); },
      async start(b) { b.disabled = true; try { const j = await send('', {sites: sites.filter(x => x.ok).map(x => x.n), every, fill}); Object.assign(s, j); done = j.reads ? 'I have started. The prices appear here when I have read the websites.' : 'Saved. My price checks are not switched on for shops yet, so you still see Repair Access prices for now.'; draw(); } catch (x) { b.disabled = false; wrong(x.message); } },
      async stop(b) { b.disabled = true; try { await send('/stop', {}); location.reload(); } catch (x) { b.disabled = false; wrong(x.message); } },
    };
    dlg.addEventListener('click', e => { if (e.target === dlg) return dlg.close(); const b = e.target.closest('[data-q]'); if (b && !busy) act[b.dataset.q](b); });
    dlg.addEventListener('submit', e => { e.preventDefault(); if (!busy) ask(); });
    dlg.addEventListener('change', e => { if (e.target.name === 'every') every = e.target.value; if (e.target.name === 'fill') fill = e.target.value === '1'; });
    dlg.addEventListener('close', () => { dlg.remove(); if (done && s.shown) location.reload(); });
    draw(); dlg.showModal(); const w = dlg.querySelector('#pqW'); if (w) w.focus();
  }
  return {why, open};
})();
