(() => {
  const base = '/storefront/account/';
  async function receiptRequest(path, options) {
    const controller = new AbortController();
    const timeout = setTimeout(() => controller.abort(), 4000);
    try {
      const response = await fetch(base+path, {...options, signal:controller.signal});
      return {ok:response.ok, status:response.status, data:response.ok ? await response.json() : null};
    } finally { clearTimeout(timeout); }
  }

  // The existing public submission reserves stock and returns the receipt.
  // Capture the purchasing session before submission. A later login must not adopt it.
  window.retailReceiptSession = async function () {
    try {
      const response = await receiptRequest('session', {credentials:'same-origin', cache:'no-store',
        redirect:'error', headers:{Accept:'application/json'}});
      if (!response.ok) return undefined;
      const session = response.data;
      if (session.signed_in === false) return null;
      return session.signed_in === true && typeof session.csrf === 'string' && session.csrf ? session.csrf : undefined;
    } catch { return undefined; }
  };

  window.linkRetailReceipt = async function (session, reference) {
    const token = await session;
    if (token === undefined) return 'manual';
    if (!token) return null;
    // A lost reply can be retried safely: the backend claim is idempotent.
    for (let attempt = 0; attempt < 2; attempt++) {
      try {
        const response = await receiptRequest('claim', {method:'POST', credentials:'same-origin', keepalive:true,
          cache:'no-store', redirect:'error',
          headers:{Accept:'application/json','Content-Type':'application/json','X-CSRF-TOKEN':token},
          body:JSON.stringify({reference})});
        if (response.ok) return response.data.linked === true ? 'linked' : 'manual';
        if (response.status < 500) return 'manual';
      } catch { /* Retry a lost response once using the original session. */ }
    }
    return 'manual';
  };

  function recordedDate(value) {
    // The history endpoint provides the recorded date. Keep that calendar day in every client zone.
    const date = typeof value === 'string' && /^(\d{4}-\d{2}-\d{2})(?:[T ]|$)/.exec(value);
    if (!date) return '';
    const day = new Date(date[1] + 'T12:00:00Z');
    if (Number.isNaN(day.valueOf()) || day.toISOString().slice(0,10) !== date[1]) return '';
    return day.toLocaleDateString('en-GB', {day:'2-digit', month:'short', year:'numeric', timeZone:'UTC'});
  }

  class RetailAccount extends HTMLElement {
    connectedCallback() {
      this.innerHTML = '<h2>Linked requests</h2><div class="stack" data-body></div><p role="status" aria-live="polite"></p>';
      this.body = this.querySelector('[data-body]');
      this.notice = this.querySelector('[role=status]');
      this.abort = new AbortController();
      document.addEventListener('click', event => {
        if (!event.target.closest('[data-open-retail-settings]')) return;
        this.settingsRequested = true;
        this.focusSettings();
      }, {signal:this.abort.signal});
      const recheck = () => this.replaceWith(this.cloneNode(false));
      window.addEventListener('pageshow', event => {
        if (event.persisted) recheck();
      }, {signal:this.abort.signal});
      if (typeof BroadcastChannel === 'function') {
        try { this.sessions = new BroadcastChannel('repair-access-retail-session'); }
        catch { /* Restricted browser storage can also disable cross-tab messages. */ }
      }
      if (this.sessions) {
        this.sessions.onmessage = recheck;
      } else {
        window.addEventListener('focus', recheck, {signal:this.abort.signal});
      }
      this.refresh().catch(error => this.failure(error));
    }
    disconnectedCallback() {
      this.abort.abort();
      this.sessions?.close();
    }

    focusSettings() {
      if (!this.settingsRequested) return;
      const name = this.body.querySelector('[name="display_name"]');
      const input = name || this.body.querySelector('[name="email"], [name="code"]');
      if (!input) return;
      if (name) {
        name.closest('details').open = true;
        this.settingsRequested = false;
      } else {
        this.notice.textContent = 'Sign in to manage your account settings.';
      }
      requestAnimationFrame(() => {
        if (!input.isConnected) return;
        input.scrollIntoView({block:'center'});
        input.focus({preventScroll:true});
      });
    }

    async request(path, payload) {
      const lifetime = this.abort.signal;
      if (lifetime.aborted) throw new DOMException('Account closed', 'AbortError');
      const controller = new AbortController();
      const cancel = () => controller.abort();
      lifetime.addEventListener('abort', cancel, {once:true});
      const timeout = setTimeout(cancel, 15000);
      try {
        const options = {credentials:'same-origin', cache:'no-store', redirect:'error', signal:controller.signal,
          headers:{Accept:'application/json'}};
        if (payload) Object.assign(options, {method:'POST', body:JSON.stringify(payload),
          headers:{...options.headers,'Content-Type':'application/json','X-CSRF-TOKEN':this.token}});
        const response = await fetch(base + path, options);
        if (!response.ok) throw Object.assign(new Error(), {status:response.status});
        return await response.json();
      } catch (error) {
        if (controller.signal.aborted && !lifetime.aborted) throw Object.assign(new Error(), {timedOut:true});
        throw error;
      } finally {
        clearTimeout(timeout);
        lifetime.removeEventListener('abort', cancel);
      }
    }

    announceSessionChange() {
      try { this.sessions?.postMessage('changed'); }
      catch { /* The local session has already changed even if the channel closed. */ }
    }

    async refresh() {
      const session = await this.request('session');
      if (typeof session.csrf !== 'string' || !session.csrf) throw new Error();
      this.token = session.csrf;
      if (session.signed_in) return this.history(1);
      this.showForm(session.awaiting_code ? 'verify' : 'code');
    }

    showForm(step) {
      const email = step === 'code';
      const label = email ? 'Email address' : 'Eight-digit sign-in code';
      const input = email ? 'type="email" name="email" maxlength="200" autocomplete="email"' :
        'name="code" inputmode="numeric" pattern="[0-9]{8}" maxlength="8" autocomplete="one-time-code"';
      this.body.innerHTML = '<form class="stack"><label>'+label+'<input '+input+' required></label><button type="submit">'+
        (email ? 'Email me a sign-in code' : 'Verify code')+'</button></form>';
      this.form(step, async () => {
        if (!email) this.announceSessionChange();
        await this.refresh();
        this.notice.textContent = email ? 'Check your email. The code expires in 10 minutes.' : 'Signed in.';
      });
      this.focusSettings();
      if (!email) this.button('Use another email', () => { this.notice.textContent=''; this.showForm('code'); });
    }

    async history(page) {
      const data = await this.request('history?page='+page);
      this.body.innerHTML = '<form class="stack"><label>Request reference<input name="reference" maxlength="32" required></label><button>Link a request</button></form><ul></ul>';
      this.form('claim', async () => {await this.history(1); this.notice.textContent='Request linked.';});
      const list = this.body.querySelector('ul');
      for (const row of data.requests) {
        const item = document.createElement('li');
        const kind = {buy:'Shop order',sell:'Trade-in',repair:'Repair'}[row.kind] || 'Request';
        item.textContent = [kind, row.reference, recordedDate(row.created_at), String(row.status).replaceAll('_',' '),
          new Intl.NumberFormat('en-GB',{style:'currency',currency:'GBP'}).format(row.total_pence/100)].filter(Boolean).join(' · ');
        list.append(item);
      }
      if (!list.children.length) list.replaceWith(document.createTextNode('No linked requests yet.'));
      const settings = document.createElement('details');
      settings.innerHTML = '<summary>Account settings</summary><form class="stack"><label>Display name (optional)<input name="display_name" maxlength="80" autocomplete="nickname"></label><button>Save display name</button></form>';
      this.body.append(settings);
      this.focusSettings();
      const settingsForm = settings.querySelector('form');
      const nameInput = settingsForm.elements.namedItem('display_name');
      nameInput.value = data.display_name ?? '';
      settingsForm.onsubmit = event => {
        event.preventDefault();
        this.run(async () => {
          try {
            await this.request('settings', {display_name:nameInput.value});
          } catch (error) {
            if (error.status !== 422) throw error;
            this.notice.textContent = 'Use a name of up to 80 characters without control characters.';
            return;
          }
          nameInput.value = nameInput.value.trim();
          this.notice.textContent = nameInput.value ? 'Display name saved.' : 'Display name cleared.';
        });
      };
      if (page>1) this.button('Previous requests', () => this.history(page-1));
      if (data.has_more) this.button('More requests', () => this.history(page+1));
      this.button('Sign out', async () => {
        this.body.replaceChildren();
        try {
          await this.request('logout',{});
        } catch (error) {
          if (this.abort.signal.aborted) return;
          this.announceSessionChange();
          this.button('Reload account', () => this.refresh());
          this.notice.textContent = 'Sign-out could not be confirmed. Reload your account to check.';
          return;
        }
        this.announceSessionChange();
        await this.refresh();
        this.notice.textContent='Signed out.';
      });
    }

    form(endpoint, after) {
      const form = this.body.querySelector('form');
      form.onsubmit = event => {
        event.preventDefault();
        const values = Object.fromEntries(new FormData(form));
        this.run(async () => { await this.request(endpoint,values); await after(); });
      };
    }

    button(label, action) {
      const button = document.createElement('button');
      button.type='button'; button.textContent=label;
      button.onclick=() => this.run(action);
      this.body.append(button);
    }

    async run(action) {
      if (this.busy) return;
      this.busy=true; this.body.inert=true; this.notice.textContent='';
      try { await action(); } catch (error) { this.failure(error); }
      finally { this.busy=false; this.body.inert=false; }
    }

    failure(error) {
      if (error.name==='AbortError') return;
      if (error.timedOut || [401,419].includes(error.status) || !this.body.children.length) {
        this.body.replaceChildren();
        this.button('Reload account', () => this.refresh());
      }
      this.notice.textContent = error.timedOut ? 'The account request timed out. Reload your account to check its current status.' : ({
        401:'Please sign in again.',419:'Your session changed. Reload your account to continue.',
        404:'No matching request was found for this account.',
        422:'Check your details. If your code expired, request another.',
        429:'Too many attempts. Please try again later.'
      })[error.status] || 'Your account could not be loaded. Please try again.';
    }
  }
  customElements.define('retail-account', RetailAccount);
})();

