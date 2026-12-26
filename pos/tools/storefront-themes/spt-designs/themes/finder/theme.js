/* SPT Manchester · "Three Taps" theme (original SPT design). Centre-stage three-step picker: brand, model, part. */
(function () {
  const logo = (c) => `<a class="fd-logo" href="#/" aria-label="SPT Smart Part Traders, home"><span class="fd-logo-mark">SPT</span><span class="fd-logo-word">Smart Part<br>Traders</span></a>`;

  const lineCount = (c, catId) => c.D.products.filter((p) => p.category === catId).length;
  const modelHref = (c, dept, id) => `#/search?dept=${c.esc(dept)}&amp;q=${encodeURIComponent(c.modelName(id))}`;
  // Brands that actually have models, in catalogue order.
  const liveBrands = (c) => c.D.brands.filter((b) => c.D.models.some((m) => m.brand === b.id));
  const BRAND_CAP = 8; // tiles shown before "All brands"

  /* The three-step picker. It is the contract's #finder form: the three selects stay inside it (visually hidden
     once the buttons are live) and remain the single source of truth, so the engine's own binding does the
     model filling and the submit. The buttons only set the selects' values. */
  function picker(c, o) {
    const brands = liveBrands(c);
    const many = brands.length > BRAND_CAP;
    const brandBtn = (b, i) => `<button type="button" class="fd-tile fd-brand" data-fd-brand="${c.esc(b.id)}" aria-pressed="false"${many && i >= BRAND_CAP - 1 ? ' data-fd-extra hidden' : ''}>${c.esc(b.name)}</button>`;
    const catBtn = (id, name) => `<button type="button" class="fd-tile fd-part" data-fd-cat="${c.esc(id)}" aria-pressed="false">${c.esc(name)}</button>`;
    const hasCodes = c.D.models.some((m) => /\bA\d{4}\b/.test(m.name));
    return `
    <form id="finder" class="fd-picker" data-dept="${c.esc(o.dept)}" data-model="${c.esc(o.model)}" data-fd-all="${c.esc(o.allLabel)}" data-fd-noun="${c.esc(o.noun)}" aria-label="${c.esc(o.aria)}">
      <div class="fd-native" data-fd-native>
        <label>Brand<select name="brand">${brands.map((b) => `<option value="${c.esc(b.id)}">${c.esc(b.name)}</option>`).join('')}</select></label>
        <label>Model<select name="model"></select></label>
        <label>${c.esc(o.catLabel)}<select name="cat"><option value="">${c.esc(o.allLabel)}</option>${o.cats.map((x) => `<option value="${c.esc(x.id)}"${x.id === o.cat ? ' selected' : ''}>${c.esc(x.name)}</option>`).join('')}</select></label>
      </div>
      <div class="fd-col" role="group" aria-labelledby="fd-s1">
        <p class="fd-step" id="fd-s1"><span>1 · Brand</span><em data-fd-now="brand"></em></p>
        <div class="fd-tiles" data-fd-brands>
          ${brands.map(brandBtn).join('')}
          ${many ? `<button type="button" class="fd-tile fd-brand-all" data-fd-allbrands aria-expanded="false">All brands</button>` : ''}
        </div>
        <div class="fd-aside">
          <p>${c.esc(o.aside)}</p>
          <button type="button" class="fd-textlink" data-fd-search>${c.icon('search')}<span>Search by name or SKU</span></button>
          <a class="fd-textlink" href="#/quick-order">${c.icon('list')}<span>Enter SKUs in Quick Order</span></a>
        </div>
      </div>
      <div class="fd-col" role="group" aria-labelledby="fd-s2">
        <p class="fd-step" id="fd-s2"><span>2 · Model</span><em data-fd-now="model"></em></p>
        <label class="sr" for="fd-filter">Filter models</label>
        <input id="fd-filter" class="fd-filter" type="text" inputmode="search" autocomplete="off" spellcheck="false" placeholder="${hasCodes ? 'Type a model or A-number' : 'Type a model name'}">
        <div class="fd-models" data-fd-models aria-live="polite"></div>
      </div>
      <div class="fd-col" role="group" aria-labelledby="fd-s3">
        <p class="fd-step" id="fd-s3"><span>3 · ${c.esc(o.stepThree)}</span><em data-fd-now="cat"></em></p>
        <div class="fd-tiles">
          ${o.cats.map((x) => catBtn(x.id, x.name)).join('')}
          ${catBtn('', o.allLabel)}
        </div>
        <button type="submit" class="fd-go"><span data-fd-label>Show ${c.esc(o.noun)}</span>${c.icon('chevron')}</button>
        <p class="fd-fit">${c.icon('check')}<span>${c.esc(o.fit)}</span></p>
      </div>
    </form>`;
  }

  function bindPicker(c) {
    const f = document.getElementById('finder');
    if (!f || !f.classList.contains('fd-picker')) return;
    const D = c.D;
    const el = (n) => f.querySelector(`[name="${n}"]`);
    const brand = el('brand'), model = el('model'), cat = el('cat');
    if (!brand || !model || !cat) return;
    const list = f.querySelector('[data-fd-models]');
    const filter = f.querySelector('.fd-filter');
    const label = f.querySelector('[data-fd-label]');
    const now = (k) => f.querySelector(`[data-fd-now="${k}"]`);
    const text = (sel) => (sel.selectedOptions[0] ? sel.selectedOptions[0].textContent : '');
    const brandName = (id) => (D.brands.find((b) => b.id === id) || {}).name || '';

    const setBrand = (id) => {
      if (brand.value === id) return;
      brand.value = id;
      brand.dispatchEvent(new Event('change', { bubbles: true })); // the engine refills the model select
    };

    function paintModels() {
      const q = filter.value.trim().toLowerCase();
      // No filter: the chosen brand's models. With a filter: every brand, so a typed model is found wherever it is.
      const rows = q
        ? D.models.filter((m) => (m.name + ' ' + brandName(m.brand)).toLowerCase().includes(q))
        : D.models.filter((m) => m.brand === brand.value);
      list.innerHTML = rows.length
        ? rows.map((m) => `<button type="button" class="fd-model${m.id === model.value ? ' on' : ''}" data-fd-model="${c.esc(m.id)}" data-fd-of="${c.esc(m.brand)}" aria-pressed="${m.id === model.value}"><span>${c.esc(m.name)}</span>${q && m.brand !== brand.value ? `<small>${c.esc(brandName(m.brand))}</small>` : ''}</button>`).join('')
        : `<p class="fd-none">No model matches “${c.esc(filter.value.trim())}”. Try fewer letters, or use the search bar at the top.</p>`;
    }

    function paint() {
      f.querySelectorAll('[data-fd-brand]').forEach((b) => {
        const on = b.dataset.fdBrand === brand.value;
        b.classList.toggle('on', on);
        b.setAttribute('aria-pressed', on);
        if (on && b.hidden) showAllBrands();
      });
      f.querySelectorAll('[data-fd-cat]').forEach((b) => {
        const on = b.dataset.fdCat === cat.value;
        b.classList.toggle('on', on);
        b.setAttribute('aria-pressed', on);
      });
      paintModels();
      const m = text(model);
      now('brand').textContent = text(brand);
      now('model').textContent = m;
      now('cat').textContent = text(cat);
      label.textContent = !m ? `Show ${f.dataset.fdNoun}` : cat.value ? `Show ${m} ${text(cat)}` : `Show all ${m} ${f.dataset.fdNoun}`;
    }

    function showAllBrands() {
      f.querySelectorAll('[data-fd-extra]').forEach((b) => { b.hidden = false; });
      const all = f.querySelector('[data-fd-allbrands]');
      if (all) all.hidden = true;
    }

    f.addEventListener('click', (e) => {
      const b = e.target.closest('button');
      if (!b || !f.contains(b)) return;
      if (b.dataset.fdBrand !== undefined) {
        filter.value = '';
        setBrand(b.dataset.fdBrand);
        paint();
      } else if (b.dataset.fdModel !== undefined) {
        setBrand(b.dataset.fdOf);
        model.value = b.dataset.fdModel;
        paint();
        const again = list.querySelector('.fd-model.on');
        if (again) again.focus({ preventScroll: true });
      } else if (b.dataset.fdCat !== undefined) {
        cat.value = b.dataset.fdCat;
        paint();
      } else if (b.dataset.fdAllbrands !== undefined) {
        showAllBrands();
        const first = f.querySelector('[data-fd-extra]');
        if (first) first.focus();
      } else if (b.dataset.fdSearch !== undefined) {
        const q = document.getElementById('q');
        if (q) { q.focus(); q.scrollIntoView({ block: 'center' }); }
      }
    });
    filter.addEventListener('input', paintModels);
    filter.addEventListener('keydown', (e) => {
      if (e.key !== 'Enter') return;
      e.preventDefault(); // Enter picks the first match instead of submitting half-way through
      const first = list.querySelector('.fd-model');
      if (first) first.click();
    });
    // Anything that changes the selects directly (the engine, assistive tech) repaints the buttons.
    [brand, model, cat].forEach((s) => s.addEventListener('change', paint));

    // Buttons are live: take the duplicate selects out of sight, the tab order and the accessibility tree.
    f.classList.add('fd-on');
    const native = f.querySelector('[data-fd-native]');
    native.setAttribute('aria-hidden', 'true');
    native.querySelectorAll('select').forEach((s) => { s.tabIndex = -1; });
    paint();
    const on = list.querySelector('.fd-model.on');
    if (on) list.scrollTop = Math.max(0, on.offsetTop - list.offsetTop - 44);
  }

  const facts = (c, list) => `<ul class="fd-facts">${list.map((x) => `<li><b>${c.esc(x[0])}</b><span>${c.esc(x[1])}</span></li>`).join('')}</ul>`;

  function hero(c, o) {
    return `
    <section class="fd-hero"><div class="wrap">
      <div class="fd-hero-head">
        <h1>${c.esc(o.title)}</h1>
        <p>${c.esc(o.lede)}</p>
      </div>
      ${picker(c, o)}
      ${facts(c, o.facts)}
    </div></section>`;
  }

  const secHead = (c, title, sub, href, linkText) => `<div class="fd-sec-head">
      <div><h2>${c.esc(title)}</h2>${sub ? `<p>${c.esc(sub)}</p>` : ''}</div>
      ${href ? `<a class="fd-more" href="${href}">${c.esc(linkText)} <span aria-hidden="true">→</span></a>` : ''}
    </div>`;

  // Model links grouped by brand, straight from the catalogue.
  function modelIndex(c, dept, noun) {
    const groups = liveBrands(c).slice(0, 4).map((b) => ({ b, models: c.D.models.filter((m) => m.brand === b.id).slice(0, 8) }));
    return `<div class="fd-index" style="--fd-cols:${Math.min(groups.length, 4) || 1}">${groups.map((g) => `
      <div class="fd-index-col">
        <h3>${c.esc(g.b.name)}</h3>
        <ul>${g.models.map((m) => `<li><a href="${modelHref(c, dept, m.id)}"><span>${c.esc(m.name)}</span><small>${c.esc(noun)} <span aria-hidden="true">→</span></small></a></li>`).join('')}</ul>
      </div>`).join('')}</div>`;
  }

  const catGrid = (c, dept, cats, sub) => `<div class="fd-cats">${cats.map((x) => `<a class="fd-cat" href="#/c/${c.esc(dept)}/${c.esc(x.id)}">
      <span class="fd-cat-ic">${c.icon(x.icon)}</span>
      <span class="fd-cat-txt"><b>${c.esc(x.name)}</b><small>${c.esc(sub(x))}</small></span>
    </a>`).join('')}</div>`;

  function dispatch(c) {
    return `<section class="wrap fd-sec"><div class="fd-dispatch">
      <div class="fd-dispatch-main">
        <p class="fd-step"><span>Dispatch</span></p>
        <h2>Order by 4pm for next-day UK dispatch.</h2>
        <ul class="fd-ship">${c.D.deliveryTypes.map((d) => `<li><b>${c.esc(d.name)}</b><span>${c.esc(d.eta)}</span></li>`).join('')}</ul>
        <a class="fd-light-link" href="#/delivery">Delivery &amp; returns <span aria-hidden="true">→</span></a>
      </div>
      <div class="fd-dispatch-side">
        <div class="fd-mini">
          <span class="fd-mini-ic">${c.icon('box')}</span>
          <div><h3>Trade counter collection</h3><p>Order online and collect from our trade counter in Manchester.</p><a href="#/contact">Contact the trade desk <span aria-hidden="true">→</span></a></div>
        </div>
        <div class="fd-mini">
          <span class="fd-mini-ic">${c.icon('lock')}</span>
          <div><h3>Trade accounts only</h3><p>Trade only. Prices show once your trade account is verified.</p><a href="#/apply">Apply for a trade account <span aria-hidden="true">→</span></a></div>
        </div>
      </div>
    </div></section>`;
  }

  window.SPT_THEME = {
    id: 'finder',
    sections: ['parts', 'accessories'],

    header(c) {
      const deptName = c.dept === 'accessories' ? 'accessories' : c.dept === 'phones' ? 'phones' : 'parts';
      return `
      <div class="fd-top"><div class="wrap">
        <span class="fd-top-msg">Trade only<span class="fd-top-more"> · UK phone parts from Manchester</span></span>
        <span class="fd-flag">PREVIEW · sample data</span>
        <a class="fd-top-apply" href="#/apply">Apply for a trade account</a>
      </div></div>
      <div class="fd-head"><div class="wrap fd-head-grid">
        ${logo(c)}
        <nav class="fd-nav" aria-label="Main">
          ${c.sections.map((s) => `<a href="${s.href}" class="${s.on ? 'on' : ''}"${s.on ? ' aria-current="page"' : ''}>${c.esc(s.label)}</a>`).join('')}
          <a href="#/quick-order">Quick Order</a>
          <a href="#/delivery">Delivery</a>
          <a href="#/contact">Support</a>
        </nav>
        <div class="fd-actions">
          <a class="fd-acct" href="${c.esc(c.acctHref)}">${c.icon('user')}<span><b>${c.acctLabel /* already escaped by the engine */}</b><small>${c.esc(c.acctSub)}</small></span></a>
          <a class="fd-basket" href="#/basket">${c.icon('cart')}<span class="fd-basket-word">Basket</span><i data-basket-count hidden>0</i><span class="fd-basket-total" data-basket-total></span></a>
        </div>
      </div></div>
      <div class="fd-sub"><div class="wrap fd-sub-grid">
        <form id="search" class="fd-search" role="search" autocomplete="off">
          <label class="sr" for="q">Search ${c.esc(deptName)}</label>
          <input id="q" name="q" type="search" placeholder="${c.esc(c.searchPlaceholder)}">
          <button type="submit" class="fd-search-go" aria-label="Search">${c.icon('search')}</button>
          <div class="suggest" id="suggest" hidden></div>
        </form>
        <nav class="fd-catnav" aria-label="${c.esc(deptName)} categories">
          ${c.cats.map((x) => `<a href="#/c/${c.esc(c.dept)}/${c.esc(x.id)}">${c.esc(x.name)}</a>`).join('')}
        </nav>
      </div></div>`;
    },

    partsHome(c) {
      const cats = c.D.partCategories;
      const rows = c.products(['scr-iphone-14-pro-max', 'bat-iphone-13', 'chg-iphone-15', 'scr-galaxy-s23', 'bat-iphone-14-pro-max']);
      return `
      ${hero(c, {
        dept: 'parts', model: 'iphone-15-pro', cat: 'screens', noun: 'parts', stepThree: 'Part', catLabel: 'Part type', allLabel: 'All parts',
        aria: 'Find parts by brand, model and part type',
        cats: cats.filter((x) => x.id !== 'tools'),
        title: 'Find the part in three taps.',
        lede: 'Pick the brand, the model and the part. No menus to dig through, no guessing which screen fits.',
        aside: 'Know exactly what you need?',
        fit: 'Only parts listed for that exact model are shown.',
        facts: [
          ['Next-day UK dispatch', 'Order by 4pm'],
          ['Trade prices', 'Prices for verified trade accounts'],
          ['Exact-model fit', 'Every part lists the models it fits'],
          ['Counter collection', 'Trade counter in Manchester'],
        ],
      })}

      <section class="wrap fd-sec">
        ${secHead(c, 'Often ordered', 'Grade, live stock and quantity on one line.', '#/quick-order', 'Open Quick Order')}
        <div class="fd-ledger"><div class="rows">${rows.map(c.partRow).join('')}</div></div>
      </section>

      <section class="wrap fd-sec">
        ${secHead(c, 'Go straight to a model', 'Every part we list for that exact model.', '#/search?dept=parts&amp;q=', 'All parts')}
        ${modelIndex(c, 'parts', 'Parts')}
      </section>

      <section class="wrap fd-sec">
        ${secHead(c, 'Or browse by part type', '', '', '')}
        ${catGrid(c, 'parts', cats, (x) => `${lineCount(c, x.id)} lines`)}
      </section>

      ${dispatch(c)}

      ${c.sectionOn('accessories') ? `<section class="wrap fd-sec"><a class="fd-cross" href="#/accessories">
        <span class="fd-mini-ic">${c.icon('case')}</span>
        <span class="fd-cross-txt"><b>Stocking accessories too?</b><small>Cases and glass by model, plus chargers, cables, power banks and audio.</small></span>
        <span class="fd-cross-go">Accessories <span aria-hidden="true">→</span></span>
      </a></section>` : ''}`;
    },

    accHome(c) {
      const cats = c.D.accessoryCategories;
      const fitted = c.products(['case-CLR-iphone-15-pro-max', 'case-ARM-iphone-15', 'tg-iphone-15-pro-max', 'tg-iphone-14']);
      const universal = c.products(['spt-chr-20w-pd', 'spt-cbl-cc-1m', 'spt-pwb-10k', 'spt-hp-tws-pro']);
      return `
      ${hero(c, {
        dept: 'accessories', model: 'iphone-15-pro-max', cat: 'cases', noun: 'accessories', stepThree: 'Accessory', catLabel: 'Accessory type', allLabel: 'All accessories',
        aria: 'Find accessories by brand, model and type',
        cats,
        title: 'Stock the shelf in three taps.',
        lede: 'Pick the brand, the model and the accessory. Cases and glass made for that phone, plus chargers, cables and audio.',
        aside: 'Reordering a line you already stock?',
        fit: 'Cases and glass are matched to that exact model.',
        facts: [
          ['Next-day UK dispatch', 'Order by 4pm'],
          ['Trade prices', 'Prices for verified trade accounts'],
          ['Made per model', 'Cases and glass list the phones they fit'],
          ['Counter collection', 'Trade counter in Manchester'],
        ],
      })}

      <section class="wrap fd-sec">
        ${secHead(c, 'Made for the model', 'Cases and screen protectors that list the phone they fit.', '#/c/accessories/cases', 'All cases')}
        <div class="grid cards fd-cards">${fitted.map(c.accCard).join('')}</div>
      </section>

      <section class="wrap fd-sec">
        ${secHead(c, 'Fits any phone', 'Chargers, cables, power and audio. No model needed.', '#/c/accessories/chargers', 'All chargers')}
        <div class="grid cards fd-cards">${universal.map(c.accCard).join('')}</div>
      </section>

      <section class="wrap fd-sec">
        ${secHead(c, 'Go straight to a phone', 'Every accessory we list for that model.', '#/search?dept=accessories&amp;q=', 'All accessories')}
        ${modelIndex(c, 'accessories', 'Accessories')}
      </section>

      <section class="wrap fd-sec">
        ${secHead(c, 'Or browse by type', '', '', '')}
        ${catGrid(c, 'accessories', cats, (x) => `${x.perModel ? 'Made per model' : 'Fits any phone'} · ${lineCount(c, x.id)} lines`)}
      </section>

      ${dispatch(c)}

      ${c.sectionOn('parts') ? `<section class="wrap fd-sec"><a class="fd-cross" href="#/">
        <span class="fd-mini-ic">${c.icon('tool')}</span>
        <span class="fd-cross-txt"><b>Need repair parts too?</b><small>Screens, batteries, charging ports and more, matched to the exact model.</small></span>
        <span class="fd-cross-go">Parts <span aria-hidden="true">→</span></span>
      </a></section>` : ''}`;
    },

    footer(c) {
      return `
      <div class="fd-foot"><div class="wrap">
        <div class="fd-foot-grid">
          <div class="fd-foot-brand">
            ${logo(c)}
            <p>UK trade supplier of mobile phone parts and accessories, based in Manchester. Trade accounts only.</p>
          </div>
          <div><h4>Shop</h4>${c.sectionOn('parts') ? '<a href="#/">Parts</a>' : ''}${c.sectionOn('accessories') ? '<a href="#/accessories">Accessories</a>' : ''}<a href="#/quick-order">Quick Order</a><a href="#/basket">Basket</a></div>
          <div><h4>Trade account</h4><a href="#/signin">Trade login</a><a href="#/apply">Apply for a trade account</a><a href="#/account">Your account</a></div>
          <div><h4>Help</h4><a href="#/delivery">Delivery &amp; returns</a><a href="#/contact">Contact</a></div>
          <div class="fd-foot-note"><h4>Dispatch</h4><p>Order by 4pm for next-day UK dispatch.</p><p>Trade counter collection in Manchester.</p></div>
        </div>
        <div class="fd-foot-base">
          <span>Smart Part Traders · SPT Manchester. Phone brand names and trademarks belong to their owners.</span>
          <span>Private preview build · sample data · not the live site</span>
        </div>
      </div></div>`;
    },

    afterHome(c) { bindPicker(c); },
  };
})();
