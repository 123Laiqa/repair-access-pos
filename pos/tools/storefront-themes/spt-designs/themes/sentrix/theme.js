/* SPT Manchester theme: "Wholesale Pro" (slug sentrix).
   Dense B2B wholesale layout: compact dark top bar, big search, brand-led mega
   menu, blue hero banners, shop-by-brand / shop-by-device tiles, trade sign-in
   emphasis. Only header, two home pages and footer are replaced. */
(function () {
  const SX = {
  id: 'sentrix',
  sections: ['parts', 'accessories'],

  /* ---------- helpers (internal) ---------- */
  _models(c, brand) { return c.D.models.filter((m) => m.brand === brand); },
  _count(c, pred) { return c.D.products.filter(pred).length; },
  _modelHref(c, id, dept) { return `#/search?dept=${dept}&q=${encodeURIComponent(c.modelName(id))}`; },
  _phone(c, label, tone) {
    return `<span class="sx-phone sx-tone-${tone}" aria-hidden="true"><span class="sx-phone-cam"></span><span class="sx-phone-scr">${c.esc(label)}</span></span>`;
  },
  _tradeBand(c) {
    if (c.canSeePrices) {
      return `<section class="sx-band sx-band-ok"><div class="wrap">
        <div class="sx-band-copy">${c.icon('check')}<div><b>Trade prices are on for ${c.acctLabel}</b><span>Order by 4pm for next-day UK dispatch, or collect from the Manchester trade counter.</span></div></div>
        <div class="sx-band-cta"><a class="btn primary" href="#/quick-order">${c.icon('list')}Quick Order</a><a class="btn sx-btn-light" href="#/account">Order history</a></div>
      </div></section>`;
    }
    if (c.userState === 'pending') {
      return `<section class="sx-band"><div class="wrap">
        <div class="sx-band-copy">${c.icon('lock')}<div><b>Your trade application is being checked</b><span>Prices and ordering switch on as soon as your account is approved.</span></div></div>
        <div class="sx-band-cta"><a class="btn sx-btn-accent" href="#/account">View application</a></div>
      </div></section>`;
    }
    return `<section class="sx-band"><div class="wrap">
      <div class="sx-band-copy">${c.icon('lock')}<div><b>Trade prices are for verified accounts</b><span>SPT Manchester sells to repair shops and retailers only.</span></div></div>
      <ol class="sx-steps"><li><b>1</b>Apply with your business details</li><li><b>2</b>We verify your account</li><li><b>3</b>See prices and order</li></ol>
      <div class="sx-band-cta"><a class="btn sx-btn-accent" href="#/apply">Apply for trade</a><a class="btn sx-btn-light" href="#/signin">Sign in</a></div>
    </div></section>`;
  },
  _perks(c) {
    return `<section class="wrap sx-perks" aria-label="Why trade with SPT">
      <div>${c.icon('truck')}<span><b>Next-day UK dispatch</b><small>Order by 4pm</small></span></div>
      <div>${c.icon('box')}<span><b>Trade counter</b><small>Collect in Manchester</small></span></div>
      <div>${c.icon('check')}<span><b>Exact-model fit</b><small>Compatibility on every line</small></span></div>
      <div>${c.icon('lock')}<span><b>Trade only</b><small>Prices for verified accounts</small></span></div>
    </section>`;
  },
  _brandTiles(c, dept) {
    const tone = { apple: 'a', samsung: 'b', google: 'c' };
    return `<div class="sx-brands">${c.D.brands.map((b) => {
      const ms = SX._models(c, b.id);
      const n = SX._count(c, (p) => p.dept === dept && p.models.some((id) => ms.some((m) => m.id === id)));
      return `<a class="sx-brand sx-tone-${tone[b.id] || 'a'}" href="#/search?dept=${dept}&q=&brand=${encodeURIComponent(b.id)}">
        <span class="sx-brand-name">${c.esc(b.name)}</span>
        <small>${ms.length} models · ${n} ${dept === 'parts' ? 'part lines' : 'accessory lines'}</small>
        <span class="sx-brand-go">Shop ${c.esc(b.name)} ${c.icon('chevron')}</span>
      </a>`;
    }).join('')}</div>`;
  },
  _deviceTiles(c, dept) {
    const tone = { apple: 'a', samsung: 'b', google: 'c' };
    return `<div class="sx-devices">${c.homeModels(12).map((m) => `<a class="sx-device" href="${SX._modelHref(c, m.id, dept)}">
        ${SX._phone(c, '', tone[m.brand] || 'a')}
        <span><b>${c.esc(m.name)}</b><small>${c.esc(m.year)}</small></span>
      </a>`).join('')}</div>`;
  },
  _finder(c, dept) {
    const cats = dept === 'parts' ? c.D.partCategories.filter((x) => x.id !== 'tools') : c.D.accessoryCategories.filter((x) => x.perModel);
    return `<form class="sx-finder" id="finder" data-dept="${dept}">
      <h2>${c.icon('phone')}${dept === 'parts' ? 'Find parts by device' : 'Find accessories by device'}</h2>
      <p>${dept === 'parts' ? 'Pick the exact model to see only parts that fit it.' : 'Pick a phone to see the cases and glass made for it.'}</p>
      <label>Brand<select name="brand">${c.D.brands.map((b) => `<option value="${c.esc(b.id)}">${c.esc(b.name)}</option>`).join('')}</select></label>
      <label>Model<select name="model"></select></label>
      <label>${dept === 'parts' ? 'Part type' : 'Accessory type'}<select name="cat"><option value="">${dept === 'parts' ? 'All parts' : 'All accessories'}</option>${cats.map((x) => `<option value="${c.esc(x.id)}">${c.esc(x.name)}</option>`).join('')}</select></label>
      <button class="btn primary block" type="submit">${c.icon('search')}${dept === 'parts' ? 'Show exact-fit parts' : 'Show accessories'}</button>
      ${dept === 'parts' || !c.sectionOn('parts') ? `<a class="sx-finder-qo" href="#/quick-order">${c.icon('list')}Know your SKUs? Use Quick Order</a>` : `<a class="sx-finder-qo" href="#/">${c.icon('screen')}Need repair parts? Go to Parts</a>`}
    </form>`;
  },

  /* ---------- header ---------- */
  header(c) {
    const dept = c.dept;
    const brandMenu = c.D.brands.map((b, i) => {
      const ms = SX._models(c, b.id);
      const catCol = dept === 'parts'
        ? c.D.partCategories.filter((x) => x.id !== 'tools').map((x) => `<a href="#/c/parts/${encodeURIComponent(x.id)}?brand=${encodeURIComponent(b.id)}">${c.icon(x.icon)}${c.esc(b.name)} ${c.esc(x.name)}</a>`).join('')
        : c.D.accessoryCategories.filter((x) => x.perModel).map((x) => `<a href="#/c/accessories/${encodeURIComponent(x.id)}?brand=${encodeURIComponent(b.id)}">${c.icon(x.icon)}${c.esc(b.name)} ${c.esc(x.name)}</a>`).join('');
      return `<li class="sx-mi">
        <button type="button" class="sx-mt" aria-expanded="false" aria-controls="sx-drop-${i}">${c.esc(b.name)}${c.icon('chevron', 'sx-caret')}</button>
        <div class="sx-drop" id="sx-drop-${i}">
          <div class="sx-drop-col">
            <h6>${c.esc(b.name)} models</h6>
            ${ms.map((m) => `<a href="${SX._modelHref(c, m.id, dept)}">${c.icon('phone')}${c.esc(m.name)}</a>`).join('')}
          </div>
          <div class="sx-drop-col">
            <h6>${dept === 'parts' ? 'Parts by type' : 'Fitted accessories'}</h6>
            ${catCol}
            <a class="sx-drop-all" href="#/search?dept=${dept}&q=&brand=${encodeURIComponent(b.id)}">All ${c.esc(b.name)} ${dept === 'parts' ? 'parts' : 'accessories'} ${c.icon('chevron')}</a>
          </div>
          <div class="sx-drop-promo">
            ${c.canSeePrices
              ? `<b>Trade prices on</b><span>Reorder fast by SKU.</span><a class="btn primary sm" href="#/quick-order">Quick Order</a>`
              : `<b>${c.icon('lock')}Trade prices</b><span>Sign in or apply to see prices and order.</span><a class="btn primary sm" href="#/signin">Sign in</a><a class="sx-drop-apply" href="#/apply">Apply for trade</a>`}
          </div>
        </div>
      </li>`;
    }).join('');
    const strip = !c.canSeePrices
      ? `<div class="sx-lockstrip"><div class="wrap">${c.icon('lock')}<span>${c.userState === 'pending' ? 'Your application is pending. Prices show once approved.' : 'Prices are shown to verified trade accounts only.'}</span>${c.userState === 'pending' ? '<a href="#/account">View application</a>' : '<a href="#/signin">Sign in</a><a href="#/apply">Apply for trade</a>'}</div></div>`
      : '';
    return `
      <div class="sx-top"><div class="wrap">
        <span>${c.icon('truck')}Order by 4pm for <b>next-day UK dispatch</b></span>
        <span class="hide-sm">${c.icon('box')}Trade counter collection in Manchester</span>
        <span class="hide-sm">${c.icon('lock')}Trade only</span>
        <span class="preview-flag">PREVIEW · sample data</span>
      </div></div>
      <div class="sx-main"><div class="wrap">
        <a class="sx-logo" href="#/" aria-label="SPT Smart Part Traders, ${c.sectionOn('parts') ? 'parts home' : 'home'}"><span class="sx-mark">SPT</span><span class="sx-word">Smart Part Traders<small>Manchester · Wholesale</small></span></a>
        ${c.sections.length > 1 ? `<nav class="sx-dept" aria-label="Department">
          ${c.sections.map((s) => `<a href="${s.href}" class="${s.on ? 'on' : ''}" ${s.on ? 'aria-current="page"' : ''}>${c.icon(s.icon)}${c.esc(s.label)}</a>`).join('')}
        </nav>` : ''}
        <form class="sx-search" id="search" role="search" autocomplete="off">
          <label class="sr" for="q">Search ${c.esc(dept)}</label>
          <input id="q" name="q" type="search" placeholder="${c.esc(c.searchPlaceholder)}">
          <button class="sx-go" type="submit" aria-label="Search">${c.icon('search')}</button>
          <div class="suggest" id="suggest" hidden></div>
        </form>
        <div class="sx-actions">
          <a class="sx-acct" href="${c.esc(c.acctHref)}">${c.icon('user')}<span><b>${c.acctLabel}</b><small>${c.esc(c.acctSub)}</small></span></a>
          <a class="sx-basket" href="#/basket" aria-label="Basket">${c.icon('cart')}<i data-basket-count hidden>0</i><span class="sx-basket-txt"><small>Basket</small><b data-basket-total></b></span></a>
        </div>
      </div></div>
      <nav class="sx-nav" aria-label="Shop by brand and ${c.esc(dept)} category"><div class="wrap">
        <ul class="sx-menu">
          ${brandMenu}
          ${c.cats.map((x) => `<li><a class="sx-ml" href="#/c/${c.dept}/${encodeURIComponent(x.id)}">${c.esc(x.name)}</a></li>`).join('')}
          <li class="sx-qo-li"><a class="sx-ml sx-qo" href="#/quick-order">${c.icon('list')}Quick Order</a></li>
        </ul>
      </div></nav>
      ${strip}`;
  },

  afterHeader() {
    const items = [...document.querySelectorAll('#site-header .sx-mi')];
    const closeAll = (except) => items.forEach((li) => {
      if (li === except) return;
      li.classList.remove('open');
      const b = li.querySelector('.sx-mt');
      if (b) b.setAttribute('aria-expanded', 'false');
    });
    items.forEach((li) => {
      const b = li.querySelector('.sx-mt');
      b.addEventListener('click', (e) => {
        e.stopPropagation();
        const open = !li.classList.contains('open');
        closeAll(li);
        li.classList.toggle('open', open);
        b.setAttribute('aria-expanded', String(open));
      });
      li.addEventListener('keydown', (e) => { if (e.key === 'Escape') { closeAll(); b.focus(); } });
      li.querySelectorAll('.sx-drop a').forEach((a) => a.addEventListener('click', () => closeAll()));
    });
    if (!window.__sxMenuDoc) {
      window.__sxMenuDoc = true;
      document.addEventListener('click', (e) => {
        if (!e.target.closest('.sx-mi')) document.querySelectorAll('#site-header .sx-mi.open').forEach((li) => { li.classList.remove('open'); const b = li.querySelector('.sx-mt'); if (b) b.setAttribute('aria-expanded', 'false'); });
      });
    }
  },

  /* ---------- parts home (#/) ---------- */
  partsHome(c) {
    const partLines = SX._count(c, (p) => p.dept === 'parts');
    const fast = c.products(['scr-iphone-14-pro-max', 'bat-iphone-13', 'chg-iphone-15', 'scr-galaxy-s23', 'bat-iphone-14-pro-max']);
    return `
      <section class="sx-hero-wrap"><div class="wrap sx-hero-grid">
        <div class="sx-hero">
          <div class="sx-hero-copy">
            <p class="sx-eyebrow">Wholesale repair parts</p>
            <h1>Exact-fit parts for repair shops, <em>dispatched next day.</em></h1>
            <p>Screens, batteries, charging ports, back glass and cameras for Apple, Samsung and Google. Every line shows SKU, grade, compatibility and live stock.</p>
            <div class="sx-hero-cta">
              ${c.canSeePrices
                ? `<a class="btn sx-btn-accent" href="#/quick-order">${c.icon('list')}Quick Order</a><a class="btn sx-btn-light" href="#/c/parts/screens">Shop screens</a>`
                : `<a class="btn sx-btn-accent" href="#/apply">Apply for a trade account</a><a class="btn sx-btn-light" href="#/signin">${c.icon('lock')}Sign in for prices</a>`}
            </div>
            <ul class="sx-hero-facts"><li><b>${c.esc(partLines)}</b> part lines</li><li><b>4pm</b> next-day cut-off</li><li><b>${c.esc(c.D.models.length)}</b> models covered</li></ul>
          </div>
          <div class="sx-hero-art" aria-hidden="true">
            ${SX._phone(c, 'SCR', 'a')}${SX._phone(c, 'BAT', 'b')}${SX._phone(c, 'CHG', 'c')}
          </div>
        </div>
        ${SX._finder(c, 'parts')}
      </div></section>

      <section class="wrap sx-promos">
        <a class="sx-promo" href="#/c/parts/screens">
          <span><small>Graded and tested</small><b>Screens &amp; LCDs</b><em>Shop now ${c.icon('chevron')}</em></span>
          <span class="sx-promo-ic">${c.icon('screen')}</span>
        </a>
        <a class="sx-promo sx-promo-b" href="#/c/parts/batteries">
          <span><small>Fast movers</small><b>Batteries &amp; charging ports</b><em>Shop now ${c.icon('chevron')}</em></span>
          <span class="sx-promo-ic">${c.icon('battery')}</span>
        </a>
        <a class="sx-promo sx-promo-c" href="#/c/parts/tools">
          <span><small>For the bench</small><b>Tools &amp; consumables</b><em>Shop now ${c.icon('chevron')}</em></span>
          <span class="sx-promo-ic">${c.icon('tool')}</span>
        </a>
      </section>

      ${SX._perks(c)}

      <section class="wrap section">
        <div class="sec-head"><h2>Shop by brand</h2><a href="#/search?dept=parts&q=">All parts ${c.icon('chevron')}</a></div>
        ${SX._brandTiles(c, 'parts')}
      </section>

      <section class="wrap section">
        <div class="sec-head"><h2>Shop by device</h2><span class="muted small">Tap a model for exact-fit parts</span></div>
        ${SX._deviceTiles(c, 'parts')}
      </section>

      <section class="wrap section">
        <div class="sec-head"><h2>Shop by part type</h2></div>
        <div class="sx-cats">${c.D.partCategories.map((x) => {
          const n = SX._count(c, (p) => p.category === x.id);
          return `<a class="sx-cat" href="#/c/parts/${encodeURIComponent(x.id)}"><span class="sx-cat-ic">${c.icon(x.icon)}</span><span><b>${c.esc(x.name)}</b><small>${c.esc(n)} lines · ${c.esc(x.short)}</small></span></a>`;
        }).join('')}</div>
      </section>

      ${SX._tradeBand(c)}

      <section class="wrap section">
        <div class="sx-panel">
          <div class="sec-head"><h2>Trending parts this week</h2><span class="muted small">Sample data</span></div>
          <div class="rows">${fast.map((p) => c.partRow(p)).join('')}</div>
        </div>
      </section>`;
  },

  /* ---------- accessories home (#/accessories) ---------- */
  accHome(c) {
    const accLines = SX._count(c, (p) => p.dept === 'accessories');
    const power = c.products(['spt-chr-20w-pd', 'spt-chr-65w-gan', 'spt-cbl-cc-1m', 'spt-cbl-cl-1m', 'spt-pwb-10k', 'spt-pwb-20k-pd']);
    const audio = c.products(['spt-spk-mini', 'spt-spk-party', 'spt-hp-tws-pro', 'spt-hp-over-bt', 'spt-hp-wired-c']);
    const fitted = c.products(['case-CLR-iphone-15-pro-max', 'case-ARM-iphone-15', 'tg-iphone-15-pro-max', 'tg-iphone-14']);
    const grid = (list) => `<div class="grid cards sx-cards">${list.map((p) => c.accCard(p)).join('')}</div>`;
    return `
      <section class="sx-hero-wrap"><div class="wrap sx-hero-grid">
        <div class="sx-hero sx-hero-acc">
          <div class="sx-hero-copy">
            <p class="sx-eyebrow">Wholesale accessories</p>
            <h1>Retail-ready accessories, <em>bought at trade.</em></h1>
            <p>Cases and glass for the phones you repair, plus chargers, cables, power banks and audio that sell from the counter.</p>
            <div class="sx-hero-cta">
              <a class="btn sx-btn-accent" href="#/c/accessories/cases">Shop cases by phone</a>
              <a class="btn sx-btn-light" href="#/c/accessories/chargers">Chargers &amp; cables</a>
            </div>
            <ul class="sx-hero-facts"><li><b>${c.esc(accLines)}</b> accessory lines</li><li><b>${c.esc(c.D.accessoryCategories.length)}</b> categories</li><li><b>4pm</b> next-day cut-off</li></ul>
          </div>
          <div class="sx-hero-art sx-acc-art" aria-hidden="true">
            <span class="sx-tile t1">${c.icon('headphones')}</span><span class="sx-tile t2">${c.icon('case')}</span><span class="sx-tile t3">${c.icon('plug')}</span><span class="sx-tile t4">${c.icon('speaker')}</span>
          </div>
        </div>
        ${SX._finder(c, 'accessories')}
      </div></section>

      <section class="wrap section">
        <div class="sec-head"><h2>Shop by category</h2><a href="#/search?dept=accessories&q=">All accessories ${c.icon('chevron')}</a></div>
        <div class="sx-cats sx-cats-acc">${c.D.accessoryCategories.map((x) => {
          const n = SX._count(c, (p) => p.category === x.id);
          return `<a class="sx-cat" href="#/c/accessories/${encodeURIComponent(x.id)}"><span class="sx-cat-ic">${c.icon(x.icon)}</span><span><b>${c.esc(x.name)}</b><small>${c.esc(n)} lines · ${x.perModel ? 'model-specific' : 'universal'}</small></span></a>`;
        }).join('')}</div>
      </section>

      ${SX._perks(c)}

      <section class="wrap section">
        <div class="sec-head"><h2>Shop by brand</h2></div>
        ${SX._brandTiles(c, 'accessories')}
      </section>

      <section class="wrap section">
        <div class="sec-head"><h2>Cases &amp; glass by device</h2><span class="muted small">Only what fits that model</span></div>
        ${SX._deviceTiles(c, 'accessories')}
      </section>

      <section class="wrap section">
        <div class="sec-head"><h2>Charging &amp; power</h2><a href="#/c/accessories/chargers">Chargers ${c.icon('chevron')}</a></div>
        ${grid(power)}
      </section>

      ${SX._tradeBand(c)}

      <section class="wrap section">
        <div class="sec-head"><h2>Audio</h2><a href="#/c/accessories/speakers">Speakers ${c.icon('chevron')}</a></div>
        ${grid(audio)}
      </section>

      <section class="wrap section">
        <div class="sec-head"><h2>Cases &amp; screen protection</h2><a href="#/c/accessories/cases">Cases ${c.icon('chevron')}</a></div>
        ${grid(fitted)}
      </section>`;
  },

  /* ---------- footer ---------- */
  footer(c) {
    return `
      <div class="sx-foot-perks"><div class="wrap">
        <span>${c.icon('truck')}Order by 4pm for next-day UK dispatch</span>
        <span>${c.icon('box')}Trade counter collection in Manchester</span>
        <span>${c.icon('shield')}Dead-on-arrival parts swapped within 30 days</span>
      </div></div>
      <div class="wrap sx-foot-grid">
        <div class="sx-foot-brand">
          <a class="sx-logo" href="#/"><span class="sx-mark">SPT</span><span class="sx-word">Smart Part Traders<small>Manchester · Wholesale</small></span></a>
          <p>Trade supplier of mobile phone parts and accessories to repair shops and retailers. Trade only: prices are shown to verified accounts.</p>
        </div>
        <div><h4>Shop</h4>${c.sectionOn('parts') ? '<a href="#/">Parts</a>' : ''}${c.sectionOn('accessories') ? '<a href="#/accessories">Accessories</a>' : ''}<a href="#/quick-order">Quick Order</a><a href="#/basket">Basket</a></div>
        <div><h4>Trade account</h4><a href="#/signin">Sign in</a><a href="#/apply">Apply for trade</a><a href="#/account">My account</a></div>
        <div><h4>Help</h4><a href="#/contact">Contact the trade desk</a><a href="#/delivery">Delivery &amp; returns</a></div>
        <div class="sx-foot-cta">
          <b>${c.canSeePrices ? 'Reorder in seconds' : 'Not trading with us yet?'}</b>
          <span>${c.canSeePrices ? 'Paste SKUs and quantities into Quick Order.' : 'Apply once, and prices and ordering switch on when you are verified.'}</span>
          ${c.canSeePrices ? '<a class="btn sx-btn-accent sm" href="#/quick-order">Open Quick Order</a>' : '<a class="btn sx-btn-accent sm" href="#/apply">Apply for trade</a>'}
        </div>
      </div>
      <div class="wrap sx-foot-base">
        <span>OEM trademarks and model names belong to their owners and are used only to describe compatibility.</span>
        <span>Private preview build · sample data · not the live site</span>
      </div>`;
  },
};
  window.SPT_THEME = SX;
})();