// Trade website: Parts section, trade application, trade prices excluding VAT and pay-on-account orders.
// Only appears where the storefront renders <retail-trade>, which it does only when the shop published the
// Parts section (RA_TRADE_WEBSITE_ENABLED + RA_TRADE_PARTS_SECTION_ENABLED). Every value is written with
// textContent. Nothing here charges a card: trade orders wait in POS until staff accept them.
(() => {
  const base = '/storefront/account/';
  const gbp = value => new Intl.NumberFormat('en-GB',{style:'currency',currency:'GBP'}).format(Number(value)||0);
  const basket = new Map(); // id -> quantity; survives re-renders of the page
  const el = (tag, text, attrs) => {
    const node = document.createElement(tag);
    if (text != null) node.textContent = String(text);
    for (const [k,v] of Object.entries(attrs||{})) node.setAttribute(k, v);
    return node;
  };

  /** Unit price ex VAT for a quantity: the largest break the quantity reaches. */
  function unitFor(item, qty) {
    let unit = Number(item.unitExVat) || 0;
    for (const b of item.breaks || []) if (qty >= Number(b.minQty)) unit = Number(b.unitExVat);
    return unit;
  }
  /** Estimate only: the order reply carries the totals the shop recorded. */
  function totals(items) {
    let sub = 0, vat = 0;
    for (const [id, qty] of basket) {
      const item = items.get(id);
      if (!item) continue;
      const line = Math.round(unitFor(item, qty) * 100) * qty;
      sub += line; vat += Math.round(line * (Number(item.vatBps)||0) / 10000);
    }
    return {sub: sub/100, vat: vat/100, total: (sub+vat)/100};
  }

  class RetailTrade extends HTMLElement {
    connectedCallback() {
      this.replaceChildren(el('h1','Parts'), el('p','Loading…'));
      this.abort = new AbortController();
      this.load().catch(() => this.fail());
    }
    disconnectedCallback() { this.abort?.abort(); }

    async request(path, body) {
      const options = {credentials:'same-origin', cache:'no-store', redirect:'error', signal:this.abort.signal,
        headers:{Accept:'application/json'}};
      if (body !== undefined) {
        options.method = 'POST';
        options.headers['Content-Type'] = 'application/json';
        options.headers['X-CSRF-TOKEN'] = this.token || '';
        options.body = JSON.stringify(body);
      }
      const response = await fetch(base+path, options);
      const data = await response.json().catch(() => null);
      if (!response.ok) { const error = new Error(); error.status = response.status; error.data = data; throw error; }
      return data;
    }

    async load() {
      const session = await this.request('session');
      this.token = session.csrf;
      this.signedIn = session.signed_in === true;
      this.trade = {status:'unavailable'};
      if (this.signedIn) {
        try { this.trade = await this.request('trade'); }
        catch (error) { if (error.status !== 404) throw error; }
      }
      if (this.trade.status === 'approved') {
        this.prices = await this.request('trade/prices');
        this.items = new Map(this.prices.items.map(i => [i.id, i]));
        for (const id of [...basket.keys()]) if (!this.items.has(id)) basket.delete(id);
        // Bulk tools (quick order, orders and invoices, bulk repair booking) answer 404 while their switch is off.
        try { this.orders = (await this.request('trade/orders')).orders; this.repairs = (await this.request('trade/repairs')).repairs; this.bulk = true; }
        catch (error) { if (error.status !== 404) throw error; this.bulk = false; }
      }
      this.render();
    }

    fail(message) {
      this.replaceChildren(el('h1','Parts'), el('p', message || 'Trade parts could not be loaded. Please try again.', {role:'status'}));
      const again = el('button','Try again',{type:'button'});
      again.onclick = () => this.connectedCallback();
      this.append(again);
    }

    render() {
      const head = el('div', null, {class:'pagehead'});
      head.append(el('h1','Parts'));
      const status = this.trade.status;
      head.append(el('p', status === 'approved'
        ? 'Trade prices for '+(this.trade.company||'your account')+'. All prices exclude VAT.'
        : 'Replacement parts for repairers and trade customers. Trade accounts see their own prices excluding VAT.'));
      this.notice = el('p', '', {role:'status','aria-live':'polite'});
      this.replaceChildren(head, this.notice);
      if (status === 'approved') return this.renderTrade();
      this.renderPublic();
      this.renderAccount(status);
    }

    /** Signed-out and not-yet-approved visitors: the published parts with their normal price incl. VAT. */
    renderPublic() {
      const parts = Array.isArray(window.raPartsCatalogue) ? window.raPartsCatalogue : [];
      const box = el('section', null, {class:'card stack'});
      box.append(el('h2','Parts in stock'));
      if (!parts.length) { box.append(el('p','No parts are listed online at the moment.')); this.append(box); return; }
      const search = el('input', null, {type:'search', placeholder:'Search parts or models', 'aria-label':'Search parts'});
      const list = el('ul', null, {class:'stack', 'data-parts':''});
      const draw = () => {
        const q = search.value.trim().toLowerCase();
        list.replaceChildren();
        for (const p of parts) {
          const text = [p.name, p.cat, ...(p.models||[])].join(' ').toLowerCase();
          if (q && !text.includes(q)) continue;
          const li = el('li');
          li.append(el('b', p.name), document.createTextNode(' · '+gbp(p.price)+' inc VAT'));
          if (Array.isArray(p.models) && p.models.length) li.append(el('small',' · Fits '+p.models.join(', ')));
          list.append(li);
        }
        if (!list.children.length) list.append(el('li','No parts match your search.'));
      };
      search.oninput = draw;
      box.append(search, list);
      draw();
      this.append(box);
    }

    renderAccount(status) {
      const box = el('section', null, {class:'card stack'});
      box.append(el('h2','Trade account'));
      if (!this.signedIn) {
        box.append(el('p','Sign in to your account to apply for trade prices or to see them.'));
        box.append(el('a','Sign in', {class:'btn', href:'#/account'}));
      } else if (status === 'unavailable') {
        box.append(el('p','Trade accounts are not open on this website. Please contact the shop.'));
      } else if (status === 'pending') {
        box.append(el('p','Thanks, your application for '+(this.trade.company||'your business')+' is with the shop. You will see trade prices here once it is approved.'));
      } else if (status === 'suspended') {
        box.append(el('p','This trade account is on hold. Please contact the shop.'));
      } else {
        if (status === 'rejected') box.append(el('p','Your last application was not approved. You can update your details and apply again.'));
        box.append(this.applicationForm());
      }
      this.append(box);
    }

    applicationForm() {
      const form = el('form', null, {class:'stack', 'data-trade-apply':''});
      const fields = [['company_name','Business name',160,true],['contact_name','Contact name',100,true],['company_number','Company number (optional)',20],
        ['vat_number','VAT number (optional)',32],['phone','Phone (optional)',40],['address','Business address (optional)',300],['note','Anything the shop should know (optional)',500]];
      for (const [name,label,max,required] of fields) {
        const wrap = el('label', label);
        const input = el(name==='address'||name==='note' ? 'textarea' : 'input', null, {name, maxlength:String(max)});
        if (required) input.required = true;
        wrap.append(input); form.append(wrap);
      }
      form.append(el('button','Apply for a trade account',{type:'submit'}));
      form.onsubmit = event => {
        event.preventDefault();
        const values = Object.fromEntries(new FormData(form));
        this.run(form, async () => {
          this.trade = await this.request('trade/apply', values);
          this.render();
          this.notice.textContent = 'Application sent.';
        });
      };
      return form;
    }

    renderTrade() {
      const prices = el('section', null, {class:'card stack'});
      prices.append(el('h2','Trade price list'));
      const search = el('input', null, {type:'search', placeholder:'Search parts', 'aria-label':'Search trade parts'});
      const table = el('table', null, {'data-trade-prices':''});
      const headRow = el('tr');
      for (const h of ['Part','Price ex VAT','Quantity breaks','']) headRow.append(el('th', h));
      const thead = el('thead'); thead.append(headRow); table.append(thead);
      const body = el('tbody');
      table.append(body);
      const draw = () => {
        const q = search.value.trim().toLowerCase();
        body.replaceChildren();
        for (const item of this.items.values()) {
          if (q && !String(item.name).toLowerCase().includes(q)) continue;
          const row = el('tr');
          row.append(el('td', item.name), el('td', gbp(item.unitExVat)),
            el('td', (item.breaks||[]).map(b => b.minQty+'+ '+gbp(b.unitExVat)).join(' · ') || '—'));
          const cell = el('td');
          const qty = el('input', null, {type:'number', min:'1', max:'9999', value:'1', 'aria-label':'Quantity of '+item.name, style:'width:5em'});
          const add = el('button','Add',{type:'button'});
          add.onclick = () => {
            const n = Math.max(1, Math.min(9999, parseInt(qty.value,10) || 1));
            basket.set(item.id, Math.min(9999, (basket.get(item.id)||0) + n));
            this.drawBasket();
            this.notice.textContent = item.name+' added to your trade basket.';
          };
          cell.append(qty, add); row.append(cell); body.append(row);
        }
        if (!body.children.length) { const row = el('tr'); row.append(el('td','No parts match your search.',{colspan:'4'})); body.append(row); }
      };
      search.oninput = draw;
      prices.append(search, table);
      draw();
      this.basketBox = el('section', null, {class:'card stack', 'data-trade-basket':''});
      if (this.bulk) this.append(this.quickOrder());
      this.append(prices, this.basketBox);
      this.drawBasket();
      if (this.bulk) { this.ordersBox = el('section', null, {class:'card stack', 'data-trade-orders':''}); this.repairsBox = el('section', null, {class:'card stack', 'data-trade-repairs':''});
        this.append(this.ordersBox, this.repairsBox); this.drawOrders(); this.drawRepairs(); }
    }

    /** "SKU or part name, quantity" per line. Matches by SKU first, then exact name, then a single partial name match. */
    quickOrder() {
      const box = el('section', null, {class:'card stack', 'data-trade-quick':''});
      box.append(el('h2','Quick order'), el('p','Paste or type one part per line: SKU or part name, then the quantity. For example: IP13-LCD, 10'));
      const text = el('textarea', null, {rows:'6', 'aria-label':'Parts list', maxlength:'20000'});
      const add = el('button','Add to basket',{type:'button'});
      const out = el('ul', null, {class:'stack'});
      add.onclick = () => {
        out.replaceChildren();
        const items = [...this.items.values()];
        let added = 0;
        for (const raw of text.value.split(/\r?\n/).slice(0, 200)) {
          const line = raw.trim(); if (!line) continue;
          const m = line.match(/^(.*?)[\s,;\t]+(?:x\s*)?(\d{1,4})$/i);
          const key = (m ? m[1] : line).trim().replace(/[,;]$/, '').toLowerCase();
          const qty = Math.max(1, Math.min(9999, m ? parseInt(m[2],10) : 1));
          let hit = items.find(i => i.sku && String(i.sku).toLowerCase() === key) || items.find(i => String(i.name).toLowerCase() === key);
          if (!hit) { const partial = items.filter(i => String(i.name).toLowerCase().includes(key)); if (partial.length === 1) hit = partial[0];
            else { out.append(el('li', partial.length ? '"'+line+'": '+partial.length+' parts match. Use the SKU or the full name.' : '"'+line+'": not found on your price list.')); continue; } }
          basket.set(hit.id, Math.min(9999, (basket.get(hit.id)||0) + qty)); added++;
        }
        this.drawBasket();
        this.notice.textContent = added ? added+' line'+(added===1?'':'s')+' added to your trade basket.' : 'Nothing was added.';
        if (added && !out.children.length) text.value = '';
      };
      box.append(text, add, out);
      return box;
    }

    drawOrders() {
      const box = this.ordersBox;
      box.replaceChildren(el('h2','Your orders and invoices'));
      if (!this.orders.length) { box.append(el('p','You have no trade orders yet.')); return; }
      const table = el('table'); const head = el('tr');
      for (const h of ['Order','Date','Status','Total','']) head.append(el('th', h));
      const thead = el('thead'); thead.append(head); const body = el('tbody'); table.append(thead, body);
      for (const o of this.orders) {
        const row = el('tr');
        row.append(el('td', o.reference + (o.po ? ' · PO '+o.po : '')), el('td', String(o.date).slice(0,10)), el('td', o.statusLabel), el('td', gbp(o.total)));
        const cell = el('td');
        if (o.invoice) cell.append(el('a','Invoice',{href:base+'trade/orders/'+encodeURIComponent(o.reference)+'/invoice', target:'_blank', rel:'noopener'}));
        row.append(cell); body.append(row);
      }
      box.append(table);
    }

    drawRepairs() {
      const box = this.repairsBox;
      box.replaceChildren(el('h2','Book repairs in bulk'), el('p','Add one row per device. The shop reviews the booking and confirms each device. Nothing is charged now.'));
      const form = el('form', null, {class:'stack', 'data-trade-repair-form':''});
      const rows = el('div', null, {class:'stack'});
      const addRow = () => {
        if (rows.children.length >= 50) { this.notice.textContent = 'Book up to 50 devices at a time.'; return; }
        const row = el('fieldset', null, {class:'stack'});
        row.append(el('legend','Device '+(rows.children.length+1)));
        for (const [name,label,max,req] of [['brand','Make',100,true],['model','Model',130,true],['identifier','IMEI or serial (optional)',40,false],['fault','Fault',1000,true]]) {
          const wrap = el('label', label); const input = el(name==='fault'?'textarea':'input', null, {'data-field':name, maxlength:String(max)});
          if (req) input.required = true; wrap.append(input); row.append(wrap);
        }
        rows.append(row);
      };
      addRow();
      const more = el('button','Add another device',{type:'button'}); more.onclick = addRow;
      const note = el('label','Note for the shop (optional)'); note.append(el('textarea',null,{name:'note', maxlength:'500'}));
      form.append(rows, more, note, el('button','Book these repairs',{type:'submit'}));
      form.onsubmit = event => {
        event.preventDefault();
        const devices = [...rows.children].map(r => Object.fromEntries([...r.querySelectorAll('[data-field]')].map(i => [i.dataset.field, i.value.trim()])));
        this.run(form, async () => {
          const reply = await this.request('trade/repairs', {devices, note: form.elements.note.value});
          this.repairs = (await this.request('trade/repairs')).repairs;
          this.drawRepairs();
          this.notice.textContent = devices.length+' device'+(devices.length===1?'':'s')+' booked under batch '+reply.batch+'.';
        });
      };
      box.append(form, el('h3','Your repair bookings'));
      if (!this.repairs.length) { box.append(el('p','No repair bookings yet.')); return; }
      const list = el('ul', null, {class:'stack', 'data-trade-repair-list':''});
      for (const r of this.repairs) {
        const li = el('li'); li.append(el('b', r.device), document.createTextNode(' · '+r.statusLabel+' · '+r.reference+(r.identifier ? ' · '+r.identifier : '')+(r.batch ? ' · batch '+r.batch : '')));
        list.append(li);
      }
      box.append(list, el('p','Once the shop starts a repair, its progress shows in your account history.'));
    }

    drawBasket() {
      const box = this.basketBox;
      box.replaceChildren(el('h2','Trade basket'));
      if (!basket.size) { box.append(el('p','Your trade basket is empty.')); return; }
      const list = el('ul', null, {class:'stack'});
      for (const [id, qty] of basket) {
        const item = this.items.get(id);
        const li = el('li');
        const unit = unitFor(item, qty);
        li.append(el('b', item.name), document.createTextNode(' · '+qty+' × '+gbp(unit)+' = '+gbp(Math.round(unit*100)*qty/100)+' ex VAT '));
        const remove = el('button','Remove',{type:'button', class:'link'});
        remove.onclick = () => { basket.delete(id); this.drawBasket(); };
        li.append(remove); list.append(li);
      }
      const t = totals(this.items);
      box.append(list, el('p','Subtotal ex VAT: '+gbp(t.sub)), el('p','VAT (estimate): '+gbp(t.vat)), el('p','Total: '+gbp(t.total)));
      const min = Number(this.prices.minOrderExVat) || 0;
      if (min && t.sub < min) box.append(el('p','The minimum trade order is '+gbp(min)+' before VAT.'));
      if (!this.prices.payOnAccount) {
        box.append(el('p','This account cannot order on account online yet. Please contact the shop to place this order.'));
        return;
      }
      const form = el('form', null, {class:'stack', 'data-trade-order':''});
      const po = el('label','Your PO reference (optional)'); po.append(el('input',null,{name:'po_reference', maxlength:'60'}));
      const note = el('label','Note for the shop (optional)'); note.append(el('textarea',null,{name:'note', maxlength:'500'}));
      form.append(po, note, el('p','Payment: on your trade account. Nothing is charged now; the shop confirms stock and invoices you.'),
        el('button','Place trade order',{type:'submit'}));
      form.onsubmit = event => {
        event.preventDefault();
        const values = Object.fromEntries(new FormData(form));
        const items = [...basket].map(([id, quantity]) => ({id, quantity}));
        this.run(form, async () => {
          const reply = await this.request('trade/order', {...values, items});
          basket.clear();
          if (this.bulk) { this.orders = (await this.request('trade/orders')).orders; this.drawOrders(); }
          const o = reply.order;
          box.replaceChildren(el('h2','Order received'), el('p','Reference '+o.reference+'. The shop will confirm your order.', {'data-trade-reference':o.reference}),
            el('p','Subtotal ex VAT '+gbp(o.subtotalExVat)+' · VAT '+gbp(o.vat)+' · Total '+gbp(o.total)+' · Pay on account'));
        });
      };
      box.append(form);
    }

    async run(form, action) {
      if (this.busy) return;
      this.busy = true; form.inert = true; this.notice.textContent = '';
      try { await action(); }
      catch (error) {
        if (error.name === 'AbortError') return;
        const errors = error.data && error.data.errors;
        const first = errors && Object.values(errors)[0];
        this.notice.textContent = (Array.isArray(first) && first[0]) || ({401:'Please sign in again.',403:'This account cannot see trade prices.',
          419:'Your session changed. Reload the page to continue.',429:'Too many attempts. Please try again later.'})[error.status]
          || 'That did not go through. Please try again.';
      } finally { this.busy = false; form.inert = false; }
    }
  }
  if (!customElements.get('retail-trade')) customElements.define('retail-trade', RetailTrade);
})();
