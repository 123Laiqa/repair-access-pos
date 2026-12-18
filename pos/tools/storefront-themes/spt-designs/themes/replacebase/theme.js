/* SPT Manchester · "Fix Supply" design (inspired by the layout of a UK repair-parts supplier).
 * Steel-blue on light grey, condensed uppercase headlines, round category icons,
 * blue section bands, white product panels with green add buttons.
 * Sample data only. Class prefix: fx-
 */
window.SPT_THEME = (function () {
  // Shared helpers -------------------------------------------------------
  const deptName = (d) => (d === 'accessories' ? 'Accessories' : 'Parts');

  function band(c, title, link, linkText) {
    return `<div class="fx-band"><h2>${c.esc(title)}</h2>${link ? `<a href="${c.esc(link)}">${c.esc(linkText)}${c.icon('chevron')}</a>` : ''}</div>`;
  }

  function circles(c, dept, list, extra) {
    const items = list.map((x) => `<a class="fx-circ" href="#/c/${c.esc(dept)}/${c.esc(x.id)}"><span class="fx-circ-ic">${c.icon(x.icon)}</span><b>${c.esc(x.name)}</b></a>`);
    if (extra) items.push(`<a class="fx-circ" href="${c.esc(extra.href)}"><span class="fx-circ-ic alt">${c.icon(extra.icon)}</span><b>${c.esc(extra.name)}</b></a>`);
    return `<nav class="fx-circles" aria-label="${c.esc(deptName(dept))} categories">${items.join('')}</nav>`;
  }

  function finder(c, dept) {
    const isParts = dept === 'parts';
    const cats = isParts ? c.D.partCategories.filter((x) => x.id !== 'tools') : c.D.accessoryCategories.filter((x) => x.perModel);
    return `<form class="fx-finder" id="finder" data-dept="${c.esc(dept)}" data-model="${isParts ? 'iphone-14-pro-max' : 'iphone-15-pro-max'}">
      <h2>${c.icon('phone')}<span>${isParts ? 'Find parts by device' : 'Cases and glass by phone'}</span></h2>
      <p>${isParts ? 'Pick the exact model to see only the parts that fit it.' : 'Pick a model to see the cases and glass made for it.'}</p>
      <div class="fx-finder-grid">
        <label>Brand<select name="brand">${c.D.brands.map((b) => `<option value="${c.esc(b.id)}">${c.esc(b.name)}</option>`).join('')}</select></label>
        <label>Model<select name="model"></select></label>
        <label>${isParts ? 'Part type' : 'Accessory'}<select name="cat"><option value="">${isParts ? 'All parts' : 'All accessories'}</option>${cats.map((x) => `<option value="${c.esc(x.id)}">${c.esc(x.name)}</option>`).join('')}</select></label>
      </div>
      <button type="submit" class="btn primary block">${isParts ? 'Show exact-fit parts' : 'Show accessories'}${c.icon('chevron')}</button>
      <a class="fx-finder-qo" href="#/quick-order">${c.icon('list')}Know your SKUs? Use Quick Order</a>
    </form>`;
  }

  // Promo tile: white top with a condensed headline, CSS artwork, blue band and round badge.
  function tile(c, t) {
    return `<a class="fx-tile" href="${c.esc(t.href)}">
      <h3>${c.esc(t.kicker)}<span>${c.esc(t.title)}</span></h3>
      <div class="fx-tile-art" aria-hidden="true">${t.art}<span class="fx-badge">${c.esc(t.badge)}</span></div>
      <div class="fx-tile-band"><span>${c.esc(t.cta)}</span><span class="fx-tile-ic">${c.icon(t.icon)}</span></div>
    </a>`;
  }
  const devFront = (tone) => `<span class="fx-dev front ${tone}"><i></i></span>`;
  const devBack = (tone) => `<span class="fx-dev back ${tone}"><i></i></span>`;
  const artIcon = (c, name, tone) => `<span class="fx-art-ic ${tone}">${c.icon(name)}</span>`;

  function models(c, dept, ids) {
    return `<div class="fx-models">${ids.map((id) => {
      const name = c.modelName(id);
      return `<a class="fx-model" href="#/search?dept=${c.esc(dept)}&amp;q=${c.esc(encodeURIComponent(name))}"><span class="fx-model-ph" aria-hidden="true"></span><b>${c.esc(name)}</b><small>${dept === 'parts' ? 'All parts' : 'Cases and glass'}${c.icon('chevron')}</small></a>`;
    }).join('')}</div>`;
  }

  function infoTiles(c, list) {
    return `<div class="fx-info-grid">${list.map((t) => `<div class="fx-info ${c.esc(t.tone)}">
      <div class="fx-info-copy"><h3>${c.esc(t.title)}</h3><p>${c.esc(t.text)}</p><a class="fx-pill" href="${c.esc(t.href)}">${c.esc(t.cta)}</a></div>
      <span class="fx-info-ic" aria-hidden="true">${c.icon(t.icon)}</span>
    </div>`).join('')}</div>`;
  }

  function why(c, slides) {
    return `<section class="fx-why" aria-roledescription="carousel" aria-label="Why trade with SPT"><div class="wrap">
      <div class="fx-why-slides">${slides.map((s, i) => `<div class="fx-why-slide" data-fx-slide="${i}" ${i ? 'hidden' : ''}><h2>${c.esc(s.title)}</h2><p>${c.esc(s.text)}</p></div>`).join('')}</div>
      <div class="fx-dots" role="group" aria-label="Choose slide">${slides.map((s, i) => `<button type="button" data-fx-dot="${i}" aria-label="Show slide ${i + 1}: ${c.esc(s.title)}" aria-pressed="${i ? 'false' : 'true'}"></button>`).join('')}</div>
      <div class="fx-why-art" aria-hidden="true"><span class="b1"></span><span class="b2"></span><span class="b3"></span><span class="b4"></span></div>
    </div></section>`;
  }

  const heroDecor = `<div class="fx-decor" aria-hidden="true"><span class="spudger"></span><span class="tweezer"></span><span class="driver"></span><span class="pick"></span><span class="ring"></span></div>`;
  const heroPhone = `<div class="fx-phone" aria-hidden="true"><span class="fx-phone-screen"></span><span class="fx-phone-board"><i></i><i></i><i></i><i></i><i></i><i></i></span></div><span class="fx-tray" aria-hidden="true"></span>`;

  return {
    id: 'replacebase',
    sections: ['parts', 'accessories'],

    header(c) {
      const dept = c.dept;
      const usps = dept === 'parts'
        ? [['shield', 'Exact-model compatibility'], ['truck', 'Order by 4pm, next-day UK dispatch'], ['box', 'Trade counter collection, Manchester'], ['lock', 'Trade prices for verified accounts']]
        : [['case', 'Cases and glass made per model'], ['truck', 'Order by 4pm, next-day UK dispatch'], ['box', 'Trade counter collection, Manchester'], ['lock', 'Trade prices for verified accounts']];
      // c.acctLabel is already HTML-escaped by the engine (ctx()), so it is not escaped twice here.
      return `
      <div class="fx-util"><div class="wrap">
        <span class="fx-util-msg">${c.icon('check')}<span>Trade only<span class="fx-hide-sm"> · UK supplier of mobile phone parts and accessories</span></span></span>
        <nav class="fx-util-links" aria-label="Help links"><a href="#/delivery">Delivery &amp; returns</a><a href="#/contact">Contact</a><a href="#/apply">Apply for trade</a></nav>
        <span class="fx-flag">PREVIEW<span class="fx-hide-sm"> · sample data</span></span>
      </div></div>
      <div class="fx-main"><div class="wrap">
        <a class="fx-logo" href="#/" aria-label="SPT Smart Part Traders, ${c.sectionOn('parts') ? 'parts home' : 'home'}"><span class="fx-logo-mark">SPT</span><span class="fx-logo-word">Smart Part Traders<small>Manchester · Trade supply</small></span></a>
        <form class="fx-search" id="search" role="search" autocomplete="off">
          <label class="sr" for="q">Search ${c.esc(deptName(dept))}</label>
          <input id="q" name="q" type="search" placeholder="${c.esc(c.searchPlaceholder)}">
          <button type="submit" aria-label="Search">${c.icon('search')}</button>
          <div class="suggest" id="suggest" hidden></div>
        </form>
        <div class="fx-actions">
          <a class="fx-acct" href="${c.esc(c.acctHref)}"><span class="fx-round">${c.icon('user')}</span><span class="fx-acct-txt"><b>${c.acctLabel}</b><small>${c.esc(c.acctSub)}</small></span></a>
          <a class="fx-basket" href="#/basket" aria-label="Basket">${c.icon('cart')}<i data-basket-count hidden>0</i><span class="fx-basket-txt"><b>Basket</b><span data-basket-total></span></span></a>
        </div>
      </div></div>
      <nav class="fx-nav" aria-label="Departments and categories"><div class="wrap">
        ${c.sections.length > 1 ? `<div class="fx-dept">
          ${c.sections.map((s) => `<a href="${s.href}" class="${s.on ? 'on' : ''}" ${s.on ? 'aria-current="page"' : ''}>${c.icon(s.icon)}${c.esc(s.label)}</a>`).join('')}
        </div>` : ''}
        <div class="fx-cats">
          ${c.cats.map((x) => `<a href="#/c/${c.esc(c.dept)}/${c.esc(x.id)}">${c.esc(x.name)}</a>`).join('')}
          <a class="fx-qo" href="#/quick-order">${c.icon('list')}Quick Order</a>
        </div>
      </div></nav>
      <div class="fx-usp"><div class="wrap">
        ${usps.map(([ic, t]) => `<span class="fx-usp-item"><span class="fx-usp-ic">${c.icon(ic)}</span><span>${c.esc(t)}</span></span>`).join('')}
      </div></div>`;
    },

    partsHome(c) {
      const fast = c.products(['scr-iphone-14-pro-max', 'bat-iphone-13', 'chg-iphone-15', 'scr-galaxy-s23', 'bat-iphone-14-pro-max']);
      const fresh = c.products(['scr-iphone-15-pro-max', 'bkg-iphone-15', 'cam-galaxy-s24-ultra', 'bat-pixel-8-pro']);
      return `
      <section class="fx-hero"><div class="wrap">
        ${heroDecor}
        <div class="fx-hero-grid">
          <div class="fx-hero-copy">
            <p class="fx-kicker">Trade parts counter · Manchester</p>
            <h1>Parts for repairers<span>who fit it first time</span></h1>
            <p class="fx-lede">Screens, batteries, charging ports, cameras and back glass, listed against the exact models they fit.</p>
          </div>
          ${finder(c, 'parts')}
        </div>
        <div class="fx-hero-low">
          ${heroPhone}
          ${circles(c, 'parts', c.D.partCategories, c.sectionOn('accessories') ? { href: '#/accessories', icon: 'headphones', name: 'Accessories' } : null)}
        </div>
      </div></section>

      <section class="wrap fx-sec">
        <div class="fx-tiles">
          ${tile(c, { href: `#/search?dept=parts&q=${encodeURIComponent(c.modelName('iphone-15-pro-max'))}`, kicker: 'Exact-fit parts', title: 'iPhone 15 series', art: devFront('apple'), badge: 'Exact fit', cta: 'Shop iPhone 15 parts', icon: 'screen' })}
          ${tile(c, { href: '#/c/parts/screens', kicker: 'Shop all', title: 'Screens and LCDs', art: devFront('dark'), badge: 'By model', cta: 'Shop screens', icon: 'screen' })}
          ${tile(c, { href: `#/search?dept=parts&q=${encodeURIComponent(c.modelName('galaxy-s24-ultra'))}`, kicker: 'Exact-fit parts', title: 'Galaxy S24 Ultra', art: devBack('samsung'), badge: 'Exact fit', cta: 'Shop Galaxy parts', icon: 'back' })}
        </div>
      </section>

      <section class="wrap fx-sec">
        ${band(c, 'Fast moving parts', '#/search?dept=parts&q=', 'All parts')}
        <div class="fx-panel"><div class="rows">${fast.map(c.partRow).join('')}</div></div>
      </section>

      <section class="wrap fx-sec">
        ${band(c, 'Shop by model', '', '')}
        ${models(c, 'parts', ['iphone-15-pro-max', 'iphone-15-pro', 'iphone-15', 'iphone-14-pro-max', 'iphone-14', 'iphone-13', 'iphone-12', 'galaxy-s24-ultra', 'galaxy-s23', 'galaxy-a54', 'pixel-8-pro', 'pixel-8'])}
      </section>

      <section class="wrap fx-sec">
        ${band(c, 'Newest lines', '', '')}
        <div class="fx-panel"><div class="rows">${fresh.map(c.partRow).join('')}</div></div>
      </section>

      <section class="wrap fx-sec">
        ${infoTiles(c, [
          { tone: 'blue', title: 'Open a trade account', text: 'Apply in a few minutes. Verified accounts see trade prices on every line.', href: '#/apply', cta: 'Apply now', icon: 'user' },
          { tone: 'blue', title: 'Quick Order by SKU', text: 'Paste or type your SKUs and quantities and add the lot to your basket.', href: '#/quick-order', cta: 'Open Quick Order', icon: 'list' },
          { tone: 'blue', title: 'Next-day UK dispatch', text: 'Order by 4pm for next-day dispatch across the UK.', href: '#/delivery', cta: 'Delivery details', icon: 'truck' },
          { tone: 'dark', title: 'Trade counter, Manchester', text: 'Prefer to collect? Pick your order up from our Manchester trade counter.', href: '#/contact', cta: 'Contact us', icon: 'box' },
          c.sectionOn('accessories')
            ? { tone: 'dark', title: 'Accessories department', text: 'Cases, glass, chargers, cables, power banks and audio for your shop floor.', href: '#/accessories', cta: 'Shop accessories', icon: 'headphones' }
            : { tone: 'dark', title: 'Batteries', text: 'Replacement cells for every listed model, matched by exact fit.', href: '#/c/parts/batteries', cta: 'Shop batteries', icon: 'battery' },
          { tone: 'dark', title: 'Tools and consumables', text: 'Opening kits, adhesives and bench essentials for everyday repairs.', href: '#/c/parts/tools', cta: 'Shop tools', icon: 'tool' },
        ])}
      </section>

      ${why(c, [
        { title: 'Why trade with SPT?', text: 'SPT Manchester supplies repair shops and phone retailers across the UK with mobile phone parts and accessories, trade only. Every part is listed against the exact models it fits, so you can order once and fit it first time.' },
        { title: 'Built around your bench', text: 'Search by model, part or SKU, or paste a list into Quick Order. Live stock shows on every line, and verified trade accounts see their prices as they browse.' },
        { title: 'Tomorrow, or collect in Manchester', text: 'Order by 4pm for next-day UK dispatch, or collect from our trade counter in Manchester.' },
      ])}`;
    },

    accHome(c) {
      const trending = c.products(['spt-chr-20w-pd', 'spt-chr-65w-gan', 'spt-cbl-cc-1m', 'spt-cbl-cl-1m', 'spt-pwb-10k', 'spt-pwb-20k-pd', 'spt-spk-mini', 'spt-hp-tws-pro']);
      const shelf = c.products(['case-CLR-iphone-15-pro-max', 'case-ARM-iphone-15', 'tg-iphone-15-pro-max', 'tg-iphone-14', 'spt-spk-party', 'spt-hp-over-bt', 'spt-hp-wired-c', 'spt-pwb-20k-pd']);
      return `
      <section class="fx-hero acc"><div class="wrap">
        ${heroDecor}
        <div class="fx-hero-grid">
          <div class="fx-hero-copy">
            <p class="fx-kicker">Trade accessories · Manchester</p>
            <h1>Accessories that sell<span>from your counter</span></h1>
            <p class="fx-lede">Cases, screen protectors, chargers, cables, power banks and audio, in trade quantities for phone shops and repairers.</p>
          </div>
          ${finder(c, 'accessories')}
        </div>
        <div class="fx-hero-low">
          ${heroPhone}
          ${circles(c, 'accessories', c.D.accessoryCategories, c.sectionOn('parts') ? { href: '#/', icon: 'screen', name: 'Parts' } : null)}
        </div>
      </div></section>

      <section class="wrap fx-sec">
        <div class="fx-tiles">
          ${tile(c, { href: `#/search?dept=accessories&q=${encodeURIComponent(c.modelName('iphone-15-pro-max'))}`, kicker: 'Cases and glass', title: 'iPhone 15 Pro Max', art: devBack('apple case'), badge: 'Per model', cta: 'Shop by phone', icon: 'case' })}
          ${tile(c, { href: '#/c/accessories/chargers', kicker: 'Power up', title: 'Chargers and cables', art: artIcon(c, 'plug', 'blue') + artIcon(c, 'cable', 'grey'), badge: 'Fast charge', cta: 'Shop chargers', icon: 'bolt' })}
          ${tile(c, { href: '#/c/accessories/headphones', kicker: 'Shop all', title: 'Headphones and speakers', art: artIcon(c, 'headphones', 'dark') + artIcon(c, 'speaker', 'blue'), badge: 'Audio', cta: 'Shop audio', icon: 'headphones' })}
        </div>
      </section>

      <section class="wrap fx-sec">
        ${band(c, 'Trending accessories', '#/search?dept=accessories&q=', 'All accessories')}
        <div class="grid cards fx-cards">${trending.map(c.accCard).join('')}</div>
      </section>

      <section class="wrap fx-sec">
        ${band(c, 'Cases and glass by phone', '', '')}
        ${models(c, 'accessories', ['iphone-15-pro-max', 'iphone-15-pro', 'iphone-15', 'iphone-14-pro-max', 'iphone-14', 'iphone-13', 'galaxy-s24-ultra', 'galaxy-s23', 'galaxy-a54', 'pixel-8-pro', 'pixel-8', 'iphone-12'])}
      </section>

      <section class="wrap fx-sec">
        ${band(c, 'New on the shelf', '', '')}
        <div class="grid cards fx-cards">${shelf.map(c.accCard).join('')}</div>
      </section>

      <section class="wrap fx-sec">
        ${infoTiles(c, [
          { tone: 'blue', title: 'Open a trade account', text: 'Apply in a few minutes. Verified accounts see trade prices on every product.', href: '#/apply', cta: 'Apply now', icon: 'user' },
          { tone: 'blue', title: 'Restock by SKU', text: 'Use Quick Order to top up your best sellers in one go.', href: '#/quick-order', cta: 'Open Quick Order', icon: 'list' },
          { tone: 'blue', title: 'Next-day UK dispatch', text: 'Order by 4pm for next-day dispatch across the UK.', href: '#/delivery', cta: 'Delivery details', icon: 'truck' },
          { tone: 'dark', title: 'Power banks', text: 'Pocket and fast-charge power banks for customers on the move.', href: '#/c/accessories/power-banks', cta: 'Shop power banks', icon: 'battery' },
          { tone: 'dark', title: 'Screen protectors', text: 'Tempered glass cut for each model, ready to fit at the counter.', href: '#/c/accessories/screen-protectors', cta: 'Shop glass', icon: 'shield' },
          c.sectionOn('parts')
            ? { tone: 'dark', title: 'Repair parts', text: 'Screens, batteries, ports and more for the exact model on your bench.', href: '#/', cta: 'Shop parts', icon: 'tool' }
            : { tone: 'dark', title: 'Cases by phone', text: 'Clear, silicone and armour cases listed against the exact phone they fit.', href: '#/c/accessories/cases', cta: 'Shop cases', icon: 'case' },
        ])}
      </section>

      ${why(c, [
        { title: 'Stock your shop with SPT', text: 'SPT Manchester supplies phone shops and repairers across the UK with accessories, trade only. Model-specific cases and glass are listed against the phones they fit, so the right one goes in the bag.' },
        { title: 'Universal lines, no model needed', text: 'Chargers, cables, power banks, speakers and headphones work across devices, so they are easy to keep on the shelf.' },
        { title: 'Tomorrow, or collect in Manchester', text: 'Order by 4pm for next-day UK dispatch, or collect from our trade counter in Manchester.' },
      ])}`;
    },

    footer(c) {
      const quick = [['#/delivery', 'truck', 'Delivery and returns'], ['#/quick-order', 'list', 'Quick Order'], ['#/account', 'user', 'My account'], ['#/basket', 'cart', 'Basket'], ['#/contact', 'phone', 'Contact']];
      return `<div class="fx-foot"><div class="wrap">
        <div class="fx-foot-grid">
          <div class="fx-foot-about">
            <a class="fx-logo" href="#/" aria-label="SPT Smart Part Traders, ${c.sectionOn('parts') ? 'parts home' : 'home'}"><span class="fx-logo-mark">SPT</span><span class="fx-logo-word">Smart Part Traders<small>Manchester · Trade supply</small></span></a>
            <p>UK trade supplier of mobile phone parts and accessories, based in Manchester. Trade only: prices are shown to verified accounts.</p>
          </div>
          <div><h4>Shop</h4>${c.sectionOn('parts') ? '<a href="#/">Parts</a>' : ''}${c.sectionOn('accessories') ? '<a href="#/accessories">Accessories</a>' : ''}<a href="#/quick-order">Quick Order</a><a href="#/basket">Basket</a></div>
          <div><h4>Trade customers</h4><a href="#/signin">Sign in</a><a href="#/apply">Apply for a trade account</a><a href="#/account">My account and orders</a></div>
          <div><h4>Delivery and help</h4><a href="#/delivery">Delivery and returns</a><a href="#/contact">Contact the trade desk</a><p>Order by 4pm for next-day UK dispatch. Trade counter collection in Manchester.</p></div>
        </div>
        <nav class="fx-foot-round" aria-label="Quick links">${quick.map(([h, ic, t]) => `<a href="${c.esc(h)}" aria-label="${c.esc(t)}" title="${c.esc(t)}">${c.icon(ic)}</a>`).join('')}</nav>
        <p class="fx-foot-note">SPT Smart Part Traders · Manchester · Phone brand names identify compatibility only; trademarks belong to their owners.</p>
        <p class="fx-foot-base">Private preview build · sample data · not the live site</p>
      </div></div>`;
    },

    afterHome() {
      const dots = document.querySelectorAll('[data-fx-dot]');
      const slides = document.querySelectorAll('[data-fx-slide]');
      if (!dots.length) return;
      const show = (n) => {
        slides.forEach((s) => { s.hidden = s.getAttribute('data-fx-slide') !== String(n); });
        dots.forEach((d) => d.setAttribute('aria-pressed', d.getAttribute('data-fx-dot') === String(n) ? 'true' : 'false'));
      };
      dots.forEach((d) => d.addEventListener('click', () => show(d.getAttribute('data-fx-dot'))));
    },
  };
})();
