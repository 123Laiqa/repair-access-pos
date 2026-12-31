{{-- Find a page in AI view: the same list and word matching as "Find a page" in Classic view, so people only see what they may open.
     On the chat page a result opens beside the chat, like the menu buttons. --}}
<div class="ap-find" id="ap-find" role="search">
<label for="ap-find-q">Find a page or feature</label>
<input id="ap-find-q" type="search" placeholder="Find a page or feature" autocomplete="off" maxlength="80" aria-controls="ap-find-list" data-src="{{ route('ra.find_pages', [], false) }}" data-in="{{ $chat ? '' : route('ra.agent', [], false) }}">
<p id="ap-find-say" role="status"></p><div id="ap-find-list" hidden></div></div>
@include('ra.partials.find_script')
<script>
(() => {
    const box = document.getElementById('ap-find'), input = document.getElementById('ap-find-q'), list = document.getElementById('ap-find-list'), say = document.getElementById('ap-find-say'), find = window.RaFind;
    let ready = false, asked = false, failed = false, picked = -1;
    const load = () => {
        if (asked) return; asked = true; failed = false;
        fetch(input.dataset.src, {headers: {Accept: 'application/json'}, credentials: 'same-origin'}).then(r => r.ok ? r.json() : Promise.reject())
            .then(j => { find.setTerms(j.terms); find.items = j.items; ready = true; show(); }).catch(() => { asked = false; failed = true; show(); });
    };
    // Away from the chat, a POS page opens in AI view beside a new chat.
    const address = url => { const u = new URL(url, location.href), a = u.pathname + u.search + u.hash; return input.dataset.in && u.origin === location.origin && /^\/(pos|account|support)(\/|$)/.test(u.pathname) && !u.pathname.startsWith(input.dataset.in) ? input.dataset.in + '?page=' + encodeURIComponent(a) : url; };
    const mark = n => { const all = [...list.children]; if (!all.length) return; picked = (n + all.length) % all.length; all.forEach((a, i) => a.classList.toggle('on', i === picked)); all[picked].scrollIntoView({block: 'nearest'}); };
    function show() {
        const q = input.value.trim(), r = q && ready ? find.search(q) : {items: [], word: null}, n = r.items.length;
        box.classList.toggle('on', q !== ''); list.hidden = !n; picked = -1;
        list.replaceChildren(...r.items.map(i => { const a = document.createElement('a'), s = document.createElement('small'); a.href = address(i.url); a.textContent = i.label; s.textContent = i.where + (i.state ? ' · ' + i.state : ''); a.append(s); return a; }));
        say.textContent = !q ? '' : failed ? 'The list could not be loaded. Type again to retry.' : !ready ? 'Looking…' : n ? (r.word ? 'Showing "' + r.word + '": ' : '') + n + (n === 1 ? ' result' : ' results') : 'Nothing found. Try another word.';
    }
    const clear = () => { input.value = ''; show(); };
    input.addEventListener('focus', load);
    input.addEventListener('input', () => { load(); show(); });
    input.addEventListener('keydown', e => {
        if (e.key === 'ArrowDown') { e.preventDefault(); mark(picked + 1); }
        else if (e.key === 'ArrowUp') { e.preventDefault(); mark(picked - 1); }
        else if (e.key === 'Enter' && !e.isComposing && list.children.length) { e.preventDefault(); list.children[Math.max(picked, 0)].click(); }
        else if (e.key === 'Escape' && input.value) { e.preventDefault(); e.stopPropagation(); clear(); }
    });
    // Once a result is opened the menu comes back.
    list.addEventListener('click', e => { if (e.target.closest('a') && !(e.ctrlKey || e.metaKey || e.shiftKey)) setTimeout(clear, 0); });
})();
</script>
