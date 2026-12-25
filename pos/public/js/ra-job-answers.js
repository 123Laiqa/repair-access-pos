/* Eva's reminders to staff, and "How did they find us?" while booking a repair */
(() => {
const box = document.getElementById('mk-remind-box');
if (box) {
  const speak = () => { // once, on the second reminder, by the computer's own voice
    const r = box.querySelector('[data-say].mk-remind'); if (!r || !window.speechSynthesis) return;
    const go = () => { const u = new SpeechSynthesisUtterance(r.dataset.say); u.lang = 'en-GB'; speechSynthesis.speak(u); };
    if (navigator.userActivation && !navigator.userActivation.hasBeenActive) addEventListener('pointerdown', go, {once: true}); else go();
  };
  if (!document.hidden) speak();
  box.addEventListener('click', e => { const b = e.target.closest('button[data-say]'); if (!b) return; const f = b.form; f.elements.say.value = b.dataset.say; f.elements.repair.value = b.dataset.repair || ''; });
  box.addEventListener('submit', async e => {
    const f = e.target; if (!f.matches('.mk-ask form')) return; e.preventDefault();
    const d = new FormData(f), b = e.submitter; if (b && b.name) d.set(b.name, b.value);
    const all = box.querySelectorAll('button'), err = box.querySelector('.mk-rerr'); all.forEach(x => x.disabled = true);
    try {
      const r = await fetch(f.action, {method: 'POST', credentials: 'same-origin', headers: {Accept: 'application/json'}, body: d}), j = await r.json().catch(() => ({}));
      if (!r.ok) throw new Error(r.status === 419 ? 'Your sign-in has run out. Refresh the page and try again.' : Object.values(j.errors || {}).flat()[0] || 'That could not be saved. Try again.');
      box.innerHTML = j.html;
    } catch (x) { all.forEach(q => q.disabled = false); err.textContent = x instanceof TypeError ? 'No connection. Try again.' : x.message; err.hidden = false; }
  });
}
const q = document.getElementById('mk-q');
if (q) {
  const f = q.closest('form'), by = q.querySelector('[name=found_by]'), to = q.querySelector('[name=found_contact]'), find = q.querySelector('.mk-qfind'), done = q.querySelector('.mk-qdone'), ones = [...q.querySelectorAll('.mk-qone')];
  const gone = new Set(), here = o => { const b = f.querySelector('[name=branch_id]:checked'); return !gone.has(o) && (!o.dataset.branch || !b || o.dataset.branch === b.value); };
  const draw = () => {
    const next = ones.find(here), yes = to.value !== ''; ones.forEach(o => o.hidden = yes || o !== next); find.hidden = yes || !!next; done.hidden = !yes;
    q.querySelectorAll('[data-found]').forEach(b => b.setAttribute('aria-pressed', String(b.dataset.found === by.value)));
    q.classList.toggle('mk-ok', yes || by.value !== ''); q.removeAttribute('aria-invalid'); f.dispatchEvent(new Event('mk-answer'));
  };
  q.addEventListener('click', e => {
    const b = e.target.closest('button'); if (!b) return;
    if (b.dataset.found) { by.value = b.dataset.found; to.value = ''; }
    else if (b.dataset.q === 'no') gone.add(b.closest('.mk-qone'));
    else if (b.dataset.q === 'yes') { to.value = b.closest('.mk-qone').dataset.contact; by.value = ''; done.replaceChildren('Matched. The job counts as from that call or message. ', Object.assign(document.createElement('button'), {type: 'button', className: 'mk-soft', textContent: 'Change'})); }
    else { to.value = ''; }
    draw();
  });
  f.addEventListener('change', e => { if (e.target.name === 'branch_id') { to.value = ''; draw(); } });
  draw();
}
})();
