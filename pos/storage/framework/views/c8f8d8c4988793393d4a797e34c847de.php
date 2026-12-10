(() => {
    const link = document.querySelector('[data-order-alerts]');
    if (!link) return;
    const count = link.querySelector('[data-order-count]');
    const button = document.querySelector('[data-order-sound]');
    const soundKey = 'ra-order-sound:' + link.dataset.audience;
    const Audio = window.AudioContext || window.webkitAudioContext;
    // With sound alerts on, the shared sound script plays this chime instead (no button here, so no double chime).
    let enabled = false;
    if (button) try { enabled = localStorage.getItem(soundKey) === 'on'; } catch {}
    let context;
    let highest = null;
    let stopped = false;
    let activeRequest;
    let away = false;
    let offline = window.navigator?.onLine === false;
    let timer;

    function showPreference() {
        button.setAttribute('aria-pressed', String(enabled));
        button.textContent = enabled ? 'Website order sound on' : 'Website order sound off';
    }
    async function unlock() {
        if (!Audio) return;
        try {
            context ??= new Audio();
            if (context.state === 'suspended') await context.resume();
        } catch { /* Visual alerts still work when browser audio is unavailable. */ }
    }
    function chime() {
        if (!enabled || context?.state !== 'running' || !document.hasFocus()) return;
        try {
            const tone = context.createOscillator();
            const volume = context.createGain();
            const now = context.currentTime;
            tone.frequency.value = 660;
            volume.gain.setValueAtTime(0.045, now);
            volume.gain.exponentialRampToValueAtTime(0.001, now + 0.16);
            tone.connect(volume).connect(context.destination);
            tone.onended = () => { tone.disconnect(); volume.disconnect(); };
            tone.start(now);
            tone.stop(now + 0.17);
        } catch {}
    }
    if (Audio && button) {
        showPreference();
        button.addEventListener('click', () => {
            enabled = !enabled;
            try { localStorage.setItem(soundKey, enabled ? 'on' : 'off'); } catch {}
            if (enabled) void unlock();
            showPreference();
        });
        window.addEventListener('storage', event => {
            if (event.key !== null && event.key !== soundKey) return;
            enabled = event.key === soundKey && event.newValue === 'on';
            showPreference();
        });
        document.addEventListener('pointerdown', () => { if (enabled) void unlock(); });
        document.addEventListener('keydown', () => { if (enabled) void unlock(); });
    }
    function hide() {
        link.hidden = true;
        if (button) button.hidden = true;
    }
    async function refresh() {
        clearTimeout(timer);
        if (document.hidden || stopped || away || offline || activeRequest) return;
        const request = new AbortController();
        activeRequest = request;
        const timeout = window.setTimeout(() => request.abort(), 10000);
        try {
            const response = await fetch(link.dataset.orderAlerts, {
                credentials: 'same-origin', cache: 'no-store', redirect: 'error',
                headers: {Accept: 'application/json', 'X-Order-Alert-Audience': link.dataset.audience},
                signal: request.signal
            });
            if (activeRequest !== request) return;
            if ([401,403,409].includes(response.status)) stopped = true;
            if (!response.ok) throw Error();
            const {unread, latest} = await response.json();
            if (activeRequest !== request) return;
            if (![unread, latest].every(n => Number.isSafeInteger(n) && n >= 0)) throw Error();
            if (highest !== null && latest > highest && !document.hidden) chime();
            highest = Math.max(highest ?? 0, latest);
            if (count.textContent !== String(unread)) count.textContent = String(unread);
            link.setAttribute('aria-label', unread + ' unread website orders');
            link.hidden = false;
            if (button) button.hidden = !Audio;
        } catch { if (activeRequest === request) hide(); }
        finally {
            window.clearTimeout(timeout);
            if (activeRequest === request) {
                activeRequest = undefined;
                if (!stopped && !document.hidden && !away) timer = setTimeout(refresh, 20000);
            }
        }
    }
    document.addEventListener('visibilitychange', () => {
        if (document.hidden) clearTimeout(timer);
        else void refresh();
    });
    function pause() {
        clearTimeout(timer);
        activeRequest?.abort();
        activeRequest = undefined;
        hide();
    }
    window.addEventListener('offline', () => {
        offline = true;
        pause();
    });
    window.addEventListener('online', () => {
        offline = false;
        void refresh();
    });
    window.addEventListener('pagehide', () => {
        away = true;
        pause();
    });
    window.addEventListener('pageshow', event => {
        if (!event.persisted) return;
        away = false;
        offline = window.navigator?.onLine === false;
        void refresh();
    });
    void refresh();
})();
<?php /**PATH /home/user/repair-access-pos/pos/resources/views/ra/website-order-alert-script.blade.php ENDPATH**/ ?>