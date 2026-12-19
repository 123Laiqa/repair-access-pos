/* SPT Manchester · "Parts Express" design (inspired by the iParts4U layout).
 * Black header and footer, lime actions, light rounded content stage.
 * Prefix: ip-
 */
(function () {
  const PART_IDS = ['scr-iphone-14-pro-max', 'bat-iphone-13', 'chg-iphone-15', 'scr-galaxy-s23', 'bat-iphone-14-pro-max'];
  const ACC_IDS = ['spt-chr-20w-pd', 'spt-chr-65w-gan', 'spt-cbl-cc-1m', 'spt-pwb-20k-pd', 'spt-hp-tws-pro', 'spt-spk-mini', 'case-CLR-iphone-15-pro-max', 'tg-iphone-15-pro-max'];
  const DEVICE_TILES = ['iphone-15-pro-max', 'iphone-14-pro-max', 'iphone-13', 'galaxy-s24-ultra', 'galaxy-a54', 'pixel-8-pro'];
  const SIDE_MODELS = ['iphone-15-pro-max', 'iphone-15', 'iphone-14-pro-max', 'iphone-14', 'iphone-13', 'galaxy-s24-ultra', 'galaxy-s23', 'pixel-8'];
  const PART_NOTES = {
    screens: 'OLED and LCD assemblies by grade',
    batteries: 'Replacement cells for every listed model',
    'charging-ports': 'Port flex assemblies and boards',
    'back-glass': 'Rear glass and housings',
    cameras: 'Rear and front camera modules',
    tools: 'Drivers, openers, adhesives and mats',
  };

  const searchHref = (c, dept, id) => `#/search?dept=${dept}&q=${encodeURIComponent(c.modelName(id))}`;
  const lines = (c, catId) => c.D.products.filter((p) => p.category === catId).length;

  function head(c, title, link) {
    return `<div class="ip-head"><h2>${c.esc(title)}</h2>${link || ''}</div>`;
  }

  function tradeCard(c) {
    const s = c.userState;
    if (s === 'approved') {
      return `<div class="ip-side-card ip-dark">
        <h2>Signed in as ${c.acctLabel}</h2>
        <p>Your trade prices are showing on every part and accessory. Reorder by SKU in one go.</p>
        <a class="btn primary" href="#/quick-order">Open Quick Order ${c.icon('chevron')}</a>
        <a class="ip-side-link" href="#/account">Order history ${c.icon('chevron')}</a>
      </div>`;
    }
    if (s === 'pending') {
      return `<div class="ip-side-card ip-dark">
        <h2>Application pending</h2>
        <p>We are checking your business details. Prices appear on every line as soon as your account is approved.</p>
        <a class="btn primary" href="#/account">View my account ${c.icon('chevron')}</a>
      </div>`;
    }
    if (s === 'unverified') {
      return `<div class="ip-side-card ip-dark">
        <h2>Verify your trade account</h2>
        <p>Your account is not verified yet. Trade prices show once it is approved.</p>
        <a class="btn primary" href="#/account">Check my account ${c.icon('chevron')}</a>
      </div>`;
    }
    return `<div class="ip-side-card ip-dark">
      <h2>Open a trade account</h2>
      <p>SPT sells to the trade only. Apply once and your prices show on every part and accessory.</p>
      <a class="btn primary" href="#/apply">Apply for trade ${c.icon('chevron')}</a>
      <a class="ip-side-link" href="#/signin">Already approved? Sign in ${c.icon('chevron')}</a>
    </div>`;
  }

  function priceStrip(c) {
    const s = c.userState;
    let big = 'Trade only';
    let text = 'Prices are shown to verified trade accounts. Sign in to see your price on every line, or apply in a few minutes.';
    let btn = `<a class="btn primary" href="#/signin">Sign in to see prices ${c.icon('chevron')}</a>`;
    if (s === 'approved') {
      big = 'Prices on';
      text = `You are signed in as ${c.acctLabel}. Every price on this site is your trade price.`;
      btn = `<a class="btn primary" href="#/quick-order">Quick Order ${c.icon('chevron')}</a>`;
    } else if (s === 'pending' || s === 'unverified') {
      big = 'Almost there';
      text = 'Your trade account is waiting for approval. You can browse stock and fit details now; prices follow on approval.';
      btn = `<a class="btn primary" href="#/account">My account ${c.icon('chevron')}</a>`;
    }
    return `<section class="ip-strip-card">
      <div class="ip-strip-big">${c.icon('lock')}<b>${big}</b></div>
      <p>${text}</p>
      ${btn}
    </section>`;
  }

  function features(c) {
    const f = [
      ['tool', 'Exact fit', 'Every line lists the models it fits'],
      ['truck', 'Next-day UK', 'Order by 4pm for next-day dispatch'],
      ['box', 'Trade counter', 'Collect your order in Manchester'],
      ['user', 'Trade desk', 'Questions on stock or fit? Ask us', '#/contact'],
    ];
    return `<section class="ip-feats">${f.map(([ic, t, d, h]) => {
      const inner = `${c.icon(ic)}<b>${c.esc(t)}</b><span>${c.esc(d)}</span>`;
      return h ? `<a class="ip-feat" href="${h}">${inner}</a>` : `<div class="ip-feat">${inner}</div>`;
    }).join('')}</section>`;
  }

  function faq(c, items) {
    return `<section class="ip-sec">${head(c, 'Frequently asked questions')}
      <div class="ip-faq">${items.map(([q, a]) => `<details><summary>${c.esc(q)}<span class="ip-plus" aria-hidden="true"></span></summary><p>${a}</p></details>`).join('')}</div>
    </section>`;
  }

  function finder(c, dept) {
    const isParts = dept === 'parts';
    const cats = isParts ? c.D.partCategories.filter((x) => x.id !== 'tools') : c.D.accessoryCategories;
    return `<form class="ip-finder" id="finder" data-dept="${dept}">
      <h2>${c.icon(isParts ? 'tool' : 'case')}${isParts ? 'Find my part' : 'Find accessories'}</h2>
      <p>${isParts ? 'Pick the phone on your bench and see only the parts that fit it.' : 'Pick a phone to see the cases and glass made for it.'}</p>
      <label>Brand<select name="brand">${c.D.brands.map((b) => `<option value="${c.esc(b.id)}">${c.esc(b.name)}</option>`).join('')}</select></label>
      <label>Model<select name="model"></select></label>
      <label>${isParts ? 'Part type' : 'Category'}<select name="cat"><option value="">${isParts ? 'All parts' : 'All accessories'}</option>${cats.map((x) => `<option value="${c.esc(x.id)}">${c.esc(x.name)}</option>`).join('')}</select></label>
      <button class="btn primary block" type="submit">${isParts ? 'Show exact-fit parts' : 'Show accessories'} ${c.icon('chevron')}</button>
    </form>`;
  }

  window.SPT_THEME = {
    id: 'iparts',
    sections: ['parts', 'accessories'],

    header(c) {
      const parts = c.dept === 'parts';
      return `
      <div class="ip-top"><div class="wrap">
        <span class="ip-top-msg">${c.icon('truck')}<span>Order by <b>4pm</b> for next-day UK dispatch</span></span>
        <span class="ip-flag">PREVIEW<span class="ip-hide-sm"> · sample data</span></span>
      </div></div>
      <div class="ip-util"><div class="wrap">
        <nav class="ip-util-links" aria-label="Help links">
          <a href="#/">Home</a><a href="#/quick-order">Quick Order</a><a href="#/delivery">Delivery &amp; returns</a><a href="#/apply">Trade accounts</a><a href="#/contact">Contact</a>
        </nav>
        <span class="ip-util-note">${c.icon('lock')}Trade only · prices for verified accounts</span>
        ${c.sections.length > 1 ? `<nav class="ip-dept" aria-label="Department">
          ${c.sections.map((s) => `<a href="${s.href}" class="${s.on ? 'on' : ''}"${s.on ? ' aria-current="page"' : ''}>${c.icon(s.icon)}${c.esc(s.label)}</a>`).join('')}
        </nav>` : ''}
      </div></div>
      <div class="ip-main"><div class="wrap">
        <a class="ip-logo" href="#/" aria-label="SPT Smart Part Traders, ${c.sectionOn('parts') ? 'parts home' : 'home'}"><span class="ip-mark">SPT</span><span class="ip-word">Smart Part <em>Traders</em><small>Manchester · trade supply</small></span></a>
        <form class="ip-search" id="search" role="search" autocomplete="off">
          <label class="sr" for="q">Search ${parts ? 'parts' : 'accessories'}</label>
          <input id="q" name="q" type="search" placeholder="${c.esc(c.searchPlaceholder)}">
          <button class="ip-search-go" type="submit" aria-label="Search">${c.icon('search')}<span>Search</span></button>
          <div class="suggest" id="suggest" hidden></div>
        </form>
        <div class="ip-actions">
          <a class="ip-find" href="${parts ? '#/' : '#/accessories'}" data-ip-find>${c.icon(parts ? 'tool' : 'case')}<span>${parts ? 'Find my part' : 'Find by phone'}</span></a>
          <a class="ip-acct" href="${c.acctHref}" aria-label="Account: ${c.acctLabel}">${c.icon('user')}<span><b>${c.acctLabel}</b><small>${c.esc(c.acctSub)}</small></span></a>
          <a class="ip-bag" href="#/basket" aria-label="Basket">${c.icon('cart')}<i data-basket-count hidden>0</i><span class="ip-bag-total" data-basket-total></span></a>
        </div>
      </div></div>
      <nav class="ip-cats" aria-label="${parts ? 'Parts' : 'Accessories'} categories"><div class="wrap">
        ${c.cats.map((x) => `<a href="#/c/${c.dept}/${c.esc(x.id)}">${c.esc(x.name)}</a>`).join('')}
        <a class="ip-cats-hot" href="#/quick-order">Quick Order</a>
      </div></nav>`;
    },

    partsHome(c) {
      const rows = c.products(PART_IDS).map(c.partRow).join('');
      const others = c.homeModels(20).filter((m) => !DEVICE_TILES.includes(m.id)).slice(0, 12);
      return `<div class="wrap ip-home">
        <section class="ip-hero-grid">
          <aside class="ip-side" aria-label="Quick links">
            <a class="ip-side-star" href="#/quick-order">${c.icon('list')}Quick Order</a>
            ${SIDE_MODELS.map((id) => `<a href="${searchHref(c, 'parts', id)}">${c.esc(c.modelName(id))}</a>`).join('')}
            <hr>
            ${c.D.partCategories.map((x) => `<a href="#/c/parts/${c.esc(x.id)}">${c.esc(x.name)}</a>`).join('')}
            <hr>
            <a href="#/delivery">Delivery &amp; returns</a><a href="#/apply">Trade accounts</a><a href="#/contact">Contact the trade desk</a>
          </aside>
          <div class="ip-hero">
            <div class="ip-hero-art" aria-hidden="true">
              ${c.D.partCategories.slice(0, 5).map((x, i) => `<div class="ip-pack p${i}"><span class="ip-pack-logo">SPT</span><span class="ip-pack-dot"></span><span class="ip-pack-label"><small>${c.esc(x.name)}</small><b>${c.esc(x.short)}</b><i></i></span></div>`).join('')}
            </div>
            <div class="ip-hero-copy">
              <h1>Phone repair parts, matched to the exact model</h1>
              <p>Trade-only supplier of mobile phone parts in Manchester. Order by 4pm for next-day UK dispatch, or collect from our trade counter.</p>
              <a class="btn primary" href="#/c/parts/screens">Browse screens ${c.icon('chevron')}</a>
            </div>
          </div>
          <div class="ip-right">
            ${finder(c, 'parts')}
            ${tradeCard(c)}
          </div>
        </section>

        ${priceStrip(c)}
        ${features(c)}

        <section class="ip-sec">
          ${head(c, 'Shop by device', `<a class="ip-more" href="#/search?dept=parts&amp;q=">All parts ${c.icon('chevron')}</a>`)}
          <div class="ip-devices">${DEVICE_TILES.map((id) => `<a class="ip-device" href="${searchHref(c, 'parts', id)}">${c.icon('phone')}<b>${c.esc(c.modelName(id))}</b><span>Screens, batteries and more</span></a>`).join('')}</div>
          <div class="ip-more-models"><span>More models:</span>${others.map((m) => `<a href="${searchHref(c, 'parts', m.id)}">${c.esc(m.name)}</a>`).join('')}</div>
        </section>

        <section class="ip-banner">
          <span class="ip-banner-badge">${c.icon('list')}</span>
          <div><h2>Know your SKUs? Use Quick Order</h2><p>Type or paste SKUs with quantities, check live stock on each line and add the whole list to your basket in one go.</p></div>
          <a class="btn primary" href="#/quick-order">Open Quick Order ${c.icon('chevron')}</a>
        </section>

        <section class="ip-sec">
          ${head(c, 'Shop by part type')}
          <div class="ip-popular">${c.D.partCategories.map((x) => `<a class="ip-pop" href="#/c/parts/${c.esc(x.id)}"><span class="ip-pop-ic">${c.icon(x.icon)}</span><span><b>${c.esc(x.name)}</b><small>${c.esc(PART_NOTES[x.id] || 'Trade parts')} · ${lines(c, x.id)} lines</small></span></a>`).join('')}</div>
        </section>

        <section class="ip-sec">
          ${head(c, 'Fast movers this week', '<span class="ip-note">Sample data</span>')}
          <div class="ip-rows"><div class="rows">${rows}</div></div>
        </section>

        <section class="ip-about">
          <h2>Why repair shops order from SPT</h2>
          <p>SPT Manchester supplies phone repair shops with <a href="#/c/parts/screens">screens</a>, <a href="#/c/parts/batteries">batteries</a>, <a href="#/c/parts/charging-ports">charging ports</a>, cameras, back glass and <a href="#/c/parts/tools">tools</a>. Each line shows its SKU, grade, live stock and the exact models it fits, so you order once and fit first time.</p>
          <p>We sell to the trade only. Order by <b>4pm</b> for next-day UK dispatch, collect from our trade counter in Manchester${c.sectionOn('accessories') ? ', and add <a href="#/accessories">accessories</a> to the same basket' : ''}.</p>
        </section>

        ${faq(c, [
          ['What is the cut-off for next-day dispatch?', 'Order by 4pm for next-day UK dispatch. Orders placed after the cut-off go out on the next working day.'],
          ['How do I see trade prices?', 'Prices show to verified trade accounts only. <a href="#/apply">Apply for a trade account</a> or <a href="#/signin">sign in</a> if you are already approved.'],
          ['How do I check a part fits?', 'Use Find my part at the top of this page, or search by model. Every listing names the exact models it fits.'],
          ['Can I collect from Manchester?', 'Yes. Choose trade counter collection at checkout and collect your order in Manchester.'],
          ['What if a part arrives faulty?', 'Report it from your order history or contact the trade desk. See <a href="#/delivery">delivery and returns</a> for the details.'],
        ])}
      </div>`;
    },

    accHome(c) {
      const cards = c.products(ACC_IDS).map(c.accCard).join('');
      return `<div class="wrap ip-home ip-acc">
        <section class="ip-hero-grid">
          <aside class="ip-side" aria-label="Quick links">
            <a class="ip-side-star" href="#/quick-order">${c.icon('list')}Quick Order</a>
            ${c.D.accessoryCategories.map((x) => `<a href="#/c/accessories/${c.esc(x.id)}">${c.esc(x.name)}</a>`).join('')}
            <hr>
            ${SIDE_MODELS.slice(0, 6).map((id) => `<a href="${searchHref(c, 'accessories', id)}">${c.esc(c.modelName(id))} cases</a>`).join('')}
            <hr>
            ${c.sectionOn('parts') ? '<a href="#/">Phone parts</a>' : ''}<a href="#/delivery">Delivery &amp; returns</a><a href="#/contact">Contact the trade desk</a>
          </aside>
          <div class="ip-hero">
            <div class="ip-hero-art ip-tiles" aria-hidden="true">
              ${['case', 'plug', 'headphones', 'speaker', 'battery', 'shield'].map((ic, i) => `<div class="ip-tile t${i}">${c.icon(ic)}</div>`).join('')}
            </div>
            <div class="ip-hero-copy">
              <h1>Accessories that sell from the counter</h1>
              <p>Cases, glass, chargers, cables, power banks and audio for your shop. Same trade account, same basket and same 4pm cut-off as your parts.</p>
              <a class="btn primary" href="#/c/accessories/cases">Shop cases by phone ${c.icon('chevron')}</a>
            </div>
          </div>
          <div class="ip-right">
            ${finder(c, 'accessories')}
            ${c.sectionOn('parts') ? `<a class="ip-side-card ip-light" href="#/">
              <span class="ip-pop-ic">${c.icon('screen')}</span>
              <span><b>Need parts too?</b><small>Screens, batteries and ports for the same models</small></span>
            </a>` : ''}
          </div>
        </section>

        ${priceStrip(c)}

        <section class="ip-sec">
          ${head(c, 'Shop by category')}
          <div class="ip-devices ip-acc-cats">${c.D.accessoryCategories.map((x) => `<a class="ip-device" href="#/c/accessories/${c.esc(x.id)}">${c.icon(x.icon)}<b>${c.esc(x.name)}</b><span>${x.perModel ? 'Made per model' : 'Universal fit'} · ${lines(c, x.id)} lines</span></a>`).join('')}</div>
        </section>

        <section class="ip-banner ip-banner-models">
          <span class="ip-banner-badge">${c.icon('case')}</span>
          <div><h2>Cases and glass that fit exactly</h2><p>Pick a phone to see only the accessories made for it.</p>
            <div class="ip-banner-models-list">${['iphone-15-pro-max', 'iphone-15', 'iphone-14-pro-max', 'iphone-14', 'iphone-13', 'galaxy-s24-ultra', 'galaxy-a54', 'pixel-8'].map((id) => `<a href="${searchHref(c, 'accessories', id)}">${c.esc(c.modelName(id))}</a>`).join('')}</div>
          </div>
        </section>

        <section class="ip-sec">
          ${head(c, 'Popular right now', `<a class="ip-more" href="#/search?dept=accessories&amp;q=">All accessories ${c.icon('chevron')}</a>`)}
          <div class="grid cards">${cards}</div>
        </section>

        ${features(c)}

        ${faq(c, [
          ['Do accessories ship with my parts?', 'Yes. Parts and accessories share one basket and one checkout, with the same 4pm cut-off for next-day UK dispatch.'],
          ['How do I find cases for one phone?', 'Use Find accessories above or pick a model. Cases and screen protectors are listed against the exact model they fit.'],
          ['How do I see trade prices?', 'Prices show to verified trade accounts only. <a href="#/apply">Apply for a trade account</a> or <a href="#/signin">sign in</a>.'],
        ])}
      </div>`;
    },

    footer(c) {
      return `<div class="ip-foot"><div class="wrap">
        <div class="ip-foot-grid">
          <div><h4>Shop</h4>${c.sectionOn('parts') ? '<a href="#/">Phone parts</a>' : ''}${c.sectionOn('accessories') ? '<a href="#/accessories">Accessories</a>' : ''}<a href="#/quick-order">Quick Order</a><a href="#/basket">Basket</a></div>
          <div><h4>Trade account</h4><a href="#/signin">Sign in</a><a href="#/apply">Apply for trade</a><a href="#/account">My account and orders</a></div>
          <div><h4>Customer service</h4><a href="#/contact">Contact the trade desk</a><a href="#/delivery">Delivery &amp; returns</a></div>
          <div class="ip-foot-cta"><h4>Order by 4pm</h4><p>Next-day UK dispatch on orders placed by 4pm, or collect from our trade counter in Manchester.</p><a class="btn primary" href="#/apply">Apply for a trade account ${c.icon('chevron')}</a></div>
        </div>
        <div class="ip-foot-brand">
          <a class="ip-logo" href="#/" aria-label="SPT Smart Part Traders, ${c.sectionOn('parts') ? 'parts home' : 'home'}"><span class="ip-mark">SPT</span><span class="ip-word">Smart Part <em>Traders</em></span></a>
          <p>SPT Manchester is a UK trade supplier of mobile phone parts and accessories. We sell to repair shops and resellers only, with prices shown to verified trade accounts. Phone makers' trademarks belong to their owners.</p>
        </div>
        <div class="ip-foot-base">Private preview build · sample data · not the live site</div>
      </div></div>`;
    },

    afterHeader() {
      const btn = document.querySelector('[data-ip-find]');
      if (!btn) return;
      btn.addEventListener('click', (e) => {
        const f = document.getElementById('finder');
        if (f) {
          e.preventDefault();
          f.scrollIntoView({ behavior: 'smooth', block: 'center' });
          if (f.brand) f.brand.focus({ preventScroll: true });
        } else {
          try { sessionStorage.setItem('ip.find', '1'); } catch (err) { /* ignore */ }
        }
      });
    },

    afterHome() {
      let go = false;
      try { go = sessionStorage.getItem('ip.find') === '1'; sessionStorage.removeItem('ip.find'); } catch (err) { /* ignore */ }
      const f = document.getElementById('finder');
      if (go && f) {
        setTimeout(() => {
          f.scrollIntoView({ behavior: 'smooth', block: 'center' });
          if (f.brand) f.brand.focus({ preventScroll: true });
        }, 60);
      }
    },
  };
})();
