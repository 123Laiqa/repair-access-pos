// Loads the real storefront page with stubbed endpoints and checks the DEL-2 behaviour.
// Usage: node docs/qa/scripts/storefront-del2-logic.js <storefront html file> [dedicated|testweb]. Synthetic data only.
const { chromium } = require('playwright');
const fs = require('fs');
const [file, mode] = process.argv.slice(2);
const branch = { id: 1, name: 'Sample Branch', address: '1 Sample Street, Testtown', phone: '', email: '', opening_hours: [] };
function profile(postPayer) {
  return {
    name: 'Sample Shop', mainBranchId: 1, branches: [branch], publicContact: {}, tradeDisabled: [],
    channels: { buy: { collection: false, standard: true, feePayer: 'shop' }, accessories: { collection: true, standard: true, feePayer: 'customer' } },
    delivery: { branch: 1, fee: 345, tariff_fee: 345, estimate: '1-2 days after posting, subject to postcode', service: 'Royal Mail Tracked 48', format: 'small', limit: 5, excluded: [], all: true, products: [], postage: 99,
      channels: { buy: { collection: false, standard: true, payer: 'shop' }, accessories: { collection: true, standard: true, payer: 'customer' } } },
    sellPostal: postPayer === 'customer' ? { service: 'Royal Mail', eta: '2-3 days', feePayer: 'customer', feePence: 250, settlement: 'separate_charge' } : { service: 'Royal Mail', eta: '2-3 days', feePayer: 'shop', feePence: null, settlement: null },
    newsletter: true, newsletterConsent: 'Yes, email me offers. I can unsubscribe at any time.',
  };
}
const items = [
  { id: 'stock-11', channel: 'buy', name: 'Sample Phone 128GB', brand: 'Sample', cat: 'Phones', price: 199, stock: 3, branchStock: { 1: 3 }, serialized: false, storage: '128GB', colour: 'Black', grade: 'Good', models: [] },
  { id: 'stock-12', channel: 'accessories', name: 'Sample Cable', brand: 'Sample', cat: 'Cables', price: 9.99, stock: 9, branchStock: { 1: 9 }, serialized: false, storage: '', colour: '', grade: 'New', models: [] },
];
(async () => {
  const results = [];
  const ok = (name, cond, extra = '') => { results.push((cond ? 'PASS ' : 'FAIL ') + name + (extra ? ' — ' + extra : '')); };
  const browser = await chromium.launch();
  for (const payer of ['shop', 'customer']) {
    const page = await browser.newPage({ignoreHTTPSErrors:true});
    const posts = [];
    const p = profile(payer);
    let html = fs.readFileSync(file, 'utf8');
    html = html.replace(/__RA_NONCE__/g, 'n').replace(/__RA_TITLE_HTML__|__RA_HEADING_HTML__|__RA_INTRO_HTML__/g, 'Sample').replace(/__RA_TOKEN_HTML__/g, 'tok')
      .replace('__RA_COPY_JSON__', JSON.stringify({ profile: p, headline: 'Sample', intro: 'Sample', canQuote: false }));
    await page.route('https://shop.test/**', async route => {
      const u = new URL(route.request().url());
      if (u.pathname === '/' || u.pathname.endsWith('.html')) return route.fulfill({ contentType: 'text/html', body: html });
      if (u.pathname === '/shop-catalogue.php') return route.fulfill({ contentType: 'application/json', body: JSON.stringify({ items, homeSections: {}, shop: p }) });
      if (u.pathname === '/shop-request.php') { const b = JSON.parse(route.request().postData()); posts.push(b); return route.fulfill({ contentType: 'application/json', body: JSON.stringify(b.action ? { message: 'Thanks, you are signed up.' } : { ref: 'R-1', message: 'ok' }) }); }
      return route.fulfill({ status: 404, body: '' });
    });
    const errors = [];
    page.on('pageerror', e => errors.push(e.message));
    await page.goto(mode === 'testweb' ? 'https://shop.test/storefront-pos.html' : 'https://shop.test/');
    await page.waitForTimeout(800);
    const r = await page.evaluate(() => {
      const out = {};
      const phone = find('stock-11'), cable = find('stock-12');
      out.phoneDetail = detailFulfilment(phone);
      out.cableDetail = detailFulfilment(cable);
      S.cart = [{ id: 'stock-11', qty: 1, price: 199, key: 'a' }]; S.fulfilment = 'Home delivery';
      out.phoneFee = basketFeePence(); out.phoneTotal = cartTotal(); out.phonePickup = pickupAllowed(0);
      out.phoneSummary = cartSummary();
      S.cart.push({ id: 'stock-12', qty: 1, price: 9.99, key: 'b' });
      out.mixedFee = basketFeePence(); out.mixedTotal = cartTotal();
      S.cart = [{ id: 'stock-12', qty: 1, price: 9.99, key: 'b' }];
      out.cablePickup = pickupAllowed(0);
      S.flow = 'sell'; S.method = 'store';
      out.methods = methodPage();
      S.method = 'postal'; S.form = S.form || {}; S.payout = 'bank';
      out.review = sellReview(); S.method = 'store';
      out.footer = document.querySelector('#newsletter') ? document.querySelector('#newsletter').outerHTML : '';
      return out;
    });
    ok(`[${payer}] phone page offers no collection`, !r.phoneDetail.includes('Click &amp; collect') && !r.phoneDetail.includes('Click & collect') && r.phoneDetail.includes('UK delivery'));
    ok(`[${payer}] accessory page offers collection and delivery`, (r.cableDetail.includes('Click &amp; collect') || r.cableDetail.includes('Click & collect')) && r.cableDetail.includes('UK delivery'));
    ok(`[${payer}] shop-paid basket: free delivery`, r.phoneFee === 0 && r.phoneTotal === 199 && r.phoneSummary.includes('Free'), JSON.stringify([r.phoneFee, r.phoneTotal]));
    ok(`[${payer}] collection refused for phone basket`, r.phonePickup === false);
    ok(`[${payer}] customer pays when basket has an accessory`, r.mixedFee === 345 && Math.abs(r.mixedTotal - (199 + 9.99 + 3.45)) < 0.001, JSON.stringify([r.mixedFee, r.mixedTotal]));
    ok(`[${payer}] accessory basket can be collected`, r.cablePickup === true);
    if (payer === 'shop') ok('[shop] sell by post shown without any postage price', r.methods.includes('Sell by post') && r.methods.includes('We cover the postage') && !/Postage of/.test(r.methods));
    else ok('[customer] sell by post shows postage taken from payout', r.methods.includes('Sell by post') && r.methods.includes('Postage is £2.50, charged separately. It is not taken from your payout.'));
    if (payer === 'customer') ok('[customer] review shows postage as a separate charge, not a deduction', r.review.includes('Royal Mail postage (separate charge)') && r.review.includes('£2.50') && r.review.includes('not taken from your payout'));
    else ok('[shop] review shows no postage charge', !r.review.includes('separate charge'));
    ok(`[${payer}] newsletter form has consent box`, r.footer.includes('name="consent"'));
    // Newsletter submit: refused without consent, sent with consent.
    await page.fill('#newsletter input[type=email]', 'fan@example.test');
    await page.evaluate(() => document.querySelector('#newsletter').dispatchEvent(new Event('submit', { cancelable: true, bubbles: true })));
    await page.waitForTimeout(200);
    const before = posts.length;
    await page.check('#newsletter input[name=consent]');
    await page.evaluate(() => document.querySelector('#newsletter').dispatchEvent(new Event('submit', { cancelable: true, bubbles: true })));
    await page.waitForTimeout(400);
    const nl = posts.find(x => x.action === 'newsletter_subscribe');
    ok(`[${payer}] newsletter posts only with consent`, before === 0 && nl && nl.consent === true && nl.email === 'fan@example.test', JSON.stringify(posts));
    // Sell by post request payload.
    await page.evaluate(async () => {
      S.flow = 'sell'; S.method = 'postal'; S.walkin = false; S.payout = 'bank'; S.ownership = true; S.terms = true;
      S.form = { first: 'Sam', last: 'Sample', email: 'sam@example.test', phone: '07000000000', house: '1', street: 'Sample Road', town: 'Testtown', postcode: 'BB1 1AA' };
      selectedSellOffer = () => ({ id: 'sell-5', conditionId: 2, offerVersion: 'v', price: 120 });
      await createRecord('sell');
    });
    await page.waitForTimeout(500);
    const sell = posts.find(x => x.type === 'sell');
    if (!sell) console.log('toast:', await page.evaluate(() => document.querySelector('#toast')?.textContent), JSON.stringify(posts.slice(-1)));
    ok(`[${payer}] sell by post request`, sell && sell.method === 'post' && sell.branch === undefined && sell.visit === undefined && sell.postage === (payer === 'customer' ? 250 : 0) && sell.address?.postcode === 'BB1 1AA', JSON.stringify(sell));
    ok(`[${payer}] no page errors`, errors.length === 0, errors.join(' | '));
    await page.close();
  }
  // Legacy profile without channels: behaves as before (collection always offered, fee from profile).
  {
    const page = await browser.newPage({ignoreHTTPSErrors:true});
    const p = profile('shop'); delete p.channels; delete p.delivery.channels; delete p.delivery.tariff_fee; p.sellPostal = null; p.newsletter = false;
    let html = fs.readFileSync(file, 'utf8').replace(/__RA_NONCE__/g, 'n').replace(/__RA_TITLE_HTML__|__RA_HEADING_HTML__|__RA_INTRO_HTML__/g, 'Sample').replace(/__RA_TOKEN_HTML__/g, 'tok').replace('__RA_COPY_JSON__', JSON.stringify({ profile: p, headline: 'S', intro: 'S', canQuote: false }));
    await page.route('https://shop.test/**', r => { const u = new URL(r.request().url()); return u.pathname === '/shop-catalogue.php' ? r.fulfill({ contentType: 'application/json', body: JSON.stringify({ items, homeSections: {}, shop: p }) }) : r.fulfill({ contentType: 'text/html', body: html }); });
    await page.goto(mode === 'testweb' ? 'https://shop.test/storefront-pos.html' : 'https://shop.test/'); await page.waitForTimeout(800);
    const r = await page.evaluate(() => { S.cart = [{ id: 'stock-11', qty: 1, price: 199, key: 'a' }]; S.fulfilment = 'Home delivery'; S.flow = 'sell'; return { d: detailFulfilment(find('stock-11')), fee: basketFeePence(), m: methodPage(), nl: !!document.querySelector('section.newsletter form input[name=consent]') }; });
    ok('[legacy] collection still offered', r.d.includes('Click &amp; collect') || r.d.includes('Click & collect'));
    ok('[legacy] fee unchanged', r.fee === 345);
    ok('[legacy] only Sell at Store', !r.m.includes('Sell by post'));
    ok('[legacy] no real newsletter form when switched off', !r.nl);
    await page.close();
  }
  await browser.close();
  console.log(results.join('\n'));
  process.exit(results.some(x => x.startsWith('FAIL')) ? 1 : 0);
})();
