<script>
(() => {
  // Search and tabs only show and hide cards. They come back as they were after a switch reloads the page.
  const q = document.getElementById('pl-q'), tabs = [...document.querySelectorAll('[data-pl-tab]')], key = 'ra-plugins';
  const asked = new URLSearchParams(location.search).get('tab'), find = (new URLSearchParams(location.search).get('find') || '').slice(0, 80);
  let tab = 'all', kept = null;
  try { kept = JSON.parse(sessionStorage.getItem(key)); sessionStorage.removeItem(key); } catch (_) {}
  const box = document.getElementById('pl-groups'), order = [...box.children].map(g => [g, [...g.querySelectorAll('[data-pl]')]]);
  // Best name match first; the same order as before when nothing is typed.
  const score = (c, words) => { const n = c.dataset.name; return words.length && words.every(w => n.includes(w)) ? (n.startsWith(words[0]) ? 2 : 1) : 0; };
  const rank = words => order.map(([g, cs], i) => { const s = cs.map((c, j) => [c, c.hidden ? -1 : score(c, words), j]).sort((a, b) => b[1] - a[1] || a[2] - b[2]);
    const grid = cs[0].parentElement; s.forEach(x => grid.appendChild(x[0])); return [g, s[0][1], i]; }).sort((a, b) => b[1] - a[1] || a[2] - b[2]).forEach(x => box.appendChild(x[0]));
  // Related words too, e.g. "card machine" words find Card terminals. An exact word is enough on its own.
  const has = (t, w) => t.includes(w) || (window.RaFind?.related(w) || []).some(x => window.RaFind.like(t, x));
  const apply = () => {
    const words = q.value.trim().toLowerCase().split(/\s+/).filter(Boolean); let any = false;
    document.querySelectorAll('[data-pl-group]').forEach(g => {
      let shown = false;
      g.querySelectorAll('[data-pl]').forEach(c => {
        const t = c.dataset.pl;
        // On "All features", a search also looks through apps and settings pages.
        const inTab = tab === 'all' ? t === 'feature' || t === 'paid' || t === 'assistant' || words.length > 0 : tab === 'apps' ? t === 'app' || t === 'assistant' : tab === 'pages' ? t === 'page' : c.dataset.tabs !== undefined ? c.dataset.tabs.split(' ').includes(tab) : t === 'feature' && c.dataset.status === tab;
        const show = inTab && words.every(w => has(c.dataset.text, w));
        c.hidden = !show; shown = shown || show;
      });
      g.hidden = !shown; any = any || shown;
    });
    rank(words);
    document.getElementById('pl-none').hidden = any;
    tabs.forEach(b => b.setAttribute('aria-pressed', b.dataset.plTab === tab ? 'true' : 'false'));
  };
  if (kept) { tab = kept.tab; q.value = kept.q; } else { if (tabs.some(b => b.dataset.plTab === asked)) tab = asked; if (find) q.value = find; }
  q.addEventListener('focus', () => window.RaFind?.load?.());
  document.addEventListener('ra-find-ready', apply);
  q.addEventListener('input', apply);
  tabs.forEach(b => b.addEventListener('click', () => { tab = b.dataset.plTab; apply(); }));
  document.querySelectorAll('.pl-switch').forEach(b => b.closest('form').addEventListener('submit', () => { try { sessionStorage.setItem(key, JSON.stringify({tab, q: q.value, y: window.scrollY})); } catch (_) {} }));
  apply();
  if (kept) window.scrollTo(0, kept.y);
})();
</script>
