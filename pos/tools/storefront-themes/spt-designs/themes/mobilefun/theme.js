/* SPT Manchester · "Gadget Hub" design (inspired by the Mobile Fun layout).
 * Sells Accessories (front door, #/accessories), Phones (#/phones) and Phone Parts (#/) in one
 * visual language. Each section can be switched off by the shop admin: tabs and cross-links
 * come from c.sections / c.sectionOn(). Sample data only. */
(function () {
  // Colour pairs for the CSS phone drawings in the device grid (decoration only).
  const TONES = [
    ['#3A3A3D', '#77777D'], ['#D8D2C6', '#9C9587'], ['#33415A', '#7286A8'], ['#ECE6D8', '#BDB4A0'],
    ['#5A4A70', '#A08BC0'], ['#BFD0DE', '#6F879C'], ['#232B27', '#5E7366'], ['#E9C9C3', '#B5837A'],
  ];

  const enc = (s) => encodeURIComponent(s);
  const brandName = (c, id) => (c.D.brands.find((b) => b.id === id) || {}).name || '';
  const modelHref = (c, dept, id) => `#/search?dept=${dept}&q=${enc(c.modelName(id))}`;

  function phone(i, cls = '') {
    const t = TONES[i % TONES.length];
    return `<span class="mf-ph ${cls}" style="--a:${t[0]};--b:${t[1]}" aria-hidden="true"><span class="mf-ph-scr"></span><span class="mf-ph-isl"></span></span>`;
  }

  // How this design names each section (the engine decides which ones are on).
  const VOICE = {
    accessories: { label: 'Accessories', scope: 'Accessories', search: 'Search by device, brand or item', panel: 'Accessories that fit your phone', go: 'Looking for cases and chargers? Go to Accessories', foot: 'phone accessories' },
    phones: { label: 'Phones', scope: 'Phones', search: 'Search by phone, brand or storage', panel: 'Trade handsets, new and refurbished', go: 'Buying handsets to resell? Go to Phones', foot: 'mobile phones' },
    parts: { label: 'Phone Parts', scope: 'Phone Parts', search: 'Search by device, part or SKU', panel: 'Exact-fit parts for your phone', go: 'Need a repair part? Go to Phone Parts', foot: 'phone parts' },
  };
  const V = (id) => VOICE[id] || VOICE.parts;
  const HREF = { accessories: '#/accessories', phones: '#/phones', parts: '#/' };
  const homeHref = (c) => (c.sections[0] ? c.sections[0].href : '#/');
  // "mobile phones, phone accessories and phone parts", following the sections that are on.
  const sellList = (c) => {
    const w = c.sections.map((x) => V(x.id).foot);
    return w.length > 1 ? `${w.slice(0, -1).join(', ')} and ${w[w.length - 1]}` : w[0] || 'phone parts and accessories';
  };
  // Links into the other sections that are switched on.
  const crossLinks = (c, dept, cls = '') => c.sections.filter((x) => x.id !== dept).map((x) => `<a class="${cls}" href="${x.href}">${c.esc(V(x.id).go)}${cls ? c.icon('chevron') : ''}</a>`).join('');

  function sectionHead(c, title, link, linkText) {
    return `<div class="mf-sh"><h2>${c.esc(title)}</h2>${link ? `<a href="${link}">${c.esc(linkText)}${c.icon('chevron')}</a>` : ''}</div>`;
  }

  // Grid of every model, drawn as CSS phones (no photos available).
  function deviceGrid(c, dept) {
    return `<div class="mf-devgrid">${c.homeModels(12).map((m, i) => `
      <a class="mf-dev" href="${modelHref(c, dept, m.id)}">
        ${phone(i)}
        <span class="mf-dev-name"><small>${c.esc(brandName(c, m.brand))}</small>${c.esc(m.name)}</span>
      </a>`).join('')}</div>`;
  }

  // Category tiles: round "product shot" placeholder + name.
  function catTiles(c, dept, cats, extra = '') {
    return `<div class="mf-cattiles">${cats.map((x) => `
      <a class="mf-cat" href="#/c/${dept}/${c.esc(x.id)}" style="--tint:${c.esc(x.tint || '#3C3C3C')}">
        <span class="mf-cat-img">${c.icon(x.icon)}</span><span class="mf-cat-name">${c.esc(x.name)}</span>
      </a>`).join('')}${extra}</div>`;
  }

  function brandTiles(c, dept) {
    return `<div class="mf-brands">${c.D.brands.map((b) => `
      <a class="mf-brand" href="#/search?dept=${dept}&q=&brand=${c.esc(b.id)}"><span class="mf-brand-word">${c.esc(b.name)}</span><small>${dept === 'parts' ? 'Parts for' : 'Accessories for'} ${c.esc(b.name)} devices</small></a>`).join('')}
      <a class="mf-brand mf-brand-all" href="#/search?dept=${dept}&q="><span class="mf-brand-word">All ${dept === 'parts' ? 'parts' : 'accessories'}</span>${c.icon('chevron')}</a>
    </div>`;
  }

  function finderBox(c, dept) {
    const T = {
      accessories: { h: 'Find accessories for your device', p: 'Pick a phone to see only the cases, glass and power that fit it.', cat: 'Accessory type', all: 'All accessories', go: 'Show accessories', model: 'iphone-15-pro-max',
        first: `<a href="#/search?dept=accessories&q=">Can't see your device? Browse all accessories</a>` },
      parts: { h: 'Find exact-fit parts for your device', p: 'Every part is listed against the exact model, with SKU, grade and live stock.', cat: 'Part type', all: 'All parts', go: 'Show exact-fit parts', model: 'iphone-14-pro-max',
        first: `<a href="#/quick-order">Know your SKUs? Use Quick Order</a>` },
      phones: { h: 'Find a handset to resell', p: 'Pick a phone to see every storage size and condition: brand new sealed or graded refurbished.', go: 'Show this handset', model: 'iphone-15',
        first: `<a href="#/search?dept=phones&q=">Browse all phones</a>` },
    }[dept];
    const cats = dept === 'accessories' ? c.D.accessoryCategories : dept === 'parts' ? c.D.partCategories.filter((x) => x.id !== 'tools') : null;
    return `<form class="mf-finder" id="finder" data-dept="${dept}" data-model="${T.model}">
      <h1>${T.h}</h1>
      <p>${T.p}</p>
      <div class="mf-finder-grid">
        <label>Brand<select name="brand">${c.D.brands.map((b) => `<option value="${c.esc(b.id)}">${c.esc(b.name)}</option>`).join('')}</select></label>
        <label>Model<select name="model"></select></label>
        ${cats ? `<label class="mf-span">${T.cat}<select name="cat"><option value="">${T.all}</option>${cats.map((x) => `<option value="${c.esc(x.id)}">${c.esc(x.name)}</option>`).join('')}</select></label>` : ''}
      </div>
      <button class="btn primary block mf-finder-go" type="submit">${T.go}${c.icon('chevron')}</button>
      <div class="mf-finder-links">${T.first}${crossLinks(c, dept)}</div>
    </form>`;
  }

  function heroArt(dept) {
    if (dept === 'phones') {
      return `<div class="mf-art mf-art-phones" aria-hidden="true">
        <span class="mf-a-hs mf-a-hs1">${phone(2, 'mf-ph-xl mf-ph-back')}<b class="mf-a-tag">Grade B</b></span>
        <span class="mf-a-hs mf-a-hs2">${phone(3, 'mf-ph-xl')}<b class="mf-a-tag">Grade A</b></span>
        <span class="mf-a-hs mf-a-hs3">${phone(0, 'mf-ph-xl')}<b class="mf-a-tag mf-a-tag-new">New, sealed</b></span>
        <span class="mf-a-box"><b>SPT</b><small>Sealed</small></span>
      </div>`;
    }
    if (dept === 'accessories') {
      return `<div class="mf-art" aria-hidden="true">
        <span class="mf-a-phone mf-a-p1"><i></i><i></i><i></i></span>
        <span class="mf-a-phone mf-a-p2"><i></i><i></i><i></i></span>
        <span class="mf-a-plug"><b></b><b></b></span>
        <span class="mf-a-pad"><em></em><em></em></span>
        <span class="mf-a-watch"><span></span></span>
        <span class="mf-a-buds"><span></span><span></span></span>
      </div>`;
    }
    return `<div class="mf-art mf-art-parts" aria-hidden="true">
      <span class="mf-a-frame"><i></i><i></i><i></i></span>
      <span class="mf-a-screen"><span></span></span>
      <span class="mf-a-batt"><b>SPT</b><small>3.87V Li-ion</small></span>
      <span class="mf-a-flex"></span>
      <span class="mf-a-tool"></span>
    </div>`;
  }

  function hero(c, dept) {
    return `<section class="mf-hero mf-hero-${dept}"><div class="wrap">${finderBox(c, dept)}${heroArt(dept)}</div></section>`;
  }

  // Rotating device banner (accessories home).
  function banner(c) {
    const slides = [
      ['galaxy-s24-ultra', 'Cases, glass and fast charging that fit', 2],
      ['iphone-15-pro-max', 'Clear and armour cases, tempered glass', 0],
      ['pixel-8-pro', 'Power, cables and protection', 5],
    ];
    return `<div class="mf-banner" data-mf-carousel>
      ${slides.map(([id, sub, tone], i) => `
        <a class="mf-slide ${i === 0 ? 'on' : ''}" href="${modelHref(c, 'accessories', id)}" ${i ? 'aria-hidden="true" tabindex="-1"' : ''}>
          <span class="mf-slide-copy"><small>${c.esc(brandName(c, (c.D.models.find((m) => m.id === id) || {}).brand))}</small><b>${c.esc(c.modelName(id))}</b><em>View accessories</em><span>${c.esc(sub)}</span></span>
          <span class="mf-slide-art">${phone(tone, 'mf-ph-xl')}${phone(tone + 1, 'mf-ph-xl mf-ph-back')}</span>
        </a>`).join('')}
      <div class="mf-dots" role="group" aria-label="Choose banner">${slides.map((s, i) => `<button type="button" class="${i === 0 ? 'on' : ''}" data-slide="${i}" aria-label="Show ${c.esc(c.modelName(s[0]))} banner"></button>`).join('')}</div>
    </div>`;
  }

  function promoTiles(c) {
    return `<div class="mf-promos">
      <a class="mf-promo-tile mf-pt-power" href="#/c/accessories/chargers"><span class="mf-pt-art">${c.icon('plug')}${c.icon('bolt')}</span><b>Chargers<br>&amp; power</b><small>Wall chargers, GaN and power banks</small></a>
      <a class="mf-promo-tile mf-pt-audio" href="#/c/accessories/speakers"><span class="mf-pt-art">${c.icon('speaker')}${c.icon('headphones')}</span><b>Speakers<br>&amp; audio</b><small>Party speakers, earbuds and headphones</small></a>
    </div>`;
  }

  function about(c) {
    return `<section class="wrap mf-sec mf-about">
      <h2>About SPT Manchester</h2>
      <p>SPT (Smart Part Traders) is a UK trade supplier of ${sellList(c)}, based in Manchester. We supply repair shops and phone retailers only. Trade prices are shown once your business account is verified, orders placed by 4pm are dispatched for next-day UK delivery, and you can collect from our trade counter in Manchester.</p>
    </section>`;
  }

  // Phones: brand tiles from the phone categories (#/c/phones/<id>).
  function phoneBrandTiles(c) {
    const n = (id) => c.D.products.filter((p) => p.dept === 'phones' && p.category === id).length;
    return `<div class="mf-brands">${c.D.phoneCategories.map((x) => `
      <a class="mf-brand" href="#/c/phones/${c.esc(x.id)}"><span class="mf-brand-word">${c.esc(brandName(c, x.brand) || x.name)}</span><small>${c.esc(x.name)} · ${n(x.id)} models</small></a>`).join('')}
      <a class="mf-brand mf-brand-all" href="#/search?dept=phones&q="><span class="mf-brand-word">All phones</span>${c.icon('chevron')}</a>
    </div>`;
  }

  // Condition guide: plain words, nothing beyond what the listings say.
  function gradeGuide(c) {
    const g = [
      ['new', 'Brand new, sealed', 'New', 'Unused, in the sealed box. Offered on 2023 and newer models.'],
      ['a', 'Refurbished Grade A', 'Grade A', 'Pre-owned, tested, data-wiped and graded. The better-looking of our two refurbished grades.'],
      ['b', 'Refurbished Grade B', 'Grade B', 'Pre-owned, tested, data-wiped and graded. More signs of use than Grade A, at a lower price.'],
    ];
    return `<div class="mf-grades">${g.map(([k, name, tag, text]) => `
      <div class="mf-grade mf-grade-${k}"><span class="mf-grade-tag">${tag}</span><h3>${name}</h3><p>${text}</p></div>`).join('')}
    </div>
    <ul class="mf-grade-notes">
      <li>${c.icon('check')}Every refurbished unit is fully tested</li>
      <li>${c.icon('lock')}Data-wiped before it is graded</li>
      <li>${c.icon('shield')}Listed specs: network unlocked, 12 months trade warranty</li>
    </ul>`;
  }

  // Cross-sell panel into another section (only call when that section is on).
  function xsell(c, to) {
    const X = {
      parts: { kicker: 'Phone Parts', h: 'Repairing as well as selling?', p: 'Screens, batteries, charging ports, back glass and cameras, each listed against the exact model with SKU and grade.', btn: 'Shop phone parts',
        links: c.D.partCategories.map((x) => [`#/c/parts/${x.id}`, x.icon, x.name]) },
      phones: { kicker: 'Phones', h: 'Selling handsets too?', p: 'Brand new sealed and graded refurbished iPhone, Galaxy and Pixel handsets for trade resale. Refurbished units are tested, data-wiped and graded.', btn: 'Shop phones',
        links: c.D.phoneCategories.map((x) => [`#/c/phones/${x.id}`, 'phone', x.name]) },
      accessories: { kicker: 'Accessories', h: 'Add cases, glass and chargers', p: 'Cases and screen protectors made for each model, plus chargers, cables, power banks and audio.', btn: 'Shop accessories',
        links: c.D.accessoryCategories.slice(0, 6).map((x) => [`#/c/accessories/${x.id}`, x.icon, x.name]) },
    }[to];
    return `<section class="wrap mf-sec">
      <div class="mf-xsell">
        <div class="mf-xsell-copy"><p class="mf-kicker">${X.kicker}</p><h2>${X.h}</h2><p>${X.p}</p><a class="btn primary" href="${HREF[to]}">${X.btn}${c.icon('chevron')}</a></div>
        <div class="mf-xsell-links">${X.links.map(([h, ic, name]) => `<a href="${c.esc(h)}">${c.icon(ic)}<span>${c.esc(name)}</span></a>`).join('')}</div>
      </div>
    </section>`;
  }

  let timer = null;
  let docBound = false;

  window.SPT_THEME = {
    id: 'mobilefun',
    // Sections this design sells, in the order it presents them (accessories is the front door).
    sections: ['accessories', 'phones', 'parts'],

    header(c) {
      const e = c.esc;
      const I = c.icon;
      const v = V(c.dept);
      return `
      <div class="mf-promo"><div class="wrap">
        <p><span class="mf-tag">TRADE ONLY</span>Order by 4pm for next-day UK dispatch<span class="mf-hide-sm"> · Trade counter collection in Manchester</span></p>
        <span class="preview-flag mf-flag">PREVIEW · sample data</span>
      </div></div>
      <div class="mf-util"><div class="wrap">
        <nav class="mf-depts mf-n${c.sections.length}" aria-label="Department">
          ${c.sections.map((x) => `<a href="${x.href}" class="${x.on ? 'on' : ''}"${x.on ? ' aria-current="page"' : ''}>${I(x.icon)}<span>${e(V(x.id).label)}</span></a>`).join('')}
        </nav>
        <nav class="mf-links" aria-label="Help and account">
          <a href="#/contact">Help</a><a href="#/delivery">Delivery &amp; returns</a><a href="#/quick-order">Quick Order</a><a href="#/apply">Apply for trade</a><a href="${c.acctHref}">My account</a>
        </nav>
      </div></div>
      <div class="mf-main"><div class="wrap">
        <a class="mf-logo" href="${homeHref(c)}" aria-label="SPT Smart Part Traders home"><span class="mf-mark">SPT</span><span class="mf-word">Smart Part Traders<small>Manchester · Trade supply</small></span></a>
        <form class="mf-search" id="search" role="search" autocomplete="off">
          <label class="sr" for="q">Search ${v.label}</label>
          <span class="mf-scope">${v.scope}</span>
          <input id="q" name="q" type="search" placeholder="${v.search}">
          <button class="mf-go" type="submit" aria-label="Search">${I('search')}</button>
          <div class="suggest" id="suggest" hidden></div>
        </form>
        <div class="mf-actions">
          <a class="mf-acct" href="${c.acctHref}">${I('user')}<span><b>${c.acctLabel}</b><small>${e(c.acctSub)}</small></span></a>
          <a class="mf-basket" href="#/basket" aria-label="Basket">${I('cart')}<i data-basket-count hidden>0</i><span class="mf-total" data-basket-total></span><span class="mf-blabel">Basket</span></a>
          <a class="mf-checkout" href="#/checkout">Checkout</a>
        </div>
      </div></div>
      <nav class="mf-nav" aria-label="${v.label} categories"><div class="wrap">
        <div class="mf-cats">
          ${c.cats.map((x) => `<a href="#/c/${c.dept}/${e(x.id)}">${e(x.name)}</a>`).join('')}
          <a class="mf-qo" href="#/quick-order">${I('list')}Quick Order</a>
        </div>
        <details class="mf-devmenu">
          <summary>${I('phone')}<span class="mf-l">Choose your device</span><span class="mf-s">Device</span></summary>
          <div class="mf-devpanel">
            <p class="mf-devpanel-h">${v.panel}</p>
            <div class="mf-devcols">${c.D.brands.map((b) => `
              <div><h3>${e(b.name)}</h3>${c.D.models.filter((m) => m.brand === b.id).map((m) => `<a href="${modelHref(c, c.dept, m.id)}">${e(m.name)}</a>`).join('')}</div>`).join('')}
            </div>
            ${c.sections.length > 1 ? `<div class="mf-devpanel-xs">${crossLinks(c, c.dept, 'mf-devpanel-x')}</div>` : ''}
          </div>
        </details>
      </div></nav>
      <div class="mf-trust"><div class="wrap">
        <span>${I('truck')}Order by 4pm, next-day UK dispatch</span>
        <span>${I('box')}Trade counter collection in Manchester</span>
        <span>${I('lock')}Trade prices for verified accounts</span>
      </div></div>`;
    },

    afterHeader(c) {
      // The engine draws the footer once; redraw it so admin section switches show there too.
      const foot = document.getElementById('site-footer');
      if (foot && c) foot.innerHTML = window.SPT_THEME.footer(c);
      if (docBound) return;
      docBound = true;
      const closeMenus = (except) => document.querySelectorAll('.mf-devmenu[open]').forEach((d) => { if (d !== except) d.open = false; });
      document.addEventListener('click', (ev) => {
        const menu = ev.target.closest('.mf-devmenu');
        if (!menu) closeMenus();
        else if (ev.target.closest('.mf-devpanel a')) menu.open = false;
      });
      document.addEventListener('keydown', (ev) => { if (ev.key === 'Escape') closeMenus(); });
    },

    accHome(c) {
      const best = c.products(['spt-chr-20w-pd', 'spt-chr-65w-gan', 'spt-cbl-cc-1m', 'spt-pwb-20k-pd', 'spt-hp-tws-pro', 'spt-spk-mini', 'case-CLR-iphone-15-pro-max', 'tg-iphone-15-pro-max']);
      const extra = (c.sectionOn('phones') ? `<a class="mf-cat mf-cat-x" href="#/phones" style="--tint:#C8141C"><span class="mf-cat-img">${c.icon('phone')}</span><span class="mf-cat-name">Phones</span></a>` : '')
        + (c.sectionOn('parts') ? `<a class="mf-cat mf-cat-x" href="#/" style="--tint:#C8141C"><span class="mf-cat-img">${c.icon('tool')}</span><span class="mf-cat-name">Phone Parts</span></a>` : '');
      return `
      ${hero(c, 'accessories')}
      <section class="wrap mf-sec mf-panel">
        ${banner(c)}
        ${promoTiles(c)}
      </section>
      <section class="wrap mf-sec mf-panel">
        ${sectionHead(c, 'Find accessories for your device')}
        ${deviceGrid(c, 'accessories')}
      </section>
      <section class="wrap mf-sec mf-panel">
        ${sectionHead(c, 'Find your device by manufacturer')}
        ${brandTiles(c, 'accessories')}
        ${sectionHead(c, 'Top categories')}
        ${catTiles(c, 'accessories', c.D.accessoryCategories, extra)}
      </section>
      <section class="wrap mf-sec mf-panel">
        ${sectionHead(c, 'Trade best sellers', '#/search?dept=accessories&q=', 'View all accessories')}
        <div class="grid cards mf-cards">${best.map(c.accCard).join('')}</div>
      </section>
      ${c.sectionOn('phones') ? xsell(c, 'phones') : ''}
      ${c.sectionOn('parts') ? xsell(c, 'parts') : ''}
      ${about(c)}`;
    },

    partsHome(c) {
      const fast = c.products(['scr-iphone-14-pro-max', 'bat-iphone-13', 'chg-iphone-15', 'scr-galaxy-s23', 'bat-iphone-14-pro-max']);
      const addOns = c.products(['spt-chr-20w-pd', 'spt-cbl-cl-1m', 'tg-iphone-14', 'case-ARM-iphone-15']);
      return `
      ${hero(c, 'parts')}
      <section class="wrap mf-sec mf-panel">
        ${sectionHead(c, 'Shop by part type')}
        ${catTiles(c, 'parts', c.D.partCategories)}
      </section>
      <section class="wrap mf-sec mf-panel">
        ${sectionHead(c, 'Find parts for your device')}
        ${deviceGrid(c, 'parts')}
      </section>
      <section class="wrap mf-sec mf-panel">
        ${sectionHead(c, 'Fast movers this week', '#/search?dept=parts&q=', 'All parts')}
        <p class="mf-note">Sample data · stock and grades update live on the real site</p>
        <div class="rows mf-rows">${fast.map(c.partRow).join('')}</div>
        <a class="mf-qo-strip" href="#/quick-order">${c.icon('list')}<span><b>Ordering by SKU?</b> Paste or type your list into Quick Order</span>${c.icon('chevron')}</a>
      </section>
      <section class="wrap mf-sec mf-panel">
        ${sectionHead(c, 'Find your device by manufacturer')}
        ${brandTiles(c, 'parts')}
      </section>
      ${c.sectionOn('accessories') ? `<section class="wrap mf-sec mf-panel">
        ${sectionHead(c, 'Add accessories to the order', '#/accessories', 'Shop accessories')}
        <div class="grid cards mf-cards">${addOns.map(c.accCard).join('')}</div>
      </section>` : ''}
      ${c.sectionOn('phones') ? xsell(c, 'phones') : ''}
      ${about(c)}`;
    },

    phonesHome(c) {
      const popular = ['iphone-15-pro-max', 'iphone-15', 'iphone-14', 'iphone-13', 'galaxy-s24-ultra', 'galaxy-s23', 'galaxy-a54', 'pixel-8'];
      const handsets = c.products(popular.map((id) => 'ph-' + id));
      return `
      ${hero(c, 'phones')}
      <section class="wrap mf-sec mf-panel">
        ${sectionHead(c, 'Shop phones by brand')}
        ${phoneBrandTiles(c)}
      </section>
      <section class="wrap mf-sec mf-panel mf-grade-panel">
        ${sectionHead(c, 'Condition guide')}
        ${gradeGuide(c)}
      </section>
      <section class="wrap mf-sec mf-panel">
        ${sectionHead(c, 'Popular handsets', '#/search?dept=phones&q=', 'View all phones')}
        <p class="mf-note">Sample data · pick storage and condition on each card</p>
        <div class="grid cards mf-cards">${handsets.map(c.phoneCard).join('')}</div>
      </section>
      <section class="wrap mf-sec mf-panel">
        ${sectionHead(c, 'Find your handset')}
        ${deviceGrid(c, 'phones')}
      </section>
      ${c.sectionOn('accessories') ? `<section class="wrap mf-sec mf-panel">
        ${sectionHead(c, 'Accessories for this phone', '#/accessories', 'Shop accessories')}
        <div class="mf-forphone">${popular.map((id) => `<a href="${modelHref(c, 'accessories', id)}">${c.icon('case')}<span><b>${c.esc(c.modelName(id))}</b><small>Cases, glass and chargers</small></span>${c.icon('chevron')}</a>`).join('')}</div>
      </section>` : ''}
      ${c.sectionOn('parts') ? xsell(c, 'parts') : ''}
      ${about(c)}`;
    },

    afterHome() {
      if (timer) { clearInterval(timer); timer = null; }
      const root = document.querySelector('[data-mf-carousel]');
      if (!root) return;
      const slides = [...root.querySelectorAll('.mf-slide')];
      const dots = [...root.querySelectorAll('[data-slide]')];
      let cur = 0;
      const show = (n) => {
        cur = (n + slides.length) % slides.length;
        slides.forEach((s, i) => {
          s.classList.toggle('on', i === cur);
          if (i === cur) { s.removeAttribute('aria-hidden'); s.removeAttribute('tabindex'); } else { s.setAttribute('aria-hidden', 'true'); s.setAttribute('tabindex', '-1'); }
        });
        dots.forEach((d, i) => d.classList.toggle('on', i === cur));
      };
      dots.forEach((d) => d.addEventListener('click', () => { show(Number(d.dataset.slide)); if (timer) { clearInterval(timer); timer = null; } }));
      const reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
      if (!reduce) {
        timer = setInterval(() => {
          if (!document.body.contains(root)) { clearInterval(timer); timer = null; return; }
          if (!root.matches(':hover, :focus-within')) show(cur + 1);
        }, 6000);
      }
    },

    footer(c) {
      const e = c.esc;
      const popular = ['iphone-15-pro-max', 'iphone-15', 'iphone-14', 'iphone-13', 'galaxy-s24-ultra', 'galaxy-a54', 'pixel-8'];
      const cols = {
        accessories: () => `<div><h4>Accessories</h4>${c.D.accessoryCategories.map((x) => `<a href="#/c/accessories/${e(x.id)}">${e(x.name)}</a>`).join('')}<a href="#/accessories">All accessories</a></div>`,
        phones: () => `<div><h4>Phones</h4>${c.D.phoneCategories.map((x) => `<a href="#/c/phones/${e(x.id)}">${e(x.name)}</a>`).join('')}<a href="#/search?dept=phones&q=">All phones</a><a href="#/phones">Condition guide</a></div>`,
        parts: () => `<div><h4>Phone parts</h4>${c.D.partCategories.map((x) => `<a href="#/c/parts/${e(x.id)}">${e(x.name)}</a>`).join('')}<a href="#/">All phone parts</a></div>`,
      };
      // Popular devices point into the first of accessories / parts / phones that is on.
      const devDept = ['accessories', 'parts', 'phones'].find((d) => c.sectionOn(d)) || 'parts';
      const devWord = { accessories: ' accessories', parts: ' parts', phones: '' }[devDept];
      const n = 3 + c.sections.length;
      return `
      <section class="mf-band"><div class="wrap">
        <div class="mf-band-copy"><h2>Apply for a trade account</h2><p>Trade prices, ordering and Quick Order open up once your business is verified.</p></div>
        <div class="mf-band-cta"><a class="mf-band-btn" href="#/apply">Apply now</a><a class="mf-band-link" href="#/signin">Already trade? Sign in</a></div>
      </div></section>
      <div class="mf-foot"><div class="wrap mf-foot-grid" style="--mf-cols:${n}">
        <div class="mf-foot-brand">
          <a class="mf-logo" href="${homeHref(c)}" aria-label="SPT Smart Part Traders home"><span class="mf-mark">SPT</span><span class="mf-word">Smart Part Traders<small>Manchester · Trade supply</small></span></a>
          <p>UK trade supplier of ${sellList(c)}, Manchester. Trade accounts only.</p>
          <p class="mf-foot-small">OEM trademarks belong to their owners.</p>
        </div>
        <div><h4>Customer service</h4><a href="#/contact">Contact the trade desk</a><a href="#/delivery">Delivery &amp; returns</a><a href="#/account">Order history</a><a href="#/basket">Basket</a></div>
        <div><h4>Trade account</h4><a href="#/signin">Sign in</a><a href="#/apply">Apply for trade</a><a href="#/account">My account</a><a href="#/quick-order">Quick Order</a></div>
        ${c.sections.map((x) => (cols[x.id] ? cols[x.id]() : '')).join('')}
        <div><h4>Popular devices</h4>${popular.map((id) => `<a href="${modelHref(c, devDept, id)}">${e(c.modelName(id))}${devWord}</a>`).join('')}</div>
      </div></div>
      <div class="wrap mf-foot-base">Private preview build · sample data · not the live site</div>`;
    },
  };
})();
