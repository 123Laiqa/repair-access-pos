/* SPT Manchester · "Stock Board" theme. Original SPT design: a three-column live stock board. Prefix: sb- */
(function () {
  const ROWS = 5;        // rows per board column
  const MAX_BRANDS = 5;  // brand filter buttons after "All"

  const logo = (c) => `<a class="sb-logo" href="#/" aria-label="SPT Smart Part Traders, ${c.sectionOn('parts') ? 'parts home' : 'home'}"><span class="sb-logo-mark">SPT</span><span class="sb-logo-word">Smart Part<br>Traders</span></a>`;

  const inStock = (p) => p.variants.some((v) => v.stock > 0);
  const lineCount = (c, catId) => c.D.products.filter((p) => p.category === catId).length;
  const stockCount = (c, catId) => c.D.products.filter((p) => p.category === catId && inStock(p)).length;

  function brandOf(c, p) {
    const m = p.models && p.models.length ? c.D.models.find((x) => x.id === p.models[0]) : null;
    return m ? m.brand : '';
  }

  // Take products in turn from each brand (shop's brand order), so "All" shows a mix rather than one brand.
  function mixBrands(c, list) {
    const groups = c.D.brands.map((b) => list.filter((p) => brandOf(c, p) === b.id));
    groups.push(list.filter((p) => !brandOf(c, p)));
    const out = [];
    for (let i = 0; groups.some((g) => g[i]); i++) groups.forEach((g) => { if (g[i]) out.push(g[i]); });
    return out;
  }

  // Lines for one board column: in-stock lines first, catalogue order otherwise. Nothing here depends on
  // dates or price history, because the catalogue does not carry them.
  function pick(c, list, brandId) {
    const pool = brandId ? list.filter((p) => brandOf(c, p) === brandId) : mixBrands(c, list);
    return pool.filter(inStock).concat(pool.filter((p) => !inStock(p))).slice(0, ROWS);
  }

  // Compact board row. Same hooks as the engine's partRow (data-pid, data-variant, data-sku-label, data-stock,
  // data-price, data-add), so the engine binds grade change, stock, price locking and Add to basket.
  function boardRow(c, p) {
    const v = p.variants.find((x) => x.stock > 0) || p.variants[0];
    const canBuy = c.canSeePrices && !!c.user;
    const grade = p.variants.length > 1
      ? `<select class="sb-grade" data-variant aria-label="Grade for ${c.esc(p.name)}">${p.variants.map((x) => `<option value="${c.esc(x.sku)}"${x.sku === v.sku ? ' selected' : ''}>${c.esc(x.grade)}${x.stock <= 0 ? ' (out of stock)' : ''}</option>`).join('')}</select>`
      : `<input type="hidden" data-variant value="${c.esc(v.sku)}"><span class="sb-grade-text">${c.esc(v.grade && v.grade !== 'Standard' ? v.grade : c.catOf(p).name)}</span>`;
    return `<article class="sb-row${inStock(p) ? '' : ' is-out'}" data-pid="${c.esc(p.id)}">
      <div class="sb-row-main">
        <a class="sb-row-name" href="#/p/${c.esc(p.id)}">${c.esc(p.name)}</a>
        <div class="sb-row-meta"><code class="sb-sku" data-sku-label>${c.esc(v.sku)}</code>${p.variants.length > 1 ? '' : '<span aria-hidden="true">·</span>'}${grade}</div>
        <div class="sb-row-stock" data-stock>${c.stockBadge(v)}</div>
      </div>
      <div class="sb-row-buy">
        <div class="sb-chip" data-price>${c.priceBlock(v)}</div>
        ${canBuy ? `<button type="button" class="btn primary sm sb-add" data-add aria-label="Add ${c.esc(p.name)} to basket"${v.stock <= 0 ? ' disabled' : ''}>Add</button>` : ''}
      </div>
    </article>`;
  }

  function board(c) {
    const parts = c.D.products.filter((p) => p.dept === 'parts');
    const cats = c.D.partCategories.filter((cat) => parts.some((p) => p.category === cat.id)).slice(0, 3);
    const onBoard = parts.filter((p) => cats.some((cat) => cat.id === p.category));
    const brands = c.D.brands.filter((b) => onBoard.some((p) => brandOf(c, p) === b.id)).slice(0, MAX_BRANDS);
    const keys = [{ id: 'all', name: 'All' }].concat(brands);
    const cols = cats.map((cat) => {
      const list = parts.filter((p) => p.category === cat.id);
      const lists = keys.map((k) => {
        const rows = pick(c, list, k.id === 'all' ? '' : k.id);
        return `<div class="sb-list" data-sb-list="${c.esc(k.id)}"${k.id === 'all' ? '' : ' hidden'}>${rows.length ? rows.map((p) => boardRow(c, p)).join('') : `<p class="sb-none">No ${c.esc(cat.name.toLowerCase())} listed for ${c.esc(k.name)} right now.</p>`}</div>`;
      }).join('');
      const n = list.filter(inStock).length;
      return `<section class="sb-col" aria-label="${c.esc(cat.name)}">
        <header class="sb-col-head"><h2>${c.esc(cat.name)}</h2><a href="#/c/parts/${c.esc(cat.id)}" data-sb-all="${c.esc(cat.id)}">See all<span class="sr"> ${c.esc(cat.name)}</span></a></header>
        <p class="sb-col-sub">${n} of ${list.length} lines in stock</p>
        ${lists}
      </section>`;
    }).join('');
    const filters = brands.length > 1 ? `<div class="sb-filters" role="group" aria-label="Filter the board by brand">${keys.map((k, i) => `<button type="button" class="sb-filter${i === 0 ? ' on' : ''}" data-sb-brand="${c.esc(k.id)}" aria-pressed="${i === 0 ? 'true' : 'false'}">${c.esc(k.name)}</button>`).join('')}</div>` : '';
    return { cols, filters, count: cats.length };
  }

  function bindBoard() {
    const root = document.querySelector('[data-sb-board]');
    if (!root) return;
    const btns = Array.from(root.querySelectorAll('[data-sb-brand]'));
    btns.forEach((b) => b.addEventListener('click', () => {
      const id = b.dataset.sbBrand;
      btns.forEach((x) => { const on = x === b; x.classList.toggle('on', on); x.setAttribute('aria-pressed', on ? 'true' : 'false'); });
      root.querySelectorAll('[data-sb-list]').forEach((l) => { l.hidden = l.dataset.sbList !== id; });
      root.querySelectorAll('[data-sb-all]').forEach((a) => {
        const cat = encodeURIComponent(a.dataset.sbAll);
        a.setAttribute('href', id === 'all' ? `#/c/parts/${cat}` : `#/search?dept=parts&q=&category=${cat}&brand=${encodeURIComponent(id)}`);
      });
      const live = root.querySelector('[data-sb-status]');
      if (live) live.textContent = id === 'all' ? 'Showing all brands' : `Showing ${b.textContent} only`;
    }));
  }

  const boxHead = (c, title, href, linkText) => `<header class="sb-col-head"><h2>${c.esc(title)}</h2>${href ? `<a href="${c.esc(href)}">${c.esc(linkText)}</a>` : ''}</header>`;

  function finder(c, dept) {
    const isParts = dept === 'parts';
    const cats = isParts ? c.D.partCategories.filter((x) => x.id !== 'tools') : c.D.accessoryCategories;
    return `<section class="sb-box sb-finder-box">
      ${boxHead(c, isParts ? 'Find parts by device' : 'Find accessories by phone', '', '')}
      <div class="sb-box-body">
        <p class="sb-box-note">${isParts ? 'Pick the brand, model and part type. Only parts that fit that exact model are shown.' : 'Pick a phone to see the cases, glass and accessories that fit it.'}</p>
        <form id="finder" class="sb-finder" data-dept="${dept}">
          <label>Brand<select name="brand">${c.D.brands.map((b) => `<option value="${c.esc(b.id)}">${c.esc(b.name)}</option>`).join('')}</select></label>
          <label>Model<select name="model"></select></label>
          <label>${isParts ? 'Part type' : 'Type'}<select name="cat"><option value="">${isParts ? 'All parts' : 'All accessories'}</option>${cats.map((x) => `<option value="${c.esc(x.id)}">${c.esc(x.name)}</option>`).join('')}</select></label>
          <button class="btn primary" type="submit">${isParts ? 'Show parts' : 'Show accessories'}</button>
        </form>
      </div>
    </section>`;
  }

  function catTiles(c, dept, cats) {
    return `<section class="sb-sec">
      <h2 class="sb-h2">${dept === 'parts' ? 'Part types' : 'Accessory types'}</h2>
      <div class="sb-tiles">${cats.map((x) => `<a class="sb-tile" href="#/c/${dept}/${c.esc(x.id)}">${c.icon(x.icon)}<span><b>${c.esc(x.name)}</b><small>${lineCount(c, x.id)} lines · ${stockCount(c, x.id)} in stock</small></span></a>`).join('')}</div>
    </section>`;
  }

  function modelLinks(c, dept) {
    const models = c.homeModels ? c.homeModels(12) : c.D.models.slice(0, 12);
    if (!models.length) return '';
    return `<section class="sb-sec">
      <h2 class="sb-h2">Popular models</h2>
      <div class="sb-models">${models.map((m) => `<a class="sb-model" href="#/search?dept=${dept}&amp;q=${encodeURIComponent(m.name)}">${c.esc(m.name)}</a>`).join('')}</div>
    </section>`;
  }

  function dispatch(c) {
    return `<section class="sb-sec sb-dispatch">
      <div class="sb-dispatch-cell">${c.icon('truck')}<div><b>Order by 4pm</b><span>Next-day UK dispatch on orders placed by 4pm.</span></div></div>
      <div class="sb-dispatch-cell">${c.icon('box')}<div><b>Trade counter collection</b><span>Collect your order from our trade counter in Manchester.</span></div></div>
      <div class="sb-dispatch-cell">${c.icon('lock')}<div><b>Trade only</b><span>Trade only · prices for verified accounts.</span></div></div>
      <div class="sb-dispatch-links"><a href="#/delivery">Delivery &amp; returns</a><a href="#/apply">Apply for a trade account</a></div>
    </section>`;
  }

  const quickBar = (c) => `<section class="sb-bar">
      <div><b>Quick order</b><span>Know your SKUs? Enter the codes and quantities and add the lot to your basket.</span></div>
      <a class="sb-bar-btn" href="#/quick-order">Open quick order</a>
    </section>`;

  window.SPT_THEME = {
    id: 'stockboard',
    sections: ['parts', 'accessories'],

    header(c) {
      const deptName = c.dept === 'accessories' ? 'Accessories' : c.dept === 'phones' ? 'Phones' : 'Parts';
      return `
      <div class="sb-top"><div class="wrap sb-top-in">
        ${logo(c)}
        <form id="search" class="sb-search" role="search" autocomplete="off">
          <label class="sr" for="q">Search ${c.esc(deptName)}</label>
          <input id="q" name="q" type="search" placeholder="${c.esc(c.searchPlaceholder)}">
          <button type="submit" class="sb-search-go" aria-label="Search">${c.icon('search')}</button>
          <div class="suggest" id="suggest" hidden></div>
        </form>
        <nav class="sb-links" aria-label="Sections">
          ${c.sections.map((s) => `<a href="${s.href}" class="${s.on ? 'on' : ''}"${s.on ? ' aria-current="page"' : ''}>${c.esc(s.label)}</a>`).join('')}
          <a href="#/quick-order">Quick Order</a>
        </nav>
        <a class="sb-basket" href="#/basket" aria-label="Basket">${c.icon('cart')}<span class="sb-basket-word">Basket</span><i data-basket-count hidden>0</i><span class="sb-basket-total" data-basket-total></span></a>
        <a class="sb-acct" href="${c.esc(c.acctHref)}"><b>${c.acctLabel /* already escaped by the engine */}</b><small>${c.esc(c.acctSub)}</small></a>
      </div></div>
      <div class="sb-strip"><div class="wrap sb-strip-in">
        <span class="sb-strip-msg">Order by 4pm for next-day UK dispatch · Trade counter collection in Manchester</span>
        <span class="sb-strip-r"><a href="#/quick-order">Order by SKU with Quick Order</a><span class="sb-flag">PREVIEW · sample data</span></span>
      </div></div>
      <nav class="sb-cats" aria-label="${c.esc(deptName)} categories"><div class="wrap sb-cats-in">
        ${c.cats.map((x) => `<a href="#/c/${c.esc(c.dept)}/${c.esc(x.id)}">${c.esc(x.name)}</a>`).join('')}
        <span class="sb-cats-sep" aria-hidden="true"></span>
        <a href="#/delivery">Delivery</a>
        <a href="#/contact">Contact</a>
      </div></nav>`;
    },

    partsHome(c) {
      const b = board(c);
      const priceLine = c.canSeePrices
        ? (c.user ? 'Trade prices are showing for your account. Add what you need straight from the board.' : '<a href="#/signin">Sign in</a> to order.')
        : '<a href="#/signin">Sign in</a> to see trade prices.';
      return `
      <div class="wrap sb-home" data-sb-board>
        <div class="sb-headline">
          <div>
            <h1>Today’s stock board</h1>
            <p>Live stock by part type, matched to the exact model. ${priceLine}</p>
          </div>
          ${b.filters}
        </div>
        <p class="sr" data-sb-status aria-live="polite"></p>
        <div class="sb-board sb-board-${b.count}">${b.cols}</div>
        ${quickBar(c)}
        ${finder(c, 'parts')}
        ${catTiles(c, 'parts', c.D.partCategories)}
        ${modelLinks(c, 'parts')}
        ${dispatch(c)}
        ${c.sectionOn('accessories') ? `<section class="sb-bar sb-bar-line">
          <div><b>Accessories for the shop floor</b><span>Cases, glass, chargers, cables and audio on the same trade account.</span></div>
          <a class="sb-bar-btn" href="#/accessories">Open accessories</a>
        </section>` : ''}
      </div>`;
    },

    accHome(c) {
      const acc = c.D.products.filter((p) => p.dept === 'accessories');
      const cats = c.D.accessoryCategories.filter((cat) => acc.some((p) => p.category === cat.id));
      const shelves = cats.slice(0, 3).map((cat) => {
        const list = acc.filter((p) => p.category === cat.id);
        const show = list.filter(inStock).concat(list.filter((p) => !inStock(p))).slice(0, 4);
        return `<section class="sb-box sb-shelf">
          ${boxHead(c, cat.name, `#/c/accessories/${cat.id}`, 'See all')}
          <p class="sb-col-sub">${list.filter(inStock).length} of ${list.length} lines in stock${cat.perModel ? ' · made per model' : ''}</p>
          <div class="grid cards sb-cards">${show.map(c.accCard).join('')}</div>
        </section>`;
      }).join('');
      const priceLine = c.canSeePrices
        ? (c.user ? 'Trade prices are showing for your account.' : '<a href="#/signin">Sign in</a> to order.')
        : '<a href="#/signin">Sign in</a> to see trade prices.';
      return `
      <div class="wrap sb-home">
        <div class="sb-headline">
          <div>
            <h1>Accessories board</h1>
            <p>Cases, glass, chargers, cables and audio with live stock on every line. ${priceLine}</p>
          </div>
        </div>
        ${finder(c, 'accessories')}
        ${shelves}
        ${catTiles(c, 'accessories', cats)}
        ${modelLinks(c, 'accessories')}
        ${dispatch(c)}
        ${c.sectionOn('parts') ? `<section class="sb-bar sb-bar-line">
          <div><b>Need parts too?</b><span>Screens, batteries and charging ports are on the parts stock board.</span></div>
          <a class="sb-bar-btn" href="#/">Open the stock board</a>
        </section>` : ''}
      </div>`;
    },

    footer(c) {
      return `
      <div class="sb-foot">
        <div class="wrap sb-foot-grid">
          <div class="sb-foot-brand">
            ${logo(c)}
            <p>UK trade supplier of mobile phone parts and accessories, based in Manchester. Trade accounts only.</p>
          </div>
          <div><h4>Shop</h4>${c.sectionOn('parts') ? '<a href="#/">Parts</a>' : ''}${c.sectionOn('accessories') ? '<a href="#/accessories">Accessories</a>' : ''}<a href="#/quick-order">Quick Order</a><a href="#/basket">Basket</a></div>
          <div><h4>Trade account</h4><a href="#/signin">Sign in</a><a href="#/apply">Apply for trade</a><a href="#/account">Your account</a></div>
          <div><h4>Help</h4><a href="#/contact">Contact</a><a href="#/delivery">Delivery &amp; returns</a></div>
          <div class="sb-foot-note"><h4>Dispatch</h4><p>Order by 4pm for next-day UK dispatch.</p><p>Trade counter collection in Manchester.</p></div>
        </div>
        <div class="wrap sb-foot-base">
          <span>Smart Part Traders · SPT Manchester. Phone brand names and trademarks belong to their owners.</span>
          <span>Private preview build · sample data · not the live site</span>
        </div>
      </div>`;
    },

    afterHome() { bindBoard(); },
  };
})();
