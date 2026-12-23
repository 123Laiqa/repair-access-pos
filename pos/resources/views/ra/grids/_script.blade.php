<div class="pg-msg" id="pgMsg" role="status"></div>
<script>
(function () {
  const url = @json($cellUrl), token = @json(csrf_token());
  const words = @json(\App\Support\RaSimpler::on()); // say Saving and Saved in words, not only in colour
  const msg = document.getElementById('pgMsg');
  const say = (t) => { msg.textContent = t; msg.style.display = 'block'; clearTimeout(say.t); say.t = setTimeout(() => msg.style.display = 'none', 3500); };
  async function save(el) {
    const v = el.value.trim();
    if (v === el.dataset.was) return;
    if (v === '') { el.value = el.dataset.was; return; }
    el.classList.remove('saved', 'bad'); el.classList.add('saving'); el.removeAttribute('aria-invalid'); if (words) say('Saving…');
    const body = {value: v};
    for (const [k, val] of Object.entries(el.dataset)) if (k.startsWith('p') && k.length > 1) body[k.slice(1).replace(/[A-Z]/g, c => '_' + c.toLowerCase()).replace(/^_/, '')] = val;
    try {
      const res = await fetch(url, {method: 'POST', headers: {'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': token}, body: JSON.stringify(body)});
      const j = await res.json().catch(() => ({}));
      el.classList.remove('saving');
      if (res.ok && j.ok) { el.value = j.display; el.dataset.was = j.display; el.classList.add('saved'); if (words) say('Saved: ' + (el.getAttribute('aria-label') || 'price') + (j.display === '' ? ', no price' : ' ' + (typeof mode !== 'undefined' && mode === 'stock' ? '' : '£') + j.display)); setTimeout(() => el.classList.remove('saved'), 1200); }
      else { el.classList.add('bad'); el.setAttribute('aria-invalid', 'true'); say(j.message || 'Not saved. Check the value and try again.'); }
    } catch (e) { el.classList.remove('saving'); el.classList.add('bad'); el.setAttribute('aria-invalid', 'true'); say('Not saved: no connection.'); }
  }
  document.querySelectorAll('.pg-cell').forEach(el => {
    el.addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); save(el); } if (e.key === 'Escape') { el.value = el.dataset.was; el.classList.remove('bad'); el.removeAttribute('aria-invalid'); el.blur(); } });
    el.addEventListener('blur', () => save(el));
  });
})();
</script>
