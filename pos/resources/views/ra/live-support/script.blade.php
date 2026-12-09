(() => {
    // Q-SUP-2 phase 1: sends a masked, read-only copy of this POS page. Typed values are never sent.
    const bar = document.querySelector('[data-ra-ls]');
    if (!bar || !window.fetch) return;
    const url = bar.dataset.frameUrl, token = bar.dataset.token, hidden = bar.dataset.hidden === '1';
    const text = bar.querySelector('[data-ra-ls-text]');
    let last = '', lastSent = 0, stopped = false, busy = false;
    const path = () => location.pathname + location.search;
    const MASK = '••••';

    function snapshot() {
        const src = document.querySelector('.app') || document.body;
        const clone = src.cloneNode(true);
        const fields = 'input,textarea,select,[contenteditable]';
        const a = src.querySelectorAll(fields), b = clone.querySelectorAll(fields);
        a.forEach((o, i) => {
            const c = b[i];
            if (!c) return;
            if (o.isContentEditable && o.tagName !== 'INPUT' && o.tagName !== 'TEXTAREA') { c.textContent = o.textContent.trim() ? MASK : ''; return; }
            if (o.tagName === 'TEXTAREA') { c.textContent = o.value ? MASK : ''; return; }
            if (o.tagName === 'SELECT') { [...c.options].forEach((opt, j) => opt.toggleAttribute('selected', j === o.selectedIndex)); return; }
            const t = (o.type || 'text').toLowerCase();
            if (t === 'checkbox' || t === 'radio') { c.toggleAttribute('checked', o.checked); return; }
            if (t === 'hidden' || t === 'password' || t === 'file') { c.remove(); return; }
            if (o.value) c.setAttribute('value', MASK); else c.removeAttribute('value');
        });
        clone.querySelectorAll('[data-ra-ls],[data-ra-sensitive],script,noscript,iframe,object,embed,template,style,link,dialog:not([open])').forEach(n => n.remove());
        return clone.outerHTML;
    }
    const css = () => [...document.querySelectorAll('style')].filter(s => !bar.contains(s)).map(s => s.textContent).join('\n');

    function stop(message) {
        stopped = true;
        bar.classList.remove('live', 'waiting');
        text.textContent = message;
        bar.querySelector('form')?.remove();
    }

    async function send(body, keepalive) {
        const res = await fetch(url, { method: 'POST', keepalive: !!keepalive, credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': token },
            body: JSON.stringify(body) });
        if (!res.ok) throw new Error(res.status);
        return res.json();
    }

    async function tick() {
        if (stopped || busy || document.visibilityState === 'hidden') return;
        busy = true;
        try {
            let body = { path: path() };
            if (!hidden) {
                const html = snapshot();
                if (html !== last || Date.now() - lastSent > 60000) body = { path: path(), title: document.title, html, css: css() };
                else if (Date.now() - lastSent > 15000) body = { path: path(), same: true };
                else { busy = false; return; }
                last = html;
            } else if (Date.now() - lastSent < 15000) { busy = false; return; }
            const out = await send(body);
            lastSent = Date.now();
            if (out.state === 'ended') return stop('Live help has ended. Soft Access support can no longer see your POS.');
            if (out.state === 'live' && !bar.classList.contains('live')) {
                bar.classList.remove('waiting'); bar.classList.add('live');
                text.textContent = (out.viewer ? out.viewer + ' from Soft Access' : 'Soft Access support') + ' can see this POS page (view only).' + (hidden ? ' This page is hidden from support.' : '');
            }
        } catch (e) { /* try again on the next tick */ }
        busy = false;
    }

    tick();
    setInterval(tick, 2000);
    // Leaving the page clears the copy at once; a non-POS page never sends one, and the session ends shortly after.
    addEventListener('pagehide', () => { if (!stopped) send({ away: true }, true).catch(() => {}); });
})();
