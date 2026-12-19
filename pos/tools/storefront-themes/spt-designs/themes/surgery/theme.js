/* SPT Manchester · "Repair Lab" theme (inspired by The Screen Surgery's layout and mood). */
(function () {
  // Next-day cut-off (4pm UK time, working days). Text only; no dates are stored.
  function cutoffText() {
    try {
      const parts = new Intl.DateTimeFormat('en-GB', { timeZone: 'Europe/London', weekday: 'short', hour: '2-digit', minute: '2-digit', hourCycle: 'h23' }).formatToParts(new Date());
      const get = (t) => (parts.find((p) => p.type === t) || {}).value;
      const wd = get('weekday');
      const mins = (parseInt(get('hour'), 10) % 24) * 60 + parseInt(get('minute'), 10);
      const left = 16 * 60 - mins;
      if (wd === 'Sat' || wd === 'Sun') return 'dispatch resumes next working day';
      if (left <= 0) return 'today’s cut-off has passed';
      return `order in ${Math.floor(left / 60)}h ${left % 60}m`;
    } catch (e) {
      return 'order by 4pm';
    }
  }
  function paintCutoff() {
    const t = cutoffText();
    document.querySelectorAll('[data-rl-cutoff]').forEach((el) => { el.textContent = t; });
  }
  function startCutoff() {
    paintCutoff();
    if (window.__rlCutTimer) clearInterval(window.__rlCutTimer);
    window.__rlCutTimer = setInterval(paintCutoff, 30000);
  }

  const logo = (c) => `<a class="rl-logo" href="#/" aria-label="SPT Smart Part Traders, ${c.sectionOn('parts') ? 'parts home' : 'home'}"><span class="rl-logo-mark">SPT</span><span class="rl-logo-word">Smart Part Traders</span><span class="rl-logo-tick" aria-hidden="true"></span></a>`;

  // CSS phone drawing with a coloured grade tape (no photos available).
  const phone = (c, label, tone) => `<span class="rl-phone" aria-hidden="true"><em class="rl-tape ${c.esc(tone || '')}">${c.esc(label)}</em></span>`;

  function tileArt(c, cat, tone) {
    if (cat.id === 'screens' || cat.id === 'screen-protectors') return phone(c, cat.id === 'screens' ? 'SCR' : 'GLASS', tone);
    return `<span class="rl-tile-ic">${c.icon(cat.icon)}</span>`;
  }

  function lineCount(c, catId) {
    return c.D.products.filter((p) => p.category === catId).length;
  }

  function tile(c, dept, cat, sub, tone) {
    return `<a class="rl-tile" href="#/c/${c.esc(dept)}/${c.esc(cat.id)}">
      <span class="rl-tile-art">${tileArt(c, cat, tone)}</span>
      <span class="rl-tile-body"><b>${c.esc(cat.name)}</b><small>${c.esc(sub)}</small></span>
      <span class="rl-round" aria-hidden="true">${c.icon('chevron')}</span>
    </a>`;
  }

  function band(c) {
    return `<section class="wrap rl-band-wrap"><div class="rl-band">
      <div class="rl-band-copy">
        <p class="rl-band-k">${c.icon('truck')} Dispatch from Manchester</p>
        <h2>Order by 4pm for next-day UK dispatch.</h2>
        <p class="rl-band-cut">Today: <span data-rl-cutoff>order by 4pm</span></p>
      </div>
      <ul class="rl-band-list">${c.D.deliveryTypes.map((d) => `<li><b>${c.esc(d.name)}</b><span>${c.esc(d.eta)}</span></li>`).join('')}</ul>
    </div></section>`;
  }

  function secHead(c, kicker, title, href, linkText) {
    return `<div class="rl-sec-head">
      <div><p class="rl-kicker">${c.esc(kicker)}</p><h2>${c.esc(title)}</h2></div>
      ${href ? `<a class="rl-more" href="${c.esc(href)}">${c.esc(linkText)} <span aria-hidden="true">→</span></a>` : ''}
    </div>`;
  }

  const modelLink = (c, dept, id, ic) => `<a class="model-pill" href="#/search?dept=${c.esc(dept)}&amp;q=${encodeURIComponent(c.modelName(id))}">${c.icon(ic)}<span>${c.esc(c.modelName(id))}</span></a>`;

  window.SPT_THEME = {
    id: 'surgery',
    sections: ['parts', 'accessories'],

    header(c) {
      const isParts = c.dept === 'parts';
      const deptName = isParts ? 'Parts' : 'Accessories';
      return `
      <div class="rl-util"><div class="wrap">
        <span class="rl-util-cut">${c.icon('truck')}<span><b>Next-day UK dispatch</b><small>Order by 4pm · <span data-rl-cutoff>order by 4pm</span></small></span></span>
        <span class="rl-util-item rl-hide-md">${c.icon('box')}<span>Trade counter collection, Manchester</span></span>
        <span class="rl-flag">PREVIEW · sample data</span>
      </div></div>
      <div class="rl-main"><div class="wrap rl-main-grid">
        ${logo(c)}
        <form id="search" class="rl-search" role="search" autocomplete="off">
          <label class="sr" for="q">Search ${c.esc(deptName)}</label>
          <input id="q" name="q" type="search" placeholder="${c.esc(c.searchPlaceholder)}">
          <button type="submit" class="rl-search-go" aria-label="Search ${c.esc(deptName)}">${c.icon('search')}</button>
          <div class="suggest" id="suggest" hidden></div>
        </form>
        <div class="rl-help rl-hide-lg">${c.icon('lock')}<span><b>Trade accounts only</b><small>Prices for verified accounts</small></span></div>
        <a class="rl-qo" href="#/quick-order">Quick order</a>
        ${c.sections.length > 1 ? `<nav class="rl-dept" aria-label="Department">
          ${c.sections.map((s) => `<a href="${s.href}" class="${s.on ? 'on' : ''}"${s.on ? ' aria-current="page"' : ''}>${c.esc(s.label)}</a>`).join('')}
        </nav>` : ''}
        <a class="rl-acct" href="${c.esc(c.acctHref)}">${c.icon('user')}<span><b>${c.acctLabel /* already escaped by the engine */}</b><small>${c.esc(c.acctSub)}</small></span></a>
        <a class="rl-basket" href="#/basket" aria-label="Basket">${c.icon('cart')}<i data-basket-count hidden>0</i><span class="rl-basket-total" data-basket-total></span></a>
      </div></div>
      <nav class="rl-nav" aria-label="${c.esc(deptName)} categories"><div class="wrap">
        ${c.cats.map((x) => `<a href="#/c/${c.esc(c.dept)}/${c.esc(x.id)}">${c.icon(x.icon)}<span>${c.esc(x.name)}</span></a>`).join('')}
        <a class="rl-nav-qo" href="#/quick-order">${c.icon('list')}<span>Quick Order</span></a>
        <span class="rl-nav-sep" aria-hidden="true"></span>
        <a href="#/delivery">${c.icon('truck')}<span>Delivery &amp; returns</span></a>
        <a href="#/contact">${c.icon('phone')}<span>Contact</span></a>
      </div></nav>`;
    },

    partsHome(c) {
      const cats = c.D.partCategories;
      const byId = (id) => cats.find((x) => x.id === id);
      const heroTiles = ['screens', 'batteries', 'charging-ports'].map(byId).filter(Boolean)
        .map((cat, i) => tile(c, 'parts', cat, `${lineCount(c, cat.id)} lines · code ${cat.short}`, i === 0 ? 'yellow' : ''));

      const grades = [
        { tag: 'Genuine', name: 'Service Pack', grade: 'Service Pack (Genuine)', tape: 'SVC', tone: 'yellow', panel: 'Original manufacturer panel', desc: 'Manufacturer service-pack display for repairs where the closest match to the original matters most.' },
        { tag: 'Aftermarket OLED', name: 'Hard OLED', grade: 'Hard OLED', tape: 'HARD', tone: 'sage', panel: 'Rigid OLED', desc: 'Rigid OLED panel with deep blacks, at a lower cost than a service pack.' },
        { tag: 'Aftermarket OLED', name: 'Soft OLED', grade: 'Soft OLED', tape: 'SOFT', tone: 'sky', panel: 'Flexible OLED', desc: 'Flexible OLED panel that sits closer to the original fit and thickness.' },
        { tag: 'LCD', name: 'Incell LCD', grade: 'Incell LCD', tape: 'LCD', tone: 'white', panel: 'LCD, touch built in', desc: 'Budget LCD with built-in touch for price-sensitive everyday repairs.' },
      ];
      // Distinct models with a screen in this grade. Live catalogues name the grade in the title rather than
      // as a variant, so match that too; if nothing carries grades at all, count every model with a screen.
      const screens = c.D.products.filter((p) => p.category === 'screens');
      const words = (g) => g.toLowerCase().replace(/\(.*?\)/g, '').trim();
      const hasGrade = (p, g) => p.variants.some((v) => v.grade === g) || p.name.toLowerCase().includes(words(g));
      const graded = screens.some((p) => grades.some((g) => hasGrade(p, g.grade)));
      const screenModels = (grade) => new Set(screens.filter((p) => !graded || hasGrade(p, grade)).flatMap((p) => p.models.length ? p.models : [p.id])).size;
      const fast = c.products(['scr-iphone-14-pro-max', 'scr-galaxy-s23', 'bat-iphone-13', 'chg-iphone-15']);
      const ledger = c.products(['bat-iphone-14-pro-max', 'scr-iphone-15-pro-max', 'bkg-iphone-14', 'cam-iphone-15-pro', 'chg-galaxy-s24-ultra']);
      const models = ['iphone-15-pro-max', 'iphone-15-pro', 'iphone-15', 'iphone-14-pro-max', 'iphone-14', 'iphone-13', 'iphone-12', 'galaxy-s24-ultra', 'galaxy-s23', 'galaxy-a54', 'pixel-8-pro', 'pixel-8'];
      return `
      <section class="rl-hero"><div class="wrap rl-hero-grid">
        <div class="rl-hero-copy">
          <p class="rl-eyebrow"><i aria-hidden="true"></i>Trade parts · Manchester</p>
          <h1>Exact-fit parts.<span>On the bench tomorrow.</span></h1>
          <p class="rl-lede">Choose the device, pick the grade and order by 4pm for next-day UK dispatch, or collect from our Manchester trade counter.</p>
          <p class="rl-hero-note">Trade only. Prices show once your trade account is verified. <a href="#/apply">Apply for a trade account</a></p>
        </div>
        <div class="rl-bench">
          <p class="rl-kicker">Device finder</p>
          <h2>Which device is in for repair?</h2>
          <p class="rl-bench-sub">Pick the brand, model and part type. Only parts that fit that exact model are shown.</p>
          <form id="finder" class="rl-finder" data-dept="parts">
            <label>Brand<select name="brand">${c.D.brands.map((b) => `<option value="${c.esc(b.id)}">${c.esc(b.name)}</option>`).join('')}</select></label>
            <label>Model<select name="model"></select></label>
            <label>Part type<select name="cat"><option value="">All parts</option>${cats.filter((x) => x.id !== 'tools').map((x) => `<option value="${c.esc(x.id)}">${c.esc(x.name)}</option>`).join('')}</select></label>
            <button class="btn primary" type="submit">Show parts</button>
          </form>
          <a class="rl-bench-row" href="#/quick-order">
            <span class="rl-bench-ic">${c.icon('list')}</span>
            <span><b>Quick Order</b><small>Know your SKUs? Enter codes and quantities in one go</small></span>
            <span class="rl-round" aria-hidden="true">${c.icon('chevron')}</span>
          </a>
          <div class="rl-tiles">${heroTiles.join('')}</div>
        </div>
      </div></section>

      ${band(c)}

      <section class="wrap rl-sec">
        ${secHead(c, 'Fast movers', 'On repair benches this week.', '#/search?dept=parts&q=', 'All parts')}
        <div class="grid cards rl-cards">${fast.map(c.accCard).join('')}</div>
      </section>

      <section class="rl-sec rl-grey"><div class="wrap">
        ${secHead(c, 'Screen grades', 'Pick the grade that suits the job.', '', '')}
        <p class="rl-sec-sub">Compare the screen grades we list, then open the screens range and choose by model. Each listing shows which grades are in stock for that model.</p>
        <div class="rl-ranges">${grades.filter((g) => !graded || screenModels(g.grade) > 0).map((g, i) => `
          <article class="rl-range${i === 0 ? ' is-top' : ''}">
            <div class="rl-range-head">
              <div><span class="rl-tag">${c.esc(g.tag)}</span><h3>${c.esc(g.name)}</h3></div>
              <span class="rl-range-art">${phone(c, g.tape, g.tone)}</span>
            </div>
            <p class="rl-range-desc">${c.esc(g.desc)}</p>
            <dl class="rl-range-dl">
              <div><dt>Panel</dt><dd>${c.esc(g.panel)}</dd></div>
              <div><dt>Listed for</dt><dd>${c.esc(String(screenModels(g.grade)))} models</dd></div>
            </dl>
            <a class="rl-range-go" href="#/c/parts/screens"><span>Browse screens</span><span aria-hidden="true">→</span></a>
          </article>`).join('')}
        </div>
      </div></section>

      <section class="wrap rl-sec">
        ${secHead(c, 'Order by the line', 'Grade, stock and quantity at a glance.', '#/quick-order', 'Open Quick Order')}
        <div class="rl-ledger"><div class="rows">${ledger.map(c.partRow).join('')}</div></div>
      </section>

      <section class="wrap rl-sec">
        ${secHead(c, 'Explore the catalogue', 'Every part type.', '#/search?dept=parts&q=', 'All parts')}
        <div class="rl-cats">${cats.map((x) => `<a class="rl-cat" href="#/c/parts/${c.esc(x.id)}"><span class="rl-cat-ic">${c.icon(x.icon)}</span><span><b>${c.esc(x.name)}</b><small>${c.esc(String(lineCount(c, x.id)))} lines · code ${c.esc(x.short)}</small></span><span class="rl-round" aria-hidden="true">${c.icon('chevron')}</span></a>`).join('')}</div>
      </section>

      <section class="wrap rl-sec">
        ${secHead(c, 'Shop by model', 'Popular devices on the bench.', '', '')}
        <div class="model-strip">${models.map((id) => modelLink(c, 'parts', id, 'phone')).join('')}</div>
      </section>`;
    },

    accHome(c) {
      const cats = c.D.accessoryCategories;
      const byId = (id) => cats.find((x) => x.id === id);
      const heroTiles = ['cases', 'screen-protectors', 'headphones'].map(byId).filter(Boolean)
        .map((cat, i) => tile(c, 'accessories', cat, `${cat.perModel ? 'Made per model' : 'Fits any phone'} · ${lineCount(c, cat.id)} lines`, i === 1 ? 'sky' : ''));
      const fitted = c.products(['case-CLR-iphone-15-pro-max', 'case-ARM-iphone-15', 'tg-iphone-15-pro-max', 'tg-iphone-14']);
      const universal = c.products(['spt-chr-20w-pd', 'spt-chr-65w-gan', 'spt-cbl-cc-1m', 'spt-pwb-20k-pd', 'spt-spk-mini', 'spt-hp-tws-pro', 'spt-hp-over-bt', 'spt-spk-party']);
      const models = ['iphone-15-pro-max', 'iphone-15-pro', 'iphone-15', 'iphone-14-pro-max', 'iphone-14', 'iphone-13', 'galaxy-s24-ultra', 'galaxy-s23', 'galaxy-a54', 'pixel-8'];
      return `
      <section class="rl-hero"><div class="wrap rl-hero-grid">
        <div class="rl-hero-copy">
          <p class="rl-eyebrow"><i aria-hidden="true"></i>Trade accessories · Manchester</p>
          <h1>Shelf-ready accessories.<span>Packed for the trade.</span></h1>
          <p class="rl-lede">Cases and glass made for each model, plus chargers, cables, power banks and audio that work with any phone. Order by 4pm for next-day UK dispatch.</p>
          <p class="rl-hero-note">Trade only. Prices show once your trade account is verified. <a href="#/apply">Apply for a trade account</a></p>
        </div>
        <div class="rl-bench">
          <p class="rl-kicker">Accessory finder</p>
          <h2>Which phone are you stocking for?</h2>
          <p class="rl-bench-sub">Pick a model to see the cases, glass and accessories made for it.</p>
          <form id="finder" class="rl-finder" data-dept="accessories" data-model="iphone-15-pro-max">
            <label>Brand<select name="brand">${c.D.brands.map((b) => `<option value="${c.esc(b.id)}">${c.esc(b.name)}</option>`).join('')}</select></label>
            <label>Model<select name="model"></select></label>
            <label>Type<select name="cat"><option value="">All accessories</option>${cats.map((x) => `<option value="${c.esc(x.id)}">${c.esc(x.name)}</option>`).join('')}</select></label>
            <button class="btn primary" type="submit">Show accessories</button>
          </form>
          <a class="rl-bench-row" href="#/c/accessories/chargers">
            <span class="rl-bench-ic">${c.icon('plug')}</span>
            <span><b>Universal lines</b><small>Chargers, cables, power and audio need no model</small></span>
            <span class="rl-round" aria-hidden="true">${c.icon('chevron')}</span>
          </a>
          <div class="rl-tiles">${heroTiles.join('')}</div>
        </div>
      </div></section>

      ${band(c)}

      <section class="wrap rl-sec">
        ${secHead(c, 'Made per model', 'Cases and glass for current iPhones.', '#/c/accessories/cases', 'All cases')}
        <div class="grid cards rl-cards">${fitted.map(c.accCard).join('')}</div>
      </section>

      <section class="rl-sec rl-grey"><div class="wrap">
        ${secHead(c, 'Browse the range', 'Every accessory category.', '#/search?dept=accessories&q=', 'All accessories')}
        <div class="rl-cats rl-cats-acc">${cats.map((x) => `<a class="rl-cat" href="#/c/accessories/${c.esc(x.id)}"><span class="rl-cat-ic">${c.icon(x.icon)}</span><span><b>${c.esc(x.name)}</b><small>${x.perModel ? 'Made per model' : 'Fits any phone'} · ${c.esc(String(lineCount(c, x.id)))} lines</small></span><span class="rl-round" aria-hidden="true">${c.icon('chevron')}</span></a>`).join('')}</div>
      </div></section>

      <section class="wrap rl-sec">
        ${secHead(c, 'No model needed', 'Power, charging and audio for any phone.', '#/c/accessories/chargers', 'Shop chargers')}
        <div class="grid cards rl-cards">${universal.map(c.accCard).join('')}</div>
      </section>

      <section class="wrap rl-sec">
        ${secHead(c, 'Shop by phone', 'Accessories that fit exactly.', '', '')}
        <div class="model-strip">${models.map((id) => modelLink(c, 'accessories', id, 'case')).join('')}</div>
      </section>`;
    },

    footer(c) {
      return `
      <div class="rl-strip"><div class="wrap rl-strip-grid">
        <div><a href="#/contact">Talk to the trade desk</a><p>Help matching a part to a model, or a grade to a job.</p></div>
        <div><a href="#/account">Your trade account</a><p>Order history and account details in one place.</p></div>
        <div><a href="#/delivery">Delivery &amp; returns</a><p>Courier options, the 4pm cut-off and how to return a faulty part.</p></div>
      </div></div>
      <div class="rl-foot">
        <div class="wrap rl-foot-grid">
          <div class="rl-foot-brand">
            ${logo(c)}
            <p>Trade supplier of mobile phone parts and accessories, based in Manchester. Trade accounts only.</p>
            <a class="rl-foot-cta" href="#/contact">${c.icon('phone')}<span>Contact &amp; order help</span><span aria-hidden="true">→</span></a>
          </div>
          <div><h4>Shop</h4>${c.sectionOn('parts') ? '<a href="#/">Parts</a>' : ''}${c.sectionOn('accessories') ? '<a href="#/accessories">Accessories</a>' : ''}<a href="#/quick-order">Quick Order</a><a href="#/basket">Basket</a></div>
          <div><h4>Trade account</h4><a href="#/signin">Sign in</a><a href="#/apply">Apply for trade</a><a href="#/account">Your account</a></div>
          <div><h4>Help</h4><a href="#/contact">Contact</a><a href="#/delivery">Delivery &amp; returns</a></div>
          <div class="rl-foot-note"><h4>Dispatch</h4><p>Order by 4pm for next-day UK dispatch.</p><p>Trade counter collection in Manchester.</p></div>
        </div>
        <div class="wrap rl-foot-base">
          <span>Smart Part Traders · SPT Manchester. Phone brand names and trademarks belong to their owners.</span>
          <span>Private preview build · sample data · not the live site</span>
        </div>
      </div>`;
    },

    afterHeader() { startCutoff(); },
    afterHome() { paintCutoff(); },
  };
})();
