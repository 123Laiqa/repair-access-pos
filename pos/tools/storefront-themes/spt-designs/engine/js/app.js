/* SPT trade website preview — app shell, router and pages. */
(function () {
  const D = window.SPT_DATA;
  const API = window.SPT_API;
  const $ = (s, el = document) => el.querySelector(s);
  const $$ = (s, el = document) => [...el.querySelectorAll(s)];
  const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const gbp = (n) => '£' + Number(n).toFixed(2);
  const r2 = (n) => Math.round(Number(n) * 100) / 100;
  // Theme hooks: a theme can replace the header, the two home pages and the
  // footer. Every other page (listing, product, Quick Order, basket, checkout,
  // sign-in, apply, account) is shared, so all themes keep the same features.
  const T = window.SPT_THEME || {};
  const LIVE = window.SPT_LIVE || null;   // set on the test websites: real SPT catalogue, no mock accounts
  // REAL: on sptmanchester.co.uk itself, where SPT's backend accepts the browser (its CORS list), sign-in and
  // checkout use SPT's own website API and Stripe set-up, exactly as SPT's current site does. On the test
  // websites they stay closed and send people to sptmanchester.co.uk.
  const REAL = !!(LIVE && /^(www\.)?sptmanchester\.co\.uk$/.test(location.hostname));
  const SPTA = (() => {
    const BASE = 'https://backend.sptmanchester.co.uk/api';
    const TK = 'website_token', UK = 'website_user', DK = 'spt_website_device_id';   // same keys as SPT's current site
    async function call(method, path, body) {
      const h = { 'Content-Type': 'application/json', Accept: 'application/json' };
      const t = localStorage.getItem(TK); if (t) h.Authorization = 'Bearer ' + t;
      let r; try { r = await fetch(BASE + path, { method, headers: h, body: body ? JSON.stringify(body) : undefined }); }
      catch { throw new Error('Could not reach SPT. Check your connection and try again.'); }
      let j = null; try { j = await r.json(); } catch { /* empty body */ }
      if (r.status === 401 && !/auth\/login|verify-device/.test(path)) { localStorage.removeItem(TK); localStorage.removeItem(UK); }
      if (!r.ok) { const e = new Error((j && j.message) || `SPT could not do that (${r.status}). Please try again.`); e.data = j; throw e; }
      return j;
    }
    function deviceId() {
      let d = localStorage.getItem(DK);
      if (!d) { d = (crypto.randomUUID ? crypto.randomUUID() : `web-${Date.now()}-${Math.random().toString(36).slice(2, 11)}`); localStorage.setItem(DK, d); }
      return d;
    }
    const keep = (t, u) => { localStorage.setItem(TK, t); localStorage.setItem(UK, JSON.stringify(u)); };
    return {
      raw() { try { return localStorage.getItem(TK) ? JSON.parse(localStorage.getItem(UK) || 'null') : null; } catch { return null; } },
      async login(email, password) {
        const r = await call('POST', '/website/auth/login', { email, password, deviceId: deviceId() });
        if (r && r.token && r.user) keep(r.token, r.user);
        return r || {};
      },
      async verify(email, otp) { const r = await call('POST', '/user/verify-device', { email, otp }); if (!r || !r.token) throw new Error((r && r.message) || 'That code did not work.'); keep(r.token, r.user); return r; },
      async refresh() { if (!localStorage.getItem(TK)) return null; const r = await call('GET', '/user/me'); if (r && r.user) localStorage.setItem(UK, JSON.stringify(r.user)); return r && r.user; },
      signOut() { localStorage.removeItem(TK); localStorage.removeItem(UK); },
      async deliveryTypes() { const r = await call('GET', '/delivery-types'); return Array.isArray(r) ? r : (r && r.data) || []; },
      createIntent: (payload) => call('POST', '/website/payments/create-intent', payload),
      async orders(id) { const r = await call('GET', `/orders/user/${encodeURIComponent(id)}`); return Array.isArray(r) ? r : (r && (r.data || r.orders)) || []; },
    };
  })();
  function realUser() {
    const u = SPTA.raw(); if (!u) return null;
    return { _id: u._id, name: u.name || 'Member', email: u.email || '', businessName: u.businessName || u.name || 'Your business', verificationStatus: u.verificationStatus,
      priceList: u.priceListId && typeof u.priceListId === 'object' ? u.priceListId : null, discountType: u.discountType || 'none', discountValue: Number(u.discountValue) || 0 };
  }
  let stripeJs = null;
  function loadStripe() {
    if (window.Stripe) return Promise.resolve(window.Stripe);
    if (!stripeJs) stripeJs = new Promise((ok, no) => { const sc = document.createElement('script'); sc.src = 'https://js.stripe.com/v3/'; sc.onload = () => ok(window.Stripe); sc.onerror = () => no(new Error('The card form could not load. Please try again.')); document.head.appendChild(sc); });
    return stripeJs;
  }

  // Departments ("sections"). A theme lists the sections it has (default parts + accessories). The shop admin
  // switches each one on or off; a switched-off section disappears from the header, home pages and search.
  // Live sites get the switches from the POS as window.SPT_SECTIONS = { parts: true, accessories: true, phones: false }.
  // In this preview they come from the preview panel (localStorage 'spt.sections').
  const DEPTS = {
    parts: { id: 'parts', label: 'Parts', href: '#/', icon: 'screen', noun: 'parts', layout: 'rows', cats: () => D.partCategories,
      placeholder: 'Search model, part or SKU, e.g. iPhone 14 Pro Max screen', modelLine: 'Showing parts that fit this exact model only', modelSuggest: 'All parts' },
    accessories: { id: 'accessories', label: 'Accessories', href: '#/accessories', icon: 'headphones', noun: 'accessories', layout: 'cards', cats: () => D.accessoryCategories,
      placeholder: 'Search cases, chargers, speakers…', modelLine: 'Showing accessories made for this exact model', modelSuggest: 'Compatible accessories' },
    phones: { id: 'phones', label: 'Phones', href: '#/phones', icon: 'phone', noun: 'phones', layout: 'cards', cats: () => D.phoneCategories,
      placeholder: 'Search phones, e.g. iPhone 15 Pro or Galaxy S24', modelLine: 'Showing this handset in every storage and condition', modelSuggest: 'Buy this phone' },
  };
  const themeSections = (T.sections || ['parts', 'accessories']).filter((d) => DEPTS[d]);
  function sectionSwitches() {
    if (LIVE && LIVE.sections && typeof LIVE.sections === 'object') return LIVE.sections;
    if (window.SPT_SECTIONS && typeof window.SPT_SECTIONS === 'object') return window.SPT_SECTIONS;
    try { return JSON.parse(localStorage.getItem('spt.sections') || '{}'); } catch { return {}; }
  }
  // Sections this site shows right now: the theme's sections that the admin has not switched off.
  function liveSections() {
    const sw = sectionSwitches();
    const on = themeSections.filter((d) => sw[d] !== false);
    return on.length ? on : [themeSections[0]];
  }
  const sectionOn = (d) => liveSections().includes(d);
  const deptOf = (v) => (DEPTS[v] ? v : 'parts');

  /* ---------------- icons ---------------- */
  const I = {
    search: '<path d="M11 4a7 7 0 1 0 0 14 7 7 0 0 0 0-14Zm9 16-4.3-4.3"/>',
    cart: '<path d="M3 4h2l2.4 11.2a2 2 0 0 0 2 1.6h7.7a2 2 0 0 0 2-1.5L21 8H6.2"/><circle cx="10" cy="20" r="1.3"/><circle cx="17" cy="20" r="1.3"/>',
    user: '<circle cx="12" cy="8" r="4"/><path d="M4 21c1.5-4 4.5-6 8-6s6.5 2 8 6"/>',
    lock: '<rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/>',
    check: '<path d="m5 12 5 5 9-10"/>',
    x: '<path d="M6 6l12 12M18 6 6 18"/>',
    screen: '<rect x="7" y="2.5" width="10" height="19" rx="2"/><path d="M10.5 18.5h3"/>',
    battery: '<rect x="3" y="7" width="16" height="10" rx="2"/><path d="M21 10.5v3M7 10v4M10 10v4"/>',
    port: '<path d="M8 3v5M16 3v5"/><rect x="5" y="8" width="14" height="7" rx="3"/><path d="M12 15v6"/>',
    back: '<rect x="6" y="2.5" width="12" height="19" rx="2.5"/><rect x="8" y="4.5" width="4.5" height="4.5" rx="1.2"/>',
    camera: '<circle cx="12" cy="12" r="4"/><circle cx="12" cy="12" r="8.5"/>',
    tool: '<path d="M14.5 5.5a4 4 0 0 0 4.8 4.8l-9.6 9.6a2.1 2.1 0 0 1-3-3l9.6-9.6a4 4 0 0 0-1.8-1.8Z"/>',
    case: '<rect x="6" y="2.5" width="12" height="19" rx="3.5"/><circle cx="10" cy="7" r="1.6"/>',
    shield: '<path d="M12 3 4.5 6v6c0 4.5 3.2 7.8 7.5 9 4.3-1.2 7.5-4.5 7.5-9V6Z"/>',
    plug: '<path d="M9 2v6M15 2v6M6 8h12v3a6 6 0 0 1-12 0Zm6 9v5"/>',
    cable: '<path d="M7 3v4M5 7h4v4a2 2 0 0 1-4 0Zm2 6v3a5 5 0 0 0 10 0V8m-2-5v4m-2 0h4v4a2 2 0 0 1-4 0Z"/>',
    speaker: '<rect x="5" y="2.5" width="14" height="19" rx="3"/><circle cx="12" cy="14.5" r="3.5"/><circle cx="12" cy="7" r="1.2"/>',
    headphones: '<path d="M4 15v-3a8 8 0 0 1 16 0v3"/><rect x="3" y="14" width="4.5" height="7" rx="1.5"/><rect x="16.5" y="14" width="4.5" height="7" rx="1.5"/>',
    bolt: '<path d="M13 2 4 14h7l-1 8 9-12h-7Z"/>',
    truck: '<path d="M2 6h11v10H2zM13 10h4l3 3v3h-7"/><circle cx="6" cy="18" r="1.8"/><circle cx="17" cy="18" r="1.8"/>',
    list: '<path d="M8 6h13M8 12h13M8 18h13M3.5 6h.01M3.5 12h.01M3.5 18h.01"/>',
    menu: '<path d="M3 6h18M3 12h18M3 18h18"/>',
    chevron: '<path d="m9 6 6 6-6 6"/>',
    alert: '<path d="M12 3 2 21h20Z"/><path d="M12 10v5M12 18h.01"/>',
    phone: '<rect x="7" y="2.5" width="10" height="19" rx="2"/>',
    box: '<path d="M3 7.5 12 3l9 4.5v9L12 21l-9-4.5Z"/><path d="M3 7.5 12 12l9-4.5M12 12v9"/>',
  };
  const icon = (n, cls = '') => `<svg class="ic ${cls}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">${I[n] || I.box}</svg>`;

  /* ---------------- state ---------------- */
  const state = {
    get accountKey() { return localStorage.getItem('spt.account') || 'guest'; },
    set accountKey(v) { localStorage.setItem('spt.account', v); },
    get user() { return REAL ? realUser() : D.accounts[this.accountKey] || null; },
    get basket() { try { return JSON.parse(localStorage.getItem('spt.basket') || '[]'); } catch { return []; } },
    set basket(v) { localStorage.setItem('spt.basket', JSON.stringify(v)); updateBasketCount(); },
  };

  // Mirrors the live app: visitor / unverified / pending / approved.
  function userState() {
    const u = state.user;
    if (!u) return 'visitor';
    return u.verificationStatus === 'approved' ? 'approved' : u.verificationStatus === 'pending' ? 'pending' : 'unverified';
  }
  // Owner, 19 Dec: the trade admin picks who sees prices and can order, for all their websites (POS > Trade settings):
  // 'approved' = signed in and approved by the admin; 'signed_in' = any signed-in account; 'open' = everyone.
  const PRICE_ACCESS = ['approved', 'signed_in', 'open'].includes(LIVE && LIVE.priceAccess) ? LIVE.priceAccess : 'approved';
  const canSeePrices = () => PRICE_ACCESS === 'open' || (PRICE_ACCESS === 'signed_in' ? !!state.user : userState() === 'approved');
  // Ordering without an account needs guest card checkout, which is not switched on: open mode shows prices, sign-in still orders.
  const canPurchase = () => canSeePrices() && (PRICE_ACCESS !== 'open' || !!state.user);
  // Same naming rule as the live app (priceList name / discountPercentage).
  function tierName(u) {
    if (!u || !u.priceList) return 'Standard Trade';
    const n = (u.priceList.name || '').toLowerCase();
    const p = u.priceList.discountPercentage ?? 0;
    return n.includes('vip') || p >= 10 ? 'VIP Trade' : n.includes('gold') || p >= 5 ? 'Gold Trade' : 'Standard Trade';
  }
  // Same rule as the live checkout: account discount applied to the subtotal.
  function applyDiscount(subtotal, type = 'none', value = 0) {
    const s = r2(subtotal);
    if (!type || type === 'none' || Number(value) <= 0) return { type: 'none', value: 0, amount: 0, total: s };
    let a = 0;
    if (type === 'percentage') a = r2((s * Math.min(Number(value), 100)) / 100);
    else if (type === 'fixed') a = r2(Math.min(Number(value), s));
    return { type, value: Number(value), amount: a, total: r2(s - a) };
  }

  function basketLines() {
    return state.basket.map((l) => {
      const f = API.findSku(l.sku);
      return f ? { ...l, product: f.product, variant: f.variant } : null;
    }).filter(Boolean);
  }
  function addToBasket(sku, qty) {
    if (!canPurchase()) { toast('Sign in with a verified trade account to order', 'warn'); location.hash = '#/signin'; return false; }
    const f = API.findSku(sku);
    if (!f) return false;
    if (f.variant.stock <= 0) { toast(`${sku} is out of stock`, 'warn'); return false; }
    const b = state.basket;
    const ex = b.find((x) => x.sku === sku);
    const want = (ex ? ex.qty : 0) + qty;
    const capped = Math.min(want, f.variant.stock);
    if (ex) ex.qty = capped; else b.push({ sku, qty: capped });
    state.basket = b;
    toast(capped < want ? `Only ${f.variant.stock} in stock — basket set to ${capped}` : `Added ${qty} × ${sku}`, capped < want ? 'warn' : 'ok');
    return true;
  }
  function updateBasketCount() {
    const n = state.basket.reduce((a, l) => a + l.qty, 0);
    $$('[data-basket-count]').forEach((el) => { el.textContent = n; el.hidden = n === 0; });
    const tot = canSeePrices() ? gbp(basketLines().reduce((a, l) => a + l.variant.basePrice * l.qty, 0)) : '';
    $$('[data-basket-total]').forEach((el) => { el.textContent = tot; });
  }

  /* ---------------- shared bits ---------------- */
  function toast(msg, kind = 'ok') {
    const t = document.createElement('div');
    t.className = 'toast ' + kind;
    t.innerHTML = icon(kind === 'ok' ? 'check' : 'alert') + `<span>${esc(msg)}</span>`;
    $('#toasts').appendChild(t);
    setTimeout(() => t.classList.add('out'), 2600);
    setTimeout(() => t.remove(), 3000);
  }
  const modelName = (id) => (D.models.find((m) => m.id === id) || {}).name || id;
  const catOf = (p) => API.categoryFor(p.dept, p.category) || { name: p.category, icon: 'box' };

  function thumb(p, size = '', n = 0) {
    const c = catOf(p);
    const tint = c.tint || (p.dept === 'parts' ? '#2563EB' : p.dept === 'phones' ? '#111827' : '#8B5CF6');
    const img = LIVE && p.images && p.images[n];
    if (img && /^https:\/\/ik\.imagekit\.io\//.test(img)) return `<div class="thumb ${size} photo" style="--tint:${tint}"><img src="${esc(img)}" alt="" loading="lazy" decoding="async"></div>`;
    return `<div class="thumb ${size}" style="--tint:${tint}">${icon(c.icon)}<span>Image</span></div>`;
  }
  function pdpMedia(p) {
    const photos = LIVE && p.images ? p.images.filter((u) => /^https:\/\/ik\.imagekit\.io\//.test(u)).length : 0;
    if (!photos) return `${thumb(p, 'lg')}<div class="thumbs">${thumb(p, 'xs')}${thumb(p, 'xs')}${thumb(p, 'xs')}</div><p class="muted small">Image placeholder — product photography to be supplied.</p>`;
    const extra = [1, 2, 3].filter((i) => i < photos).map((i) => thumb(p, 'xs', i)).join('');
    return `${thumb(p, 'lg')}${extra ? `<div class="thumbs">${thumb(p, 'xs')}${extra}</div>` : ''}`;
  }
  function stockBadge(v) {
    if (v.stock <= 0) return '<span class="stock out">Out of stock</span>';
    if (v.stock < 10) return `<span class="stock low">Low · ${v.stock} left</span>`;
    return `<span class="stock in">In stock · ${v.stock}</span>`;
  }
  function compatChips(p, max = 3) {
    if (p.universal || !p.models.length) return '<span class="chip universal">Universal fit</span>';
    const names = p.models.map(modelName);
    return names.slice(0, max).map((n) => `<span class="chip fit">${icon('check')}${esc(n)}</span>`).join('') + (names.length > max ? `<span class="chip">+${names.length - max}</span>` : '');
  }
  function priceBlock(v, opts = {}) {
    if (!canSeePrices()) {
      const st = userState();
      const label = st === 'pending' ? 'Price shown once approved' : 'Trade price';
      const cta = st === 'pending' ? '<a href="#/account">Application pending</a>' : '<a href="#/signin">Sign in</a> or <a href="#/apply">apply</a>';
      return `<div class="price locked">${icon('lock')}<div><b>${label}</b><small>${cta}</small></div></div>`;
    }
    return `<div class="price"><b>${gbp(v.basePrice)}</b>${opts.each ? '<small>each</small>' : ''}</div>`;
  }
  function qtyStepper(name, max, val = 1) {
    return `<div class="qty"><button type="button" data-step="-1" aria-label="Decrease">−</button><input name="${name}" type="number" inputmode="numeric" min="1" max="${max}" value="${val}" aria-label="Quantity"><button type="button" data-step="1" aria-label="Increase">+</button></div>`;
  }
  function skeleton(rows = 5, kind = 'rows') {
    if (kind === 'cards') return `<div class="grid cards">${'<div class="card sk"><div class="sk-img"></div><div class="sk-line"></div><div class="sk-line short"></div></div>'.repeat(rows)}</div>`;
    return `<div class="rows">${'<div class="row sk"><div class="sk-img sm"></div><div style="flex:1"><div class="sk-line"></div><div class="sk-line short"></div></div></div>'.repeat(rows)}</div>`;
  }
  function errorState(e, retry) {
    return `<div class="state error">${icon('alert')}<h3>We couldn't load this</h3><p>${esc(e.message)}. Your basket is safe.</p><button class="btn" data-retry>Try again</button><p class="muted small">Preview: errors are simulated from the preview panel.</p></div>`;
  }
  function crumbs(list) {
    return `<nav class="crumbs" aria-label="Breadcrumb">${list.map(([h, t], i) => (i < list.length - 1 ? `<a href="${h}">${esc(t)}</a>${icon('chevron')}` : `<span>${esc(t)}</span>`)).join('')}</nav>`;
  }

  /* ---------------- header ---------------- */
  let currentDept = 'parts';
  function renderHeader() {
    if (T.header) {
      $('#site-header').innerHTML = T.header(ctx());
      addDeptPicker();
      bindSearch();
      applyLogo($('#site-header'));
      updateBasketCount();
      if (T.afterHeader) T.afterHeader(ctx());
      return;
    }
    const u = state.user;
    const st = userState();
    const acctLabel = u ? esc(u.businessName) : 'Sign in';
    const acctSub = u ? (st === 'approved' ? tierName(u) : st === 'pending' ? 'Pending approval' : 'Unverified') : 'Trade account';
    const cats = DEPTS[currentDept].cats();
    $('#site-header').innerHTML = `
      <div class="topbar"><div class="wrap">
        <span>${icon('truck')} Order by 4pm for next-day UK dispatch</span>
        <span class="hide-sm">Trade only · Prices for verified accounts</span>
        <span class="preview-flag">PREVIEW<span class="hide-sm"> · sample data</span></span>
      </div></div>
      <div class="mainbar"><div class="wrap">
        <a class="logo" href="#/" aria-label="SPT home"><span class="mark">SPT</span><span class="word">Smart Part Traders<small>Manchester · Trade</small></span></a>
        <div class="dept-tabs" role="tablist" aria-label="Department">
          ${liveSections().map((d) => `<a role="tab" href="${DEPTS[d].href}" class="${currentDept === d ? 'on' : ''}" aria-selected="${currentDept === d}">${icon(DEPTS[d].icon)}${DEPTS[d].label}</a>`).join('')}
        </div>
        <form class="search" id="search" role="search" autocomplete="off">
          <span class="scope">${DEPTS[currentDept].label}</span>
          <input id="q" name="q" type="search" placeholder="${DEPTS[currentDept].placeholder}" aria-label="Search ${currentDept}">
          <button class="go" aria-label="Search">${icon('search')}</button>
          <div class="suggest" id="suggest" hidden></div>
        </form>
        <div class="actions">
          <a class="acct" href="${u ? '#/account' : '#/signin'}">${icon('user')}<span><b>${acctLabel}</b><small>${acctSub}</small></span></a>
          <a class="basket" href="#/basket" aria-label="Basket">${icon('cart')}<i data-basket-count hidden>0</i><span class="hide-sm">Basket</span></a>
        </div>
      </div></div>
      <nav class="catbar" aria-label="${currentDept} categories"><div class="wrap">
        ${cats.map((c) => `<a href="#/c/${currentDept}/${c.id}">${icon(c.icon)}${esc(c.name)}</a>`).join('')}
        <a class="qo" href="#/quick-order">${icon('list')}Quick Order</a>
      </div></nav>`;
    bindSearch();
    updateBasketCount();
  }

  // Owner, 19 Dec: a site with both parts and accessories gets a Parts / Accessories drop-down on the search bar.
  function addDeptPicker() {
    const form = $('#search'); const input = $('#q');
    const depts = liveSections().filter((d) => d === 'parts' || d === 'accessories');
    if (!form || !input || depts.length < 2 || $('#q-dept', form)) return;
    const sel = document.createElement('select');
    sel.id = 'q-dept'; sel.name = 'dept'; sel.className = 'q-dept'; sel.setAttribute('aria-label', 'Search in');
    sel.innerHTML = depts.map((d) => `<option value="${d}"${d === currentDept ? ' selected' : ''}>${DEPTS[d].label}</option>`).join('');
    input.parentNode.insertBefore(sel, input);
    sel.addEventListener('change', () => { input.placeholder = DEPTS[sel.value].placeholder; input.focus(); });
  }
  const searchDept = () => { const s = $('#q-dept'); return s ? s.value : currentDept; };

  // Owner, 19 Dec: when the shop has its own logo (POS > Website > Logo), every design shows it instead of the sample mark.
  function applyLogo(root) {
    const url = LIVE && LIVE.logo;
    if (!url || !root) return;
    root.querySelectorAll('a[class*="logo"]').forEach((a) => {
      if (a.dataset.realLogo) return;
      a.dataset.realLogo = '1';
      a.innerHTML = `<img class="real-logo" src="${esc(url)}" alt="${esc(LIVE.shopName || 'SPT Smart Part Traders')}">`;
    });
  }

  // Owner, 21 Dec: when the shop shows prices to everyone, the designs' "prices for verified accounts" wording is
  // rewritten so it matches what visitors see. Ordering still needs a signed-in account.
  const OPEN_COPY = [
    [/Trade only · prices for verified accounts/gi, 'Trade parts · prices for everyone'],
    [/Trade only\. Prices show once your trade account is verified\./g, 'Prices shown to everyone. Sign in to order.'],
    [/Prices show to verified trade accounts only\./g, 'Prices shown to everyone. Sign in to order.'],
    [/Trade prices are for verified accounts?/g, 'Prices are shown to everyone'],
    [/(Trade )?[Pp]rices for verified (trade )?accounts/g, 'Prices shown to everyone'],
    [/(trade )?prices (are )?shown (once your business account is verified|to verified (trade )?accounts?)/gi, 'prices are shown to everyone'],
    [/Price shown once approved/g, 'Sign in to order'],
    [/[Pp]rices unlock once approved/g, 'ordering opens once approved'],
    [/Prices show once approved\./g, 'Ordering opens once approved.'],
    [/Trade prices show once it is approved\./g, 'Ordering opens once it is approved.'],
    [/Verified accounts see trade prices on every line\./g, 'Prices are shown to everyone; sign in to order.'],
  ];
  function openCopy(root) {
    if (PRICE_ACCESS !== 'open' || !root) return;
    const w = document.createTreeWalker(root, NodeFilter.SHOW_TEXT);
    for (let n = w.nextNode(); n; n = w.nextNode()) {
      let t = n.nodeValue;
      if (!t || t.length < 12 || !/verified|approved/i.test(t)) continue;
      for (const [re, to] of OPEN_COPY) t = t.replace(re, to);
      if (t !== n.nodeValue) n.nodeValue = t;
    }
  }
  if (PRICE_ACCESS === 'open' && typeof MutationObserver !== 'undefined') {
    let queued = false;
    const run = () => { queued = false; openCopy(document.body); };
    new MutationObserver(() => { if (!queued) { queued = true; requestAnimationFrame(run); } })
      .observe(document.documentElement, { childList: true, subtree: true, characterData: false });
    document.addEventListener('DOMContentLoaded', run);
  }

  function bindSearch() {
    const form = $('#search');
    const input = $('#q');
    const box = $('#suggest');
    let active = -1;
    const q0 = new URLSearchParams(location.hash.split('?')[1] || '').get('q');
    if (q0) input.value = q0;

    function render() {
      const q = input.value;
      const s = API.suggest(searchDept(), q);
      if (!q.trim() || (!s.models.length && !s.categories.length && !s.products.length)) {
        box.hidden = !q.trim();
        box.innerHTML = q.trim() ? `<div class="sg-empty">No suggestions in ${DEPTS[searchDept()].label}. Press Enter to search all.</div>` : '';
        return;
      }
      const grp = (title, items) => (items.length ? `<div class="sg-group"><h6>${title}</h6>${items.join('')}</div>` : '');
      box.innerHTML =
        grp('Device models', s.models.map((m) => `<a class="sg" href="#/search?dept=${currentDept}&q=${encodeURIComponent(m.name)}">${icon('phone')}<span>${esc(m.name)}</span><em>${DEPTS[currentDept].modelSuggest}</em></a>`)) +
        grp('Categories', s.categories.map((c) => `<a class="sg" href="#/c/${currentDept}/${c.id}">${icon(c.icon)}<span>${esc(c.name)}</span></a>`)) +
        grp('Products', s.products.map((p) => `<a class="sg" href="#/p/${p.id}">${icon(catOf(p).icon)}<span>${esc(p.name)}</span><code>${esc(p.baseSku)}</code></a>`));
      box.hidden = false;
      active = -1;
    }
    input.addEventListener('input', render);
    input.addEventListener('focus', () => input.value && render());
    input.addEventListener('keydown', (e) => {
      const items = $$('.sg', box);
      if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
        e.preventDefault();
        active = (active + (e.key === 'ArrowDown' ? 1 : -1) + items.length) % items.length;
        items.forEach((x, i) => x.classList.toggle('on', i === active));
      } else if (e.key === 'Enter' && active >= 0 && items[active]) {
        e.preventDefault();
        location.hash = items[active].getAttribute('href');
        box.hidden = true;
      } else if (e.key === 'Escape') box.hidden = true;
    });
    document.addEventListener('click', (e) => { if (!form.contains(e.target)) box.hidden = true; });
    form.addEventListener('submit', (e) => {
      e.preventDefault();
      box.hidden = true;
      location.hash = `#/search?dept=${searchDept()}&q=${encodeURIComponent(input.value.trim())}`;
    });
  }

  /* ---------------- pages ---------------- */
  const view = () => $('#view');

  function bindFinder() {
    const f = $('#finder');
    if (!f) return;
    const el = (n) => f.querySelector(`[name="${n}"]`);
    const brand = el('brand'), model = el('model'), cat = el('cat');
    if (!model) return;
    const fillModels = () => { model.innerHTML = D.models.filter((m) => !brand || m.brand === brand.value).map((m) => `<option value="${m.id}">${m.name}</option>`).join(''); };
    if (brand) brand.addEventListener('change', fillModels);
    fillModels();
    model.value = f.dataset.model || 'iphone-14-pro-max';
    if (!model.value && model.options.length) model.selectedIndex = 0;
    f.addEventListener('submit', (e) => {
      e.preventDefault();
      const dept = f.dataset.dept || 'parts';
      const c = cat && cat.value ? '&category=' + cat.value : '';
      location.hash = `#/search?dept=${dept}&q=${encodeURIComponent(modelName(model.value))}${c}`;
    });
  }

  function themeHome(fn) {
    view().innerHTML = fn(ctx());
    bindFinder();
    bindRows(view());
    if (T.afterHome) T.afterHome(ctx());
  }
  function partsHome() {
    if (T.partsHome) return themeHome(T.partsHome);
    const popular = ['iphone-15-pro-max', 'iphone-14-pro-max', 'iphone-14', 'iphone-13', 'galaxy-s24-ultra', 'galaxy-a54', 'pixel-8'];
    view().innerHTML = `
      <section class="pc-hero"><div class="wrap">
        <div class="pc-hero-copy">
          <p class="eyebrow">Parts Counter</p>
          <h1>The exact part, for the exact model.</h1>
          <p>Every listing shows SKU, precise compatibility, grade and live stock — so you order once and fit first time.</p>
          <div class="hero-stats"><span><b>${D.products.filter((p) => p.dept === 'parts').length * 3}+</b> part SKUs</span><span><b>4pm</b> next-day cut-off</span><span><b>12m</b> screen warranty</span></div>
        </div>
        <form class="finder" id="finder">
          <h2>${icon('phone')} Find parts by device</h2>
          <label>Brand<select name="brand">${D.brands.map((b) => `<option value="${b.id}">${b.name}</option>`).join('')}</select></label>
          <label>Model<select name="model"></select></label>
          <label>Part type<select name="cat"><option value="">All parts</option>${D.partCategories.filter((c) => c.id !== 'tools').map((c) => `<option value="${c.id}">${c.name}</option>`).join('')}</select></label>
          <button class="btn primary block">Show exact-fit parts ${icon('chevron')}</button>
          <a class="finder-qo" href="#/quick-order">${icon('list')} Know your SKUs? Use Quick Order</a>
        </form>
      </div></section>
      <section class="wrap section">
        <div class="sec-head"><h2>Popular models</h2><a href="#/search?dept=parts&q=">All parts ${icon('chevron')}</a></div>
        <div class="model-strip">${popular.map((id) => `<a class="model-pill" href="#/search?dept=parts&q=${encodeURIComponent(modelName(id))}">${icon('phone')}<span>${esc(modelName(id))}</span></a>`).join('')}</div>
      </section>
      <section class="wrap section">
        <div class="sec-head"><h2>Shop by part type</h2></div>
        <div class="pc-cats">${D.partCategories.map((c) => {
          const n = D.products.filter((p) => p.category === c.id).length;
          return `<a class="pc-cat" href="#/c/parts/${c.id}"><span class="pc-cat-ic">${icon(c.icon)}</span><span><b>${c.name}</b><small>${n} lines · code ${c.short}</small></span>${icon('chevron')}</a>`;
        }).join('')}</div>
      </section>
      <section class="wrap section">
        <div class="pc-ledger">
          <div class="sec-head"><h2>Fast movers this week</h2><span class="muted small">Sample data</span></div>
          <div id="fast"></div>
        </div>
      </section>
      <section class="wrap section trust">
        <div>${icon('check')}<b>Pre-tested</b><span>Every screen tested before dispatch</span></div>
        <div>${icon('truck')}<b>Next-day UK</b><span>Royal Mail & DPD, order by 4pm</span></div>
        <div>${icon('box')}<b>Trade counter</b><span>Collect in Manchester within the hour</span></div>
        <div>${icon('shield')}<b>Easy returns</b><span>DOA swaps within 30 days</span></div>
      </section>`;
    const f = $('#finder');
    const fillModels = () => { f.model.innerHTML = D.models.filter((m) => m.brand === f.brand.value).map((m) => `<option value="${m.id}">${m.name}</option>`).join(''); };
    f.brand.addEventListener('change', fillModels);
    fillModels();
    f.model.value = 'iphone-14-pro-max';
    f.addEventListener('submit', (e) => {
      e.preventDefault();
      const cat = f.cat.value ? '&category=' + f.cat.value : '';
      location.hash = `#/search?dept=parts&q=${encodeURIComponent(modelName(f.model.value))}${cat}`;
    });
    const fast = ['scr-iphone-14-pro-max', 'bat-iphone-13', 'chg-iphone-15', 'scr-galaxy-s23', 'bat-iphone-14-pro-max'].map((id) => D.products.find((p) => p.id === id));
    $('#fast').innerHTML = `<div class="rows">${fast.map(partRow).join('')}</div>`;
    bindRows($('#fast'));
  }

  function accHome() {
    if (T.accHome) return themeHome(T.accHome);
    view().innerHTML = `
      <section class="mh-hero"><div class="wrap">
        <div class="mh-hero-copy">
          <p class="eyebrow">Market Hall</p>
          <h1>Accessories your customers actually pick up.</h1>
          <p>Retail-ready cases, chargers, audio and power — trade packs, fast dispatch, shelf-friendly packaging.</p>
          <div class="mh-cta"><a class="btn primary" href="#/c/accessories/cases">Shop cases by phone</a><a class="btn ghost" href="#/c/accessories/speakers">Browse audio</a></div>
        </div>
        <div class="mh-hero-art" aria-hidden="true">
          <div class="blob b1">${icon('headphones')}</div><div class="blob b2">${icon('case')}</div><div class="blob b3">${icon('speaker')}</div><div class="blob b4">${icon('plug')}</div>
        </div>
      </div></section>
      <section class="wrap section">
        <div class="sec-head"><h2>Browse the stalls</h2></div>
        <div class="mh-stalls">${D.accessoryCategories.map((c) => {
          const n = D.products.filter((p) => p.category === c.id).length;
          return `<a class="stall" href="#/c/accessories/${c.id}" style="--tint:${c.tint}"><span class="stall-ic">${icon(c.icon)}</span><b>${c.name}</b><small>${c.perModel ? 'Model-specific' : 'Universal'} · ${n} lines</small></a>`;
        }).join('')}</div>
      </section>
      <section class="wrap section mh-byphone">
        <div><p class="eyebrow">Shop by phone</p><h2>Cases & glass that fit exactly</h2><p>Pick a model to see only the accessories made for it.</p></div>
        <div class="model-strip">${['iphone-15-pro-max', 'iphone-15', 'iphone-14-pro-max', 'iphone-14', 'iphone-13', 'galaxy-s24-ultra', 'galaxy-a54', 'pixel-8'].map((id) => `<a class="model-pill" href="#/search?dept=accessories&q=${encodeURIComponent(modelName(id))}">${icon('case')}<span>${esc(modelName(id))}</span></a>`).join('')}</div>
      </section>
      <section class="wrap section">
        <div class="sec-head"><h2>No phone model needed</h2><span class="muted small">Universal audio, power & charging</span></div>
        <div class="grid cards" id="uni"></div>
      </section>`;
    const uni = D.products.filter((p) => p.dept === 'accessories' && p.universal).slice(0, 8);
    $('#uni').innerHTML = uni.map(accCard).join('');
    bindRows($('#uni'));
  }

  function phonesHome() {
    if (T.phonesHome) return themeHome(T.phonesHome);
    const pick = ['iphone-15-pro-max', 'iphone-15', 'iphone-14', 'iphone-13', 'galaxy-s24-ultra', 'galaxy-s23', 'galaxy-a54', 'pixel-8'];
    view().innerHTML = `
      <section class="wrap section">
        <p class="eyebrow">Phones</p>
        <h1>Trade handsets: new and graded refurbished</h1>
        <p class="muted">Every refurbished phone is tested, data-wiped and graded. Prices for verified trade accounts.</p>
        <form class="finder inline" id="finder" data-dept="phones">
          <label>Brand<select name="brand">${D.brands.map((b) => `<option value="${b.id}">${b.name}</option>`).join('')}</select></label>
          <label>Model<select name="model"></select></label>
          <button class="btn primary">Show this phone ${icon('chevron')}</button>
        </form>
      </section>
      <section class="wrap section">
        <div class="sec-head"><h2>Shop by brand</h2></div>
        <div class="mh-stalls">${D.phoneCategories.map((c) => `<a class="stall" href="#/c/phones/${c.id}" style="--tint:${c.tint}"><span class="stall-ic">${icon(c.icon)}</span><b>${c.name}</b><small>${D.products.filter((p) => p.category === c.id).length} models</small></a>`).join('')}</div>
      </section>
      <section class="wrap section">
        <div class="sec-head"><h2>Popular handsets</h2><a href="#/search?dept=phones&q=">All phones ${icon('chevron')}</a></div>
        <div class="grid cards">${pick.map((id) => D.products.find((p) => p.id === 'ph-' + id)).filter(Boolean).map(accCard).join('')}</div>
      </section>`;
    bindFinder();
    bindRows(view());
  }

  function partRow(p) {
    const v = p.variants.find((x) => x.stock > 0) || p.variants[0];
    const allOut = p.variants.every((x) => x.stock <= 0);
    return `<article class="row part ${allOut ? 'is-out' : ''}" data-pid="${p.id}">
      <a href="#/p/${p.id}" class="row-thumb">${thumb(p, 'sm')}</a>
      <div class="row-main">
        <a href="#/p/${p.id}" class="row-title">${esc(p.name)}</a>
        <div class="row-meta"><code class="sku" data-sku-label>${esc(v.sku)}</code><span class="cat-tag">${esc(catOf(p).name)}</span></div>
        <div class="chips">${compatChips(p)}</div>
      </div>
      <div class="row-variant">
        <label class="sr">Grade</label>
        <select data-variant>${p.variants.map((x) => `<option value="${x.sku}" ${x.sku === v.sku ? 'selected' : ''} ${x.stock <= 0 ? 'data-out' : ''}>${esc(x.grade)}${x.stock <= 0 ? ' — out of stock' : ''}</option>`).join('')}</select>
        <div data-stock>${stockBadge(v)}</div>
      </div>
      <div class="row-buy">
        <div data-price>${priceBlock(v, { each: true })}</div>
        ${canPurchase() ? `<div class="buy-line">${qtyStepper('qty', Math.max(v.stock, 1))}<button class="btn primary sm" data-add ${v.stock <= 0 ? 'disabled' : ''}>${v.stock <= 0 ? 'Out of stock' : 'Add'}</button></div>` : ''}
      </div>
    </article>`;
  }
  function accCard(p) {
    const v = p.variants.find((x) => x.stock > 0) || p.variants[0];
    const allOut = p.variants.every((x) => x.stock <= 0);
    return `<article class="card ${allOut ? 'is-out' : ''}" data-pid="${p.id}">
      <a href="#/p/${p.id}">${thumb(p)}</a>
      <div class="card-body">
        <div class="chips">${compatChips(p, 1)}</div>
        <a href="#/p/${p.id}" class="card-title">${esc(p.name)}</a>
        <code class="sku" data-sku-label>${esc(v.sku)}</code>
        ${p.variants.length > 1 ? `<select data-variant aria-label="Option">${p.variants.map((x) => `<option value="${x.sku}" ${x.sku === v.sku ? 'selected' : ''}>${esc(x.grade)}${x.stock <= 0 ? ' — out of stock' : ''}</option>`).join('')}</select>` : `<input type="hidden" data-variant value="${v.sku}">`}
        <div data-stock>${stockBadge(v)}</div>
        <div class="card-foot"><div data-price>${priceBlock(v)}</div>${canPurchase() ? `<button class="btn primary sm" data-add ${v.stock <= 0 ? 'disabled' : ''}>${icon('cart')}</button>` : ''}</div>
      </div>
    </article>`;
  }
  function bindRows(root) {
    $$('[data-pid]', root).forEach((el) => {
      const sel = $('[data-variant]', el);
      const refresh = () => {
        const f = API.findSku(sel.value);
        if (!f) return;
        $('[data-sku-label]', el).textContent = f.variant.sku;
        $('[data-stock]', el).innerHTML = stockBadge(f.variant);
        $('[data-price]', el).innerHTML = priceBlock(f.variant, { each: el.classList.contains('part') });
        const add = $('[data-add]', el);
        if (add) { add.disabled = f.variant.stock <= 0; if (el.classList.contains('part')) add.textContent = f.variant.stock <= 0 ? 'Out of stock' : 'Add'; }
        const q = $('input[name=qty]', el);
        if (q) q.max = Math.max(f.variant.stock, 1);
      };
      if (sel && sel.tagName === 'SELECT') sel.addEventListener('change', refresh);
      const add = $('[data-add]', el);
      if (add) add.addEventListener('click', () => {
        const q = $('input[name=qty]', el);
        addToBasket(sel.value, Math.max(1, parseInt(q ? q.value : 1, 10) || 1));
      });
    });
    bindSteppers(root);
  }
  function bindSteppers(root) {
    $$('.qty', root).forEach((q) => {
      const input = $('input', q);
      $$('button', q).forEach((b) => b.addEventListener('click', () => {
        const max = parseInt(input.max || '9999', 10);
        input.value = Math.min(max, Math.max(1, (parseInt(input.value, 10) || 1) + Number(b.dataset.step)));
        input.dispatchEvent(new Event('change', { bubbles: true }));
      }));
    });
  }

  async function listing(params) {
    const dept = deptOf(params.dept);
    const q = params.q || '';
    const opts = { category: params.category || '', brand: params.brand || '', inStock: params.instock === '1' };
    const cat = opts.category ? API.categoryFor(dept, opts.category) : null;
    const title = q ? `“${q}”` : cat ? cat.name : 'All ' + DEPTS[dept].noun;
    view().innerHTML = `<div class="wrap listing">
      ${crumbs([[DEPTS[dept].href, DEPTS[dept].label], ['', q ? 'Search' : cat ? cat.name : 'All']])}
      <div class="list-head"><h1>${esc(title)}</h1><span class="muted" id="count">Loading…</span></div>
      <div id="model-banner"></div>
      <div class="list-layout">
        <aside class="filters" id="filters"></aside>
        <div id="results">${skeleton(6, DEPTS[dept].layout)}</div>
      </div></div>`;
    const load = async () => {
      $('#results').innerHTML = skeleton(6, DEPTS[dept].layout);
      try {
        const res = await API.search(dept, q, opts);
        renderResults(dept, q, opts, res);
      } catch (e) {
        $('#count').textContent = '';
        $('#results').innerHTML = errorState(e);
        $('[data-retry]').addEventListener('click', load);
      }
    };
    load();
  }

  function renderResults(dept, q, opts, res) {
    const { products, model } = res;
    $('#count').textContent = `${products.length} result${products.length === 1 ? '' : 's'}`;
    const otherDept = liveSections().find((d) => d !== dept && d !== 'phones') || liveSections().find((d) => d !== dept);
    const otherLink = !otherDept ? '' : otherDept === 'accessories' ? 'See compatible cases & glass' : otherDept === 'parts' ? 'See parts for this model' : 'See this phone';
    $('#model-banner').innerHTML = model ? `<div class="model-banner ${dept}">${icon('phone')}<div><b>${esc(model.name)}</b><span>${DEPTS[dept].modelLine}. Other models are hidden.</span></div>${otherDept ? `<a href="#/search?dept=${otherDept}&q=${encodeURIComponent(model.name)}">${otherLink} ${icon('chevron')}</a>` : ''}</div>` : '';
    const set = (k, v) => {
      const p = new URLSearchParams(location.hash.split('?')[1] || '');
      if (v) p.set(k, v); else p.delete(k);
      p.set('dept', dept);
      location.hash = '#/search?' + p.toString();
    };
    const cats = DEPTS[dept].cats();
    $('#filters').innerHTML = `
      <details open><summary>Category</summary>${['', ...cats.map((c) => c.id)].map((id) => `<label class="radio"><input type="radio" name="cat" value="${id}" ${opts.category === id ? 'checked' : ''}>${id ? esc(cats.find((c) => c.id === id).name) : 'All'}</label>`).join('')}</details>
      ${model ? '' : `<details open><summary>Brand</summary>${['', ...D.brands.map((b) => b.id)].map((id) => `<label class="radio"><input type="radio" name="brand" value="${id}" ${opts.brand === id ? 'checked' : ''}>${id ? D.brands.find((b) => b.id === id).name : 'All brands'}</label>`).join('')}</details>`}
      <details open><summary>Availability</summary><label class="check"><input type="checkbox" name="instock" ${opts.inStock ? 'checked' : ''}>In stock only</label></details>
      ${(opts.category || opts.brand || opts.inStock) ? '<button class="btn ghost sm block" data-clear>Clear filters</button>' : ''}`;
    $$('#filters input[name=cat]').forEach((i) => i.addEventListener('change', () => set('category', i.value)));
    $$('#filters input[name=brand]').forEach((i) => i.addEventListener('change', () => set('brand', i.value)));
    const ins = $('#filters input[name=instock]');
    ins.addEventListener('change', () => set('instock', ins.checked ? '1' : ''));
    const clr = $('[data-clear]');
    if (clr) clr.addEventListener('click', () => { location.hash = `#/search?dept=${dept}&q=${encodeURIComponent(q)}`; });

    if (!products.length) {
      const other = liveSections().find((d) => d !== dept && q && API.suggest(d, q).products.length);
      const otherCount = other ? API.suggest(other, q).products.length : 0;
      $('#results').innerHTML = `<div class="state empty">${icon('search')}<h3>No ${DEPTS[dept].noun} match ${q ? `“${esc(q)}”` : 'these filters'}</h3>
        <p>Check the model name or SKU, remove a filter, or try one of these:</p>
        <div class="model-strip center">${['iPhone 14 Pro Max', 'Galaxy S23', 'battery', 'USB-C'].map((s) => `<a class="model-pill" href="#/search?dept=${dept}&q=${encodeURIComponent(s)}">${s}</a>`).join('')}</div>
        ${otherCount ? `<p><a class="btn ghost" href="#/search?dept=${other}&q=${encodeURIComponent(q)}">Found ${otherCount}+ in ${other ? DEPTS[other].label : ''} ${icon('chevron')}</a></p>` : ''}
        <p class="muted small">Can't find a part? <a href="#/contact">Ask the trade desk</a> — we source to order.</p></div>`;
      return;
    }
    if (dept === 'parts') {
      // Group by part type so a model search reads like a parts counter ledger.
      const groups = {};
      products.forEach((p) => (groups[p.category] = groups[p.category] || []).push(p));
      $('#results').innerHTML = Object.entries(groups).map(([cid, list]) => `<section class="group"><h2 class="group-h">${icon(API.categoryFor('parts', cid).icon)}${esc(API.categoryFor('parts', cid).name)}<span>${list.length}</span></h2><div class="rows">${list.map(partRow).join('')}</div></section>`).join('');
    } else {
      $('#results').innerHTML = `<div class="grid cards">${products.map(accCard).join('')}</div>`;
    }
    bindRows($('#results'));
  }

  async function productPage(id) {
    view().innerHTML = `<div class="wrap">${skeleton(1, 'cards')}</div>`;
    let p;
    try { p = await API.product(id); } catch (e) {
      if (e.notFound) { toFront(); toast('That product is not listed any more.', 'warn'); return; }
      view().innerHTML = `<div class="wrap">${errorState(e)}</div>`;
      const r = $('[data-retry]'); if (r) r.addEventListener('click', () => productPage(id));
      return;
    }
    const dept = p.dept;
    if (dept !== currentDept) { currentDept = dept; document.body.dataset.dept = dept; renderHeader(); }
    let v = p.variants.find((x) => x.stock > 0) || p.variants[0];
    const c = catOf(p);
    const related = D.products.filter((x) => x.id !== p.id && x.dept === 'parts' && p.models.length && x.models.some((m) => p.models.includes(m))).slice(0, 4);
    const relAcc = sectionOn('accessories') ? D.products.filter((x) => x.dept === 'accessories' && p.models.length && x.models.some((m) => p.models.includes(m))).slice(0, 4) : [];
    if (!sectionOn('parts')) related.length = 0;
    view().innerHTML = `<div class="wrap pdp">
      ${crumbs([[DEPTS[dept].href, DEPTS[dept].label], [`#/c/${dept}/${p.category}`, c.name], ['', p.name]])}
      <div class="pdp-grid">
        <div class="pdp-media">${pdpMedia(p)}</div>
        <div class="pdp-info">
          <span class="cat-tag">${esc(c.name)}</span>
          <h1>${esc(p.name)}</h1>
          <div class="pdp-sku">SKU <code class="sku" id="pdp-sku">${esc(v.sku)}</code><button class="link" id="copy-sku">Copy</button></div>
          <div class="fit-box">
            <h3>${p.universal ? 'Compatibility' : 'Fits exactly'}</h3>
            ${p.universal ? '<p>Universal — works with any phone or Bluetooth device.</p>' : `<ul>${p.models.map((m) => `<li>${icon('check')}${esc(modelName(m))}</li>`).join('')}</ul><p class="muted small">Not compatible with any other model, including similarly named variants.</p>`}
          </div>
          <div class="variants"><h3>${dept === 'parts' ? 'Grade / variant' : dept === 'phones' ? 'Storage and condition' : 'Option'}</h3><div class="var-list">${p.variants.map((x) => `<button class="var ${x.sku === v.sku ? 'on' : ''} ${x.stock <= 0 ? 'out' : ''}" data-sku="${x.sku}"><b>${esc(x.grade)}</b><small>${x.stock <= 0 ? 'Out of stock' : x.stock < 10 ? `Low · ${x.stock}` : 'In stock'}</small>${canSeePrices() ? `<em>${gbp(x.basePrice)}</em>` : ''}</button>`).join('')}</div></div>
          <div class="pdp-buy" id="pdp-buy"></div>
          <table class="specs">${Object.entries(p.specs).map(([k, val]) => `<tr><th>${esc(k)}</th><td>${esc(val)}</td></tr>`).join('')}</table>
          <p class="pdp-desc">${esc(p.desc)}</p>
        </div>
      </div>
      ${related.length ? `<section class="section"><div class="sec-head"><h2>Other parts for ${esc(modelName(p.models[0]))}</h2></div><div class="rows">${related.map(partRow).join('')}</div></section>` : ''}
      ${relAcc.length ? `<section class="section"><div class="sec-head"><h2>Compatible accessories</h2></div><div class="grid cards">${relAcc.map(accCard).join('')}</div></section>` : ''}
    </div>`;
    const buy = () => {
      $('#pdp-sku').textContent = v.sku;
      $('#pdp-buy').innerHTML = `${stockBadge(v)}${priceBlock(v, { each: true })}` +
        (canPurchase() ? (v.stock > 0 ? `<div class="buy-line">${qtyStepper('qty', v.stock)}<button class="btn primary" id="pdp-add">${icon('cart')}Add to basket</button></div>` : `<div class="oos-box">${icon('alert')}<div><b>Out of stock</b><span>Usually back within 3–5 working days. <a href="#/contact">Ask the trade desk</a> for an ETA.</span></div></div>`) : '');
      bindSteppers($('#pdp-buy'));
      const add = $('#pdp-add');
      if (add) add.addEventListener('click', () => addToBasket(v.sku, Math.max(1, parseInt($('#pdp-buy input').value, 10) || 1)));
    };
    $$('.var').forEach((b) => b.addEventListener('click', () => {
      v = p.variants.find((x) => x.sku === b.dataset.sku);
      $$('.var').forEach((x) => x.classList.toggle('on', x === b));
      buy();
    }));
    $('#copy-sku').addEventListener('click', () => { navigator.clipboard && navigator.clipboard.writeText(v.sku); toast('SKU copied'); });
    buy();
    bindRows(view());
  }

  function quickOrder() {
    const rows = (n) => Array.from({ length: n }, () => `<div class="qo-row"><input class="mono" name="sku" placeholder="SKU e.g. SPT-SCR-IP14PM-SOLED" aria-label="SKU"><input name="qty" type="number" min="1" value="1" aria-label="Quantity"><div class="qo-match muted small">—</div><button type="button" class="icon-btn" data-del aria-label="Remove row">${icon('x')}</button></div>`).join('');
    view().innerHTML = `<div class="wrap narrow">
      ${crumbs([['#/', 'Parts'], ['', 'Quick Order']])}
      <h1>Quick Order</h1>
      <p class="muted">Type or paste SKUs and quantities. We check each line against the catalogue and stock before it goes in your basket.</p>
      ${canPurchase() ? '' : `<div class="notice">${icon('lock')}<span>You can check SKUs now. <a href="#/signin">Sign in with a verified trade account</a> to see prices and add to basket.</span></div>`}
      <div class="qo-grid">
        <div class="panel">
          <div class="qo-head"><span>SKU</span><span>Qty</span><span>Match</span><span></span></div>
          <div id="qo-rows">${rows(5)}</div>
          <button class="btn ghost sm" id="qo-more">+ Add 5 rows</button>
        </div>
        <div class="panel">
          <h3>Paste a list</h3>
          <p class="muted small">One per line: <code>SKU, quantity</code></p>
          <textarea id="qo-paste" rows="8" class="mono" placeholder="SPT-SCR-IP14PM-SOLED, 5&#10;SPT-BAT-IP13-STD, 10&#10;SPT-CHG-IP15-OEM, 3"></textarea>
          <button class="btn ghost sm" id="qo-fill">Fill rows from list</button>
        </div>
      </div>
      <div class="qo-foot"><span id="qo-sum" class="muted">No lines yet</span><button class="btn primary" id="qo-add">${icon('cart')}Add valid lines to basket</button></div>
    </div>`;
    const check = (row) => {
      const sku = row.querySelector('[name=sku]').value.trim().toUpperCase();
      const qty = parseInt(row.querySelector('[name=qty]').value, 10) || 0;
      const out = row.querySelector('.qo-match');
      row.className = 'qo-row';
      if (!sku) { out.textContent = '—'; return null; }
      const f = API.findSku(sku);
      if (!f) { row.classList.add('bad'); out.innerHTML = `${icon('x')} Unknown SKU`; return null; }
      if (f.variant.stock <= 0) { row.classList.add('warn'); out.innerHTML = `${esc(f.product.name)} · <b>Out of stock</b>`; return null; }
      if (qty > f.variant.stock) { row.classList.add('warn'); out.innerHTML = `${esc(f.product.name)} · only ${f.variant.stock} available`; return { sku, qty: f.variant.stock, f }; }
      row.classList.add('ok');
      out.innerHTML = `${icon('check')} ${esc(f.product.name)} · ${esc(f.variant.grade)}${canSeePrices() ? ` · <b>${gbp(f.variant.basePrice * qty)}</b>` : ''}`;
      return { sku, qty, f };
    };
    const recalc = () => {
      const lines = $$('.qo-row').map(check).filter(Boolean);
      const total = lines.reduce((a, l) => a + l.f.variant.basePrice * l.qty, 0);
      $('#qo-sum').innerHTML = lines.length ? `${lines.length} valid line${lines.length > 1 ? 's' : ''}, ${lines.reduce((a, l) => a + l.qty, 0)} units${canSeePrices() ? ` · <b>${gbp(total)}</b>` : ''}` : 'No valid lines yet';
      return lines;
    };
    const bind = () => {
      $$('.qo-row input').forEach((i) => { i.oninput = recalc; });
      $$('[data-del]').forEach((b) => { b.onclick = () => { b.closest('.qo-row').remove(); recalc(); }; });
    };
    bind();
    $('#qo-more').onclick = () => { $('#qo-rows').insertAdjacentHTML('beforeend', rows(5)); bind(); };
    $('#qo-fill').onclick = () => {
      const lines = $('#qo-paste').value.split(/\n/).map((l) => l.split(/[,\t;]| {2,}/).map((x) => x.trim())).filter((l) => l[0]);
      $('#qo-rows').innerHTML = rows(Math.max(lines.length, 5));
      lines.forEach((l, i) => { const r = $$('.qo-row')[i]; r.querySelector('[name=sku]').value = l[0]; r.querySelector('[name=qty]').value = parseInt(l[1], 10) || 1; });
      bind(); recalc();
    };
    $('#qo-add').onclick = () => {
      if (!canPurchase()) { toast('Sign in with a verified trade account to order', 'warn'); location.hash = '#/signin'; return; }
      const lines = recalc();
      if (!lines.length) { toast('No valid lines to add', 'warn'); return; }
      const b = state.basket;
      lines.forEach((l) => { const ex = b.find((x) => x.sku === l.sku); const q = Math.min((ex ? ex.qty : 0) + l.qty, l.f.variant.stock); if (ex) ex.qty = q; else b.push({ sku: l.sku, qty: q }); });
      state.basket = b;
      toast(`Added ${lines.length} line${lines.length > 1 ? 's' : ''} to basket`);
      location.hash = '#/basket';
    };
  }

  function totals(lines, fee = 0) {
    const u = state.user;
    const sub = r2(lines.reduce((a, l) => a + l.variant.basePrice * l.qty, 0));
    const d = applyDiscount(sub, u && u.discountType, u && u.discountValue);
    return { sub, d, fee, total: r2(d.total + fee) };
  }
  function summaryHtml(t, opts = {}) {
    return `<div class="summary">
      <div><span>Subtotal</span><span>${gbp(t.sub)}</span></div>
      ${t.d.amount > 0 ? `<div class="disc"><span>Account discount (${t.d.type === 'percentage' ? t.d.value + '%' : gbp(t.d.value)})</span><span>−${gbp(t.d.amount)}</span></div>` : ''}
      ${opts.delivery ? `<div><span>Delivery</span><span>${t.fee ? gbp(t.fee) : 'Free'}</span></div>` : '<div class="muted"><span>Delivery</span><span>At checkout</span></div>'}
      <div class="grand"><span>Total</span><span>${gbp(t.total)}</span></div>
      <p class="muted small">VAT handling to match the live checkout — to be confirmed.</p>
    </div>`;
  }

  function basketPage() {
    const lines = basketLines();
    if (!canPurchase()) {
      view().innerHTML = `<div class="wrap narrow"><h1>Basket</h1><div class="state empty">${icon('lock')}<h3>${userState() === 'pending' ? 'Your trade application is being reviewed' : 'Trade sign-in required'}</h3><p>${userState() === 'pending' ? 'You can keep browsing. Prices and ordering unlock as soon as your account is approved.' : 'Browse freely as a guest. Prices, basket and checkout are for verified trade accounts.'}</p>${userState() === 'pending' ? '<a class="btn" href="#/account">View application</a>' : '<a class="btn primary" href="#/signin">Sign in</a> <a class="btn ghost" href="#/apply">Apply for trade</a>'}</div></div>`;
      return;
    }
    if (!lines.length) {
      view().innerHTML = `<div class="wrap narrow"><h1>Basket</h1><div class="state empty">${icon('cart')}<h3>Your basket is empty</h3><p>Search by model or SKU, or paste a list into Quick Order.</p><a class="btn primary" href="#/">Browse parts</a> <a class="btn ghost" href="#/quick-order">Quick Order</a></div></div>`;
      return;
    }
    const t = totals(lines);
    view().innerHTML = `<div class="wrap basket-page">
      <h1>Basket <span class="muted">${lines.reduce((a, l) => a + l.qty, 0)} items</span></h1>
      <div class="two-col">
        <div class="panel">
          <div class="b-head"><span>Item</span><span>Unit</span><span>Qty</span><span>Line</span></div>
          ${lines.map((l) => `<div class="b-line" data-sku="${l.sku}">
            <div class="b-item">${thumb(l.product, 'xs')}<div><a href="#/p/${l.product.id}">${esc(l.product.name)}</a><div class="row-meta"><code class="sku">${esc(l.sku)}</code><span>${esc(l.variant.grade)}</span></div>${l.variant.stock < l.qty ? `<span class="stock low">Only ${l.variant.stock} available</span>` : stockBadge(l.variant)}</div></div>
            <div>${gbp(l.variant.basePrice)}</div>
            <div>${qtyStepper('qty', l.variant.stock, l.qty)}</div>
            <div class="b-total"><b>${gbp(l.variant.basePrice * l.qty)}</b><button class="link danger" data-remove>Remove</button></div>
          </div>`).join('')}
        </div>
        <aside class="panel sticky">
          <h3>Order summary</h3>
          <p class="tier">${icon('shield')}${esc(state.user.businessName)} · ${tierName(state.user)}</p>
          ${summaryHtml(t)}
          <a class="btn primary block" href="#/checkout">Continue to checkout</a>
          <a class="btn ghost block" href="#/quick-order">Add by SKU</a>
        </aside>
      </div></div>`;
    $$('.b-line').forEach((row) => {
      const sku = row.dataset.sku;
      $('input', row).addEventListener('change', (e) => {
        const b = state.basket; const l = b.find((x) => x.sku === sku);
        l.qty = Math.max(1, Math.min(parseInt(e.target.value, 10) || 1, API.findSku(sku).variant.stock));
        state.basket = b; basketPage();
      });
      $('[data-remove]', row).addEventListener('click', () => { state.basket = state.basket.filter((x) => x.sku !== sku); toast('Removed ' + sku); basketPage(); });
    });
    bindSteppers(view());
  }

  async function realCheckout() {
    if (!canPurchase()) { basketPage(); return; }
    const lines = basketLines();
    if (!lines.length) { location.hash = '#/basket'; return; }
    view().innerHTML = `<div class="wrap">${skeleton(3)}</div>`;
    let types;
    try { types = await SPTA.deliveryTypes(); } catch (e) { view().innerHTML = `<div class="wrap narrow">${errorState(e)}</div>`; $('[data-retry]').onclick = checkoutPage; return; }
    if (!types.length) { view().innerHTML = `<div class="wrap narrow">${errorState(new Error('No delivery options are available right now. Please contact the trade desk.'))}</div>`; return; }
    const u = state.user;
    let sel = types[0]._id;
    const fee = () => Number((types.find((x) => x._id === sel) || {}).fee) || 0;
    view().innerHTML = `<div class="wrap checkout">
      ${crumbs([['#/basket', 'Basket'], ['', 'Checkout']])}
      <h1>Checkout</h1>
      <div class="two-col">
        <form id="ck-form">
          <section class="panel step"><h3><span>1</span>Delivery address</h3>
            <div class="form-grid">
              <label>Phone<input name="phone" required autocomplete="tel"></label><label>Business<input value="${esc(u.businessName)}" disabled></label>
              <label class="full">Address line 1<input name="addressLine1" required autocomplete="address-line1"></label>
              <label class="full">Address line 2<input name="addressLine2" autocomplete="address-line2"></label>
              <label>Town or city<input name="city" required autocomplete="address-level2"></label><label>Postcode<input name="postalCode" required autocomplete="postal-code"></label>
            </div></section>
          <section class="panel step"><h3><span>2</span>Delivery method</h3>
            <div class="radios" id="dtypes">${types.map((d, i) => `<label class="opt ${i === 0 ? 'on' : ''}"><input type="radio" name="dt" value="${esc(d._id)}" ${i === 0 ? 'checked' : ''}><span><b>${esc(d.name || 'Delivery')}</b><small>${esc(d.description || d.eta || '')}</small></span><em>${Number(d.fee) ? gbp(Number(d.fee)) : 'Free'}</em></label>`).join('')}</div></section>
          <section class="panel step"><h3><span>3</span>Payment</h3><div id="pay-box"><p class="muted">Card details are taken securely by Stripe on the next step.</p></div></section>
        </form>
        <aside class="panel sticky">
          <h3>Your order</h3>
          <ul class="mini-lines">${lines.map((l) => `<li><span>${l.qty} × ${esc(l.product.name)} <code class="sku">${esc(l.sku)}</code></span><b>${gbp(l.variant.basePrice * l.qty)}</b></li>`).join('')}</ul>
          <div id="ck-sum"></div>
          <button class="btn primary block" id="place" type="submit" form="ck-form">Continue to payment</button>
          <p class="muted small center">SPT confirms the final price, stock and delivery before payment.</p>
        </aside>
      </div></div>`;
    const sum = () => { $('#ck-sum').innerHTML = summaryHtml(totals(lines, fee()), { delivery: true }); };
    $$('#dtypes input').forEach((i) => i.addEventListener('change', () => { sel = i.value; $$('#dtypes .opt').forEach((o) => o.classList.toggle('on', o.contains(i))); sum(); }));
    sum();
    $('#ck-form').onsubmit = async (e) => {
      e.preventDefault();
      const btn = $('#place'); btn.disabled = true; btn.textContent = 'Starting payment…';
      const f = new FormData(e.target);
      const addr = { phone: String(f.get('phone')).trim(), addressLine1: String(f.get('addressLine1')).trim(), addressLine2: String(f.get('addressLine2')).trim() || undefined,
        city: String(f.get('city')).trim(), postalCode: String(f.get('postalCode')).trim(), country: 'GB' };
      try {
        const intent = await SPTA.createIntent({ items: lines.map((l) => ({ productId: l.product.sptId, itemType: l.product.itemType || 'Product', name: l.product.name, quantity: l.qty, image: (l.product.images || [])[0] })),
          deliveryAddress: addr, deliveryTypeId: sel });
        if (!intent || !intent.clientSecret) throw new Error('SPT could not start the payment. Please try again.');
        if (!(LIVE && LIVE.stripePk)) throw new Error('Card payments are not available right now. Please contact the trade desk.');
        const Stripe = await loadStripe();
        const stripe = Stripe(LIVE.stripePk);
        const elements = stripe.elements({ clientSecret: intent.clientSecret });
        $$('#ck-form input').forEach((i) => { i.disabled = true; });
        $('#pay-box').innerHTML = '<div id="pay-el"></div><p class="err small" id="pay-err" role="alert"></p>';
        elements.create('payment', { layout: 'tabs' }).mount('#pay-el');
        const total = Number(intent.total ?? intent.amount ?? totals(lines, fee()).total);
        btn.disabled = false; btn.textContent = `Pay ${gbp(total)}`; btn.removeAttribute('form'); btn.type = 'button';
        btn.onclick = async () => {
          btn.disabled = true; btn.textContent = 'Processing…'; $('#pay-err').textContent = '';
          const { error } = await stripe.confirmPayment({ elements, confirmParams: { return_url: `${location.origin}/order-done` }, redirect: 'if_required' });
          if (error) { $('#pay-err').textContent = error.message || 'Payment failed. Please try again.'; btn.disabled = false; btn.textContent = `Pay ${gbp(total)}`; return; }
          state.basket = [];
          location.hash = '#/order-done';
        };
      } catch (err) { btn.disabled = false; btn.textContent = 'Continue to payment'; toast(err.message, 'warn'); }
    };
  }
  function orderDonePage() {
    view().innerHTML = `<div class="wrap narrow"><div class="state done">${icon('check')}<h2>Thank you, your order is placed</h2><p>SPT has your payment and will confirm dispatch by email. You can follow it in your order history.</p><a class="btn primary" href="#/account">Order history</a> <a class="btn ghost" href="#/">Back to parts</a></div></div>`;
  }

  async function checkoutPage() {
    if (REAL) return realCheckout();
    if (LIVE) { view().innerHTML = liveOnly('Checkout', 'Orders are placed on sptmanchester.co.uk today. Checkout on this design opens when SPT chooses it for sptmanchester.co.uk, so no test orders reach SPT.', 'https://sptmanchester.co.uk/', 'Order on sptmanchester.co.uk'); return; }
    if (!canPurchase()) { basketPage(); return; }
    const lines = basketLines();
    if (!lines.length) { location.hash = '#/basket'; return; }
    view().innerHTML = `<div class="wrap">${skeleton(3)}</div>`;
    let types;
    try { types = await API.deliveryTypes(); } catch (e) {
      view().innerHTML = `<div class="wrap narrow">${errorState(e)}</div>`; $('[data-retry]').onclick = checkoutPage; return;
    }
    const u = state.user;
    let sel = types[0]._id;
    view().innerHTML = `<div class="wrap checkout">
      ${crumbs([['#/basket', 'Basket'], ['', 'Checkout']])}
      <div class="notice preview">${icon('alert')}<span><b>Checkout preview.</b> No payment is taken and no order is sent. Stock is not changed.</span></div>
      <h1>Checkout</h1>
      <div class="two-col">
        <div>
          <section class="panel step"><h3><span>1</span>Delivery address</h3>
            <div class="form-grid">
              <label>Business<input value="${esc(u.businessName)}"></label><label>Contact<input value="${esc(u.name)}"></label>
              <label class="full">Address<input value="Unit 4, Sample Trade Park"></label>
              <label>Town<input value="Manchester"></label><label>Postcode<input value="M1 1AA"></label>
            </div></section>
          <section class="panel step"><h3><span>2</span>Delivery method</h3>
            <div class="radios" id="dtypes">${types.map((d, i) => `<label class="opt ${i === 0 ? 'on' : ''}"><input type="radio" name="dt" value="${d._id}" ${i === 0 ? 'checked' : ''}><span><b>${esc(d.name)}</b><small>${esc(d.eta)}</small></span><em>${d.fee ? gbp(d.fee) : 'Free'}</em></label>`).join('')}</div></section>
          <section class="panel step"><h3><span>3</span>Payment</h3>
            <div class="pay-mock">${icon('lock')}<div><b>Card payment — not connected in preview</b><span>The live site uses Stripe (create-intent). Wiring this needs approval and a test key; no card form is shown here.</span></div></div>
            <label class="full">PO / reference (optional)<input placeholder="e.g. PO-2291"></label></section>
        </div>
        <aside class="panel sticky">
          <h3>Your order</h3>
          <ul class="mini-lines">${lines.map((l) => `<li><span>${l.qty} × ${esc(l.product.name)} <code class="sku">${esc(l.sku)}</code></span><b>${gbp(l.variant.basePrice * l.qty)}</b></li>`).join('')}</ul>
          <div id="ck-sum"></div>
          <button class="btn primary block" id="place">Place preview order</button>
          <p class="muted small center">Preview only — nothing is sent.</p>
        </aside>
      </div></div>`;
    const sum = () => { const d = types.find((x) => x._id === sel); $('#ck-sum').innerHTML = summaryHtml(totals(lines, d.fee), { delivery: true }); };
    $$('#dtypes input').forEach((i) => i.addEventListener('change', () => { sel = i.value; $$('#dtypes .opt').forEach((o) => o.classList.toggle('on', o.contains(i))); sum(); }));
    sum();
    $('#place').onclick = () => {
      const t = totals(lines, types.find((x) => x._id === sel).fee);
      state.basket = [];
      view().innerHTML = `<div class="wrap narrow"><div class="state done">${icon('check')}<h2>Preview order complete</h2><p>Reference <code class="sku">PREVIEW-${Date.now().toString().slice(-6)}</code> · ${gbp(t.total)}</p><p class="muted">This was a preview. No order was sent, no payment taken and no stock changed.</p><a class="btn primary" href="#/">Back to parts</a> <a class="btn ghost" href="#/account">Order history</a></div></div>`;
    };
  }

  function realSignin() {
    if (state.user) { location.hash = '#/account'; return; }
    view().innerHTML = `<div class="wrap auth"><div class="panel auth-card">
        <h1>Trade sign in</h1>
        <p class="muted">Use the same email and password as the SPT app.</p>
        <form id="login"><label>Email<input type="email" name="email" required autocomplete="username"></label><label>Password<input type="password" name="pw" required autocomplete="current-password"></label><p class="err small" id="login-err" role="alert"></p><button class="btn primary block">Sign in</button></form>
        <p class="small">Forgot your password? Reset it in the SPT app. New to SPT? <a href="#/apply">Apply for a trade account</a></p>
      </div></div>`;
    const done = () => { renderHeader(); toast('Signed in'); location.hash = '#/'; };
    $('#login').onsubmit = async (e) => {
      e.preventDefault();
      const f = new FormData(e.target); const email = String(f.get('email')).trim();
      const b = $('#login button'); b.disabled = true; b.textContent = 'Signing in…'; $('#login-err').textContent = '';
      try {
        const r = await SPTA.login(email, String(f.get('pw')));
        if (r.token) return done();
        if (r.code === 'EMAIL_NOT_VERIFIED') throw new Error('Please verify your email address in the SPT app first, then sign in here.');
        if (!r.requireDeviceVerification) throw new Error(r.message || 'Sign-in did not work. Check your email and password.');
        $('.auth-card').innerHTML = `<h1>Check your email</h1><p class="muted">This is a new device, so SPT has sent a code to ${esc(r.email || email)}.</p>
          <form id="otp"><label>Code<input name="otp" required inputmode="numeric" autocomplete="one-time-code"></label><p class="err small" id="otp-err" role="alert"></p><button class="btn primary block">Confirm</button></form>`;
        $('#otp').onsubmit = async (ev) => {
          ev.preventDefault(); const ob = $('#otp button'); ob.disabled = true;
          try { await SPTA.verify(r.email || email, String(new FormData(ev.target).get('otp')).trim()); done(); }
          catch (err) { ob.disabled = false; $('#otp-err').textContent = err.message; }
        };
      } catch (err) { b.disabled = false; b.textContent = 'Sign in'; $('#login-err').textContent = err.message; }
    };
  }

  function signinPage() {
    if (REAL) return realSignin();
    if (LIVE) { view().innerHTML = liveOnly('Trade sign in', 'Trade accounts sign in on sptmanchester.co.uk or in the SPT app today. Sign-in on this design opens when SPT chooses it for sptmanchester.co.uk.', 'https://sptmanchester.co.uk/', 'Sign in on sptmanchester.co.uk'); return; }
    view().innerHTML = `<div class="wrap auth">
      <div class="panel auth-card">
        <h1>Trade sign in</h1>
        <p class="muted">Use the same login as the SPT app.</p>
        <form id="login"><label>Email<input type="email" name="email" required placeholder="you@business.co.uk"></label><label>Password<input type="password" name="pw" required></label><button class="btn primary block">Sign in</button></form>
        <p class="small"><a href="#/signin">Forgot password?</a> · New to SPT? <a href="#/apply">Apply for a trade account</a></p>
      </div>
      <div class="panel demo-card">
        <h3>${icon('user')} Preview accounts</h3>
        <p class="muted small">Sign-in is mocked. Pick an account to test each journey.</p>
        ${[['trade', 'Verified trade', 'Northern Phone Repairs Ltd · Standard price list'], ['special', 'Eligible special price', 'Mobile Medics Group · VIP list + 8% account discount'], ['pending', 'Pending application', 'Fix It Fast Bolton · cannot see prices'], ['guest', 'Guest', 'Browse only']].map(([k, t, s]) => `<button class="demo" data-acct="${k}"><b>${t}</b><small>${s}</small></button>`).join('')}
      </div></div>`;
    $('#login').onsubmit = (e) => { e.preventDefault(); toast('Mock sign-in: use a preview account on the right', 'warn'); };
    $$('[data-acct]').forEach((b) => b.onclick = () => switchAccount(b.dataset.acct, '#/'));
  }

  function applyPage() {
    if (REAL) { view().innerHTML = liveOnly('Apply for a trade account', 'Trade accounts are opened in the SPT app: download it, apply with your business details, and the SPT team reviews your application. Once approved, sign in here with the same email and password.', '#/signin', 'Sign in'); return; }
    if (LIVE) { view().innerHTML = liveOnly('Apply for a trade account', 'Trade applications are made on sptmanchester.co.uk or in the SPT app today. Nothing is sent from this test website.', 'https://sptmanchester.co.uk/', 'Apply on sptmanchester.co.uk'); return; }
    view().innerHTML = `<div class="wrap narrow">
      <h1>Apply for a trade account</h1>
      <p class="muted">For UK repair shops and mobile retailers. Applications are reviewed by the SPT team; prices unlock once approved.</p>
      <form class="panel" id="apply">
        <div class="form-grid">
          <label>Business name<input name="biz" required></label><label>Contact name<input name="name" required></label>
          <label>Email<input type="email" name="email" required></label><label>Phone<input name="phone" required></label>
          <label>Company number<input name="co" placeholder="Optional"></label><label>VAT number<input name="vat" placeholder="Optional"></label>
          <label class="full">Business address<input name="addr" required></label>
          <label>Business type<select name="type"><option>Repair shop</option><option>Mobile retailer</option><option>Online seller</option><option>Refurbisher</option></select></label>
          <label>Referral code<input name="ref" placeholder="Optional"></label>
          <label class="full">Proof of trade<input type="file" disabled><small class="muted">Upload is disabled in the preview.</small></label>
          <label class="check full"><input type="checkbox" required> I confirm this account is for business use</label>
        </div>
        <button class="btn primary">Submit application</button>
      </form></div>`;
    $('#apply').onsubmit = async (e) => {
      e.preventDefault();
      const btn = $('#apply button'); btn.disabled = true; btn.textContent = 'Submitting…';
      try { await API.register({}); view().innerHTML = `<div class="wrap narrow"><div class="state done">${icon('check')}<h2>Application received (preview)</h2><p>In the live site this goes to <code>/user/register</code> and the team reviews it. Nothing was sent.</p><button class="btn" data-acct="pending">View as pending applicant</button></div></div>`; $('[data-acct]').onclick = () => switchAccount('pending', '#/account'); }
      catch (err) { btn.disabled = false; btn.textContent = 'Submit application'; toast(err.message, 'warn'); }
    };
  }

  async function accountPage() {
    const u = state.user;
    if (!u) { location.hash = '#/signin'; return; }
    const st = userState();
    view().innerHTML = `<div class="wrap account">
      <h1>${esc(u.businessName)}</h1>
      <div class="acct-grid">
        <div class="panel">
          <h3>Account</h3>
          <dl><dt>Contact</dt><dd>${esc(u.name)}</dd><dt>Email</dt><dd>${esc(u.email)}</dd><dt>Status</dt><dd><span class="status ${st}">${st === 'approved' ? 'Verified trade' : st === 'pending' ? 'Pending review' : 'Unverified'}</span></dd>
          ${st === 'approved' ? `<dt>Price list</dt><dd>${tierName(u)}</dd><dt>Account discount</dt><dd>${u.discountType === 'none' ? 'None' : u.discountType === 'percentage' ? u.discountValue + '% off basket' : gbp(u.discountValue) + ' off basket'}</dd>` : ''}</dl>
          <button class="btn ghost sm" id="logout">Sign out</button>
        </div>
        <div class="panel">
          <h3>Order history</h3>
          <div id="orders">${st === 'approved' ? skeleton(3) : '<p class="muted">Orders appear here once your account is approved.</p>'}</div>
        </div>
      </div></div>`;
    $('#logout').onclick = () => { if (REAL) { SPTA.signOut(); renderHeader(); toast('Signed out'); location.hash = '#/'; } else switchAccount('guest', '#/'); };
    if (st !== 'approved') return;
    if (REAL) {
      try {
        const orders = await SPTA.orders(u._id);
        $('#orders').innerHTML = orders.length ? `<div class="table-scroll"><table class="orders"><thead><tr><th>Order</th><th>Date</th><th>Status</th><th>Items</th><th>Total</th></tr></thead><tbody>${orders.map((o) => `<tr><td><code class="sku">${esc(o.orderId || o._id || '')}</code></td><td>${o.createdAt ? new Date(o.createdAt).toLocaleDateString('en-GB') : ''}</td><td><span class="status">${esc(o.orderStatus || o.status || '')}</span></td><td>${Array.isArray(o.items) ? o.items.length : ''}</td><td>${o.total != null ? gbp(Number(o.total)) : ''}</td></tr>`).join('')}</tbody></table></div>` : '<p class="muted">No orders yet.</p>';
      } catch (e) { $('#orders').innerHTML = errorState(e); $('[data-retry]').onclick = accountPage; }
      return;
    }
    try {
      const orders = await API.orders();
      $('#orders').innerHTML = `<div class="table-scroll"><table class="orders"><thead><tr><th>Order</th><th>Date</th><th>Status</th><th>Items</th><th>Total</th></tr></thead><tbody>${orders.map((o) => `<tr><td><code class="sku">${o.id}</code></td><td>${o.date}</td><td><span class="status s-${o.status.split(' ')[0].toLowerCase()}">${o.status}</span></td><td>${o.items}</td><td>${gbp(o.total)}</td></tr>`).join('')}</tbody></table></div><p class="muted small">Sample orders (mock of /orders/user/:id).</p>`;
    } catch (e) { $('#orders').innerHTML = errorState(e); $('[data-retry]').onclick = accountPage; }
  }

  function contactPage() {
    view().innerHTML = `<div class="wrap narrow">
      <h1>Contact the trade desk</h1>
      <div class="two-col">
        <form class="panel" id="contact"><label>Name<input required></label><label>Email<input type="email" required></label><label>Order or SKU (optional)<input class="mono"></label><label>Message<textarea rows="5" required></textarea></label><button class="btn primary">Send message</button></form>
        <div class="panel"><h3>Trade counter</h3><p>Manchester · address to be confirmed from the live site.</p><p><b>Mon–Fri</b> 9:00–17:30<br><b>Sat</b> 10:00–14:00</p><p class="muted small">Phone, email and address are placeholders in this preview.</p></div>
      </div></div>`;
    $('#contact').onsubmit = async (e) => {
      e.preventDefault(); const b = $('#contact button'); b.disabled = true; b.textContent = 'Sending…';
      try { const r = await API.contact({}); $('#contact').innerHTML = `<div class="state done">${icon('check')}<h3>Message ready (preview)</h3><p>Ref ${r.ref}. In the live site this posts to <code>/website/contact</code>. Nothing was sent.</p></div>`; }
      catch (err) { b.disabled = false; b.textContent = 'Send message'; toast(err.message, 'warn'); }
    };
  }
  function deliveryPage() {
    view().innerHTML = `<div class="wrap narrow prose">
      <h1>Delivery & returns</h1>
      <div class="notice">${icon('alert')}<span>Placeholder wording for review — replace with SPT's approved policy text.</span></div>
      <h2>Delivery</h2>
      <table class="specs">${D.deliveryTypes.map((d) => `<tr><th>${esc(d.name)}</th><td>${esc(d.eta)}</td><td>${d.fee ? gbp(d.fee) : 'Free'}</td></tr>`).join('')}</table>
      <p>Orders placed before 4pm on a working day are dispatched the same day. Weekend and bank holiday orders dispatch the next working day.</p>
      <h2>Returns</h2>
      <ul><li>Dead-on-arrival parts: report within 30 days for a swap or credit.</li><li>Parts must be unfitted, undamaged and with protective films intact unless faulty.</li><li>Screens with broken glass or pulled flex cables cannot be accepted.</li><li>Start a return from your order history or contact the trade desk.</li></ul>
      <h2>Warranty</h2><p>Warranty periods are shown on each product page.</p>
    </div>`;
  }
  const notFoundHtml = (msg = 'Page not found') => `<div class="wrap narrow"><div class="state empty">${icon('search')}<h3>${esc(msg)}</h3><p>Try searching by model or SKU.</p><a class="btn primary" href="#/">Back to parts</a></div></div>`;

  /* ---------------- footer & preview panel ---------------- */
  function renderFooter() {
    if (T.footer) { $('#site-footer').innerHTML = T.footer(ctx()); applyLogo($('#site-footer')); return; }
    $('#site-footer').innerHTML = `<div class="wrap foot-grid">
      <div><a class="logo" href="#/"><span class="mark">SPT</span><span class="word">Smart Part Traders<small>Manchester · Trade</small></span></a><p class="muted small">Independent trade distributor of mobile parts and accessories. OEM trademarks belong to their owners.</p></div>
      <div><h4>Shop</h4><a href="#/">Parts</a><a href="#/accessories">Accessories</a><a href="#/quick-order">Quick Order</a></div>
      <div><h4>Trade</h4><a href="#/signin">Sign in</a><a href="#/apply">Apply for trade</a><a href="#/account">Order history</a></div>
      <div><h4>Help</h4><a href="#/contact">Contact</a><a href="#/delivery">Delivery & returns</a></div>
    </div><div class="wrap foot-base muted small">Private preview build · sample data · not the live site</div>`;
  }
  function switchAccount(k, go) {
    state.accountKey = k;
    renderHeader(); renderPreviewPanel();
    if (go && location.hash !== go) location.hash = go; else route();
    toast(k === 'guest' ? 'Signed out (guest)' : `Viewing as ${D.accounts[k].businessName}`);
  }
  function liveOnly(h, p, href, label) {
    return `<div class="wrap narrow"><div class="state empty">${icon('lock')}<h2>${esc(h)}</h2><p>${esc(p)}</p><p><a class="btn primary" href="${href}" rel="noopener">${esc(label)}</a></p></div></div>`;
  }
  function renderPreviewPanel() {
    if (LIVE) { const pp = $('#preview-panel'); if (pp) pp.remove(); return; }
    const k = state.accountKey;
    $('#preview-panel').innerHTML = `
      <button class="pp-toggle" aria-expanded="false">${icon('alert')}Preview</button>
      <div class="pp-body" hidden>
        <h5>Preview controls <small>not part of the site</small></h5>
        <label>View as<select id="pp-acct">${[['guest', 'Guest'], ['pending', 'Pending applicant'], ['trade', 'Verified trade'], ['special', 'Special-price trade']].map(([v, t]) => `<option value="${v}" ${v === k ? 'selected' : ''}>${t}</option>`).join('')}</select></label>
        <label>Network delay<select id="pp-lat">${[[0, 'None'], [450, 'Normal'], [1600, 'Slow (see loading)']].map(([v, t]) => `<option value="${v}" ${Number(localStorage.getItem('spt.latency') ?? 450) === v ? 'selected' : ''}>${t}</option>`).join('')}</select></label>
        <fieldset class="pp-sections"><legend>Sections (admin switches)</legend>${themeSections.map((d) => `<label class="check"><input type="checkbox" data-section="${d}" ${sectionSwitches()[d] !== false ? 'checked' : ''}>${DEPTS[d].label}</label>`).join('')}</fieldset>
        <button class="btn ghost sm block" id="pp-fail">Fail the next request</button>
        <button class="btn ghost sm block" id="pp-reset">Reset basket</button>
        <p class="muted small">All data is mocked. Nothing reaches the SPT backend.</p>
      </div>`;
    const t = $('.pp-toggle'); const b = $('.pp-body');
    t.onclick = () => { b.hidden = !b.hidden; t.setAttribute('aria-expanded', String(!b.hidden)); };
    $('#pp-acct').onchange = (e) => switchAccount(e.target.value);
    $('#pp-lat').onchange = (e) => localStorage.setItem('spt.latency', e.target.value);
    $('#pp-fail').onclick = () => { localStorage.setItem('spt.fail', '1'); toast('Next data request will fail', 'warn'); };
    $('#pp-reset').onclick = () => { state.basket = []; toast('Basket cleared'); route(); };
    $$('[data-section]').forEach((cb) => cb.onchange = () => {
      const sw = sectionSwitches();
      sw[cb.dataset.section] = cb.checked;
      if (!themeSections.some((d) => sw[d] !== false)) { cb.checked = true; sw[cb.dataset.section] = true; toast('At least one section stays on', 'warn'); }
      localStorage.setItem('spt.sections', JSON.stringify(sw));
      toast(`${DEPTS[cb.dataset.section].label} switched ${cb.checked ? 'on' : 'off'}`);
      renderFooter();
      route();
    });
  }

  /* Owner, 19 Dec: home pages show only a few models, taken in turn from the first brands (in the shop's order). */
  function homeModels(n = 12) {
    // A few models per brand, in the shop's brand order: those with parts listed first, newest first.
    const count = {};
    D.products.forEach((p) => (p.models || []).forEach((id) => { count[id] = (count[id] || 0) + 1; }));
    const pick = (l) => { const has = l.filter((m) => count[m.id]); return (has.length ? has : l).slice().sort((a, b) => (b.year || 0) - (a.year || 0)); };
    const byBrand = D.brands.map((b) => pick(D.models.filter((m) => m.brand === b.id))).filter((l) => l.length);
    const out = [];
    for (let i = 0; out.length < n && byBrand.some((l) => l[i]); i++) byBrand.forEach((l) => { if (l[i] && out.length < n) out.push(l[i]); });
    return out.length ? out : D.models.slice(0, n);
  }

  /* ---------------- theme context ---------------- */
  function ctx() {
    const u = state.user;
    const st = userState();
    return {
      D, API, icon, esc, gbp, modelName, catOf, thumb, stockBadge, compatChips, priceBlock, partRow, accCard, tierName,
      dept: currentDept, user: u, userState: st, canSeePrices: canSeePrices(),
      acctLabel: u ? esc(u.businessName) : 'Sign in',
      acctSub: u ? (st === 'approved' ? tierName(u) : st === 'pending' ? 'Pending approval' : 'Unverified') : 'Trade account',
      acctHref: u ? '#/account' : '#/signin',
      cats: DEPTS[currentDept].cats(),
      searchPlaceholder: DEPTS[currentDept].placeholder,
      // Sections switched on for this site, in theme order: [{ id, label, href, icon, on }]
      sections: liveSections().map((d) => ({ ...DEPTS[d], on: d === currentDept })),
      sectionOn,
      phoneCard: accCard,
      products: (ids) => ids.map((id) => D.products.find((p) => p.id === id)).filter(Boolean),
      homeModels,
    };
  }

  /* ---------------- router ---------------- */
  // An old or mistyped link opens the front page instead of an error (owner, 26 Dec).
  const toFront = () => { history.replaceState(null, '', location.pathname + location.search + '#/'); route(); };
  function route() {
    const h = location.hash.replace(/^#/, '') || '/';
    const [path, qs] = h.split('?');
    const params = Object.fromEntries(new URLSearchParams(qs || ''));
    const parts = path.split('/').filter(Boolean);
    const live = liveSections();
    const homes = { parts: partsHome, accessories: accHome, phones: phonesHome };
    let dept = live[0];
    let fn;
    if (!parts.length) { dept = live.includes('parts') ? 'parts' : live[0]; fn = homes[dept]; }
    else if (parts[0] === 'accessories' || parts[0] === 'phones') { dept = parts[0]; fn = homes[dept]; }
    else if (parts[0] === 'search') { dept = deptOf(params.dept); fn = () => listing(params); }
    else if (parts[0] === 'c') { dept = deptOf(parts[1]); fn = () => listing({ ...params, dept, category: parts[2] }); }
    else if (parts[0] === 'p') { const p = D.products.find((x) => x.id === parts[1]); dept = p ? p.dept : currentDept; fn = () => productPage(parts[1]); }
    else {
      dept = live.includes(currentDept) ? currentDept : live[0];
      fn = { 'quick-order': quickOrder, basket: basketPage, checkout: checkoutPage, 'order-done': orderDonePage, signin: signinPage, apply: applyPage, account: accountPage, orders: accountPage, contact: contactPage, delivery: deliveryPage }[parts[0]] || toFront;
      if (fn === toFront) { toFront(); return; }
    }
    // A section the admin has switched off (or this theme does not have) is not shown.
    if (!live.includes(dept)) {
      const off = DEPTS[dept] ? DEPTS[dept].label : 'This section';
      dept = live[0];
      fn = () => { view().innerHTML = `<div class="wrap narrow"><div class="state empty">${icon('lock')}<h3>${esc(off)} isn't available on this site</h3><p>Browse what we do stock.</p>${live.map((d) => `<a class="btn ${d === live[0] ? 'primary' : 'ghost'}" href="${DEPTS[d].href}">${DEPTS[d].label}</a>`).join(' ')}</div></div>`; };
    }
    currentDept = dept;
    document.body.dataset.dept = dept;
    document.body.dataset.sections = live.join(' ');
    renderHeader();
    window.scrollTo(0, 0);
    fn();
  }

  // Test websites only: the live hookup replaces this with a call that asks
  // the POS to publish this design to the main domain (owner confirms there).
  document.addEventListener('click', (e) => {
    const b = e.target.closest('[data-pick-design]');
    if (b && b.dataset.href) { location.href = b.dataset.href; return; }   // test websites: the POS asks the owner twice
    if (b) toast('Preview only: on the test website this button sends the design to sptmanchester.co.uk after the owner confirms', 'warn');
  });
  window.addEventListener('hashchange', route);
  // "Skip to content" moves down the page the reader is on.
  document.addEventListener('click', (e) => { if (!e.target.closest('a.skip')) return; e.preventDefault(); const v = view(); v.tabIndex = -1; v.focus({ preventScroll: true }); v.scrollIntoView(); });
  document.addEventListener('DOMContentLoaded', () => {
    if (T.id) document.body.classList.add('theme-' + T.id);
    // Back from a card check (3-D Secure): Stripe returns to /order-done; the site serves this page there.
    if (REAL && location.pathname === '/order-done') {
      const ok = new URLSearchParams(location.search).get('redirect_status');
      if (ok === 'succeeded' || ok === 'processing') state.basket = [];
      history.replaceState(null, '', '/' + (ok === 'succeeded' || ok === 'processing' ? '#/order-done' : '#/checkout'));
      if (ok && ok !== 'succeeded' && ok !== 'processing') setTimeout(() => toast('The payment was not completed. Please try again.', 'warn'), 300);
    }
    renderFooter(); renderPreviewPanel(); route();
    if (REAL) SPTA.refresh().then(() => renderHeader()).catch(() => renderHeader());
  });
})();
