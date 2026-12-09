(() => {
    // Sound alerts. Each event has a stable id and is played at most once per browser, however many tabs are open:
    // tabs share one cursor and one "played" list, and take turns through a lock. Visual alerts are separate and unchanged.
    const root = document.querySelector('[data-ra-sound]');
    if (!root) return;
    const feedUrl = root.dataset.raSound, aud = root.dataset.audience, every = Math.max(10, +root.dataset.poll || 20) * 1000;
    const key = s => 'ra-sound:' + aud + ':' + s;
    const store = {
        get(k, d) { try { const v = localStorage.getItem(key(k)); return v === null ? d : JSON.parse(v); } catch { return d; } },
        set(k, v) { try { localStorage.setItem(key(k), JSON.stringify(v)); } catch {} },
    };
    const Ctx = window.AudioContext || window.webkitAudioContext;
    const GAIN = {low: 0.02, medium: 0.045, high: 0.09};
    const TONES = {order: [660, 880], alert: [880, 660, 880], soft: [520]};
    let ctx, volume = 'medium', timer, busy = false;

    function browserOn() {
        if (store.get('browser', null) !== null) return store.get('browser', false) === true;
        try { return localStorage.getItem('ra-order-sound:' + aud) === 'on'; } catch { return false; } // earlier website-order switch
    }
    async function unlock() {
        if (!Ctx) return false;
        try { ctx ??= new Ctx(); if (ctx.state === 'suspended') await ctx.resume(); return ctx.state === 'running'; } catch { return false; }
    }
    function play(tone, vol) {
        if (!ctx || ctx.state !== 'running') return false;
        try {
            const notes = TONES[tone] || TONES.soft, start = ctx.currentTime, g = GAIN[vol || volume] || GAIN.medium;
            notes.forEach((hz, i) => {
                const osc = ctx.createOscillator(), amp = ctx.createGain(), t = start + i * 0.14;
                osc.frequency.value = hz;
                amp.gain.setValueAtTime(g, t);
                amp.gain.exponentialRampToValueAtTime(0.001, t + 0.13);
                osc.connect(amp).connect(ctx.destination);
                osc.onended = () => { osc.disconnect(); amp.disconnect(); };
                osc.start(t); osc.stop(t + 0.14);
            });
            return true;
        } catch { return false; }
    }
    function status() {
        document.querySelectorAll('[data-ra-sound-status]').forEach(el => {
            el.textContent = !Ctx ? 'This browser cannot play sounds. On-screen alerts still work.'
                : browserOn() ? (ctx?.state === 'running' ? 'Sound is on in this browser.' : 'Sound is on in this browser. It starts after your first click or key press on the page.')
                : 'Sound is off in this browser. Press Enable sound to hear alerts here.';
        });
        document.querySelectorAll('[data-ra-sound-enable]').forEach(b => { b.textContent = browserOn() ? 'Turn sound off in this browser' : 'Enable sound'; b.setAttribute('aria-pressed', String(browserOn())); });
    }
    window.raSound = {
        async test(tone, vol) { const ok = await unlock(); const played = ok && play(tone || 'order', vol); status(); return played; },
        async toggle() { const on = !browserOn(); store.set('browser', on); if (on) await unlock(); status(); return on; },
        status,
    };
    async function poll() {
        clearTimeout(timer);
        if (document.hidden || busy) return;
        busy = true;
        const run = async () => {
            const cursor = store.get('cursor', null);
            const qs = new URLSearchParams();
            if (cursor) Object.entries(cursor).forEach(([k, v]) => qs.set('after[' + k + ']', v));
            const res = await fetch(feedUrl + (qs.toString() ? '?' + qs : ''), {credentials: 'same-origin', cache: 'no-store', headers: {Accept: 'application/json'}});
            if ([401, 403, 404].includes(res.status)) return 'stop';
            if (!res.ok) return;
            const data = await res.json();
            volume = data.volume || 'medium';
            store.set('cursor', data.cursor);
            const played = new Set(store.get('played', []));
            let tone = null;
            for (const e of data.events || []) {
                if (played.has(e.id)) continue;
                played.add(e.id);
                if (e.sound && !tone) tone = e.tone; // one chime per check, however many events arrived
            }
            store.set('played', [...played].slice(-300));
            if (tone && !data.muted && browserOn()) play(tone);
        };
        let outcome;
        try { outcome = navigator.locks ? await navigator.locks.request(key('lock'), run) : await run(); } catch {}
        busy = false;
        if (outcome !== 'stop') timer = setTimeout(poll, every);
    }
    document.addEventListener('click', e => {
        const t = e.target.closest('[data-ra-sound-test],[data-ra-sound-enable]');
        if (!t) return;
        e.preventDefault();
        if (t.hasAttribute('data-ra-sound-enable')) void window.raSound.toggle();
        else void window.raSound.test(t.dataset.raSoundTest, document.querySelector('[name=volume]:checked')?.value);
    });
    ['pointerdown', 'keydown'].forEach(ev => document.addEventListener(ev, () => { if (browserOn()) void unlock().then(status); }));
    document.addEventListener('visibilitychange', () => { if (!document.hidden) void poll(); else clearTimeout(timer); });
    window.addEventListener('storage', ev => { if (ev.key === key('browser')) status(); });
    status();
    void poll();
})();
