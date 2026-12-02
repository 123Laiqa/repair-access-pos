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
        const kind = {buy:'Collection order',sell:'Trade-in',repair:'Repair'}[row.kind] || 'Request';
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
