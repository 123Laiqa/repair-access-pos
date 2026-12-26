/* SPT Manchester · "Workbench" theme. Original SPT design: dark bench ground, panel grid, orange actions. Prefix: wb- */
(function () {
  const logo = (c) => `<a class="wb-logo" href="#/" aria-label="SPT Smart Part Traders, Manchester, ${c.sectionOn('parts') ? 'parts home' : 'home'}"><span class="wb-logo-mark">SPT<i aria-hidden="true">/</i>MANCHESTER</span><span class="wb-logo-word">Smart Part Traders</span></a>`;

  // Line icons for the "shop by job" tiles (drawn for this theme).
  const svg = (d) => `<svg class="wb-job-ic" aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round">${d}</svg>`;
  const JOBS = [
    { cat: 'screens', title: 'Screen replacement', sub: 'Display assemblies, graded and labelled', art: '<rect x="6" y="2" width="12" height="20" rx="2"></rect><path d="M9 7l6 6M9 12l3 3"></path>' },
    { cat: 'batteries', title: 'Battery swap', sub: 'Replacement batteries matched to the model', art: '<rect x="3" y="7" width="16" height="10" rx="2"></rect><path d="M21 10v4M11 9l-2 3h4l-2 3"></path>' },
    { cat: 'charging-ports', title: 'Charging fault', sub: 'Charging port flexes for the exact model', art: '<path d="M9 2v6M15 2v6M6 8h12v4a6 6 0 0 1-12 0zM12 18v4"></path>' },
    { cat: 'back-glass', title: 'Back glass', sub: 'Rear glass panels and housings', art: '<rect x="6" y="2" width="12" height="20" rx="2"></rect><circle cx="10" cy="6.5" r="1.5"></circle>' },
  ];

  const lineCount = (c, catId) => c.D.products.filter((p) => p.category === catId).length;
  const lines = (n) => `${n} ${n === 1 ? 'line' : 'lines'}`;
  const label = (c, text, cls) => `<p class="wb-label${cls ? ' ' + cls : ''}">${c.esc(text)}</p>`;

  function secHead(c, kicker, title, href, linkText) {
    return `<div class="wb-sec-head">
      <div>${label(c, kicker)}${title ? `<h2>${c.esc(title)}</h2>` : ''}</div>
      ${href ? `<a class="wb-more" href="${c.esc(href)}">${c.esc(linkText)} <span aria-hidden="true">→</span></a>` : ''}
    </div>`;
  }

  // Products for a home page: the named ids when the catalogue has them, otherwise the first few of that department.
  function pick(c, ids, dept, n) {
    const got = c.products(ids);
    if (got.length >= Math.min(n, 3)) return got.slice(0, n);
    return c.D.products.filter((p) => p.dept === dept).slice(0, n);
  }

  function models(c, n) {
    const list = c.homeModels ? c.homeModels(n) : c.D.models.slice(0, n);
    return list.map((m) => ({ id: m.id, name: m.name || c.modelName(m.id) }));
  }
  const modelLinks = (c, dept, ic, n) => `<div class="model-strip wb-models">${models(c, n).map((m) => `<a class="model-pill" href="#/search?dept=${c.esc(dept)}&amp;q=${encodeURIComponent(m.name)}">${c.icon(ic)}<span>${c.esc(m.name)}</span></a>`).join('')}</div>`;

  // Grades that really appear in the parts catalogue (as a variant, or named in the product title on live catalogues).
  function gradeChips(c) {
    const order = ['Service Pack (Genuine)', 'OEM Pulled', 'Soft OLED', 'Hard OLED', 'Incell LCD', 'Aftermarket'];
    const parts = c.D.products.filter((p) => p.dept === 'parts');
    const words = (g) => g.toLowerCase().replace(/\(.*?\)/g, '').trim();
    const has = (g) => parts.some((p) => (p.variants || []).some((v) => v.grade === g) || String(p.name || '').toLowerCase().includes(words(g)));
    return order.filter(has).map((g) => g.replace(/\s*\(.*?\)/, ''));
  }

  function counterPanel(c) {
    const collect = c.D.deliveryTypes.find((d) => /collect/i.test(d.name));
    return `<div class="wb-panel wb-side">
      <h2>Collect from the counter</h2>
      <p>Order online and pick up from our Manchester trade counter${collect && collect.eta ? `. ${c.esc(collect.eta)}` : ''}.</p>
      <a class="wb-more" href="#/delivery">Delivery and collection <span aria-hidden="true">→</span></a>
    </div>`;
  }

  function heroButtons(c, browseHref, browseText) {
    const first = c.user
      ? `<a class="wb-btn wb-btn-solid" href="#/quick-order">Open Quick Order</a>`
      : `<a class="wb-btn wb-btn-solid" href="#/apply">Open a trade account</a>`;
    return `<div class="wb-hero-foot">
      <div class="wb-hero-btns">${first}<a class="wb-btn wb-btn-line" href="${c.esc(browseHref)}">${c.esc(browseText)}</a></div>
      <p class="wb-hero-note">${c.icon('lock')}<span>Trade only · prices for verified accounts</span></p>
    </div>`;
  }

  function finder(c, dept, opts) {
    const cats = dept === 'parts' ? c.D.partCategories.filter((x) => x.id !== 'tools') : c.D.accessoryCategories;
    return `<section class="wrap wb-sec"><div class="wb-panel wb-finder-panel">
      <div class="wb-finder-copy">
        ${label(c, opts.kicker, 'is-orange')}
        <h2>${c.esc(opts.title)}</h2>
        <p>${c.esc(opts.sub)}</p>
      </div>
      <form id="finder" class="wb-finder" data-dept="${c.esc(dept)}"${opts.model ? ` data-model="${c.esc(opts.model)}"` : ''}>
        <label>Brand<select name="brand">${c.D.brands.map((b) => `<option value="${c.esc(b.id)}">${c.esc(b.name)}</option>`).join('')}</select></label>
        <label>Model<select name="model"></select></label>
        <label>${c.esc(opts.catLabel)}<select name="cat"><option value="">${c.esc(opts.all)}</option>${cats.map((x) => `<option value="${c.esc(x.id)}">${c.esc(x.name)}</option>`).join('')}</select></label>
        <button class="btn primary" type="submit">${c.esc(opts.go)}</button>
      </form>
    </div></section>`;
  }

  function facts(c, items) {
    return `<section class="wrap wb-sec"><ul class="wb-facts">${items.map(([ic, t, d]) => `<li>${c.icon(ic)}<div><b>${c.esc(t)}</b><span>${c.esc(d)}</span></div></li>`).join('')}</ul></section>`;
  }

  function dispatch(c) {
    return `<section class="wrap wb-sec"><div class="wb-dispatch">
      <div class="wb-panel wb-dispatch-main">
        ${label(c, 'Dispatch', 'is-orange')}
        <p class="wb-dispatch-time" aria-hidden="true">4pm</p>
        <h2>Order by 4pm for next-day UK dispatch.</h2>
        <p>Or collect from the trade counter in Manchester.</p>
      </div>
      <div class="wb-panel wb-dispatch-list">
        ${label(c, 'Delivery options')}
        <ul>${c.D.deliveryTypes.map((d) => `<li><b>${c.esc(d.name)}</b><span>${c.esc(d.eta || '')}</span></li>`).join('')}</ul>
        <a class="wb-more" href="#/delivery">Delivery and returns <span aria-hidden="true">→</span></a>
      </div>
    </div></section>`;
  }

  function crossLink(c, kicker, title, text, href, cta, ic) {
    return `<section class="wrap wb-sec"><a class="wb-cross" href="${c.esc(href)}">
      <span class="wb-cross-ic">${c.icon(ic)}</span>
      <span class="wb-cross-copy"><small>${c.esc(kicker)}</small><b>${c.esc(title)}</b><span>${c.esc(text)}</span></span>
      <span class="wb-cross-go">${c.esc(cta)} <span aria-hidden="true">→</span></span>
    </a></section>`;
  }

  window.SPT_THEME = {
    id: 'workbench',
    sections: ['parts', 'accessories'],

    header(c) {
      const cur = c.sections.find((s) => s.on) || { label: 'catalogue' };
      return `
      <div class="wb-top"><div class="wrap wb-top-grid">
        ${logo(c)}
        <form id="search" class="wb-search" role="search" autocomplete="off">
          <label class="sr" for="q">Search ${c.esc(cur.label)}</label>
          <input id="q" name="q" type="search" placeholder="${c.esc(c.searchPlaceholder)}">
          <button type="submit" class="wb-search-go" aria-label="Search">${c.icon('search')}</button>
          <div class="suggest" id="suggest" hidden></div>
        </form>
        <span class="wb-flag"><b>PREVIEW</b><span> · sample data</span></span>
        <a class="wb-acct${c.user ? ' is-in' : ''}" href="${c.esc(c.acctHref)}"${c.user ? ' aria-label="Your account"' : ''}>${c.icon('user')}<span><b>${c.acctLabel /* already escaped by the engine */}</b><small>${c.esc(c.acctSub)}</small></span></a>
        <a class="wb-basket" href="#/basket" aria-label="Basket">${c.icon('cart')}<i data-basket-count hidden>0</i><span class="wb-basket-total" data-basket-total></span></a>
      </div></div>
      <div class="wb-strip"><div class="wrap wb-strip-grid">
        <nav class="wb-nav" aria-label="Shop">
          ${c.sections.length > 1 ? `<span class="wb-depts">${c.sections.map((s) => `<a href="${c.esc(s.href)}" class="wb-dept${s.on ? ' on' : ''}"${s.on ? ' aria-current="page"' : ''}>${c.esc(s.label)}</a>`).join('')}</span>` : ''}
          ${c.cats.map((x) => `<a href="#/c/${c.esc(c.dept)}/${c.esc(x.id)}">${c.esc(x.name)}</a>`).join('')}
        </nav>
        <a class="wb-qo" href="#/quick-order" aria-label="Quick Order">${c.icon('list')}<span>Quick Order</span></a>
      </div></div>`;
    },

    partsHome(c) {
      const cats = c.D.partCategories;
      const byId = (id) => cats.find((x) => x.id === id);
      const jobs = JOBS.filter((j) => byId(j.cat));
      // Live catalogues may name their categories differently: fill the row from what is actually there.
      const extra = cats.filter((x) => !jobs.some((j) => j.cat === x.id));
      const fill = jobs.length < 4 ? extra.splice(0, 4 - jobs.length) : [];
      const chips = gradeChips(c);
      const rows = pick(c, ['scr-iphone-14-pro-max', 'bat-iphone-13', 'chg-iphone-15', 'scr-galaxy-s23', 'bat-iphone-14-pro-max'], 'parts', 5);
      return `
      <section class="wrap wb-hero">
        <div class="wb-panel wb-hero-main">
          ${label(c, 'For the bench', 'is-orange')}
          <h1>Parts for working repair shops.</h1>
          ${heroButtons(c, '#/search?dept=parts&q=', 'Browse the catalogue')}
        </div>
        <div class="wb-hero-side">
          <div class="wb-panel wb-side">
            <h2>Quality grades, labelled</h2>
            ${chips.length ? `<div class="wb-grades">${chips.map((g) => `<span>${c.esc(g)}</span>`).join('')}</div>` : ''}
            <p>Every listing says what it is, so you know what you are fitting.</p>
          </div>
          ${counterPanel(c)}
        </div>
      </section>

      <section class="wrap wb-sec">
        ${label(c, 'Shop by job')}
        <div class="wb-jobs">
          ${jobs.map((j) => `<a class="wb-job" href="#/c/parts/${c.esc(j.cat)}">
            <span class="wb-job-top">${svg(j.art)}<em>${c.esc(lines(lineCount(c, j.cat)))}</em></span>
            <span class="wb-job-copy"><b>${c.esc(j.title)}</b><small>${c.esc(j.sub)}</small></span>
          </a>`).join('')}
          ${fill.map((x) => `<a class="wb-job" href="#/c/parts/${c.esc(x.id)}">
            <span class="wb-job-top">${c.icon(x.icon, 'wb-job-ic')}<em>${c.esc(lines(lineCount(c, x.id)))}</em></span>
            <span class="wb-job-copy"><b>${c.esc(x.name)}</b><small>Exact-fit parts with live stock</small></span>
          </a>`).join('')}
        </div>
        ${extra.length ? `<p class="wb-also"><span>Also on the shelf</span>${extra.map((x) => `<a href="#/c/parts/${c.esc(x.id)}">${c.icon(x.icon)}${c.esc(x.name)}</a>`).join('')}</p>` : ''}
      </section>

      ${finder(c, 'parts', { kicker: 'Find by device', title: 'What is on the bench?', sub: 'Pick the brand, model and part type. Only parts that fit that exact model are shown.', catLabel: 'Part type', all: 'All parts', go: 'Show parts' })}

      ${facts(c, [
        ['check', 'Exact-model compatibility', 'Each part lists the models it fits.'],
        ['box', 'Live stock', 'Stock levels are shown on every line.'],
        ['lock', 'Trade only', 'Prices for verified accounts.'],
      ])}

      <section class="wrap wb-sec">
        ${secHead(c, 'From the catalogue', 'Grade, stock and quantity on one line.', '#/quick-order', 'Open Quick Order')}
        <div class="wb-panel wb-ledger"><div class="rows">${rows.map(c.partRow).join('')}</div></div>
      </section>

      <section class="wrap wb-sec">
        ${secHead(c, 'Shop by model', '', '#/search?dept=parts&q=', 'All parts')}
        ${modelLinks(c, 'parts', 'phone', 12)}
      </section>

      ${dispatch(c)}

      ${c.sectionOn('accessories') ? crossLink(c, 'Accessories', 'Stocking the shop counter too?', 'Cases, screen protectors, chargers, cables and audio on the same trade account.', '#/accessories', 'Shop accessories', 'case') : ''}`;
    },

    accHome(c) {
      const cats = c.D.accessoryCategories;
      const perModel = cats.filter((x) => x.perModel);
      const anyPhone = cats.filter((x) => !x.perModel);
      const fitted = pick(c, ['case-CLR-iphone-15-pro-max', 'case-ARM-iphone-15', 'tg-iphone-15-pro-max', 'tg-iphone-14'], 'accessories', 4);
      const universal = pick(c, ['spt-chr-20w-pd', 'spt-cbl-cc-1m', 'spt-pwb-10k', 'spt-hp-tws-pro'], 'accessories', 4);
      const shown = new Set(fitted.map((p) => p.id));
      const universalRows = universal.filter((p) => !shown.has(p.id));
      return `
      <section class="wrap wb-hero">
        <div class="wb-panel wb-hero-main">
          ${label(c, 'For the counter', 'is-orange')}
          <h1>Accessories to sell over the counter.</h1>
          ${heroButtons(c, '#/search?dept=accessories&q=', 'Browse accessories')}
        </div>
        <div class="wb-hero-side">
          <div class="wb-panel wb-side">
            <h2>Fit, labelled</h2>
            ${perModel.length || anyPhone.length ? `<div class="wb-grades">${perModel.length ? '<span>Made per model</span>' : ''}${anyPhone.length ? '<span>Fits any phone</span>' : ''}</div>` : ''}
            <p>Every listing says which models it fits, so the right case goes with the right phone.</p>
          </div>
          ${counterPanel(c)}
        </div>
      </section>

      <section class="wrap wb-sec">
        ${label(c, 'Shop by shelf')}
        <div class="wb-jobs wb-shelves">
          ${cats.map((x) => `<a class="wb-job" href="#/c/accessories/${c.esc(x.id)}">
            <span class="wb-job-top">${c.icon(x.icon, 'wb-job-ic')}<em>${c.esc(lines(lineCount(c, x.id)))}</em></span>
            <span class="wb-job-copy"><b>${c.esc(x.name)}</b><small>${x.perModel ? 'Made per model' : 'Fits any phone'}</small></span>
          </a>`).join('')}
          <a class="wb-job is-line" href="#/quick-order">
            <span class="wb-job-top">${c.icon('list', 'wb-job-ic')}</span>
            <span class="wb-job-copy"><b>Quick Order</b><small>Enter SKUs and quantities in one go</small></span>
          </a>
        </div>
      </section>

      ${finder(c, 'accessories', { kicker: 'Find by phone', title: 'Which phone are you stocking for?', sub: 'Pick a model to see the cases, glass and accessories made for it.', catLabel: 'Type', all: 'All accessories', go: 'Show accessories', model: 'iphone-15-pro-max' })}

      <section class="wrap wb-sec">
        ${secHead(c, 'Made per model', 'Cases and glass that fit exactly.', '#/c/accessories/cases', 'All cases')}
        <div class="grid cards wb-cards">${fitted.map(c.accCard).join('')}</div>
      </section>

      ${universalRows.length ? `<section class="wrap wb-sec">
        ${secHead(c, 'Fits any phone', 'Charging, power and audio.', '#/c/accessories/chargers', 'All chargers')}
        <div class="grid cards wb-cards">${universalRows.map(c.accCard).join('')}</div>
      </section>` : ''}

      <section class="wrap wb-sec">
        ${secHead(c, 'Shop by phone', '', '#/search?dept=accessories&q=', 'All accessories')}
        ${modelLinks(c, 'accessories', 'case', 10)}
      </section>

      ${dispatch(c)}

      ${c.sectionOn('parts') ? crossLink(c, 'Parts', 'Repairs on the bench as well?', 'Screens, batteries, charging ports and more, matched to the exact model.', '#/', 'Shop parts', 'tool') : ''}`;
    },

    footer(c) {
      return `
      <div class="wb-foot">
        <div class="wrap wb-foot-grid">
          <div class="wb-foot-brand">
            ${logo(c)}
            <p>UK trade supplier of mobile phone parts and accessories, based in Manchester.</p>
            <p class="wb-foot-note">${c.icon('lock')}<span>Trade only · prices for verified accounts</span></p>
          </div>
          <div><h4>Shop</h4>${c.sectionOn('parts') ? '<a href="#/">Parts</a>' : ''}${c.sectionOn('accessories') ? '<a href="#/accessories">Accessories</a>' : ''}<a href="#/quick-order">Quick Order</a><a href="#/basket">Basket</a></div>
          <div><h4>Trade account</h4><a href="#/signin">Sign in</a><a href="#/apply">Apply for a trade account</a><a href="#/account">Your account</a></div>
          <div><h4>Help</h4><a href="#/contact">Contact</a><a href="#/delivery">Delivery and returns</a></div>
          <div class="wb-foot-dispatch"><h4>Dispatch</h4><p>Order by 4pm for next-day UK dispatch.</p><p>Trade counter collection in Manchester.</p></div>
        </div>
        <div class="wrap wb-foot-base">
          <span>SPT Manchester · Smart Part Traders. Phone brand names and trademarks belong to their owners.</span>
          <span>Private preview build · sample data · not the live site</span>
        </div>
      </div>`;
    },
  };
})();
