{{-- Posts a form as JSON to its action and reports the result in its [data-status] element. data-idempotent adds a fresh key per attempt that is reused on retry until the form changes. --}}
<script>
window.raJsonForm = window.raJsonForm || function (form, onDone) {
  const status = form.querySelector('[data-status]');
  const say = (t, bad) => { if (status) { status.textContent = t; status.classList.toggle('error-text', !!bad); } };
  let key = null;
  form.addEventListener('input', () => { key = null; });
  form.addEventListener('submit', async (e) => {
    e.preventDefault();
    const body = {};
    new FormData(form).forEach((v, k) => {
      if (k === '_token') return;
      if (k.endsWith('[]')) { const n = k.slice(0, -2); (body[n] = body[n] || []).push(v); return; }
      if (v !== '') body[k] = v;
    });
    if (form.hasAttribute('data-idempotent')) { key = key || crypto.randomUUID(); body.idempotency_key = key; }
    const btn = form.querySelector('button[type=submit]'); if (btn) btn.disabled = true;
    say('Saving…');
    try {
      const r = await fetch(form.action, { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json',
        'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content || form.querySelector('input[name=_token]')?.value || '' }, body: JSON.stringify(body) });
      const j = await r.json().catch(() => ({}));
      if (!r.ok) { say(j.message && !j.errors ? j.message : (Object.values(j.errors || {})[0]?.[0] || j.message || 'That did not work. Try again.'), true); return; }
      say('Saved.'); key = null;
      if (onDone) onDone(j, form);
    } catch (err) { say('Could not reach the server. Your entry is kept; try again.', true); }
    finally { if (btn) btn.disabled = false; }
  });
};
</script>
