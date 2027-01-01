// Uses the native storefront's published catalogue and product routes only.
(() => {
  'use strict';
  const root = document.getElementById('app');
  if (!root || typeof sourceProducts !== 'function' || typeof modelCards !== 'function') return;
  const marks = __RA_MARKS__;
  const policyAliases = /*__RA_POLICY_ALIASES__*/[];
  const order = new Intl.Collator('en-GB', {numeric:true, sensitivity:'base'});
  const rank = brand => /^(apple|iphone|ipad)\b/i.test(brand) ? 0 : /^samsung\b/i.test(brand) ? (/\bgalaxy s\b/i.test(brand) ? 1 : 1.5) : 2;
  const brandOrder = (a,b) => rank(a)-rank(b) || order.compare(a,b);
  const generation = name => Number(name.match(/(?:iPhone |Galaxy S|Pixel )(\d+)/i)?.[1] || 0);
  const iphoneTier = name => {
    const model = name.match(/\biPhone (\d+)(.*)$/i);
    if (!model) return 0;
    const suffix = model[2].trim();
    return /^pro max\b/i.test(suffix) ? 3 : /^pro\b/i.test(suffix) ? 2 : /^e\b/i.test(suffix) ? -1 : 0;
  };
  const make = (tag, text, cls) => {
    const el = document.createElement(tag);
    if (text) el.textContent = text;
    if (cls) el.className = cls;
    return el;
  };
  // The signed catalogue already applies merchant publication, hidden brand/type,
  // branch holds and active service rules. Never fall back to template categories.
  const offered = p => {
    if (!p.raw.cat || [p.enabled,p.active,p.publish_website,p.categoryEnabled].some(v=>v===false || v===0 || v==='0')) return false;
    if (p.channel === 'repair') return p.services?.some(s => s[0]) === true || (Array.isArray(p.askQuote) && p.askQuote.some(n => typeof n==='string' && !!n.trim()));
    if (p.channel === 'sell') return p.modelId && p.offerVersion && Number(p.price) >= 0;
    return Number(p.stock) > 0;
  };
  categoryNav = section => {
    if (!navTabs.includes(section) || section === 'parts') return [];
    const rows = products.filter(p=>p.channel===section && offered(p));
    const names = catalogueCategories(rows).map(([name])=>name);
    if (section === 'repair' && storeList.length) names.push('Our Store');
    if (section === 'sell' && rows.length) names.push('How It Works');
    return names;
  };
  // The layout's home-page category tiles are another navigation surface.
  if (typeof RK !== 'undefined' && typeof RK.cats === 'function') {
    RK.cats = () => catalogueCategories(sourceProducts().filter(offered));
  }
  function groups(category) {
    const brands = new Map();
    for (const p of modelCards(sourceProducts().filter(offered))) {
      const {cat, brand, name} = p.raw;
      if (cat !== category || !brand.trim() || !name.trim() || !/^[\w-]+$/.test(p.id)) continue;
      const key = brand.trim();
      if (!brands.has(key)) brands.set(key, new Map());
      const models = brands.get(key);
      const label = S.section === 'buy' ? name.split(' · ')[0] || name : name;
      if (!models.has(label)) models.set(label, []);
      models.get(label).push(p);
    }
    return [...brands].sort(([a],[b]) => brandOrder(a,b));
  }
  // The brand step and the home page finder follow the menu: iPhone, Samsung, then the
  // shop's own order for every other brand.
  const ordered = list => [...list].sort((a,b) => rank(a)-rank(b));
  if (typeof repairBrands === 'function') {
    const native = repairBrands;
    repairBrands = category => ordered(native(category));
  }
  if (typeof RK !== 'undefined' && typeof RK.brands === 'function') {
    const native = RK.brands;
    RK.brands = (...args) => ordered(native.apply(RK,args));
  }
  // Some shop colours leave white text on a white menu, or dark links on a dark banner.
  const light = colour => {
    const [r,g,b] = (colour.match(/[\d.]+/g) || []).map(v => {
      const c = v/255;
      return c<=.03928 ? c/12.92 : ((c+.055)/1.055)**2.4;
    });
    return .2126*r+.7152*g+.0722*b;
  };
  function readable(nav) {
    const probe = make('i');
    probe.style.color = 'var(--nav-hover,inherit)';
    nav.append(probe);
    const text = light(getComputedStyle(probe).color), back = light(getComputedStyle(nav).backgroundColor);
    probe.remove();
    if ((Math.max(text,back)+.05)/(Math.min(text,back)+.05) < 1.5) nav.style.setProperty('--nav-hover','var(--nav-ink,inherit)');
    const hero = root.querySelector('main h1');
    const bright = hero && getComputedStyle(hero).color;
    if (!bright || light(bright) < .6) return;
    for (const link of hero.closest('section')?.querySelectorAll('p > a.link') || []) link.style.color = bright;
  }
  let trigger, panel;
  // A page drawn under a resting mouse must not open the menu over it. Wait for a real move.
  let pointer = null, resting = null;
  const rests = e => !!resting && e.clientX === resting.x && e.clientY === resting.y;
  document.addEventListener('mousemove', e => {pointer = {x:e.clientX, y:e.clientY}}, true);
  function close(restore=false) {
    if (!panel) return;
    panel.remove();
    panel = null;
    trigger.setAttribute('aria-expanded','false');
    if (restore) trigger.focus();
  }
  function open(button, focus) {
    if (panel && button === trigger) return;
    close();
    const category = button.dataset.value;
    const data = groups(category);
    if (!data.length) return;
    trigger = button;
    trigger.setAttribute('aria-expanded','true');
    const mega = root.querySelector('#mega');
    if (mega) mega.replaceChildren();
    megaActive = '';
    panel = make('section', '', 'raq-panel');
    panel.id = 'raq-picker';
    panel.setAttribute('aria-label', category+' models');
    const bar = make('div','','raq-bar');
    const input = make('input');
    input.type = 'search';
    input.placeholder = 'Find a brand or model';
    input.setAttribute('aria-label',input.placeholder);
    const done = make('button','×');
    done.setAttribute('aria-label','Close models');
    done.onclick = () => close(true);
    const all = make('a',category==='Mobile Phones'?'All phones →':'View all →');
    all.href = catalogPath(S.section,category);
    bar.append(input,all,done);
    const grid = make('div','','raq-grid');
    const empty = make('p','No matching models. Try another name.');
    empty.setAttribute('role','status');
    empty.hidden = true;
    const choose = make('select');
    choose.setAttribute('aria-label','Filter by brand');
    choose.add(new Option('All brands',''));
    for (const [brand] of data) choose.add(new Option(brand,brand));
    bar.insertBefore(choose,all);
    panel.append(bar,grid,empty);
    if (S.section==='repair' && MERCHANT_COPY.canQuote===true && typeof repairQuotationLink==='function') {
      const quote = make('div','','raq-quote');
      quote.innerHTML = repairQuotationLink();
      panel.append(quote);
    }
    for (const [brand, models] of data) {
      const column = make('div','','raq-brand');
      column.append(make('h3',brand));
      for (const [name, variants] of [...models].sort(([a],[b]) => generation(b)-generation(a) || iphoneTier(b)-iphoneTier(a) || order.compare(b,a))) {
        const row = make(variants.length > 1 ? 'details' : 'div','','raq-item');
        if (variants.length > 1) row.append(make('summary',name+' ('+variants.length+')'));
        for (const p of variants) {
          const a = make('a',variants.length > 1 ? p.raw.name : name);
          a.href = '#/'+S.section+'/product/'+p.id;
          row.append(a);
        }
        column.append(row);
      }
      grid.append(column);
    }
    choose.onchange = input.oninput = () => {
      const words = input.value.toLowerCase().trim().split(/\s+/);
      for (const col of grid.children) {
        const brand = col.firstChild.textContent;
        for (const row of col.querySelectorAll('.raq-item')) {
          const text = (brand+' '+row.textContent).toLowerCase();
          row.hidden = (choose.value && choose.value!==brand) || !words.every(word => text.includes(word));
        }
        col.hidden = !col.querySelector('.raq-item:not([hidden])');
      }
      empty.hidden = !!grid.querySelector('.raq-brand:not([hidden])');
      grid.scrollTop = 0;
    };
    panel.addEventListener('click', e => {if (e.target.closest('a')) close()});
    button.closest('.navrow').append(panel);
    if (focus && innerWidth>700) input.focus({preventScroll:true});
  }
  // Only retire the cloned row when the native mobile bar can replace it.
  function syncServices() {
    const row = root.querySelector('.raq-tabs');
    if (!row) return;
    const bar = root.querySelector('.bottomnav');
    const buttons = bar?.querySelectorAll('button');
    const usable = button => {
      if (button.closest('[hidden],[inert],[aria-hidden="true"],[aria-disabled="true"],:disabled')) return false;
      const style = getComputedStyle(button);
      const box = button.getBoundingClientRect();
      return style.visibility === 'visible' && style.pointerEvents !== 'none' && style.opacity !== '0'
        && box.width && box.height && box.left >= 0 && box.right <= innerWidth
        && box.top >= 0 && box.bottom <= innerHeight;
    };
    row.toggleAttribute('data-bottom-services', matchMedia('(max-width:700px)').matches
      && bar && getComputedStyle(bar).position === 'fixed' && usable(bar)
      && buttons.length > 0 && buttons.length === navTabs.length
      && [...buttons].every((button,i) => button.dataset.action === 'section'
        && button.dataset.value === navTabs[i] && button.classList.contains('active') === !!tabActive(navTabs[i])
        && usable(button)));
  }
  const barChanges = new MutationObserver(syncServices);
  window.addEventListener('resize',syncServices);
  // RaQuickModels::eligible checks signed enrollment and shop/branch before injection.
  // The server adds this file to signed test websites only.
  const drawer = location.hostname.startsWith('testweb.') && document.getElementById('mobilemenu');
  if (drawer) {
    const mobile = matchMedia('(max-width:700px)');
    let restoreRoot = false;
    drawer.setAttribute('role','dialog');
    drawer.setAttribute('aria-label','Shop menu');
    drawer.setAttribute('aria-modal','true');
    function syncDrawer() {
      const open = drawer.classList.contains('open');
      const hamburger = root.querySelector('.hamb');
      hamburger?.setAttribute('aria-expanded',String(open));
      drawer.inert = !open;
      if (!open) {
        if (restoreRoot) {
          restoreRoot = false;
          root.inert = false;
          syncServices();
          (panel ? trigger : hamburger)?.focus({preventScroll:true});
        }
        return;
      }
      if (!mobile.matches) return closeMenu();
      if (!root.inert) {
        restoreRoot = true;
        root.inert = true;
      }
      const back = drawer.querySelector('.mpanel[key="0"] .mback');
      if (back && navTabs.length) {
        const services = make('nav','','raq-services');
        services.setAttribute('aria-label','Main services');
        services.innerHTML = navTabs.map(t=>sectionBtn(t)).join('');
        services.querySelector('.active')?.setAttribute('aria-current','page');
        back.replaceWith(services);
      }
      // A contact entry is a route, not another device category submenu.
      const store = drawer.querySelector('.mpanel[key="0"] [data-action="menu-item"][data-value="Our Store"]');
      if (store) store.dataset.action = 'stores';
      if (!drawer.contains(document.activeElement)) {
        drawer.scrollTop = 0;
        (drawer.querySelector('.raq-services .active') || drawer.querySelector('.mback, .raq-services button'))?.focus({preventScroll:true});
      }
    }
    new MutationObserver(syncDrawer).observe(drawer,{childList:true,attributes:true,attributeFilter:['class']});
    mobile.addEventListener('change',()=>{if (!mobile.matches && drawer.classList.contains('open')) closeMenu()});
    syncDrawer();
  }
  // Signed testweb visual enhancement. The signed native receipt remains the
  // source of truth; never infer success, payment or email from presentation.
  const receiptHosts = new Set([
    'testweb.phonelabs.co.uk',
    'testweb.5gconnect.co.uk',
    'testweb.hexhalifax.co.uk',
    'testweb.ifixrepairs.co.uk',
    'testweb.mobilewhiz.co.uk',
    'testweb.topmobilerepair.co.uk',
    'testweb.mobileboothsheffield.co.uk',
    'testweb.fonehutoldham.com',
    'testweb.icanfix.co.uk',
    'testweb.ifixscreens.uk',
    'testweb.werepairanyphone.co.uk',
    'testweb.westendrepairs.co.uk',
  ]);
  function decorateRepairReceipt() {
    if (!receiptHosts.has(location.hostname) || S.view !== 'confirmation') return;
    const card = root.querySelector('main .card.stack.center:has(> [data-receipt-link])');
    if (!card || card.classList.contains('raq-repair-receipt')) return;
    const heading = card.querySelector(':scope > h1');
    const marker = card.querySelector(':scope > div.bubble');
    const summary = card.querySelector(':scope > .notice');
    const reference = summary?.querySelector(':scope > b');
    const actions = [...card.querySelectorAll(':scope > button')];
    if (heading?.textContent !== 'Repair booking request received' || !marker || !reference
        || actions.length !== 2 || actions[0].dataset.action !== 'status' || actions[1].dataset.action !== 'section') return;
    card.classList.add('raq-repair-receipt');
    marker.setAttribute('aria-hidden','true');
    reference.before(make('span','Booking reference','raq-receipt-label'));
    const group = make('div','','raq-receipt-actions');
    card.append(group);
    group.append(...actions);
  }
  function refresh() {
    decorateRepairReceipt();
    close();
    const header = root.querySelector('header');
    if (!header || header.dataset.raq) return syncServices();
    header.dataset.raq = '1';
    resting = pointer;
    if (drawer) {
      const trigger = header.querySelector('.hamb');
      trigger?.setAttribute('aria-controls',drawer.id);
      trigger?.setAttribute('aria-expanded',String(drawer.classList.contains('open')));
    }
    const allowed = categoryNav(S.section);
    let nav = header.querySelector('.navrow');
    const tabs = header.querySelector('.maintabs');
    if (nav && tabs) {
      const mobile = tabs.cloneNode(true);
      mobile.classList.add('raq-tabs');
      nav.before(mobile);
    } else {
      // Layout themes own their mastheads. Leave those templates and tools intact.
      const rail = make('div','','raq-rail');
      const mobile = make('nav','','maintabs raq-tabs');
      mobile.setAttribute('aria-label','Main services');
      mobile.innerHTML = navTabs.map(t=>sectionBtn(t)).join('');
      nav = make('div','','navrow');
      const list = make('nav','','wrap navinner');
      list.setAttribute('aria-label',labels[S.section]+' categories');
      for (const label of allowed) {
        const button = make('button',label);
        button.dataset.action='nav';
        button.dataset.value=label;
        list.append(button);
      }
      nav.append(list);
      rail.append(mobile,nav);
      header.after(rail);
    }
    barChanges.disconnect();
    const bar = root.querySelector('.bottomnav');
    if (bar) barChanges.observe(bar,{attributes:true,childList:true,subtree:true});
    syncServices();
    nav.dataset.raq = '1';
    readable(nav);
    for (const button of nav.querySelectorAll('.navinner button')) {
      const category = button.dataset.value;
      if (!allowed.includes(category)) {button.remove(); continue}
      if (['Our Store','How It Works'].includes(category)) continue;
      if (!groups(category).length || S.section==='accessories') {
        button.removeAttribute('data-action');
        button.onmouseover = e => e.stopPropagation();
        button.onclick = () => go(catalogPath(S.section,category));
        continue;
      }
      button.removeAttribute('data-action');
      button.setAttribute('aria-expanded','false');
      button.setAttribute('aria-controls','raq-picker');
      button.onmouseover = e => {
        e.stopPropagation();
        if (rests(e)) return;
        resting = null;
        if (matchMedia('(hover:hover) and (min-width: 701px)').matches) open(button,false);
      };
      button.onmousemove = e => {if (resting && !rests(e)) button.onmouseover(e)};
      button.onclick = () => {
        if (panel && trigger === button && innerWidth <= 700) close(true);
        else if (panel && trigger === button) panel.querySelector('input').focus();
        else open(button,true);
      };
    }
    nav.addEventListener('mouseover',e => {
      const other = e.target.closest('.navinner button');
      if (other && other !== trigger) close();
    });
    nav.hidden = !allowed.length;
    const footer = root.querySelector('footer');
    if (!footer) return;
    // The base template prints hardcoded counter tenders even without merchant data.
    for (const box of footer.querySelectorAll('.payments')) {
      if (box.previousElementSibling?.textContent.trim()==='In-store payment' &&
          box.textContent==='CashCard at the counter') box.parentElement.remove();
    }
    // Replace placeholder actions only with this merchant's own configured HTTPS links.
    for (const link of footer.querySelectorAll('[data-action="footer-link"]')) {
      const label = link.dataset.value;
      const key = label==='Terms & Conditions' ? 'terms' : label==='Privacy Policy' ? 'privacy' : null;
      if (key) {
        const raw = policyUrl(key);
        let url;
        try { url = new URL(raw) } catch { link.remove(); continue }
        const domain = location.hostname.replace(/^testweb\./,'');
        if (url.protocol!=='https:' || url.username || url.password || url.port ||
            ![domain,'www.'+domain,...policyAliases.flatMap(alias=>[alias,'www.'+alias])].includes(url.hostname)) { link.remove(); continue }
        link.removeAttribute('data-action');
        link.href=url.href;
        link.target='_blank';
        link.rel='noopener noreferrer';
      }
      // These template actions only toast or fall through to an unrelated catalogue.
      // Keep real links and the merchant's account warranty action intact.
      if (link.getAttribute('href')==='#' && [
        'About Us','Returns & Refunds','Delivery Information','FAQs','Tech Blog','Why Choose Us','Cookie Policy'
      ].includes(label)) link.remove();
      const category = {'Mobile Phones':'Mobile Phones','Tablets & iPads':'Tablets',
        'Laptops & MacBooks':'Laptops','Gaming Consoles':'Gaming','Smartwatches':'Smartwatches'}[label];
      if (category && (!navTabs.includes('buy') ||
          !products.some(p=>p.channel==='buy' && offered(p) && p.raw.cat===category))) link.remove();
      if (['Phone Repair','Tablet Repair','Laptop Repair','Console Repair','Book a Service'].includes(label)
          && catalogueLoaded && (!navTabs.includes('repair') || !products.some(p=>p.channel==='repair' && offered(p)))) link.remove();
    }
    if (!Object.keys(marks).length) return;
    const strip = make('div','','raq-marks');
    for (const [key,mark] of Object.entries(marks)) {
      const badge = make('span','','raq-'+key);
      badge.setAttribute('role','img');
      badge.setAttribute('aria-label',mark.label);
      badge.title = mark.label;
      // Only bundled artwork is supplied by the server.
      badge.innerHTML = '<svg aria-hidden="true" viewBox="0 0 '+mark.w+' '+mark.h+'"><path fill="'+mark.ink+'" d="'+mark.path+'"/></svg>';
      strip.append(badge);
    }
    strip.append(make('small','Payment options depend on your order and device at checkout.'));
    (footer.querySelector('.wrap') || footer).append(strip);
  }
  // Send the hamburger's first-level category to the same filtered picker.
  document.addEventListener('click',e => {
    const row = e.target.closest('#mobilemenu .mpanel[key="0"] [data-action="menu-item"]');
    if (!row) return;
    const button = [...root.querySelectorAll('.navrow .navinner button')].find(b =>
      b.dataset.value===row.dataset.value && !b.hasAttribute('data-action'));
    if (!button) return;
    e.preventDefault();
    e.stopPropagation();
    closeMenu();
    button.click();
  },true);
  document.addEventListener('pointerdown',e => {
    if (panel && !panel.contains(e.target) && !trigger.contains(e.target)) close();
  },true);
  document.addEventListener('focusin',e => {
    if (panel && !panel.contains(e.target) && e.target !== trigger) close();
  });
  document.addEventListener('keydown',e => {
    if (panel && e.key === 'Escape') {e.preventDefault();close(true)}
  });
  new MutationObserver(refresh).observe(root,{childList:true});
  refresh();
})();
