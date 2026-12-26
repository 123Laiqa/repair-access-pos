/* Manage device types, brands and models. What is ticked and the order are kept with one Save; a name or a picture saves in its own box. */
(() => {
  const boot = JSON.parse(document.getElementById('pmData').textContent), D = boot.data, $ = i => document.getElementById(i), body = $('pmBody'), dlg = $('pmDlg'), K = D.kind;
  const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));
  const svg = (d, w = 16) => `<svg width="${w}" height="${w}" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">${d}</svg>`;
  const I = {pen: svg('<path d="M2.5 13.5 3 10.7 10.8 3l2.2 2.2L5.3 13Z"/>'), x: svg('<path d="m4 4 8 8M12 4l-8 8"/>'), top: svg('<path d="M3 2.5h10M8 13.500V6M4.8 9 8 5.8 11.2 9"/>', 17), grip: '<svg width="12" height="20" viewBox="0 0 12 20" fill="currentColor" aria-hidden="true"><circle cx="3" cy="4" r="1.6"/><circle cx="9" cy="4" r="1.6"/><circle cx="3" cy="10" r="1.6"/><circle cx="9" cy="10" r="1.6"/><circle cx="3" cy="16" r="1.6"/><circle cx="9" cy="16" r="1.6"/></svg>'};
  const one = {types: 'device type', brands: 'brand', models: 'model'}[K];
  let dirty = false, moved = 'same', timer = 0;

  const say = t => { const s = $('ppSay'); s.textContent = t; s.classList.add('on'); clearTimeout(timer); timer = setTimeout(() => s.classList.remove('on'), 5000); };
  async function send(url, fields) {
    const f = new FormData(); f.append('_token', boot.csrf);
    for (const [k, v] of Object.entries(fields)) if (Array.isArray(v)) v.forEach(x => f.append(k + '[]', x)); else if (v != null) f.append(k, v);
    let r; try { r = await fetch(url, {method: 'POST', headers: {Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest'}, body: f}); } catch { throw Error('No connection. Nothing was saved.'); }
    const j = await r.json().catch(() => null);
    if (!r.ok) throw Error(r.status === 419 ? 'This page was open for too long. Refresh it and try again.' : (j && j.errors && Object.values(j.errors)[0][0]) || (j && r.status < 500 && j.message) || 'That could not be saved. Please try again.');
    return j || {};
  }

  // ---- our own drawings, five for each device type or brand
  const BG = ['#e8f3ff', '#e7f6ee', '#fff4de', '#fdeee5', '#f0ecfb'], INK = ['#1b6fb8', '#1d7a5b', '#8a5310', '#a04a34', '#5b4a9a'];
  const n = '#17324d', g = '#8cc0fb';
  const draw = {
    phone: c => `<rect x="-30" y="-60" width="60" height="120" rx="13" fill="${n}"/><rect x="-24" y="-54" width="48" height="108" rx="8" fill="${c}"/><rect x="-9" y="-50" width="18" height="5" rx="2.5" fill="${n}"/>`,
    tablet: c => `<rect x="-48" y="-60" width="96" height="120" rx="12" fill="${n}"/><rect x="-40" y="-52" width="80" height="104" rx="6" fill="${c}"/>`,
    laptop: c => `<rect x="-52" y="-46" width="104" height="72" rx="8" fill="${n}"/><rect x="-45" y="-39" width="90" height="58" rx="4" fill="${c}"/><rect x="-70" y="30" width="140" height="12" rx="6" fill="${n}"/>`,
    watch: c => `<rect x="-19" y="-64" width="38" height="128" rx="9" fill="#e5b567"/><rect x="-31" y="-33" width="62" height="66" rx="17" fill="${n}"/><rect x="-23" y="-25" width="46" height="50" rx="11" fill="${c}"/>`,
    console: c => `<rect x="-66" y="-31" width="132" height="62" rx="26" fill="${n}"/><rect x="-32" y="-22" width="64" height="44" rx="5" fill="${c}"/><circle cx="-49" cy="-5" r="8" fill="#fff"/><circle cx="49" cy="-5" r="8" fill="#ffd98a"/>`,
    camera: c => `<rect x="-26" y="-46" width="52" height="20" rx="7" fill="${n}"/><rect x="-62" y="-34" width="124" height="80" rx="14" fill="${n}"/><circle cy="6" r="29" fill="#fff"/><circle cy="6" r="22" fill="${c}"/><circle cx="46" cy="-20" r="5" fill="#ffd98a"/>`,
    earbuds: c => `<rect x="-46" y="-4" width="92" height="56" rx="20" fill="${n}"/><rect x="-38" y="4" width="76" height="16" rx="8" fill="${c}"/><g fill="${n}"><circle cx="-22" cy="-42" r="13"/><rect x="-27" y="-42" width="10" height="30" rx="5"/><circle cx="22" cy="-42" r="13"/><rect x="17" y="-42" width="10" height="30" rx="5"/></g>`,
    reader: c => `<rect x="-42" y="-60" width="84" height="120" rx="10" fill="${n}"/><rect x="-34" y="-52" width="68" height="92" rx="4" fill="#fff"/><path d="M-24-38h48M-24-24h48M-24-10h48M-24 4h30" stroke="${c}" stroke-width="5" stroke-linecap="round"/>`,
    desktop: c => `<rect x="-64" y="-54" width="128" height="82" rx="9" fill="${n}"/><rect x="-56" y="-46" width="112" height="66" rx="4" fill="${c}"/><path d="M-10 28h20v18h-20z" fill="${n}"/><rect x="-32" y="44" width="64" height="9" rx="4.5" fill="${n}"/>`,
    '': c => `<rect x="-46" y="-46" width="92" height="92" rx="22" fill="${n}"/><rect x="-36" y="-36" width="72" height="72" rx="14" fill="${c}"/>`,
  };
  const tool = '<path d="M-10-28 4-4-6 6 6 30" fill="none" stroke="#fff" stroke-width="4.5" stroke-linecap="round" stroke-linejoin="round"/><g transform="translate(74 14) rotate(20)"><rect x="-5" y="-8" width="10" height="52" rx="5" fill="#f0b26a"/><rect x="-3.5" y="-36" width="7" height="30" rx="3" fill="#17324d"/></g>';
  const hue = s => [...s.toUpperCase()].reduce((a, c) => a + c.charCodeAt(0), 0) % 5;
  function art(t, i) {
    const f = draw[t.art] || draw[''], letter = esc((t.n.trim()[0] || '?').toUpperCase()), word = esc(t.n.trim().slice(0, 14));
    const text = (s, size, c) => `<text y="${size * .35}" text-anchor="middle" font-family="Arial,Helvetica,sans-serif" font-weight="700" font-size="${size}" fill="${c}">${s}</text>`;
    const inside = K === 'brands' ? [text(letter, 130, INK[0]), text(word, Math.min(64, 420 / word.length), INK[1]), `<circle r="70" fill="${INK[2]}"/>` + text(letter, 84, '#fff'), `<rect x="-70" y="-70" width="140" height="140" rx="34" fill="#fff"/>` + text(letter, 92, INK[3]), text(word, Math.min(54, 380 / word.length), INK[4])][i]
      : [f(g), `<g transform="translate(-38 -4) rotate(-10)">${f(g)}</g><g transform="translate(40 6) rotate(9)">${f('#f2cfb6')}</g>`, `<g transform="translate(-14)">${f('#6faaf0')}${tool}</g>`, `<circle r="86" fill="#f6d3bd"/><g transform="scale(.9)">${f(g)}</g>`, `<g transform="scale(1.1)">${f('#c9d5e6')}</g>`][i];
    return `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 400 260" width="800" height="520" preserveAspectRatio="xMidYMid slice"><rect width="400" height="260" fill="${BG[i]}"/><g transform="translate(200 130)">${inside}</g></svg>`;
  }
  const plain = t => `<svg viewBox="-80 -70 160 140" aria-hidden="true">${(draw[t.art] || draw[''])(g)}</svg>`;
  const letter = (t, s) => { const i = hue(t.n); return `<span class="pm-let${s ? ' s' : ''}" style="background:${BG[i]};color:${INK[i]}">${esc((t.n.trim()[0] || '?').toUpperCase())}</span>`; };
  const anyPic = t => t.pic.all || t.pic.repairs || t.pic.buy || t.pic.sell || '';
  const face = (t, s) => anyPic(t) ? `<img src="${esc(anyPic(t))}" alt="" loading="lazy">` : K === 'types' ? plain(t) : letter(t, s);
  const toFile = s => new Promise((ok, no) => {
    const i = new Image(); i.onerror = () => no(Error('That picture could not be made. Try another one.'));
    i.onload = () => { const c = document.createElement('canvas'); c.width = 800; c.height = 520; c.getContext('2d').drawImage(i, 0, 0, 800, 520); c.toBlob(b => b ? ok(new File([b], 'picture.png', {type: 'image/png'})) : no(Error('That picture could not be made. Try another one.')), 'image/png'); };
    i.src = 'data:image/svg+xml;charset=utf-8,' + encodeURIComponent(s);
  });

  // ---- one picture at a time, with arrows, or the shop's own
  function carousel(t, now, asIs) {
    const slides = [...(now ? [{url: now}] : asIs ? [{keep: true}] : []), ...[0, 1, 2, 3, 4].map(i => ({i}))]; let at = 0;
    const el = document.createElement('div');
    const paint = () => {
      const s = slides[at];
      el.innerHTML = `<div class="pm-car">${s.url ? `<img src="${esc(s.url)}" alt="Your picture">` : s.keep ? face({...t, pic: {}}) : art(t, s.i)}<button type="button" style="left:14px" aria-label="Picture before">&lsaquo;</button><button type="button" style="right:14px" aria-label="Next picture">&rsaquo;</button></div><div class="pm-dots">${slides.map((x, i) => `<i class="${i === at ? 'on' : ''}"></i>`).join('')}<label>Upload my own<input type="file" accept="image/png,image/jpeg,image/webp"></label></div>`;
      const [a, b] = el.querySelectorAll('button'); const go = d => { at = (at + d + slides.length) % slides.length; paint(); };
      a.onclick = () => { go(-1); el.querySelector('button').focus(); }; b.onclick = () => { go(1); el.querySelectorAll('button')[1].focus(); };
      const car = el.firstChild; let x0 = null; car.onpointerdown = e => x0 = e.clientX; car.onpointerup = e => { if (x0 != null && Math.abs(e.clientX - x0) > 40) go(e.clientX < x0 ? 1 : -1); x0 = null; };
      el.querySelector('input').onchange = e => { const f = e.target.files[0]; if (!f) return; if (f.size > 3072 * 1024) return say('Use a picture under 3 MB.'); if (slides[0].file) slides.shift(); slides.unshift({url: URL.createObjectURL(f), file: f}); at = 0; paint(); };
    };
    paint();
    return {el, paint, changed: () => !slides[at].keep && !(slides[at].url && !slides[at].file), file: () => slides[at].file ? Promise.resolve(slides[at].file) : slides[at].url ? Promise.resolve(null) : toFile(art(t, slides[at].i))};
  }
  const show = html => { dlg.innerHTML = `<button type="button" class="pp-x" aria-label="Close">${I.x}</button>` + html; dlg.querySelector('.pp-x').onclick = () => dlg.close(); if (!dlg.open) dlg.showModal(); };
  const working = async (b, f) => { b.disabled = true; try { await f(); } catch (e) { say(e.message); b.disabled = false; } };
  const url = (k, x = {}) => boot.base + '/' + k + '?' + new URLSearchParams(Object.fromEntries(Object.entries({tab: D.tab, type: D.type, ...x}).filter(([, v]) => v)));
  const leave = (to) => { if (dirty && !confirm('Leave without saving?')) return false; dirty = false; location.href = to; return true; };

  // ---- add new
  function addTile() {
    dlg.className = 'pm-w';
    const all = K === 'types' ? D.types : D.brands, offer = all.filter(x => !x.id), t = {n: '', art: '', pic: {}};
    show(`<div class="pm-pick"><div><h2>Add a ${one}</h2><label for="pmName">Name</label><input id="pmName" type="text" maxlength="100" autocomplete="off"><label>Picture</label><div id="pmCar"></div><button type="button" class="pp-go" id="pmAdd" style="width:100%">Add</button></div><div><h3>${K === 'types' ? 'Not added yet' : 'Our brands'}</h3>${K === 'brands' ? '<input id="pmFind" type="search" placeholder="Search" aria-label="Search our brands">' : ''}<div class="opts" id="pmOpts"></div></div></div>`);
    let car; const name = $('pmName');
    const pics = () => { t.n = name.value || '?'; const o = offer.find(x => x.n.toLowerCase() === name.value.trim().toLowerCase()); t.art = o ? o.art : kindOf(name.value); if (car) car.paint(); else { car = carousel(t); $('pmCar').append(car.el); } };
    const opts = q => { $('pmOpts').innerHTML = offer.filter(x => !q || x.n.toLowerCase().includes(q)).map(x => `<button type="button" class="opt" aria-pressed="${x.n === name.value}" data-n="${esc(x.n)}">${K === 'types' ? plain(x) : letter(x, true)}${esc(x.n)}</button>`).join('') || `<p class="pp-none" style="margin:14px 0">${q ? 'Not in our list. Type the name on the left to create your own.' : 'You have them all. Type a name to create your own.'}</p>`; };
    pics(); opts(''); name.focus();
    name.oninput = () => { pics(); opts($('pmFind') ? $('pmFind').value.trim().toLowerCase() : ''); };
    if ($('pmFind')) $('pmFind').oninput = e => opts(e.target.value.trim().toLowerCase());
    $('pmOpts').onclick = e => { const b = e.target.closest('.opt'); if (!b) return; name.value = b.dataset.n; name.oninput(); };
    $('pmAdd').onclick = e => working(e.target, async () => {
      if (!name.value.trim()) { name.focus(); throw Error('Type a name first.'); }
      const f = await car.file(), {id} = await send(boot.base + '/' + K + '/add', {name: name.value, type: K === 'brands' ? D.type : null});
      if (f) await send(`${boot.base}/${K}/${id}/picture`, {use: 'all', picture: f});
      dirty = false; location.href = K === 'types' ? url('brands', {type: id}) : url('models', {brand: id});
    });
  }
  const kindOf = s => { s = s.toLowerCase(); for (const [k, r] of [['camera', /camera/], ['earbuds', /earbud|headphone|airpod/], ['reader', /reader|kindle/], ['desktop', /desktop|imac/], ['watch', /watch/], ['tablet', /tablet|ipad/], ['laptop', /laptop|macbook|computer/], ['console', /console|playstation|xbox|nintendo/], ['phone', /phone|mobile/]]) if (r.test(s)) return k; return ''; };

  // ---- a name and its picture
  function editTile(t) {
    dlg.className = '';
    const uses = {repairs: 'Repairs', buy: 'Buy', sell: 'Sell'}; let use = 'all', same = !(t.pic.repairs || t.pic.buy || t.pic.sell), car;
    if (!same) use = D.tab;
    const draw1 = () => {
      const now = t.pic[use] || t.pic.all || '', typed = $('pmName') ? $('pmName').value : t.n;
      show(`<h2>${esc(t.n)}</h2><label for="pmName">Name</label><input id="pmName" type="text" maxlength="100" value="${esc(typed)}"><label class="pm-same"><input type="checkbox" id="pmSame"${same ? ' checked' : ''}> Same picture for Repairs, Buy and Sell</label>${same ? '' : `<nav class="pp-seg" style="margin-bottom:10px" aria-label="Picture for">${Object.entries(uses).map(([k, v]) => `<a href="#" data-u="${k}"${k === use ? ' aria-current="true"' : ''}>${v}</a>`).join('')}</nav>`}<div id="pmCar"></div><button type="button" class="pp-go" id="pmDone" style="width:100%">Save</button>${now ? '<button type="button" class="pm-link" id="pmNone" style="display:block;margin:10px auto 0">Take this picture away</button>' : ''}`);
      car = carousel(t, now, true); $('pmCar').append(car.el);
      $('pmSame').onchange = e => { same = e.target.checked; use = same ? 'all' : D.tab; draw1(); };
      dlg.querySelectorAll('[data-u]').forEach(a => a.onclick = e => { e.preventDefault(); use = a.dataset.u; draw1(); });
      if ($('pmNone')) $('pmNone').onclick = e => working(e.target, async () => { t.pic = (await send(`${boot.base}/${K}/${t.id}/picture`, {use: t.pic[use] ? use : 'all'})).pic; dlg.close(); tiles(); });
      $('pmDone').onclick = e => working(e.target, async () => {
        const name = $('pmName').value.trim();
        if (!name) throw Error('Type a name first.');
        if (name !== t.n) { await send(K === 'types' ? boot.typeSave : boot.brandSave, {id: t.id, name, device_type_id: K === 'brands' ? D.type : null}); t.n = name; }
        if (car.changed()) { const f = await car.file(); if (f) t.pic = (await send(`${boot.base}/${K}/${t.id}/picture`, {use, picture: f})).pic; }
        dlg.close(); tiles();
      });
    };
    draw1();
  }

  // ---- tiles
  function tiles() {
    const all = K === 'types' ? D.types : D.brands;
    body.innerHTML = `<div class="pm-grid ${K}">${all.map((t, i) => `<label class="pm-tile${t.on ? ' on' : ''}"><input type="checkbox" data-i="${i}"${t.on ? ' checked' : ''} aria-label="Show ${esc(t.n)}">${t.id ? `<button type="button" class="pm-pen" data-pen="${i}" aria-label="Change ${esc(t.n)}">${I.pen}</button>` : ''}<span class="pic">${face(t)}</span><b>${esc(t.n)}</b></label>`).join('')}<button type="button" class="pm-tile pm-new" id="pmNew"><i>+</i>Add new</button></div>`;
  }

  // ---- models
  const rowsOf = () => D.rows;
  let find = '';
  function models() {
    const rows = rowsOf(), on = rows.filter(r => r.on).length, shown = rows.filter(r => !find || r.n.toLowerCase().includes(find));
    body.innerHTML = `<div class="pm-two"><nav class="pm-side" aria-label="Brands">${D.brands.map(b => `<a href="${esc(url('models', {brand: b.id}))}"${b.id === D.brand ? ' aria-current="true"' : ''}>${anyPic(b) ? `<img src="${esc(anyPic(b))}" alt="">` : letter(b, true)}<span>${esc(b.n)}</span><em>${b.id === D.brand ? on : b.count}</em></a>`).join('')}<a href="${esc(url('brands'))}" style="color:#1162c0"><span>Manage brands</span></a></nav>
      <div class="pm-list"><div class="pm-head"><label><input type="checkbox" id="pmAll"${on === rows.length && on ? ' checked' : ''}> Select all</label><p>${on} of ${rows.length}, for Repairs, Buy and Sell<small>Buy: customers buy from you. Sell: customers sell to you.</small></p><input type="search" id="pmQ" placeholder="Search models" aria-label="Search models" value="${esc(find)}"></div>
      <div class="pm-row h"><button type="button" class="pm-link" id="pmFresh" style="grid-column:1/5;text-align:left;font-size:14px"${moved === 'own' || moved === 'same' && D.moved ? '' : ' disabled'}>Newest first</button><span>Launched</span><span></span><span>Position</span><span></span></div>
      <div id="pmRows">${shown.map(r => { const i = rows.indexOf(r); return `<div class="pm-row${r.on ? '' : ' off'}${r.new ? ' new' : ''}" data-id="${esc(r.id)}"><button type="button" class="pm-grip" tabindex="-1" aria-hidden="true">${I.grip}</button><input type="checkbox" data-on${r.on ? ' checked' : ''} aria-label="Show ${esc(r.n)}"><span class="th">${r.pic ? `<img src="${esc(r.pic)}" alt="" loading="lazy">` : plain(D.types.find(t => t.id === D.type) || {art: ''})}</span><span class="nm">${esc(r.n)}${r.new ? '<span class="a">Just added</span>' : r.on && r.none ? '<span class="p">No repair price yet</span>' : ''}<small class="${r.new ? '' : r.on && r.none ? 'p' : 'y1'}">${r.new ? (r.y ? r.y + ', just added' : 'Just added') : r.on && r.none ? 'No repair price yet' : r.y || ''}</small></span><span class="y">${r.y || ''}</span>${i ? `<button type="button" class="pm-top" data-top aria-label="Move ${esc(r.n)} to the top">${I.top}Move to top</button>` : '<span></span>'}<input class="no" type="text" inputmode="numeric" maxlength="4" value="${i + 1}" aria-label="Position of ${esc(r.n)}">${r.own ? `<button type="button" class="pm-pen" data-edit aria-label="Change ${esc(r.n)}">${I.pen}</button>` : '<span></span>'}</div>`; }).join('') || '<p style="padding:20px 24px;margin:0" class="pp-none">' + (find ? 'No model with that name.' : 'No models yet. Add the first one below.') + '</p>'}</div>
      <div class="pm-foot"><button type="button" class="pm-link" id="pmNew">+ Add a model</button></div></div></div>`;
    const a = $('pmAll'); a.indeterminate = on > 0 && on < rows.length;
  }
  function move(id, to) {
    const rows = D.rows, from = rows.findIndex(r => r.id === id); to = Math.max(0, Math.min(rows.length - 1, to));
    if (from < 0 || from === to) return models();
    rows.splice(to, 0, rows.splice(from, 1)[0]); moved = 'own'; dirty = true; models();
  }
  function modelBox(r) {
    dlg.className = '';
    show(`<h2>${r ? esc(r.n) : 'Add a model'}</h2><label for="pmName">Name</label><input id="pmName" type="text" maxlength="150" value="${r ? esc(r.n) : ''}"><label for="pmYear">The year it came out</label><input id="pmYear" type="text" inputmode="numeric" maxlength="4" value="${r && r.y || ''}" placeholder="Like 2025"><p class="pp-none" style="margin:6px 0 14px;font-size:14px">${r ? '' : 'It goes in beside the phones from that year.'}</p>${r ? '<label for="pmPic">Picture</label><input id="pmPic" type="file" accept="image/png,image/jpeg,image/webp">' : ''}<button type="button" class="pp-go" id="pmDone" style="width:100%;margin-top:18px">${r ? 'Save' : 'Add'}</button>`);
    $('pmName').focus();
    $('pmDone').onclick = e => working(e.target, async () => {
      const name = $('pmName').value.trim(), year = $('pmYear').value.trim();
      if (!name) throw Error('Type a name first.');
      if (year && !/^20\d\d$/.test(year)) throw Error('Type the year with four numbers, like 2025.');
      if (dirty) await keep();
      if (!r) await send(boot.base + '/models/add', {name, brand: D.brand, year});
      else {
        if (name !== r.n) await send(boot.modelSave, {id: r.id, model: name, device_type_id: D.type, device_brand_id: D.brand});
        if (year !== String(r.y || '')) await send(boot.base + '/models/' + r.id + '/year', {year});
        const f = $('pmPic').files[0]; if (f) { if (f.size > 3072 * 1024) throw Error('Use a picture under 3 MB.'); await send(boot.photo + '/' + r.id, {image: f}); }
      }
      dirty = false; location.reload();
    });
  }
  const keep = () => send(boot.base + '/models', {brand: D.brand, on: D.rows.filter(r => r.on).map(r => r.id).join(), order: moved === 'own' ? D.rows.map(r => r.id).join() : '', moved});

  // ---- what people touch
  body.addEventListener('click', e => {
    const p = e.target.closest('[data-pen]'); if (p) { e.preventDefault(); return editTile((K === 'types' ? D.types : D.brands)[p.dataset.pen]); }
    if (e.target.closest('#pmNew')) return K === 'models' ? modelBox(null) : addTile();
    if (K !== 'models') return;
    const row = e.target.closest('.pm-row[data-id]'), a = e.target.closest('.pm-side a');
    if (a && dirty) { e.preventDefault(); return leave(a.href); }
    if (e.target.closest('#pmFresh')) { moved = 'newest'; dirty = true; return save(true); }
    if (row && e.target.closest('[data-top]')) return move(row.dataset.id, 0);
    if (row && e.target.closest('[data-edit]')) return modelBox(D.rows.find(r => r.id === row.dataset.id));
  });
  body.addEventListener('change', e => {
    const t = e.target; if (t.id === 'pmQ') return;
    if (K !== 'models') { if (t.dataset.i == null) return; (K === 'types' ? D.types : D.brands)[t.dataset.i].on = t.checked; t.closest('.pm-tile').classList.toggle('on', t.checked); dirty = true; return; }
    if (t.id === 'pmAll') { D.rows.forEach(r => { if (!find || r.n.toLowerCase().includes(find)) r.on = t.checked; }); dirty = true; return models(); }
    const id = t.closest('.pm-row').dataset.id;
    if (t.matches('[data-on]')) { D.rows.find(r => r.id === id).on = t.checked; dirty = true; const y = scrollY; models(); scrollTo(0, y); const b = body.querySelector(`[data-id="${CSS.escape(id)}"] [data-on]`); if (b) b.focus({preventScroll: true}); return; }
    if (t.matches('.no')) { const v = parseInt(t.value, 10); if (!v || v < 1) { models(); return say('Type a number, like 1 for the top.'); } move(id, v - 1); }
  });
  body.addEventListener('input', e => { if (e.target.id !== 'pmQ') return; find = e.target.value.trim().toLowerCase(); models(); const q = $('pmQ'); q.focus(); q.setSelectionRange(q.value.length, q.value.length); });
  body.addEventListener('keydown', e => { if (e.key === 'Enter' && e.target.matches('.no')) e.target.blur(); });
  // Drag by the dots, with a mouse or a finger.
  body.addEventListener('pointerdown', e => {
    const h = e.target.closest('.pm-grip'); if (!h) return; e.preventDefault();
    const row = h.closest('.pm-row'), id = row.dataset.id; let over = null; row.classList.add('drag');
    const mv = ev => { const el = document.elementFromPoint(ev.clientX, ev.clientY), r = el && el.closest('.pm-row[data-id]'); if (over) over.classList.remove('over'); over = r && r !== row ? r : null; if (over) over.classList.add('over'); if (ev.clientY < 90) scrollBy(0, -14); else if (ev.clientY > innerHeight - 90) scrollBy(0, 14); };
    const up = () => { removeEventListener('pointermove', mv); removeEventListener('pointerup', up); removeEventListener('pointercancel', up); row.classList.remove('drag'); if (!over) return; const from = D.rows.findIndex(r => r.id === id), to = D.rows.findIndex(r => r.id === over.dataset.id); move(id, from < to ? to - 1 : to); };
    addEventListener('pointermove', mv); addEventListener('pointerup', up); addEventListener('pointercancel', up);
  });
  async function save(stay) {
    const b = $('pmSave'); b.disabled = true;
    try {
      if (K === 'models') await keep();
      else { const all = K === 'types' ? D.types : D.brands; await send(boot.base + '/' + K, {type: D.type, on: all.filter(x => x.on && x.id).map(x => x.id), names: all.filter(x => x.on && !x.id).map(x => x.n)}); }
      dirty = false; if (stay === true) return location.reload(); location.href = document.querySelector('.pp-back').href;
    } catch (e) { say(e.message); b.disabled = false; }
  }
  $('pmSave').onclick = save;
  document.querySelector('.pp-back').onclick = e => { if (dirty) { e.preventDefault(); leave(e.currentTarget.href); } };
  addEventListener('beforeunload', e => { if (dirty) e.preventDefault(); });
  dlg.addEventListener('click', e => { if (e.target === dlg) dlg.close(); });

  const T = $('pmType'), B = $('pmBrand');
  if (T) { T.innerHTML = D.types.filter(t => t.id && (t.on || t.id === D.type)).map(t => `<option value="${t.id}"${t.id === D.type ? ' selected' : ''}>${esc(t.n)}</option>`).join(''); T.onchange = () => { if (!leave(url(K, {type: T.value}))) T.value = D.type; }; }
  if (B) { B.innerHTML = D.brands.map(b => `<option value="${b.id}"${b.id === D.brand ? ' selected' : ''}>${esc(b.n)}</option>`).join('') + '<option value="all">Manage brands</option>'; B.onchange = () => { if (!leave(B.value === 'all' ? url('brands') : url('models', {brand: B.value}))) B.value = D.brand; }; }
  K === 'models' ? models() : tiles();
  // The box opens once: refreshing the page after adding must not open it again.
  if (D.add) { const u = new URL(location.href); u.searchParams.delete('add'); history.replaceState(null, '', u); }
  if (D.add) K === 'models' ? modelBox(null) : addTile();
})();
