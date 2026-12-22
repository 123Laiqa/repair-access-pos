{{-- The word matching behind "Find a page", the Plugins search and the pages part of the top search. No AI and nothing sent anywhere. --}}
<script>
window.RaFind = (() => {
    const norm = s => String(s ?? '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().replace(/&/g, ' and ').replace(/[^\p{L}\p{N}]+/gu, ' ').trim();
    const one = w => w.length > 4 && w.endsWith('s') && !w.endsWith('ss') ? w.slice(0, -1) : w;
    const starts = (text, w) => (' ' + text).includes(' ' + w);
    // A related word must fit; one of three letters or fewer has to be a word of its own.
    const like = (text, x) => x.length > 3 ? starts(text, x) : (' ' + text + ' ').includes(' ' + x + ' ');
    // Words people type around the thing they want. They help the order but don't have to match.
    const SOFT = new Set('how do does i to the a an my our can where is are of in on it and for with find show me page pages setting settings set setup up change edit open view manage add new use turn everything related'.split(' '));
    let groups = [], items = [], vocab = null;
    const cache = new WeakMap();
    const text = i => { let t = cache.get(i); if (!t) cache.set(i, t = {label: norm(i.label), words: norm(i.words), where: norm(i.where)}); return t; };

    // Other words on the same line as w. A half-typed word counts from four letters.
    const related = raw => {
        const w = one(norm(raw)); if (w.length < 2) return [];
        const out = new Set();
        groups.forEach(g => { if (g.some(x => one(x) === w || (w.length >= 4 && x.startsWith(w) && !x.slice(w.length).includes(' ')))) g.forEach(x => out.add(one(x))); });
        out.delete(w); return [...out];
    };
    const score = (t, w, alt) => {
        if (starts(t.label, w)) return (' ' + t.label + ' ').includes(' ' + w + ' ') ? 14 : 11;
        if (starts(t.words, w)) return 6;
        if (w.length > 2 && t.label.includes(w)) return 6;
        if (starts(t.where, w)) return 5;
        if (alt.some(x => like(t.label, x))) return 4;
        return alt.some(x => like(t.words, x)) ? 1.5 : 0;
    };
    // Two- and three-word names ("card machine", "text message") are kept together.
    const units = q => {
        const phrases = groups.flat().filter(x => x.includes(' ')).sort((a, b) => b.length - a.length);
        const out = []; let rest = ' ' + q + ' ';
        for (const p of phrases) if (rest.includes(' ' + p + ' ')) { out.push(p); rest = rest.replace(' ' + p + ' ', ' '); }
        return out.concat(rest.trim().split(' ').filter(Boolean));
    };
    const run = (q, strict) => {
        let us = units(q).map(w => ({w: one(w), soft: SOFT.has(w)}));
        if (us.every(u => u.soft)) us.forEach(u => { u.soft = false; });
        us.forEach(u => { u.alt = related(u.w); });
        const must = us.filter(u => !u.soft);
        let rows = items.map((i, n) => {
            const t = text(i); let total = 0, hit = 0;
            us.forEach(u => {
                let s = score(t, u.w, u.alt);
                // A phrase also counts when all of its words are there apart.
                if (!s && u.w.includes(' ')) { const p = u.w.split(' ').map(x => score(t, one(x), [])); if (p.every(Boolean)) s = Math.min(...p); }
                if (u.soft) total += s ? 1 : 0; else if (s) { hit++; total += s; }
            });
            if (t.label === q) total += 40; else if (t.label.startsWith(q)) total += 12;
            return {i, n, hit, total};
        }).filter(r => r.hit);
        // With a good match by name, leave out pages that only mention a related word.
        const top = Math.max(0, ...rows.map(r => r.total / must.length));
        if (top >= 10) rows = rows.filter(r => r.total / must.length >= 2);
        const all = rows.filter(r => r.hit === must.length), use = all.length || strict ? all : rows;
        return use.sort((a, b) => b.hit - a.hit || b.total - a.total || a.n - b.n).map(r => r.i);
    };
    const near = (a, b, max) => {
        if (Math.abs(a.length - b.length) > max) return 9;
        let two = null, last = Array.from({length: b.length + 1}, (_, i) => i);
        for (let i = 1; i <= a.length; i++) {
            const row = [i];
            for (let j = 1; j <= b.length; j++) {
                row[j] = Math.min(last[j] + 1, row[j - 1] + 1, last[j - 1] + (a[i - 1] === b[j - 1] ? 0 : 1));
                if (two && i > 1 && j > 1 && a[i - 1] === b[j - 2] && a[i - 2] === b[j - 1]) row[j] = Math.min(row[j], two[j - 2] + 1);
            }
            two = last; last = row;
        }
        return last[b.length];
    };
    // A small typing slip: "gogle" shows "google".
    const fix = q => {
        vocab ??= [...new Set(items.flatMap(i => (text(i).label + ' ' + text(i).words).split(' ')).concat(groups.flat().flatMap(x => x.split(' '))))].filter(w => w.length > 3);
        let changed = false;
        const out = q.split(' ').map(w => {
            if (w.length < 4 || SOFT.has(w) || vocab.some(v => v.startsWith(one(w)))) return w;
            const max = w.length > 7 ? 2 : 1; let best = null, d = max + 1;
            for (const v of vocab) { const k = near(w, v, max); if (k < d) { d = k; best = v; } }
            if (best) changed = true; return best ?? w;
        }).join(' ');
        return changed ? out : null;
    };
    return {
        get items() { return items; }, set items(v) { items = v; vocab = null; },
        setTerms(t) { groups = (t || []).map(g => g.map(norm)); vocab = null; },
        related, like, load: null,
        // strict: every word must match as typed (the stock search, where "iphone" must not become "phone").
        search(q, strict = false) {
            q = norm(q); if (!q) return {items: [], word: null};
            const word = strict ? null : fix(q);
            const found = run(word ?? q, strict);
            return {items: found, word: found.length ? word : null};
        },
    };
})();
</script>
