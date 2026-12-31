// Added by RaTestSamples on signed testweb. addresses only. The server checks every sample order again.
(() => {
  'use strict';
  const root = document.getElementById('app');
  if (!root || typeof sourceProducts !== 'function' || typeof addItem !== 'function') return;
  const sample = id => String(id || '').startsWith('sample-');
  const inBasket = () => S.cart.some(x => sample(x.id));
  const selling = () => S.flow === 'sell' && sample(S.model);

  // Samples and real stock never share an order, and a sample is always Pay at Store.
  const add = addItem;
  addItem = function (p, ...rest) {
    if (S.cart.some(x => sample(x.id) !== sample(p.id))) return toast('Samples and real stock cannot be ordered together. Empty your basket first.');
    return add(p, ...rest);
  };
  const canSend = dispatchable, canCollect = collectOk, sellWays = sellMethodList, pay = payForOrder, receipt = confirmation;
  dispatchable = (p, qty) => !sample(p?.id) && canSend(p, qty);
  collectOk = items => items.every(p => sample(p.id) || canCollect([p]));
  sellMethodList = () => selling() ? sellMethods : sellWays();
  payForOrder = function () {
    if (!inBasket()) return pay();
    S.pay = 'store';
    S.retailPayment = 'pay_at_store';
    S.hostedKlarna = '';
    return paymentPanel(cartTotal());
  };
  if (typeof raRetailReady === 'function') {
    const ready = raRetailReady;
    raRetailReady = () => inBasket() || ready();
  }
  confirmation = function () {
    const r = confirmationReceipt();
    if (r?.sample !== true) return receipt();
    return '<div class="pagebg"><div class="wrap" style="max-width:680px"><div class="card stack center"><div class="bubble">' + ic('check', 'big') + '</div><h1>Test order received</h1>'
      + '<p>' + (r.type === 'sell' ? 'This was a sample, so please do not bring a device in for it.' : 'This was a sample, so there is nothing to collect or pay.') + '</p>'
      + '<div class="notice"><b>' + esc(r.ref) + '</b><p>Sample ' + (r.type === 'sell' ? 'offer' : 'total') + ' · ' + money(r.total / 100) + '</p></div>'
      + '<p>No email is sent for a test order. The shop sees it marked as a test.</p>'
      + btn('Check status', 'status', 'full') + btn('Return to homepage', 'section', 'outline full', 'data-value="' + (r.type === 'sell' ? 'sell' : 'buy') + '"') + '</div></div></div>';
  };

  const make = (cls, text) => Object.assign(document.createElement(cls === 'ra-sample-note' ? 'div' : 'span'), {className: cls, textContent: text});
  const style = document.createElement('style');
  style.textContent = '.ra-sample-note{background:#fff4d6;color:#3d2a00;padding:10px 16px;text-align:center;font-size:14px;line-height:1.4;font-weight:600}'
    + '.ra-sample-tag{display:block;background:#ffcf4d;color:#2b1d00;padding:4px 8px;text-align:center;font-size:12px;line-height:1.3;font-weight:700}'
    + '.ra-sample-tag.big{width:max-content;border-radius:6px;margin:0 0 8px}';
  document.head.append(style);
  // A landing page stops after 5 or 8 items. Samples all show there (owner, 31 Dec 2026), in the page's own cards.
  function fill(main) {
    const grids = S.view === 'home' && S.section !== 'repair' ? main.querySelectorAll('.productgrid') : [];
    const there = new Set([...main.querySelectorAll('[data-action="product"]')].map(el => el.dataset.value));
    if (!grids.length || ![...there].some(sample)) return;
    const all = S.section === 'sell' ? modelCards(sourceProducts()) : sourceProducts();
    // The standard Buy page has a row for phones by condition and one for everything else: only the second is filled up.
    const more = all.filter(p => sample(p.id) && !there.has(p.id) && (grids.length === 1 || nonPhone(p)));
    grids[grids.length - 1].insertAdjacentHTML('beforeend', more.map(p => productCard(p, S.section)).join(''));
  }
  function mark() {
    const main = root.querySelector('main') || root;
    fill(main);
    const shown = ['home', 'catalogue', 'detail', 'accessory-devices'].includes(S.view) ? sourceProducts().some(p => sample(p.id))
      : S.view === 'wizard' ? selling() : ['basket', 'checkout'].includes(S.view) && inBasket();
    if (shown && !main.querySelector('.ra-sample-note')) {
      const note = make('ra-sample-note', 'Items marked “Sample” are for testing only. They are not real stock and will not go live.');
      note.setAttribute('role', 'note');
      main.prepend(note);
    }
    for (const el of main.querySelectorAll('[data-action="product"][data-value^="sample-"]')) {
      const card = el.closest('article') || el;
      if (!card.querySelector('.ra-sample-tag')) card.prepend(make('ra-sample-tag', 'Sample · for testing only'));
    }
    const title = S.view === 'detail' && sample(S.detail?.id) && main.querySelector('h1');
    if (title && !main.querySelector('.ra-sample-tag.big')) title.before(make('ra-sample-tag big', 'Sample · for testing only'));
    // Phone Labs: a sample cannot be part of a real exchange.
    if (selling()) main.querySelector('[data-action="exchange-apply"]')?.closest('.card').remove();
    if (inBasket()) main.querySelector('[data-action="exchange-pick"]')?.closest('.card').remove();
  }
  new MutationObserver(mark).observe(root, {childList: true});
  mark();
})();
