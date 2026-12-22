// Extra marketplace pages shared by the three design previews: find a shop, a shop's own page,
// sell my phone, and the customer account with order tracking. Themed by the same --fx-* variables.
// All shops, prices, reviews and orders are sample data.
window.PG = (() => {
  const R = RA, F = FX;
  const esc = F.esc;
  const initials = s => s.name.split(' ').map(w => w[0]).join('').slice(0, 2);
  const tint = i => ['#e6defe', '#cdf3da', '#ffe0cc', '#d6ebff', '#fff0a8', '#fbe3ef'][i % 6];
  const card = (p, o) => `<a class="pg-card" href="#p-${p.id}"><div class="pg-ci">${R.phone(p, 0, 120)}</div><b>${p.name}</b>
    <span class="fx-mut">${o ? `${R.grades[o.gi].name} · battery ${o.battery}` : `${R.sellerCount(p)} shops`}</span><span class="pg-pr">${R.money(o ? o.price : R.from(p))}</span></a>`;
  function services(d) {
    return `${d <= 25 ? '<span>Pick up</span><span>Drop off</span>' : ''}${d <= 15 ? '<span>Instant delivery</span>' : d <= 45 ? '<span>Same day courier</span>' : ''}<span>Repairs</span><span>Trade-in</span><span>UK delivery</span>`;
  }

  // Find a shop
  function findShop() {
    const pc = F.pc(), list = pc ? F.near() : R.sellers.map(s => ({ s, d: null }));
    const sort = F.ss.get('pgsort', 'near');
    if (!pc || sort === 'az') list.sort((a, b) => a.s.name.localeCompare(b.s.name));
    return `<div class="pg"><div class="pg-hero"><h2 class="fx-h">Find a Repair Access shop</h2><p>Every shop here is an independent UK repair shop. Pick up your order, drop off your old phone, or book a repair.</p>
      <form class="fx-row" data-fx-form="pc" style="max-width:560px"><input class="fx-in" value="${esc(pc)}" placeholder="Enter your postcode" aria-label="Your postcode"><button class="fx-btn">Search</button></form></div>
      <div class="pg-bar"><span class="fx-mut">${pc ? `${list.length} shops, nearest to ${esc(pc)} first` : `${list.length} shops, A to Z. Add your postcode to sort by distance.`}</span>
      ${pc ? `<span class="pg-tg"><button class="${sort === 'near' ? 'on' : ''}" data-pg="sort" data-v="near">Nearest</button><button class="${sort === 'az' ? 'on' : ''}" data-pg="sort" data-v="az">A to Z</button></span>` : ''}</div>
      <div class="pg-split"><div class="pg-map" aria-label="Map of shops">${map(list)}</div>
      <div class="pg-list">${list.map(({ s, d }) => `<a class="pg-shop" href="#s-${s.id}"><span class="pg-av" style="background:${tint(s.id)}">${initials(s)}</span>
        <div><b>${s.name}</b><div class="fx-mut">${s.town}${d != null ? ` · ${d.toFixed(1)} miles` : ''} · ★ ${s.rating} (${s.reviews}) · open today 9am to 6pm</div><div class="fx-chips">${services(d == null ? 99 : d)}</div></div><span class="pg-go">›</span></a>`).join('')}</div></div></div>`;
  }
  function map(list) {
    const xs = R.sellers.map(s => s.lng), ys = R.sellers.map(s => s.lat);
    const x = v => 30 + (v - Math.min(...xs)) / (Math.max(...xs) - Math.min(...xs)) * 240, y = v => 350 - (v - Math.min(...ys)) / (Math.max(...ys) - Math.min(...ys)) * 320;
    const w = F.pc() ? F.where(F.pc()) : null;
    return `<svg viewBox="0 0 300 380" width="100%" role="img" aria-label="Sketch map of shop locations"><path d="M120 10 L160 40 L150 90 L190 120 L210 180 L240 230 L280 290 L250 330 L180 350 L120 370 L60 355 L80 300 L40 260 L70 210 L50 160 L90 120 L70 70 Z" fill="var(--fx-soft,#eee)" stroke="var(--fx-line,#ccc)"/>
      ${list.map(({ s }) => `<a href="#s-${s.id}"><circle cx="${x(s.lng)}" cy="${y(s.lat)}" r="9" fill="var(--fx-acc,#000)"/><text x="${x(s.lng) + 12}" y="${y(s.lat) + 4}" font-size="11" fill="#333">${s.town}</text></a>`).join('')}
      ${w ? `<circle cx="${x(w[1])}" cy="${y(w[0])}" r="7" fill="#fff" stroke="#111" stroke-width="3"/><text x="${x(w[1]) + 10}" y="${y(w[0]) - 8}" font-size="11" font-weight="700" fill="#111">You</text>` : ''}</svg><div class="fx-mut" style="font-size:12px">Sketch map. The real site uses a live map.</div>`;
  }

  // A shop's own page
  function shop(s) {
    const pc = F.pc(), d = pc ? F.miles(F.where(pc), s) : null;
    const items = R.products.map(p => { let best = null; R.grades.forEach((g, gi) => R.offers(p, gi).forEach(o => { if (o.seller.id === s.id && (!best || o.price < best.price)) best = o; })); return best && [p, best]; }).filter(Boolean);
    const tab = F.ss.get('pgtab', 'items');
    const scores = [['Battery', 4.8], ['Delivery', 4.7], ['Appearance', 4.6], ['Packaging', 4.9]].map(([k, v]) => [k, Math.min(5, +(v + (s.id % 3 - 1) / 10).toFixed(1))]);
    const body = tab === 'items' ? `<div class="pg-grid">${items.map(([p, o]) => card(p, o)).join('')}</div>`
      : tab === 'repairs' ? `<div class="fx-rep">${[['Screen replacement', 59], ['Battery replacement', 39], ['Charging port', 45], ['Back glass', 49], ['Camera repair', 55], ['Water damage check', 25]].map(([t, p], i) => `<div class="fx-c"><b>${t}</b><span>from £${p + (s.id * 3 + i) % 9}</span><button class="fx-btn2" data-pg="book" data-v="${t}">Book at this shop</button></div>`).join('')}</div>
        ${F.ss.get('pgbook', '') ? `<div class="pg-ok">Booking request for ${esc(F.ss.get('pgbook', ''))} at ${s.name}. In the real site you'd pick a day and time here. Nothing is booked in this preview.</div>` : ''}`
      : tab === 'reviews' ? `<div class="pg-scores">${scores.map(([k, v]) => `<div><span>${k}</span><div class="pg-sbar"><i style="width:${v / 5 * 100}%"></i></div><b>${v}</b></div>`).join('')}</div><p class="fx-mut">Ratings out of 5 from verified buyers. Written reviews will show here, with the phone each buyer bought.</p>`
      : `<div class="pg-about"><div><b>Business details</b><p>Company number, VAT number and registered address are shown here once the shop adds them.</p></div><div><b>Returns address</b><p>Shown here from the shop's settings.</p></div>
        <div><b>Opening hours</b><p>Monday to Saturday, 9am to 6pm. Sunday closed.</p></div><div><b>Warranty</b><p>${s.id % 2 ? 24 : 12} months on every device, plus the Repair Access promise.</p></div></div>`;
    return `<div class="pg"><a class="fx-link" href="#shops">‹ All shops</a>
      <div class="pg-head"><span class="pg-av pg-big" style="background:${tint(s.id)}">${initials(s)}</span><div><h2 class="fx-h" style="margin:0">${s.name}</h2>
        <div class="fx-mut">${s.town}${d != null ? ` · ${d.toFixed(1)} miles from ${esc(pc)}` : ''} · ★ ${s.rating} from ${s.reviews} reviews · ${s.years} years on Repair Access</div>
        <div class="fx-chips"><span class="pg-ver">Checked shop</span>${services(d == null ? 99 : d)}</div></div>
        <div class="pg-hact"><button class="fx-btn" data-pg="tab" data-v="repairs">Book a repair</button><a class="fx-btn2" href="#sell">Sell to this shop</a></div></div>
      <div class="pg-tabs" role="tablist">${[['items', `Phones for sale (${items.length})`], ['repairs', 'Repairs'], ['reviews', 'Reviews'], ['about', 'About']].map(([k, t]) => `<button role="tab" aria-selected="${tab === k}" class="${tab === k ? 'on' : ''}" data-pg="tab" data-v="${k}">${t}</button>`).join('')}</div>
      ${body}</div>`;
  }

  // Sell my phone: model first, then storage and condition, then quotes from shops
  const CONDS = [['Like new', 'No marks, works perfectly', 1], ['Good', 'Light marks, works perfectly', .85], ['Cracked screen', 'Screen or back glass is cracked', .6], ['Not working', 'Won\u2019t turn on or has a fault', .35]];
  function sell() {
    const st = Object.assign({ step: 0, id: '', st: 0, c: -1, shop: -1, how: 'drop', email: '' }, F.ss.get('sell', {}));
    const p = R.find(st.id);
    const steps = ['Your phone', 'Storage and condition', 'Your price', 'Send or drop off'];
    let body = '';
    if (st.step === 0) body = `<h3>Which phone are you selling?</h3><div class="pg-grid">${R.products.map(x => `<button class="pg-card ${st.id === x.id ? 'on' : ''}" data-pg="sm" data-v="${x.id}"><div class="pg-ci">${R.phone(x, 1, 100)}</div><b>${x.name}</b></button>`).join('')}</div>`;
    else if (st.step === 1) body = `<h3>${p.name}: storage and condition</h3><div class="pg-lbl">Storage</div><div class="pg-opts">${p.storage.map((g, i) => `<button class="${st.st === i ? 'on' : ''}" data-pg="ss" data-v="${i}">${g}GB</button>`).join('')}</div>
      <div class="pg-lbl">Condition</div><div class="pg-opts pg-col">${CONDS.map(([t, d], i) => `<button class="${st.c === i ? 'on' : ''}" data-pg="sc" data-v="${i}"><b>${t}</b><small>${d}</small></button>`).join('')}</div>`;
    else if (st.step === 2) {
      const qs = quotes(p, st);
      body = `<h3>Shops that want your ${p.name}</h3><p class="fx-mut">${p.storage[st.st]}GB, ${CONDS[st.c][0].toLowerCase()}. Prices are held for 14 days. You're paid once the shop checks the phone.</p>
      ${qs.map((q, i) => `<label class="fx-opt ${st.shop === q.s.id ? 'on' : ''}"><input type="radio" name="pgq" data-pg-q="${q.s.id}" ${st.shop === q.s.id ? 'checked' : ''}><div><b>${q.s.name}</b>${i ? '' : ' <em>Best price</em>'}<small>${q.s.town}${q.d != null ? ` · ${q.d.toFixed(1)} miles` : ''} · ★ ${q.s.rating} · pays within 1 working day</small></div><b>${R.money(q.v)}</b></label>`).join('')}`;
    } else if (st.step === 3) {
      const q = quotes(p, st).find(x => x.s.id === st.shop);
      body = `<h3>How will you get it to ${q.s.name}?</h3>
      ${[['drop', 'Drop it off at the shop', `${q.s.town}. Paid on the spot once checked.`], ['post', 'Post it free', 'We email you a prepaid label. Paid when it arrives and passes checks.'], ['collect', 'Courier collection', 'Our courier partner picks it up from your door. Free over £100.']].map(([k, t, d]) => `<label class="fx-opt ${st.how === k ? 'on' : ''}"><input type="radio" name="pgh" data-pg-h="${k}" ${st.how === k ? 'checked' : ''}><div><b>${t}</b><small>${d}</small></div></label>`).join('')}
      <label class="fx-f">Email for your quote<input class="fx-in" type="email" data-pg-e value="${esc(st.email)}" autocomplete="email"></label>
      <div class="pg-sum"><span>${p.name} ${p.storage[st.st]}GB, ${CONDS[st.c][0].toLowerCase()}</span><b>${R.money(q.v)}</b></div>`;
    } else {
      const q = quotes(p, st).find(x => x.s.id === st.shop);
      body = `<div class="fx-done"><span class="fx-tickbig">✓</span><h3>Your quote is saved</h3><p>${R.money(q.v)} from ${q.s.name} for your ${p.name}, held for 14 days. ${st.how === 'drop' ? 'Show this quote when you drop it off.' : st.how === 'post' ? 'Your free postage label will be emailed to you.' : 'Our courier partner will contact you to arrange collection.'}</p><p class="fx-mut">This is a design preview, so nothing was sent.</p><button class="fx-btn2" data-pg="sreset">Sell another phone</button></div>`;
    }
    const err = F.ss.get('sellerr', '');
    return `<div class="pg"><h2 class="fx-h">Sell my phone</h2><p class="fx-mut">Get prices from repair shops near you in under a minute.</p>
      ${st.step < 4 ? `<ol class="fx-steps">${steps.map((t, i) => `<li class="${i === st.step ? 'on' : i < st.step ? 'done' : ''}">${i < st.step ? `<button data-pg="sgo" data-v="${i}">${i + 1}. ${t}</button>` : `<span>${i + 1}. ${t}</span>`}</li>`).join('')}</ol>` : ''}
      <section class="fx-main">${body}${st.step < 4 ? `<div class="fx-err" role="alert">${esc(err)}</div><div class="fx-nav">${st.step ? '<button class="fx-btn2" data-pg="sback">Back</button>' : '<span></span>'}<button class="fx-btn" data-pg="snext">${st.step === 3 ? 'Save my quote' : 'Continue'}</button></div>` : ''}</section></div>`;
  }
  function quotes(p, st) {
    const pc = F.pc(), base = p.base * 0.48 * CONDS[Math.max(0, st.c)][2] + st.st * 25;
    return R.sellers.map(s => ({ s, d: pc ? F.miles(F.where(pc), s) : null, v: Math.round(base * (0.92 + ((s.id * 5 + p.base) % 9) / 100)) }))
      .sort((a, b) => b.v - a.v).slice(0, 4);
  }

  // Account and order tracking
  function account() {
    const a = Object.assign({ in: false, email: '', tab: 'orders' }, F.ss.get('acct', {}));
    if (!a.in) return `<div class="pg"><div class="pg-sign"><h2 class="fx-h">Your account</h2><p>Track orders, start a return or warranty claim, and see your saved phones and messages from shops.</p>
      <form data-pg-form="in" class="pg-col2"><label class="fx-f">Email<input class="fx-in" type="email" id="pgem" value="${esc(a.email || (F.ss.get('order', null) || {}).email || '')}" autocomplete="email"></label>
      <button class="fx-btn">Email me a sign-in link</button></form><div class="fx-err" id="pgerr" role="alert"></div><p class="fx-mut">No password needed. In this preview, the button signs you straight in.</p>
      <div class="pg-or"><span>or</span></div><form data-pg-form="track" class="fx-row"><input class="fx-in" id="pgno" placeholder="Order number, e.g. RA-123456" aria-label="Order number"><button class="fx-btn2">Track an order</button></form><div class="fx-err" id="pgterr"></div></div></div>`;
    const o = F.ss.get('order', null);
    const tabs = [['orders', 'Orders'], ['returns', 'Returns and warranty'], ['saved', 'Saved phones'], ['messages', 'Messages'], ['details', 'My details']];
    let body;
    if (a.tab === 'orders') body = o ? `<div class="pg-order"><div class="fx-dh"><span><b>Order ${o.no}</b> · ${o.parcels.length} parcel${o.parcels.length > 1 ? 's' : ''}</span><b>${R.money(o.total)}</b></div>
        ${o.parcels.map((pa, i) => { const steps = pa.m.id === 'collect' ? ['Order placed', 'Shop is preparing it', 'Ready to collect', 'Collected'] : ['Order placed', 'Shop is packing it', pa.m.id === 'instant' || pa.m.id === 'sameday' ? 'Courier on the way' : 'On its way', 'Delivered'];
          const at = Math.min(3, F.ss.get('trk' + i, 1));
          return `<div class="fx-parcel"><div class="fx-dh"><span><b>Parcel ${i + 1}</b>, from <a class="fx-link" href="#s-${(R.sellers.find(s => s.name === pa.shop) || {}).id}">${pa.shop}</a></span><span class="fx-badge">${pa.m.name}</span></div><div class="fx-mut">${pa.items.join('<br>')}</div>
          <ol class="fx-track">${steps.map((s, j) => `<li class="${j <= at ? 'on' : ''}">${s}</li>`).join('')}</ol>
          <div class="pg-acts"><button class="fx-btn2" data-pg="adv" data-v="${i}">Show next stage</button><button class="fx-btn2" data-pg="tab2" data-v="messages">Message the shop</button><button class="fx-btn2" data-pg="tab2" data-v="returns">Return or claim</button></div></div>`; }).join('')}</div>`
      : `<div class="fx-empty"><p>No orders yet. Place an order to see it tracked here.</p><a class="fx-btn" href="#deals">Shop phones</a></div>`;
    else if (a.tab === 'returns') body = `<p>You can return anything within 30 days, and claim under warranty for 12 months or more.</p><div class="fx-cards4"><div class="fx-c"><b>Start a return</b><p>Pick the item, tell us why, then post it free or drop it at the shop.</p></div><div class="fx-c"><b>Warranty claim</b><p>Describe the fault. The shop repairs, replaces or refunds.</p></div><div class="fx-c"><b>Express replacement</b><p>For some faults the shop sends a replacement first.</p></div><div class="fx-c"><b>Need help?</b><p>If a shop doesn't reply in 2 working days, we step in.</p></div></div>`;
    else if (a.tab === 'saved') body = `<div class="pg-grid">${R.products.slice(0, 3).map(p => card(p)).join('')}</div><p class="fx-mut">We'll tell you when a saved phone drops in price.</p>`;
    else if (a.tab === 'messages') body = `<div class="pg-msgs"><div class="pg-msg"><b>${o ? o.parcels[0].shop : R.sellers[0].name}</b><p>Messages with shops show here, with replies by email too.</p></div><form class="fx-row" data-pg-form="msg"><input class="fx-in" id="pgmsg" placeholder="Write a message to the shop" aria-label="Message to the shop"><button class="fx-btn">Send</button></form><div class="fx-mut" id="pgmsgok"></div></div>`;
    else body = `<div class="pg-about"><div><b>Email</b><p>${esc(a.email)}</p></div><div><b>Postcode</b><p>${esc(F.pc() || 'Not set')} <button class="fx-link" data-fx="pc">Change</button></p></div><div><b>Marketing emails</b><p>Off. You can turn deals emails on here.</p></div><div><b>Sign out</b><p><button class="fx-link" data-pg="out">Sign out</button></p></div></div>`;
    return `<div class="pg"><div class="fx-dh"><h2 class="fx-h" style="margin:0">Hello${o && o.first ? ', ' + esc(o.first) : ''}</h2><button class="fx-link" data-pg="out">Sign out</button></div>
      <div class="pg-tabs" role="tablist">${tabs.map(([k, t]) => `<button role="tab" aria-selected="${a.tab === k}" class="${a.tab === k ? 'on' : ''}" data-pg="tab2" data-v="${k}">${t}</button>`).join('')}</div>${body}</div>`;
  }

  const css = `
.pg{max-width:1240px;margin:0 auto;padding:16px}.pg-hero{background:var(--fx-soft,#f4f4f6);border-radius:var(--fx-r,16px);padding:24px;margin-bottom:14px}.pg-hero p{max-width:60ch}
.pg-bar{display:flex;justify-content:space-between;gap:10px;align-items:center;flex-wrap:wrap;margin:8px 0 12px}
.pg-tg{display:flex;gap:4px}.pg-tg button,.pg-tabs button,.pg-opts button{font:inherit;border:1.5px solid var(--fx-line,#ddd);background:#fff;color:#111;border-radius:99px;padding:8px 14px;min-height:42px;cursor:pointer}
.pg-tg button.on,.pg-tabs button.on,.pg-opts button.on{background:var(--fx-btn,#000);color:var(--fx-btn-ink,#fff);border-color:var(--fx-btn,#000)}
.pg-split{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1.6fr);gap:18px;align-items:start}.pg-map{background:#fff;border:1px solid var(--fx-line,#ddd);border-radius:var(--fx-r,16px);padding:12px;position:sticky;top:110px}
.pg-list{display:grid;gap:10px}.pg-shop{display:grid;grid-template-columns:auto minmax(0,1fr) auto;gap:12px;align-items:center;border:1px solid var(--fx-line,#ddd);border-radius:var(--fx-r,16px);padding:14px;background:#fff;color:#111;text-decoration:none}
.pg-shop:hover{border-color:var(--fx-acc,#000)}.pg-go{font-size:26px;color:var(--fx-acc,#000)}
.pg-av{width:48px;height:48px;border-radius:14px;display:grid;place-items:center;font-weight:800;color:#111}.pg-av.pg-big{width:84px;height:84px;font-size:28px;border-radius:22px}
.pg-head{display:grid;grid-template-columns:auto minmax(0,1fr) auto;gap:18px;align-items:center;background:var(--fx-soft,#f4f4f6);border-radius:var(--fx-r,16px);padding:20px;margin:8px 0 14px}
.pg-hact{display:flex;gap:8px;flex-wrap:wrap}.pg-ver{background:var(--fx-acc,#000)!important;color:var(--fx-acc-ink,#fff)}
.pg-tabs{display:flex;gap:6px;overflow-x:auto;margin:12px 0 16px}.pg-tabs button{flex:none}
.pg-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(170px,1fr));gap:12px}
.pg-card{display:grid;gap:2px;border:1.5px solid var(--fx-line,#ddd);border-radius:var(--fx-r,16px);padding:12px;background:#fff;color:#111;text-decoration:none;text-align:left;font:inherit;cursor:pointer}
.pg-card.on{border-color:var(--fx-acc,#000);box-shadow:inset 0 0 0 1px var(--fx-acc,#000)}.pg-ci{background:var(--fx-soft,#f3f3f3);border-radius:10px;display:grid;place-items:center;padding:8px;margin-bottom:6px}.pg-pr{font-weight:800;font-size:18px}
.pg-scores{display:grid;gap:10px;max-width:520px}.pg-scores>div{display:grid;grid-template-columns:110px minmax(0,1fr) 40px;gap:10px;align-items:center}.pg-sbar{height:10px;background:var(--fx-soft,#eee);border-radius:99px;overflow:hidden}.pg-sbar i{display:block;height:100%;background:var(--fx-acc,#000)}
.pg-about{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px}.pg-about>div{border:1px solid var(--fx-line,#ddd);border-radius:var(--fx-r,14px);padding:14px;background:#fff;color:#111}.pg-about p{margin:4px 0 0;color:#555}
.pg-ok{background:var(--fx-soft,#eef8f0);border-radius:12px;padding:12px;margin-top:12px}
.pg-lbl{font-weight:800;margin:14px 0 8px}.pg-opts{display:flex;flex-wrap:wrap;gap:8px}.pg-opts.pg-col{display:grid;grid-template-columns:repeat(2,minmax(0,1fr))}.pg-opts.pg-col button{border-radius:14px;text-align:left;padding:12px}.pg-opts small{display:block;opacity:.8}
.pg-sum{display:flex;justify-content:space-between;background:var(--fx-soft,#f4f4f6);border-radius:12px;padding:12px;margin-top:12px;font-size:18px}
.pg-sign{max-width:520px;margin:10px auto;background:#fff;color:#111;border:1.5px solid var(--fx-line,#ddd);border-radius:var(--fx-r,16px);padding:24px}.pg-col2{display:grid;gap:10px}
.pg-or{text-align:center;color:#777;margin:14px 0;border-top:1px solid var(--fx-line,#ddd);line-height:0}.pg-or span{background:#fff;padding:0 10px}
.pg-acts{display:flex;flex-wrap:wrap;gap:8px;margin-top:10px}.pg-msg{background:var(--fx-soft,#f4f4f6);border-radius:12px;padding:12px;margin-bottom:10px}.pg-msg p{margin:4px 0 0}
@media(max-width:860px){.pg-split,.pg-head{grid-template-columns:minmax(0,1fr)}.pg-map{position:static;max-width:360px}.pg-about,.pg-opts.pg-col{grid-template-columns:minmax(0,1fr)}}`;

  function init() {
    const st = document.createElement('style'); st.textContent = css; document.head.appendChild(st);
    const sv = (k, f) => { const v = Object.assign({}, F.ss.get(k, {})); f(v); F.ss.set(k, v); };
    document.addEventListener('click', e => {
      const b = e.target.closest('[data-pg]'); if (!b) return;
      const k = b.dataset.pg, v = b.dataset.v;
      if (k === 'sort') F.ss.set('pgsort', v);
      else if (k === 'tab') { F.ss.set('pgtab', v); F.ss.set('pgbook', ''); }
      else if (k === 'book') F.ss.set('pgbook', v);
      else if (k === 'sm') sv('sell', s => { s.id = v; s.st = 0; s.c = -1; s.shop = -1; });
      else if (k === 'ss') sv('sell', s => { s.st = +v; });
      else if (k === 'sc') sv('sell', s => { s.c = +v; });
      else if (k === 'sgo') sv('sell', s => { s.step = +v; });
      else if (k === 'sback') sv('sell', s => { s.step = Math.max(0, (s.step || 0) - 1); });
      else if (k === 'sreset') F.ss.set('sell', {});
      else if (k === 'snext') {
        const s = Object.assign({ step: 0, id: '', c: -1, shop: -1, how: 'drop', email: '' }, F.ss.get('sell', {}));
        let err = '';
        if (s.step === 0 && !s.id) err = 'Please choose your phone.';
        if (s.step === 1 && s.c < 0) err = 'Please choose its condition.';
        if (s.step === 2 && s.shop < 0) err = 'Please choose a shop.';
        if (s.step === 3 && !/^\S+@\S+\.\S+$/.test(s.email)) err = 'Please enter your email so we can send your quote.';
        F.ss.set('sellerr', err);
        if (!err) { s.step = (s.step || 0) + 1; if (s.step === 2 && s.shop < 0) s.shop = quotes(R.find(s.id), s)[0].s.id; F.ss.set('sell', s); }
      }
      else if (k === 'tab2') sv('acct', a => { a.tab = v; });
      else if (k === 'out') sv('acct', a => { a.in = false; a.tab = 'orders'; });
      else if (k === 'adv') F.ss.set('trk' + v, Math.min(3, F.ss.get('trk' + v, 1) + 1));
      else return;
      if (k !== 'snext') F.ss.set('sellerr', '');
      F.redraw();
      if (['sgo', 'sback', 'snext', 'sreset'].includes(k)) scrollTo(0, 0);
    });
    document.addEventListener('change', e => {
      const t = e.target;
      if (t.dataset.pgQ != null) sv('sell', s => { s.shop = +t.dataset.pgQ; });
      else if (t.dataset.pgH) sv('sell', s => { s.how = t.dataset.pgH; });
      else return;
      F.redraw();
    });
    document.addEventListener('input', e => { if (e.target.dataset && 'pgE' in e.target.dataset) sv('sell', s => { s.email = e.target.value; }); });
    document.addEventListener('submit', e => {
      const f = e.target.closest('[data-pg-form]'); if (!f) return;
      e.preventDefault();
      const k = f.dataset.pgForm;
      if (k === 'in') { const em = document.getElementById('pgem').value; if (!/^\S+@\S+\.\S+$/.test(em)) { document.getElementById('pgerr').textContent = 'Please enter a valid email address.'; return; } sv('acct', a => { a.in = true; a.email = em; a.tab = 'orders'; }); F.redraw(); }
      else if (k === 'track') { const n = document.getElementById('pgno').value.trim().toUpperCase(), o = F.ss.get('order', null); if (o && o.no === n) { sv('acct', a => { a.in = true; a.email = o.email; a.tab = 'orders'; }); F.redraw(); } else document.getElementById('pgterr').textContent = 'We couldn\u2019t find that order. In this preview, place an order first, then use its number.'; }
      else if (k === 'msg') { document.getElementById('pgmsgok').textContent = 'In the real site this goes to the shop. Nothing was sent in this preview.'; }
    });
  }
  return { init, findShop, shop, sell, account };
})();
