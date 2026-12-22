// Shared postcode, delivery, checkout and home-page blocks for the three marketplace design previews.
// Each design themes these with CSS variables: --fx-acc, --fx-acc-ink, --fx-btn, --fx-btn-ink, --fx-r,
// --fx-soft, --fx-line, --fx-head, --fx-foot-bg, --fx-foot-ink, --fx-foot-mut. All shops, prices and couriers are samples.
window.FX = (() => {
  const R = RA;
  const AREAS = {
    BB: [53.79, -2.24, 'Burnley'], BL: [53.58, -2.43, 'Bolton'], M: [53.48, -2.24, 'Manchester'], LS: [53.80, -1.55, 'Leeds'],
    BD: [53.79, -1.75, 'Bradford'], HX: [53.72, -1.86, 'Halifax'], HD: [53.65, -1.78, 'Huddersfield'], WF: [53.68, -1.50, 'Wakefield'],
    OL: [53.54, -2.12, 'Oldham'], SK: [53.41, -2.16, 'Stockport'], WN: [53.55, -2.63, 'Wigan'], PR: [53.76, -2.70, 'Preston'],
    FY: [53.82, -3.05, 'Blackpool'], LA: [54.05, -2.80, 'Lancaster'], L: [53.41, -2.98, 'Liverpool'], WA: [53.39, -2.59, 'Warrington'],
    CH: [53.19, -2.89, 'Chester'], S: [53.38, -1.47, 'Sheffield'], HG: [54.00, -1.54, 'Harrogate'], YO: [53.96, -1.08, 'York'],
    HU: [53.74, -0.33, 'Hull'], NE: [54.97, -1.61, 'Newcastle'], NG: [52.95, -1.15, 'Nottingham'], DE: [52.92, -1.47, 'Derby'],
    LE: [52.63, -1.13, 'Leicester'], B: [52.48, -1.90, 'Birmingham'], CV: [52.41, -1.51, 'Coventry'], ST: [53.00, -2.18, 'Stoke'],
    BS: [51.45, -2.59, 'Bristol'], BA: [51.38, -2.36, 'Bath'], CF: [51.48, -3.18, 'Cardiff'], NP: [51.59, -3.00, 'Newport'],
    GL: [51.86, -2.24, 'Gloucester'], G: [55.86, -4.25, 'Glasgow'], PA: [55.85, -4.42, 'Paisley'], EH: [55.95, -3.19, 'Edinburgh'],
    E: [51.52, -0.05, 'London'], EC: [51.52, -0.10, 'London'], N: [51.57, -0.11, 'London'], NW: [51.55, -0.17, 'London'],
    SE: [51.47, -0.06, 'London'], SW: [51.46, -0.17, 'London'], W: [51.51, -0.22, 'London'], WC: [51.52, -0.12, 'London']
  };
  const DEF = [52.6, -1.6, 'your area'];
  let ns = 'fx', redraw = () => {};
  const mem = {};
  const ss = {
    get(k, d) { try { const v = localStorage.getItem(ns + k); return v ? JSON.parse(v) : (k in mem ? mem[k] : d); } catch (e) { return k in mem ? mem[k] : d; } },
    set(k, v) { mem[k] = v; try { localStorage.setItem(ns + k, JSON.stringify(v)); } catch (e) {} }
  };
  const esc = v => String(v ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const norm = p => String(p || '').toUpperCase().replace(/[^A-Z0-9]/g, '');
  const valid = p => /^[A-Z]{1,2}\d[A-Z\d]?(\d[A-Z]{2})?$/.test(norm(p));
  const fmt = p => { const n = norm(p); return n.length > 4 && /\d[A-Z]{2}$/.test(n) ? n.slice(0, -3) + ' ' + n.slice(-3) : n; };
  const pc = () => ss.get('pc', '');
  function where(p) { const a = (norm(p).match(/^[A-Z]{1,2}/) || [''])[0]; return AREAS[a] || AREAS[a[0]] || DEF; }
  function miles(w, s) {
    const r = Math.PI / 180, dLat = (s.lat - w[0]) * r, dLng = (s.lng - w[1]) * r;
    const a = Math.sin(dLat / 2) ** 2 + Math.cos(w[0] * r) * Math.cos(s.lat * r) * Math.sin(dLng / 2) ** 2;
    return Math.max(0.6, 3959 * 2 * Math.asin(Math.sqrt(a)) + ((s.id * 7 + norm(pc()).length) % 5) / 3);
  }
  const near = () => { const w = where(pc()); return R.sellers.map(s => ({ s, d: miles(w, s) })).sort((a, b) => a.d - b.d); };
  function opts(seller) {
    const list = [];
    if (pc()) {
      const d = miles(where(pc()), seller);
      if (d <= 25) list.push({ id: 'collect', name: 'Pick up in shop', sub: `${seller.name}, ${seller.town}, ${d.toFixed(1)} miles away. Ready in about 1 hour. Drop off your old phone for trade-in at the same visit.`, cost: 0, eta: 'Ready today' });
      if (d <= 15) list.push({ id: 'instant', name: 'Instant delivery', sub: 'Our courier partner brings it to your door, usually within 2 hours.', cost: 6.99, eta: 'Within 2 hours' });
      else if (d <= 45) list.push({ id: 'sameday', name: 'Same day courier', sub: 'Our courier partner delivers it to your door by 9pm today.', cost: 9.99, eta: 'Today by 9pm' });
    }
    list.push({ id: 'next', name: 'Next day tracked', sub: 'Order by 3pm for tracked delivery tomorrow.', cost: 4.99, eta: 'Tomorrow' });
    list.push({ id: 'std', name: 'Standard UK delivery', sub: 'Tracked delivery anywhere in the UK.', cost: 0, eta: '2 to 3 working days' });
    return list;
  }
  const costTxt = c => c ? R.money(c) : 'Free';

  // Postcode modal and header chip
  function modal() {
    if (document.getElementById('fxm')) return;
    const m = document.createElement('div');
    m.id = 'fxm'; m.className = 'fx-modal'; m.setAttribute('aria-hidden', 'true');
    document.body.appendChild(m);
  }
  function openPc() {
    const m = document.getElementById('fxm');
    m.innerHTML = `<div class="fx-mbox" role="dialog" aria-modal="true" aria-labelledby="fxmt"><button class="fx-x" data-fx="close" aria-label="Close">×</button>
      <h3 id="fxmt">Where are you?</h3><p>Enter your postcode and we'll show shops near you for pick up and drop off, instant courier delivery, and next day or standard UK delivery.</p>
      <form data-fx-form="pc" class="fx-row"><input class="fx-in" id="fxmpc" placeholder="e.g. BB11 1AA" aria-label="Postcode" value="${esc(pc())}" autocomplete="postal-code"><button class="fx-btn">Show options</button></form>
      <div class="fx-err" id="fxmerr"></div><button class="fx-link" data-fx="skip">Skip for now, I'll choose later</button></div>`;
    m.classList.add('open'); m.setAttribute('aria-hidden', 'false');
    setTimeout(() => { const i = document.getElementById('fxmpc'); i && i.focus(); }, 30);
  }
  const closePc = () => { const m = document.getElementById('fxm'); m.classList.remove('open'); m.setAttribute('aria-hidden', 'true'); };
  function setPc(v, errEl) {
    if (!valid(v)) { if (errEl) errEl.textContent = 'Please enter a full UK postcode, like BB11 1AA.'; return false; }
    ss.set('pc', fmt(v)); return true;
  }

  // Blocks used on product pages
  function deliveryBox(o) {
    const head = pc() ? `<div class="fx-dh"><span>Delivery to <b>${esc(pc())}</b> (${where(pc())[2]})</span><button class="fx-link" data-fx="pc">Change</button></div>`
      : `<form class="fx-row" data-fx-form="pc"><input class="fx-in" placeholder="Enter postcode" aria-label="Postcode for delivery options"><button class="fx-btn2">Check</button></form><div class="fx-note">Add your postcode to see pick up in a nearby shop and instant delivery.</div>`;
    return `<div class="fx-dbox"><div class="fx-dt">Delivery and collection options</div>${head}
      <ul class="fx-dl">${opts(o.seller).map(x => `<li><span class="fx-ico fx-${x.id}"></span><div><b>${x.name}</b> <em>${x.eta}</em><div>${x.sub}</div></div><b class="fx-cost">${costTxt(x.cost)}</b></li>`).join('')}</ul></div>`;
  }
  function badge(o) {
    if (!pc()) return '';
    const ids = opts(o.seller).map(x => x.id), d = miles(where(pc()), o.seller).toFixed(1);
    if (ids.includes('collect')) return `<span class="fx-badge">Pick up today, ${d} mi${ids.includes('instant') ? ' · instant delivery' : ''}</span>`;
    if (ids.includes('sameday')) return `<span class="fx-badge">Same day courier</span>`;
    return '';
  }

  // Home page blocks
  function nearBlock() {
    if (!pc()) return `<div class="fx-near0"><p>Enter your postcode to see Repair Access shops near you, with pick up, drop off and instant delivery.</p>
      <form class="fx-row" data-fx-form="pc"><input class="fx-in" placeholder="Your postcode" aria-label="Your postcode"><button class="fx-btn">Find shops near me</button></form></div>`;
    return `<div class="fx-dh"><span>Showing shops near <b>${esc(pc())}</b></span><button class="fx-link" data-fx="pc">Change postcode</button></div>
      <div class="fx-shops">${near().slice(0, 4).map(({ s, d }) => `<div class="fx-shop"><div class="fx-sd">${d.toFixed(1)} mi</div><b>${s.name}</b><div class="fx-mut">${s.town} · ★ ${s.rating} · ${s.years} years on Repair Access</div>
        <div class="fx-chips">${d <= 25 ? '<span>Pick up</span><span>Drop off</span>' : ''}${d <= 15 ? '<span>Instant delivery</span>' : d <= 45 ? '<span>Same day courier</span>' : ''}<span>Repairs</span><span>Trade-in</span></div></div>`).join('')}</div>`;
  }
  const deliveryCards = () => `<div class="fx-cards4">${[
    ['collect', 'Pick up in shop', 'Free. Collect from a shop near you, often within an hour, and drop off your old phone at the same time.'],
    ['instant', 'Instant delivery', 'From £6.99. Our courier partner brings it to your door, usually within 2 hours, when a shop is close by.'],
    ['next', 'Next day tracked', '£4.99. Order by 3pm and it arrives tomorrow, anywhere in the UK.'],
    ['std', 'Standard UK delivery', 'Free. Tracked delivery in 2 to 3 working days, wherever you are.']].map(([id, t, d]) => `<div class="fx-c"><span class="fx-ico fx-${id}"></span><b>${t}</b><p>${d}</p></div>`).join('')}</div>`;
  const howCards = () => `<div class="fx-cards4 fx-how">${[
    ['Choose your phone', 'Pick a model, grade and storage. Every listing shows the shops selling it.'],
    ['Compare shops', 'See each shop\u2019s price, battery, warranty and rating side by side.'],
    ['Pick delivery', 'Collect nearby, get it by courier within hours, or have it posted.'],
    ['Enjoy it, covered', '12 month warranty and 30 day returns, whichever shop you buy from.']].map(([t, d], i) => `<div class="fx-c"><span class="fx-n">${i + 1}</span><b>${t}</b><p>${d}</p></div>`).join('')}</div>`;
  function tradeIn() {
    return `<div class="fx-ti"><label>Your phone<select class="fx-in" id="fxtim">${R.products.map(p => `<option value="${p.id}">${p.name}</option>`).join('')}</select></label>
      <label>Its condition<select class="fx-in" id="fxtic"><option value="1">Like new</option><option value=".85">Good</option><option value=".65">Cracked screen</option><option value=".4">Not working</option></select></label>
      <div class="fx-tio"><span>Shops near you pay up to</span><b id="fxtiv">${R.money(tiVal())}</b><small>Quote held for 14 days. Drop it off at a shop or post it free.</small></div></div>`;
  }
  function tiVal() { const m = document.getElementById('fxtim'), c = document.getElementById('fxtic'); const p = R.find(m ? m.value : R.products[0].id); return Math.round(p.base * 0.48 * (c ? +c.value : 1)); }
  const repairs = () => `<div class="fx-rep">${[['Screen replacement', 59], ['Battery replacement', 39], ['Charging port', 45], ['Back glass', 49], ['Camera repair', 55], ['Water damage check', 25]].map(([t, p]) => `<div class="fx-c"><b>${t}</b><span>from £${p}</span><button class="fx-btn2" data-fx="pc">Book near me</button></div>`).join('')}</div>`;
  const gradeCards = () => `<div class="fx-cards4">${R.grades.map(g => `<div class="fx-c"><span class="fx-g">${g.short}</span><b>${g.name}</b><p>${g.note} Battery ${g.bat}.</p></div>`).join('')}</div>`;
  const faq = () => `<div class="fx-faq">${[
    ['Who am I buying from?', 'From an independent UK repair shop that uses Repair Access. Each shop is checked before it can sell, and its name and rating are shown on every offer.'],
    ['Why do you ask for my postcode?', 'So we can show shops near you for pick up and drop off, and whether instant courier delivery reaches you. Standard UK delivery works everywhere.'],
    ['How does instant delivery work?', 'When a shop is close to you, our courier partner collects your phone from the shop and brings it to your door, usually within 2 hours.'],
    ['What warranty do I get?', 'At least 12 months on every device, whichever shop sells it. Some shops offer 24 months.'],
    ['Can I return it?', 'Yes, within 30 days. Post it back free or drop it off at the shop you bought from.'],
    ['Can I sell my old phone at the same time?', 'Yes. Get a quote, then drop it off when you collect, or send it free by post.']].map(([q, a]) => `<details><summary>${q}</summary><p>${a}</p></details>`).join('')}</div>`;
  const guides = () => `<div class="fx-cards3">${[['Which iPhone should I buy refurbished?', 'Buying guide'], ['What do refurbished grades really mean?', 'Explainer'], ['How to check battery health on any phone', 'How to']].map(([t, k], i) => `<a class="fx-guide" href="#home"><div class="fx-gimg">${R.phone(R.products[i * 3 % R.products.length], 1, 90)}</div><span>${k}</span><b>${t}</b></a>`).join('')}</div>`;

  function footer(label) {
    const col = (h, items) => `<div><h4>${h}</h4>${items.map(([t, l]) => `<a href="#${l || 'home'}">${t}</a>`).join('')}</div>`;
    return `<div class="fx-fwrap"><div class="fx-ftop"><div class="fx-fbrand"><b class="fx-flogo">Repair Access</b><p>Refurbished phones, tablets and repairs from independent UK repair shops, all in one place.</p>
      <form class="fx-row" data-fx-form="news"><input class="fx-in" type="email" placeholder="Your email for deals" aria-label="Email for deals"><button class="fx-btn">Sign up</button></form><div class="fx-fmsg" id="fxnews"></div>
      <div class="fx-apps"><span>App for iPhone, coming soon</span><span>App for Android, coming soon</span></div></div>
      <div class="fx-fcols">${col('Shop', [['Refurbished iPhones', 'apple'], ['Refurbished Samsung', 'samsung'], ['Google Pixel', 'google'], ['Tablets', 'tablets'], ['Phones under £300', 'under300'], ['All deals', 'deals']])}
      ${col('Services', [['Sell my phone', 'sell'], ['Book a repair', 'shops'], ['Find a shop near me', 'shops'], ['Pick up and drop off', 'shops'], ['Instant delivery'], ['Gift cards']])}
      ${col('Help', [['Delivery options'], ['Returns and refunds'], ['Warranty claims'], ['Our grades'], ['Track my order', 'account'], ['Contact us']])}
      ${col('For shops', [['Sell on Repair Access'], ['Seller login'], ['Fees'], ['Seller help centre'], ['Repair Access POS']])}
      ${col('About', [['About us'], ['How we check shops'], ['Careers'], ['Press'], ['Blog']])}</div></div>
      <div class="fx-fmid"><div><b>Popular searches</b><div class="fx-tags">${['iPhone 15', 'iPhone 14', 'iPhone 13', 'Galaxy S24', 'Galaxy A54', 'Pixel 8', 'iPad 10th gen', 'Cheap iPhone', 'Phones near me', 'Screen repair'].map(t => `<a href="#deals">${t}</a>`).join('')}</div></div>
      <div><b>Ways to pay</b><div class="fx-tags fx-pay">${['Visa', 'Mastercard', 'Amex', 'PayPal', 'Apple Pay', 'Google Pay', 'Klarna'].map(t => `<span>${t}</span>`).join('')}</div></div>
      <div><b>Follow us</b><div class="fx-tags">${['Facebook', 'Instagram', 'TikTok', 'YouTube', 'X'].map(t => `<a href="#home">${t}</a>`).join('')}</div></div></div>
      <div class="fx-fbot"><span>© 2026 Repair Access. Company number, VAT number and registered address to be added.</span><span><a href="#home">Terms</a> · <a href="#home">Privacy</a> · <a href="#home">Cookies</a> · <a href="#home">Accessibility</a></span></div>
      <p class="fx-sample">${label} Shops, phones, prices, ratings and courier services shown are sample data.</p></div>`;
  }

  // Checkout
  const STEPS = ['Your details', 'Delivery', 'Address', 'Payment', 'Review'];
  const blank = () => ({ step: 0, email: '', first: '', last: '', phone: '', line1: '', line2: '', town: '', pay: 'card', del: {}, terms: false, err: '' });
  const co = () => Object.assign(blank(), ss.get('co', {}));
  const saveCo = c => ss.set('co', c);
  function groups() {
    const g = {};
    R.cart.items().forEach(i => { (g[i.o.seller.id] = g[i.o.seller.id] || { s: i.o.seller, items: [] }).items.push(i); });
    return Object.values(g);
  }
  function chosen(c, grp) {
    const list = opts(grp.s), id = c.del[grp.s.id];
    return list.find(x => x.id === id) || list.find(x => x.id === 'std');
  }
  const needsAddress = c => groups().some(g => chosen(c, g).id !== 'collect');
  function totals(c) {
    const sub = R.cart.total(), del = groups().reduce((a, g) => a + chosen(c, g).cost, 0);
    return { sub, del, tot: sub + del };
  }
  function summary(c) {
    const t = totals(c);
    return `<aside class="fx-sum"><div class="fx-st">Order summary</div>${groups().map(g => `<div class="fx-sg"><div class="fx-mut">From ${g.s.name}</div>${g.items.map(i => `<div class="fx-si">${R.phone(i.o.p, i.ci, 46)}<div>${i.o.p.name} ${i.o.p.storage[i.o.st]}GB<small>${R.grades[i.o.gi].name} · ${i.o.p.colors[i.ci][0]} · qty ${i.qty}</small></div><b>${R.money(i.o.price * i.qty)}</b></div>`).join('')}
      ${c.step > 0 ? `<div class="fx-sdel">${chosen(c, g).name}<span>${costTxt(chosen(c, g).cost)}</span></div>` : ''}</div>`).join('')}
      <div class="fx-tr"><span>Items</span><span>${R.money(t.sub)}</span></div><div class="fx-tr"><span>Delivery</span><span>${c.step > 0 ? costTxt(t.del) : 'Chosen next'}</span></div>
      <div class="fx-tr fx-tt"><span>Total</span><span>${R.money(t.tot)}</span></div><div class="fx-safe">Secure checkout. 12 month warranty and 30 day returns on every item.</div></aside>`;
  }
  const field = (c, id, label, type = 'text', ac = '') => `<label class="fx-f"><span>${label}</span><input class="fx-in" data-fx-in="${id}" type="${type}" value="${esc(c[id])}" ${ac ? `autocomplete="${ac}"` : ''}></label>`;
  function stepBody(c) {
    if (c.step === 0) return `<h3>Your details</h3><p class="fx-mut">We'll send your order updates here. Already shopped with us? <a href="#checkout" class="fx-link">Sign in</a></p>
      <div class="fx-fg">${field(c, 'email', 'Email', 'email', 'email')}${field(c, 'phone', 'Mobile number', 'tel', 'tel')}${field(c, 'first', 'First name', 'text', 'given-name')}${field(c, 'last', 'Last name', 'text', 'family-name')}</div>
      <div class="fx-note">Your mobile number lets the courier or shop text you when your order is on its way or ready to collect.</div>`;
    if (c.step === 1) return `<h3>How would you like to get it?</h3>
      <form class="fx-row" data-fx-form="pc"><input class="fx-in" value="${esc(pc())}" placeholder="Your postcode" aria-label="Your postcode"><button class="fx-btn2">${pc() ? 'Update' : 'Show options'}</button></form>
      ${pc() ? `<div class="fx-note">Options for <b>${esc(pc())}</b> (${where(pc())[2]}). Each shop sends its own parcel, so you choose for each one.</div>` : '<div class="fx-note">Add your postcode to see pick up in a nearby shop and instant delivery. Next day and standard delivery work anywhere in the UK.</div>'}
      ${groups().map(g => `<fieldset class="fx-grp"><legend>From ${g.s.name}, ${g.s.town} · ${g.items.reduce((a, i) => a + i.qty, 0)} item${g.items.reduce((a, i) => a + i.qty, 0) > 1 ? 's' : ''}</legend>
        ${opts(g.s).map(x => `<label class="fx-opt ${chosen(c, g).id === x.id ? 'on' : ''}"><input type="radio" name="fxd${g.s.id}" data-fx-del="${g.s.id}" value="${x.id}" ${chosen(c, g).id === x.id ? 'checked' : ''}><span class="fx-ico fx-${x.id}"></span><div><b>${x.name}</b> <em>${x.eta}</em><small>${x.sub}</small></div><b>${costTxt(x.cost)}</b></label>`).join('')}</fieldset>`).join('')}`;
    if (c.step === 2) return needsAddress(c) ? `<h3>Delivery address</h3><div class="fx-fg">${field(c, 'line1', 'Address line 1', 'text', 'address-line1')}${field(c, 'line2', 'Address line 2 (optional)', 'text', 'address-line2')}${field(c, 'town', 'Town or city', 'text', 'address-level2')}
      <label class="fx-f"><span>Postcode</span><input class="fx-in" value="${esc(pc())}" disabled></label></div><div class="fx-note">To change the postcode, go back to Delivery, because the options depend on it.</div>`
      : `<h3>No address needed</h3><p>You're picking everything up in shop. We'll text you when it's ready to collect, and the shop will check your name when you arrive.</p>`;
    if (c.step === 3) return `<h3>How would you like to pay?</h3>${[['card', 'Debit or credit card', 'Visa, Mastercard, Amex'], ['paypal', 'PayPal', 'Pay with your PayPal account'], ['wallet', 'Apple Pay or Google Pay', 'Pay with your phone or watch'], ['klarna', 'Pay in 3 with Klarna', 'Three payments, subject to Klarna\u2019s checks']].map(([id, t, d]) => `<label class="fx-opt ${c.pay === id ? 'on' : ''}"><input type="radio" name="fxpay" data-fx-in="pay" value="${id}" ${c.pay === id ? 'checked' : ''}><div><b>${t}</b><small>${d}</small></div></label>`).join('')}
      <div class="fx-note">In the real site, card details go on the payment provider's secure page. Nothing is charged in this preview.</div>`;
    const t = totals(c);
    return `<h3>Check your order</h3><div class="fx-rev"><div><span class="fx-mut">Contact</span><b>${esc(c.first)} ${esc(c.last)}</b><div>${esc(c.email)} · ${esc(c.phone)}</div><button class="fx-link" data-fx-step="0">Edit</button></div>
      ${groups().map(g => `<div><span class="fx-mut">From ${g.s.name}</span><b>${chosen(c, g).name}, ${chosen(c, g).eta}</b><div>${g.items.map(i => `${i.qty} × ${i.o.p.name}`).join(', ')}</div><button class="fx-link" data-fx-step="1">Edit</button></div>`).join('')}
      <div><span class="fx-mut">${needsAddress(c) ? 'Address' : 'Collection'}</span><b>${needsAddress(c) ? `${esc(c.line1)}${c.line2 ? ', ' + esc(c.line2) : ''}, ${esc(c.town)} ${esc(pc())}` : 'Pick up in shop'}</b><button class="fx-link" data-fx-step="2">Edit</button></div>
      <div><span class="fx-mut">Payment</span><b>${{ card: 'Card', paypal: 'PayPal', wallet: 'Apple Pay or Google Pay', klarna: 'Pay in 3 with Klarna' }[c.pay]}</b><button class="fx-link" data-fx-step="3">Edit</button></div></div>
      <label class="fx-tick"><input type="checkbox" data-fx-in="terms" ${c.terms ? 'checked' : ''}> I agree to the Repair Access terms and each shop's returns policy</label>
      <div class="fx-tr fx-tt"><span>To pay</span><span>${R.money(t.tot)}</span></div>`;
  }
  function checkout() {
    if (!R.cart.count()) return `<div class="fx-co"><div class="fx-empty"><h3>Your basket is empty</h3><a class="fx-btn" href="#deals">Shop phones</a></div></div>`;
    const c = co();
    return `<div class="fx-co"><a class="fx-link" href="#cart">‹ Back to basket</a><h2 class="fx-h">Checkout</h2>
      <ol class="fx-steps">${STEPS.map((s, i) => `<li class="${i === c.step ? 'on' : i < c.step ? 'done' : ''}">${i < c.step ? `<button data-fx-step="${i}">${i + 1}. ${s}</button>` : `<span>${i + 1}. ${s}</span>`}</li>`).join('')}</ol>
      <div class="fx-grid"><section class="fx-main">${stepBody(c)}<div class="fx-err" role="alert">${esc(c.err)}</div>
      <div class="fx-nav">${c.step ? '<button class="fx-btn2" data-fx="back">Back</button>' : '<span></span>'}<button class="fx-btn" data-fx="${c.step === 4 ? 'place' : 'next'}">${c.step === 4 ? 'Place order' : c.step === 3 ? 'Review order' : 'Continue'}</button></div></section>${summary(c)}</div></div>`;
  }
  function check(c) {
    if (c.step === 0) {
      if (!/^\S+@\S+\.\S+$/.test(c.email)) return 'Please enter a valid email address.';
      if (!c.first.trim() || !c.last.trim()) return 'Please enter your first and last name.';
      if (c.phone.replace(/\D/g, '').length < 10) return 'Please enter a mobile number so we can text you updates.';
    }
    if (c.step === 1 && !pc()) return 'Please enter your postcode so we can show delivery options.';
    if (c.step === 2 && needsAddress(c) && (!c.line1.trim() || !c.town.trim())) return 'Please enter your address and town.';
    if (c.step === 4 && !c.terms) return 'Please tick the box to agree to the terms.';
    return '';
  }
  function place(c) {
    const order = { no: 'RA-' + String(Math.floor(100000 + Math.random() * 900000)), first: c.first, email: c.email, pc: pc(),
      addr: needsAddress(c) ? `${c.line1}${c.line2 ? ', ' + c.line2 : ''}, ${c.town} ${pc()}` : '',
      parcels: groups().map(g => ({ shop: g.s.name, town: g.s.town, m: chosen(c, g), items: g.items.map(i => `${i.qty} × ${i.o.p.name} ${i.o.p.storage[i.o.st]}GB, ${R.grades[i.o.gi].name}`) })),
      total: totals(c).tot };
    ss.set('order', order); R.cart.clear(); saveCo(Object.assign(blank(), { email: c.email, first: c.first, last: c.last, phone: c.phone }));
    location.hash = 'done';
  }
  function done() {
    const o = ss.get('order', null);
    if (!o) return `<div class="fx-co"><div class="fx-empty"><h3>No order yet</h3><a class="fx-btn" href="#deals">Shop phones</a></div></div>`;
    return `<div class="fx-co"><div class="fx-done"><span class="fx-tickbig">✓</span><h2 class="fx-h">Thanks ${esc(o.first)}, your order is placed</h2><p>Order <b>${o.no}</b>. We've sent a confirmation to ${esc(o.email)}. Total paid ${R.money(o.total)}.</p></div>
      ${o.parcels.map((p, i) => `<div class="fx-parcel"><div class="fx-dh"><span><b>Parcel ${i + 1} of ${o.parcels.length}</b>, from ${p.shop}, ${p.town}</span><span class="fx-badge">${p.m.name}</span></div>
        <div class="fx-mut">${p.items.join('<br>')}</div>
        <ol class="fx-track">${(p.m.id === 'collect' ? ['Order placed', 'Shop is preparing it', 'Ready to collect', 'Collected'] : p.m.id === 'instant' || p.m.id === 'sameday' ? ['Order placed', 'Shop is preparing it', 'Courier on the way', 'Delivered'] : ['Order placed', 'Shop is packing it', 'On its way', 'Delivered']).map((s, j) => `<li class="${j === 0 ? 'on' : ''}">${s}</li>`).join('')}</ol>
        <div class="fx-note">${p.m.id === 'collect' ? `We'll text you when it's ready. Bring your order number to ${p.shop}.` : `Expected: ${p.m.eta}. ${o.addr ? 'To ' + esc(o.addr) + '.' : ''}`}</div></div>`).join('')}
      <div class="fx-nav"><a class="fx-btn2" href="#home">Back to home</a><a class="fx-btn" href="#deals">Keep shopping</a></div></div>`;
  }

  const css = `
.fx-modal{position:fixed;inset:0;background:rgba(0,0,0,.5);display:none;place-items:center;z-index:50;padding:16px}.fx-modal.open{display:grid}
.fx-mbox{background:#fff;color:#111;border-radius:var(--fx-r,14px);padding:26px;max-width:460px;width:100%;position:relative}
.fx-mbox h3{font-family:var(--fx-head,inherit);font-size:26px;margin:0 0 6px}.fx-mbox p{margin:0 0 14px;color:#555}
.fx-x{position:absolute;right:10px;top:10px;width:44px;height:44px;border:0;background:var(--fx-soft,#f3f3f5);border-radius:99px;font-size:22px;cursor:pointer}
.fx-row{display:flex;gap:8px;flex-wrap:wrap}.fx-row .fx-in{flex:1 1 160px}
.fx-in{font:inherit;font-size:16px;border:1.5px solid var(--fx-line,#ddd);border-radius:calc(var(--fx-r,14px)*.6);padding:11px 12px;min-height:46px;background:#fff;color:#111;width:100%}
.fx-in:focus{outline:3px solid var(--fx-acc,#000);outline-offset:1px}
.fx-btn,.fx-btn2{display:inline-flex;align-items:center;justify-content:center;font:inherit;font-weight:700;min-height:46px;padding:10px 20px;border-radius:var(--fx-br,var(--fx-r,12px));cursor:pointer;border:2px solid var(--fx-btn,#000);text-decoration:none}
.fx-btn{background:var(--fx-btn,#000);color:var(--fx-btn-ink,#fff)}.fx-btn2{background:#fff;color:var(--fx-btn,#000)}
.fx-link{background:none;border:0;color:var(--fx-acc,#000);text-decoration:underline;font:inherit;font-weight:600;cursor:pointer;padding:8px 0;min-height:36px}
.fx-err{color:#c0182a;font-weight:600;min-height:4px;margin-top:8px}.fx-note{font-size:14px;color:#555;margin:10px 0}.fx-mut{color:#666;font-size:14px}
.fx-dbox{border:1.5px solid var(--fx-line,#ddd);border-radius:var(--fx-r,14px);padding:14px;margin-top:16px;background:#fff}
.fx-dt{font-weight:800;margin-bottom:8px;font-family:var(--fx-head,inherit)}
.fx-dh{display:flex;justify-content:space-between;gap:10px;align-items:center;flex-wrap:wrap;font-size:15px}
.fx-dl{list-style:none;padding:0;margin:8px 0 0}.fx-dl li{display:grid;grid-template-columns:28px minmax(0,1fr) auto;gap:10px;padding:10px 0;border-top:1px solid var(--fx-line,#eee);font-size:14px;align-items:start}
.fx-dl em,.fx-opt em{font-style:normal;color:var(--fx-acc,#000);font-weight:700;font-size:13px;margin-left:4px}
.fx-ico{width:26px;height:26px;border-radius:8px;background:var(--fx-soft,#eee);display:inline-block;position:relative;flex:none}
.fx-ico::after{position:absolute;inset:0;display:grid;place-items:center;font-size:14px;font-weight:800;color:var(--fx-acc,#000)}
.fx-collect::after{content:"\\2302"}.fx-instant::after{content:"\\00BB"}.fx-sameday::after{content:"\\25F7"}.fx-next::after{content:"1"}.fx-std::after{content:"\\2709"}
.fx-badge{display:inline-block;background:var(--fx-acc,#000);color:var(--fx-acc-ink,#fff);font-size:12px;font-weight:700;border-radius:99px;padding:3px 10px}
.fx-near0{display:grid;gap:10px;max-width:620px}
.fx-shops{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:12px;margin-top:12px}
.fx-shop{background:#fff;color:#111;border:1px solid var(--fx-line,#ddd);border-radius:var(--fx-r,14px);padding:14px;position:relative}
.fx-sd{position:absolute;top:12px;right:12px;font-weight:800;color:var(--fx-acc,#000)}
.fx-chips{display:flex;flex-wrap:wrap;gap:4px;margin-top:8px}.fx-chips span{font-size:12px;background:var(--fx-soft,#f2f2f2);border-radius:99px;padding:2px 8px}
.fx-cards4{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:14px;margin-top:14px}.fx-cards3{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:14px;margin-top:14px}
.fx-c{background:var(--fx-card,var(--fx-soft,#f4f4f6));color:#111;border-radius:var(--fx-r,14px);padding:18px}.fx-c b{display:block;font-size:17px;margin:8px 0 4px}.fx-c p{margin:0;font-size:14px;color:#555}
.fx-n,.fx-g{display:inline-grid;place-items:center;width:38px;height:38px;border-radius:99px;background:var(--fx-acc,#000);color:var(--fx-acc-ink,#fff);font-weight:800}
.fx-ti{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr) minmax(0,1.1fr);gap:12px;align-items:end;margin-top:14px}.fx-ti label{display:grid;gap:4px;font-weight:700;font-size:14px}
.fx-tio{background:var(--fx-acc,#000);color:var(--fx-acc-ink,#fff);border-radius:var(--fx-r,14px);padding:14px}.fx-tio b{display:block;font-size:30px;line-height:1.1}.fx-tio small{display:block;opacity:.85}
.fx-rep{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px;margin-top:14px}.fx-rep .fx-c{display:grid;gap:6px}.fx-rep span{font-weight:800;color:var(--fx-acc,#000)}
.fx-faq{display:grid;gap:8px;margin-top:14px}.fx-faq details{border:1px solid var(--fx-line,#ddd);border-radius:var(--fx-r,12px);padding:4px 16px;background:#fff;color:#111}
.fx-faq summary{cursor:pointer;font-weight:700;padding:12px 0;min-height:44px}.fx-faq p{margin:0 0 14px;color:#555}
.fx-guide{display:block;background:#fff;color:#111;border:1px solid var(--fx-line,#ddd);border-radius:var(--fx-r,14px);overflow:hidden;text-decoration:none}
.fx-gimg{background:var(--fx-soft,#f3f3f3);display:grid;place-items:center;padding:12px}.fx-guide span{display:block;padding:12px 14px 0;font-size:13px;color:var(--fx-acc,#000);font-weight:700}.fx-guide b{display:block;padding:2px 14px 14px}
.fx-fwrap{max-width:1240px;margin:0 auto;padding:0 16px}.fx-ftop{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,2.4fr);gap:28px}
.fx-flogo{font-size:24px;font-family:var(--fx-head,inherit)}.fx-fbrand p{color:var(--fx-foot-mut,#aaa)}.fx-fmsg{font-size:14px;margin-top:6px}
.fx-apps{display:flex;gap:8px;flex-wrap:wrap;margin-top:14px}.fx-apps span{border:1px solid var(--fx-foot-mut,#888);border-radius:10px;padding:8px 12px;font-size:13px}
.fx-fcols{display:grid;grid-template-columns:repeat(5,minmax(0,1fr));gap:16px}.fx-fcols h4{margin:0 0 8px;color:var(--fx-foot-ink,#fff);font-family:var(--fx-head,inherit)}
.fx-fcols a{display:block;padding:5px 0;color:var(--fx-foot-mut,#bbb);text-decoration:none;font-size:14px}
.fx-fmid{display:grid;grid-template-columns:minmax(0,2fr) minmax(0,1.4fr) minmax(0,1fr);gap:20px;border-top:1px solid rgba(128,128,128,.35);border-bottom:1px solid rgba(128,128,128,.35);margin:26px 0 16px;padding:20px 0}
.fx-tags{display:flex;flex-wrap:wrap;gap:6px;margin-top:8px}.fx-tags a,.fx-tags span{border:1px solid rgba(128,128,128,.5);border-radius:99px;padding:4px 10px;font-size:13px;color:inherit;text-decoration:none}
.fx-fbot{display:flex;justify-content:space-between;gap:10px;flex-wrap:wrap;font-size:13px;color:var(--fx-foot-mut,#aaa)}.fx-fbot a{color:inherit}.fx-sample{font-size:12px;color:var(--fx-foot-mut,#999);margin-top:12px}
.fx-co{max-width:1240px;margin:0 auto;padding:16px}.fx-h{font-family:var(--fx-head,inherit);font-size:clamp(26px,4vw,36px);margin:6px 0 12px}
.fx-steps{display:flex;gap:6px;list-style:none;padding:0;margin:0 0 18px;overflow-x:auto}.fx-steps li{flex:none}
.fx-steps span,.fx-steps button{display:block;padding:8px 14px;border-radius:99px;background:var(--fx-soft,#f1f1f1);font:inherit;font-size:14px;border:0;color:#333;min-height:38px}
.fx-steps li.on span{background:var(--fx-btn,#000);color:var(--fx-btn-ink,#fff);font-weight:700}.fx-steps li.done button{background:var(--fx-acc,#000);color:var(--fx-acc-ink,#fff);cursor:pointer}
.fx-grid{display:grid;grid-template-columns:minmax(0,1.6fr) minmax(0,1fr);gap:22px;align-items:start}
.fx-main{background:#fff;color:#111;border:1.5px solid var(--fx-line,#ddd);border-radius:var(--fx-r,14px);padding:20px}.fx-main h3{font-family:var(--fx-head,inherit);font-size:22px;margin:0 0 10px}
.fx-fg{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px}.fx-f{display:grid;gap:4px;font-size:14px;font-weight:700}
.fx-grp{border:0;padding:0;margin:16px 0 0}.fx-grp legend{font-weight:800;margin-bottom:8px}
.fx-opt{display:grid;grid-template-columns:auto auto minmax(0,1fr) auto;gap:10px;align-items:center;border:1.5px solid var(--fx-line,#ddd);border-radius:calc(var(--fx-r,14px)*.8);padding:12px;margin-bottom:8px;cursor:pointer}
.fx-opt.on{border-color:var(--fx-acc,#000);box-shadow:inset 0 0 0 1px var(--fx-acc,#000);background:var(--fx-sel,#fff)}.fx-opt small{display:block;color:#555;font-size:13px}.fx-opt input{width:20px;height:20px;accent-color:var(--fx-acc,#000)}
.fx-opt:not(:has(.fx-ico)){grid-template-columns:auto minmax(0,1fr)}
.fx-nav{display:flex;justify-content:space-between;gap:10px;margin-top:18px}
.fx-sum{background:var(--fx-soft,#f5f5f6);color:#111;border-radius:var(--fx-r,14px);padding:18px;position:sticky;top:110px}.fx-st{font-weight:800;font-size:18px;margin-bottom:8px;font-family:var(--fx-head,inherit)}
.fx-sg{border-bottom:1px solid var(--fx-line,#ddd);padding:8px 0}.fx-si{display:grid;grid-template-columns:auto minmax(0,1fr) auto;gap:8px;align-items:center;font-size:14px;margin:6px 0}.fx-si small{display:block;color:#666}
.fx-sdel{display:flex;justify-content:space-between;font-size:13px;color:#444}.fx-tr{display:flex;justify-content:space-between;margin:6px 0}.fx-tt{font-weight:800;font-size:20px;border-top:1px solid #ccc;padding-top:8px}
.fx-safe{font-size:13px;color:#555;margin-top:8px}
.fx-rev{display:grid;gap:10px}.fx-rev>div{border:1px solid var(--fx-line,#ddd);border-radius:12px;padding:10px 14px;position:relative}.fx-rev b{display:block}.fx-rev .fx-link{position:absolute;right:12px;top:4px}
.fx-tick{display:flex;gap:10px;align-items:center;margin:14px 0;font-size:15px}.fx-tick input{width:22px;height:22px;accent-color:var(--fx-acc,#000)}
.fx-empty,.fx-done{text-align:center;padding:30px 10px}.fx-tickbig{display:inline-grid;place-items:center;width:64px;height:64px;border-radius:99px;background:var(--fx-acc,#000);color:var(--fx-acc-ink,#fff);font-size:32px}
.fx-parcel{border:1.5px solid var(--fx-line,#ddd);border-radius:var(--fx-r,14px);padding:16px;margin-top:14px;background:#fff;color:#111}
.fx-track{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));list-style:none;padding:0;margin:14px 0 0;counter-reset:t}
.fx-track li{border-top:4px solid var(--fx-line,#ddd);padding-top:8px;font-size:13px;color:#666}.fx-track li.on{border-color:var(--fx-acc,#000);color:#111;font-weight:700}
@media(max-width:860px){.fx-shops,.fx-cards4{grid-template-columns:repeat(2,minmax(0,1fr))}.fx-cards3,.fx-rep{grid-template-columns:minmax(0,1fr)}.fx-ti,.fx-grid,.fx-ftop,.fx-fmid{grid-template-columns:minmax(0,1fr)}.fx-fcols{grid-template-columns:repeat(2,minmax(0,1fr))}.fx-sum{position:static}}
@media(max-width:520px){.fx-shops,.fx-cards4,.fx-fg{grid-template-columns:minmax(0,1fr)}.fx-track{grid-template-columns:repeat(2,minmax(0,1fr));gap:8px}}`;

  function init(o) {
    ns = o.ns + '-'; redraw = o.redraw;
    const st = document.createElement('style'); st.textContent = css; document.head.appendChild(st);
    modal();
    document.addEventListener('click', e => {
      const b = e.target.closest('[data-fx],[data-fx-step]'); if (!b) return;
      const a = b.dataset.fx, c = co();
      if (b.dataset.fxStep) { c.step = +b.dataset.fxStep; c.err = ''; saveCo(c); redraw(); scrollTo(0, 0); return; }
      if (a === 'pc') { e.preventDefault(); openPc(); }
      else if (a === 'close') closePc();
      else if (a === 'skip') { ss.set('pcskip', 1); closePc(); }
      else if (a === 'next') { c.err = check(c); if (!c.err) { c.step = c.step === 1 && !needsAddress(c) ? 2 : c.step + 1; } saveCo(c); redraw(); if (!c.err) scrollTo(0, 0); }
      else if (a === 'back') { c.step = Math.max(0, c.step - 1); c.err = ''; saveCo(c); redraw(); scrollTo(0, 0); }
      else if (a === 'place') { c.err = check(c); saveCo(c); if (c.err) redraw(); else place(c); }
    });
    document.addEventListener('submit', e => {
      const f = e.target.closest('[data-fx-form]'); if (!f) return;
      e.preventDefault();
      if (f.dataset.fxForm === 'news') { document.getElementById('fxnews').textContent = 'Thanks. This is a design preview, so nothing was saved.'; return; }
      const inp = f.querySelector('input'), err = document.getElementById('fxmerr');
      if (setPc(inp.value, err)) { closePc(); redraw(); }
      else if (!err || !f.closest('#fxm')) { inp.setCustomValidity('Please enter a full UK postcode, like BB11 1AA.'); inp.reportValidity(); setTimeout(() => inp.setCustomValidity(''), 2000); }
    });
    document.addEventListener('input', e => {
      const t = e.target;
      if (t.dataset && t.dataset.fxIn && t.type !== 'radio' && t.type !== 'checkbox') { const c = co(); c[t.dataset.fxIn] = t.value; saveCo(c); }
    });
    document.addEventListener('change', e => {
      const t = e.target, c = co();
      if (t.dataset.fxDel) { c.del[t.dataset.fxDel] = t.value; saveCo(c); redraw(); }
      else if (t.dataset.fxIn === 'pay') { c.pay = t.value; saveCo(c); redraw(); }
      else if (t.dataset.fxIn === 'terms') { c.terms = t.checked; c.err = ''; saveCo(c); }
      else if (t.id === 'fxtim' || t.id === 'fxtic') document.getElementById('fxtiv').textContent = R.money(tiVal());
    });
    addEventListener('keydown', e => { if (e.key === 'Escape') closePc(); });
    if (!pc() && !ss.get('pcskip', 0)) setTimeout(() => { if (!pc() && !document.getElementById('fxm').classList.contains('open')) openPc(); }, 1500);
  }
  function after() {
    const chip = document.getElementById('fxpc');
    if (chip) chip.textContent = pc() ? 'Deliver to ' + pc() : 'Add your postcode';
  }

  return { near, where, miles, opts, ss, esc, valid, fmt, redraw: () => redraw(), init, after, openPc, deliveryBox, badge, nearBlock, deliveryCards, howCards, tradeIn, repairs, gradeCards, faq, guides, footer, checkout, done, pc };
})();
