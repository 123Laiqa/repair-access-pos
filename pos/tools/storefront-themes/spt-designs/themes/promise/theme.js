/* SPT Manchester · "Backed" theme (slug: promise). Original SPT design: white ground, deep green actions,
   editorial type, pill buttons and three numbered promises. Class prefix: pm- */
(function () {
  const arrow = '<span class="pm-arrow" aria-hidden="true">→</span>';

  const logo = (c) => `<a class="pm-logo" href="#/" aria-label="SPT Smart Part Traders, home"><span class="pm-logo-mark">SPT</span><span class="pm-logo-word">Smart Part<br>Traders</span></a>`;

  const lineCount = (c, catId) => c.D.products.filter((p) => p.category === catId).length;
  const lines = (n) => `${n} ${n === 1 ? 'line' : 'lines'}`;
  const searchHref = (c, dept, q) => `#/search?dept=${c.esc(dept)}&amp;q=${encodeURIComponent(q)}`;

  // Hero: eyebrow, two-sentence headline, short paragraph, two pills, and the numbered promises panel.
  function hero(c, o) {
    const first = c.user
      ? `<a class="pm-pill pm-pill-solid" href="#/account">Your trade account</a>`
      : `<a class="pm-pill pm-pill-solid" href="#/apply">Apply for a trade account</a>`;
    return `
    <section class="pm-hero"><div class="wrap pm-hero-grid">
      <div class="pm-hero-copy">
        <p class="pm-eyebrow">${c.esc(o.eyebrow)}</p>
        <h1>${o.title}</h1>
        <p class="pm-lede">${c.esc(o.lede)}</p>
        <div class="pm-cta">
          ${first}
          <a class="pm-pill" href="${o.shopHref}">${c.esc(o.shopLabel)}</a>
        </div>
      </div>
      <ol class="pm-promises" aria-label="${c.esc(o.promisesLabel)}">
        ${o.promises.map((p, i) => `<li><span class="pm-num" aria-hidden="true">0${i + 1}</span><div><h2>${c.esc(p[0])}</h2><p>${c.esc(p[1])}</p></div></li>`).join('')}
      </ol>
    </div></section>`;
  }

  // The row of big text links under the 1.5px ink rule.
  function bigLinks(c, label, items) {
    return `<nav class="wrap pm-big-wrap" aria-label="${c.esc(label)}"><div class="pm-big pm-big-${items.length}">
      ${items.map((x) => `<a href="${x.href}"><span>${c.esc(x.label)}</span>${arrow}</a>`).join('')}
    </div></nav>`;
  }

  function head(c, eyebrow, title, href, linkText) {
    return `<div class="pm-head">
      <div><p class="pm-eyebrow">${c.esc(eyebrow)}</p><h2>${c.esc(title)}</h2></div>
      ${href ? `<a class="pm-more" href="${href}">${c.esc(linkText)} ${arrow}</a>` : ''}
    </div>`;
  }

  function finder(c, o) {
    return `<section class="wrap pm-sec"><div class="pm-finder">
      <div class="pm-finder-copy">
        <p class="pm-eyebrow">${c.esc(o.eyebrow)}</p>
        <h2>${c.esc(o.title)}</h2>
        <p>${c.esc(o.text)}</p>
      </div>
      <form id="finder" class="pm-finder-form" data-dept="${c.esc(o.dept)}"${o.model ? ` data-model="${c.esc(o.model)}"` : ''}>
        <label>Brand<select name="brand">${c.D.brands.map((b) => `<option value="${c.esc(b.id)}">${c.esc(b.name)}</option>`).join('')}</select></label>
        <label>Model<select name="model"></select></label>
        <label>${c.esc(o.catLabel)}<select name="cat"><option value="">${c.esc(o.catAll)}</option>${o.cats.map((x) => `<option value="${c.esc(x.id)}">${c.esc(x.name)}</option>`).join('')}</select></label>
        <button class="btn primary" type="submit">${c.esc(o.button)}</button>
      </form>
    </div></section>`;
  }

  function catGrid(c, dept, cats, sub) {
    return `<div class="pm-cats">${cats.map((x) => `<a href="#/c/${c.esc(dept)}/${c.esc(x.id)}">
      <span class="pm-cat-ic">${c.icon(x.icon)}</span>
      <span class="pm-cat-txt"><b>${c.esc(x.name)}</b><small>${c.esc(sub(x))}</small></span>
      ${arrow}</a>`).join('')}</div>`;
  }

  const modelLinks = (c, dept, ids) => `<div class="pm-models">${ids.map((id) => `<a href="${searchHref(c, dept, c.modelName(id))}">${c.esc(c.modelName(id))}</a>`).join('')}</div>`;

  function dispatch(c) {
    return `<section class="wrap pm-sec"><div class="pm-dispatch">
      <div class="pm-dispatch-copy">
        <p class="pm-eyebrow">Dispatch and collection</p>
        <h2>Order by 4pm. On its way the next day.</h2>
        <p>Next-day UK dispatch on orders placed by 4pm, or collect from our trade counter in Manchester.</p>
        <a class="pm-more" href="#/delivery">Delivery and returns ${arrow}</a>
      </div>
      <ul class="pm-dispatch-list">${c.D.deliveryTypes.map((d) => `<li><b>${c.esc(d.name)}</b><span>${c.esc(d.eta)}</span></li>`).join('')}</ul>
    </div></section>`;
  }

  // Closing block: trade account call to action, plus a pointer to the other department when it is switched on.
  function closing(c, other) {
    const cta = c.user
      ? `<a class="pm-pill pm-pill-white" href="#/account">Your trade account</a><a class="pm-pill pm-pill-ghost" href="#/quick-order">Quick Order</a>`
      : `<a class="pm-pill pm-pill-white" href="#/apply">Apply for a trade account</a><a class="pm-pill pm-pill-ghost" href="#/signin">Sign in</a>`;
    return `<section class="wrap pm-sec pm-close-wrap">
      <div class="pm-close">
        <div>
          <h2>Trade only. Prices for verified accounts.</h2>
          <p>Apply once with your business details. When your account is verified you see your prices on every line and can order online.</p>
        </div>
        <div class="pm-cta">${cta}</div>
      </div>
      ${other && c.sectionOn(other.id) ? `<a class="pm-other" href="${other.href}"><span><small>${c.esc(other.kicker)}</small><b>${c.esc(other.title)}</b></span>${arrow}</a>` : ''}
    </section>`;
  }

  window.SPT_THEME = {
    id: 'promise',
    sections: ['parts', 'accessories'],

    header(c) {
      const deptName = (c.sections.find((s) => s.on) || {}).label || (c.dept === 'parts' ? 'Parts' : 'Accessories');
      return `
      <div class="pm-flagbar"><span class="pm-flag">PREVIEW · sample data</span></div>
      <div class="wrap pm-top">
        ${logo(c)}
        <nav class="pm-nav" aria-label="Main">
          ${c.sections.map((s) => `<a href="${s.href}" class="${s.on ? 'on' : ''}"${s.on ? ' aria-current="page"' : ''}>${c.esc(s.label)}</a>`).join('')}
          <a href="#/quick-order">Quick Order</a>
          <a href="#/delivery">Delivery</a>
          <a href="#/contact">Contact</a>
        </nav>
        <a class="pm-basket" href="#/basket" aria-label="Basket">${c.icon('cart')}<span class="pm-basket-label">Basket</span><i data-basket-count hidden>0</i><span class="pm-basket-total" data-basket-total></span></a>
        <a class="pm-acct" href="${c.esc(c.acctHref)}"><b>${c.acctLabel /* already escaped by the engine */}</b><small>${c.esc(c.acctSub)}</small></a>
      </div>
      <div class="pm-sub"><div class="wrap pm-sub-grid">
        <form id="search" class="pm-search" role="search" autocomplete="off">
          <label class="sr" for="q">Search ${c.esc(deptName)}</label>
          <input id="q" name="q" type="search" placeholder="${c.esc(c.searchPlaceholder)}">
          <button type="submit" class="pm-search-go" aria-label="Search">${c.icon('search')}</button>
          <div class="suggest" id="suggest" hidden></div>
        </form>
        <nav class="pm-catnav" aria-label="${c.esc(deptName)} categories">
          ${c.cats.map((x) => `<a href="#/c/${c.esc(c.dept)}/${c.esc(x.id)}">${c.esc(x.name)}</a>`).join('')}
        </nav>
      </div></div>`;
    },

    partsHome(c) {
      const cats = c.D.partCategories;
      const rows = c.products(['scr-iphone-14-pro-max', 'bat-iphone-13', 'chg-iphone-15', 'scr-galaxy-s23', 'bat-iphone-14-pro-max']);
      const models = ['iphone-15-pro-max', 'iphone-15-pro', 'iphone-15', 'iphone-14-pro-max', 'iphone-14-pro', 'iphone-14', 'iphone-13', 'iphone-12', 'galaxy-s24-ultra', 'galaxy-s23', 'galaxy-a54', 'pixel-8-pro', 'pixel-8'];
      const has = (id) => cats.some((x) => x.id === id);
      const big = [
        { label: 'iPhone', href: searchHref(c, 'parts', 'iPhone') },
        { label: 'Samsung', href: searchHref(c, 'parts', 'Galaxy') },
        { label: 'Google Pixel', href: searchHref(c, 'parts', 'Pixel') },
      ];
      if (has('tools')) big.push({ label: 'Tools', href: '#/c/parts/tools' });
      big.push({ label: 'Quick Order', href: '#/quick-order' });
      return `
      ${hero(c, {
        eyebrow: 'UK trade supplier of phone parts · Manchester',
        title: 'Every part backed. Every order checked.',
        lede: 'Screens, batteries and small parts for UK repair shops. The exact model, the grade and the stock are on every line before you order.',
        shopHref: '#/search?dept=parts&amp;q=',
        shopLabel: 'Shop parts',
        promisesLabel: 'What you can count on',
        promises: [
          ['The exact model on every part', 'Each part lists the models it fits, so you order the right one first time.'],
          ['Live stock before you order', 'Stock is shown for every part and grade, so you know what can go out today.'],
          ['Order by 4pm, dispatched next day', 'Next-day UK dispatch, or collect from our trade counter in Manchester.'],
        ],
      })}
      ${bigLinks(c, 'Shop by device', big)}

      ${finder(c, {
        dept: 'parts', eyebrow: 'Device finder', title: 'Start with the device on your bench.',
        text: 'Choose the brand and model. You only see parts that fit that exact model.',
        catLabel: 'Part type', catAll: 'All parts', cats: cats.filter((x) => x.id !== 'tools'), button: 'Show parts',
      })}

      <section class="wrap pm-sec">
        ${head(c, 'Shop by part', 'Every part type, one click away.', '#/search?dept=parts&amp;q=', 'All parts')}
        ${catGrid(c, 'parts', cats, (x) => lines(lineCount(c, x.id)))}
      </section>

      <section class="wrap pm-sec">
        ${head(c, 'From the catalogue', 'Grade, stock and fit on every line.', '#/quick-order', 'Open Quick Order')}
        <div class="pm-rows"><div class="rows">${rows.map(c.partRow).join('')}</div></div>
      </section>

      <section class="wrap pm-sec">
        ${head(c, 'Popular models', 'Go straight to the model.', '', '')}
        ${modelLinks(c, 'parts', models)}
      </section>

      ${dispatch(c)}
      ${closing(c, { id: 'accessories', href: '#/accessories', kicker: 'Also from SPT', title: 'Cases, glass, chargers and audio for your shop shelves' })}`;
    },

    accHome(c) {
      const cats = c.D.accessoryCategories;
      const fitted = c.products(['case-CLR-iphone-15-pro-max', 'case-ARM-iphone-15', 'tg-iphone-15-pro-max', 'tg-iphone-14']);
      const universal = c.products(['spt-chr-20w-pd', 'spt-cbl-cc-1m', 'spt-pwb-10k', 'spt-hp-tws-pro']);
      const models = ['iphone-15-pro-max', 'iphone-15-pro', 'iphone-15', 'iphone-14-pro-max', 'iphone-14', 'iphone-13', 'galaxy-s24-ultra', 'galaxy-s23', 'galaxy-a54', 'pixel-8-pro', 'pixel-8'];
      const short = { 'screen-protectors': 'Glass', 'power-banks': 'Power' };
      const big = ['cases', 'screen-protectors', 'chargers', 'cables', 'headphones'].map((id) => cats.find((x) => x.id === id)).filter(Boolean)
        .map((x) => ({ label: short[x.id] || x.name, href: `#/c/accessories/${c.esc(x.id)}` }));
      return `
      ${hero(c, {
        eyebrow: 'UK trade supplier of phone accessories · Manchester',
        title: 'Every shelf stocked. Every fit exact.',
        lede: 'Cases and glass made for each model, plus chargers, cables, power banks and audio that work with any phone. Trade only.',
        shopHref: '#/search?dept=accessories&amp;q=',
        shopLabel: 'Shop accessories',
        promisesLabel: 'What you can count on',
        promises: [
          ['Made for the exact model', 'Every case and screen protector lists the model it fits.'],
          ['Live stock before you order', 'Stock is shown for every line and option, so you know what can go out today.'],
          ['Order by 4pm, dispatched next day', 'Next-day UK dispatch, or collect from our trade counter in Manchester.'],
        ],
      })}
      ${bigLinks(c, 'Shop by accessory', big)}

      ${finder(c, {
        dept: 'accessories', model: 'iphone-15-pro-max', eyebrow: 'Accessory finder', title: 'Start with the phone you stock for.',
        text: 'Choose the brand and model to see the cases, glass and accessories made for it.',
        catLabel: 'Type', catAll: 'All accessories', cats, button: 'Show accessories',
      })}

      <section class="wrap pm-sec">
        ${head(c, 'Made per model', 'Cases and glass that fit exactly.', '#/c/accessories/cases', 'All cases')}
        <div class="grid cards pm-cards">${fitted.map(c.accCard).join('')}</div>
      </section>

      <section class="wrap pm-sec">
        ${head(c, 'Shop by type', 'Every accessory category.', '#/search?dept=accessories&amp;q=', 'All accessories')}
        ${catGrid(c, 'accessories', cats, (x) => `${x.perModel ? 'Made per model' : 'Fits any phone'} · ${lines(lineCount(c, x.id))}`)}
      </section>

      <section class="wrap pm-sec">
        ${head(c, 'Fits any phone', 'Charging, power and audio.', '#/c/accessories/chargers', 'All chargers')}
        <div class="grid cards pm-cards">${universal.map(c.accCard).join('')}</div>
      </section>

      <section class="wrap pm-sec">
        ${head(c, 'Popular models', 'Accessories by phone.', '', '')}
        ${modelLinks(c, 'accessories', models)}
      </section>

      ${dispatch(c)}
      ${closing(c, { id: 'parts', href: '#/', kicker: 'Also from SPT', title: 'Screens, batteries and small parts for the repair bench' })}`;
    },

    footer(c) {
      return `
      <div class="wrap pm-foot">
        <div class="pm-foot-grid">
          <div class="pm-foot-brand">
            ${logo(c)}
            <p>UK trade supplier of mobile phone parts and accessories, based in Manchester. Trade only, with prices for verified accounts.</p>
          </div>
          <div><h4>Shop</h4>${c.sectionOn('parts') ? '<a href="#/">Parts</a>' : ''}${c.sectionOn('accessories') ? '<a href="#/accessories">Accessories</a>' : ''}<a href="#/quick-order">Quick Order</a><a href="#/basket">Basket</a></div>
          <div><h4>Trade account</h4><a href="#/signin">Sign in</a><a href="#/apply">Apply for a trade account</a><a href="#/account">Your account</a></div>
          <div><h4>Help</h4><a href="#/delivery">Delivery and returns</a><a href="#/contact">Contact</a></div>
          <div class="pm-foot-note"><h4>Dispatch</h4><p>Order by 4pm for next-day UK dispatch.</p><p>Trade counter collection in Manchester.</p></div>
        </div>
        <div class="pm-foot-base">
          <span>Smart Part Traders · SPT Manchester. Phone brand names and trademarks belong to their owners.</span>
          <span>Private preview build · sample data · not the live site</span>
        </div>
      </div>`;
    },
  };
})();
