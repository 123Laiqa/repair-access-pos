// Does whole jobs in the review build with real taps.   npm run build:review && node test/full-app-jobs.cjs
const { chromium } = require('playwright');
const assert = require('node:assert');
const { join } = require('node:path');
const file = 'file://' + join(__dirname, '../../../deploy/admin-app-review/index.html');
const mix = {
  async 'cash sale lowers the stock and shows in bills'(a) {
    await a.tap('Buy'); await a.tap('iPhone 13 clear case'); await a.tap('iPhone 13 clear case'); await a.see('Take payment · 2 in basket · £25.98');
    await a.tap('Discount'); await a.tap('10% off'); await a.see('Take payment · 2 in basket · £23.38');
    await a.tap(/^Take payment ·/); await a.tap('Cash'); await a.tap('£50.00'); await a.see('Paid £23.38'); await a.see('Cash · give £26.62 change');
    await a.tab('Stock'); await a.see('16 here'); await a.tab('Buy and sell'); await a.tap('Bills and receipts'); await a.see('RA-010483 · Walk-in');
    await a.tab('Home'); await a.tap('Sales today'); await a.see('£710.83');
  },
  async 'card payment waits, then is paid'(a) { await a.tap('Buy'); await a.tap('iPhone 13 battery'); await a.tap(/^Take payment ·/); await a.tap('Card machine'); await a.see(/Ask the customer to tap/); await a.see('Paid £44.99'); },
  async 'cancelled card payment is not taken'(a) { await a.tap('Buy'); await a.tap('iPhone 13 battery'); await a.tap(/^Take payment ·/); await a.tap('Card machine'); await a.tap('Cancel'); await a.page.waitForTimeout(2300); await a.see('How are they paying?'); },
  async 'a phone needs its IMEI'(a) { await a.tap('Buy'); await a.tap(/^iPhone 13, 128GB/); await a.tap('Add to the basket'); await a.see('An IMEI has 15 numbers.'); await a.tap('Scan it'); await a.tap('Add to the basket'); await a.see('IMEI 350000000000185'); },
  async 'booking a repair, then taking payment for it'(a) {
    await a.tap('Book a repair'); await a.tap('Next'); await a.see('Choose at least one repair.'); await a.tap('Battery'); await a.tap('Next · £79'); await a.tap('Omar Rashid'); await a.tap('Next'); await a.see('For Omar Rashid'); await a.tap('Confirm booking'); await a.see('Ticket #2052');
    await a.tap('Ready'); await a.tap('Take payment'); await a.tap('Bank transfer'); await a.tap('Yes, it is in the bank'); await a.see('Paid £79.00'); await a.tab('Repairs'); await a.tap('Ready'); await a.see('#2052 · iPhone 16');
  },
  async 'buying a phone needs a clear IMEI and photo ID'(a) {
    await a.tap('Sell'); await a.tap('Next'); await a.tap('Next'); await a.tap('Next'); await a.see(/Check the IMEI first/); await a.tap('Check the IMEI'); await a.tap('Next'); await a.see(/must be signed off/); await a.tap('Apple or Google account is signed off'); await a.tap('Next');
    await a.tap('Pay by cash'); await a.see(/photo of their ID first/); await a.tap('Photo of their ID'); await a.tap('Take the photo'); await a.tap('Use this photo'); await a.tap('Pay by cash'); await a.see('Bought for £300'); await a.tap('Phones bought, to check'); await a.see('iPhone 15, 128 GB');
  },
  async 'a price change stays'(a) { await a.tap('Prices'); await a.tap('iPhone 17 Pro Max, OLED: £320'); await a.fill('Your price £', '333'); await a.tap('Save'); await a.see('£333'); await a.tap('Accessories'); await a.see('Accessory prices'); await a.tap('Repairs', 0); await a.see('£333'); },
  async 'browser Back closes a pop-up, then goes back'(a) { await a.tab('Menu'); await a.tap('Settings'); await a.tap('Branches'); await a.tap('Market Hall'); await a.see('Change hours'); await a.page.goBack(); await a.gone('Change hours'); await a.see('Add a branch', true); await a.page.goBack(); await a.see('POS layout'); await a.tap('Back'); await a.see('Stock and buying'); },
  async 'opening a page from its address'(a) { await a.page.goto('about:blank'); await a.page.goto(file + '?shop=mix#ra.hours.pay'); await a.see('Mark as paid'); await a.tap('Back'); await a.see('Hello, Sam'); },
  async 'sign out, and in again at the other branch'(a) { await a.tab('Menu'); await a.tap('Sign out of this phone'); await a.tap('Sign out'); await a.tap('Continue'); await a.see(/Type your password/); await a.fill('Password', 'sample'); await a.tap('Continue'); await a.fill('Code', '123456'); await a.tap('Sign in'); await a.tap('Market Hall'); await a.see(/^Market Hall/); },
  async 'a manager cannot open the owner\'s pages or Connectors'(a) {
    await a.tab('Menu'); await a.tap('Staff'); await a.tap('Who can open what'); await a.tap('Look as Alex'); await a.see('Hello, Alex'); await a.gone('Connectors'); await a.gone('Eva');
    await a.tap('Back to Sam'); await a.tab('Menu'); await a.tap('Staff'); await a.tap('Who can open what'); await a.tap('Alex Reed', 0); await a.tap('Look as Alex'); await a.see('Connectors');
  },
  async 'Eva can be seen but not used'(a) { await a.tap('Eva'); await a.see(/She is not live/); const was = await a.page.innerHTML('#root'); for (const t of ['Yes, do it', 'No', 'Hold to talk', 'Call Eva', 'Ask Eva anything']) await a.page.getByText(t, { exact: true }).click({ force: true }); assert.equal(await a.page.innerHTML('#root'), was); },
  async 'nothing leaves the page'(a) { assert.deepEqual(a.sent, []); await a.tap('Reports'); await a.tap('Profit and loss'); await a.tap('Open in Google Drive'); await a.see(/finished app opens it/); assert.deepEqual(a.sent, []); },
};
// The parts and accessories shop: what opens when no kind is asked for.
const parts = {
  async 'a parts shop has parts and accessory prices, and no repairs or phones'(a) {
    await a.see('Northside Parts'); for (const t of ['Repairs', 'Book a repair', 'Buy', 'Sell', 'Open repairs']) await a.gone(t);
    await a.tab('Prices'); await a.see('Part prices'); await a.see('OLED screen'); assert.deepEqual(await a.page.locator('[role=tablist]').first().locator('[role=tab]').allInnerTexts(), ['Parts', 'Accessories']);
    await a.tap('Accessories'); await a.see('Accessory prices'); await a.see('Clear case'); await a.tab('Menu'); for (const t of ['Repairs', 'Company repairs']) await a.gone(t);
    await a.fill('Find a page', 'Repair prices'); await a.see(/No page matches/);
  },
  async 'a repair page opened by its address says the shop does not use it'(a) { await a.page.goto('about:blank'); await a.page.goto(file + '#ra.fast_repair'); await a.see('Your shop does not use this page'); await a.tap('Open Plugins'); await a.see('What your shop does'); },
  async 'shop and trade prices are kept apart'(a) {
    await a.tab('Prices'); await a.tap('iPhone 17, OLED screen: £189.99'); await a.fill('Your price £', '195'); await a.tap('Save'); await a.see('£195'); await a.tap('Trade prices'); await a.see('£151.99'); await a.gone('£195');
    await a.tap('iPhone 17, OLED screen: £151.99'); await a.fill('Your price £', '150'); await a.tap('Save'); await a.see('£150'); await a.tap('Shop prices'); await a.see('£195');
  },
  async 'a customer who is a shop pays trade prices'(a) {
    await a.tab('New sale'); await a.tap('iPhone 13 screen, OLED'); await a.see(/· £89.99$/); await a.tap('Customer'); await a.tap('Dock Road Mobiles'); await a.see('For Dock Road Mobiles, trade prices'); await a.see('Take payment · 1 in basket · £71.99');
    await a.tap(/^Take payment ·/); await a.tap('On account'); await a.tap('Bluebell Phones'); await a.see('On account £71.99'); await a.tab('Stock'); await a.see('5 here');
  },
  async 'changing the kind of shop changes the app'(a) {
    await a.tap('Change the kind of shop'); await a.tap(/^Repairs and sales$/); await a.see('Northside Repairs'); await a.see('Book a repair'); await a.tab('Repairs'); await a.see('#2051 · iPhone 13'); await a.page.reload(); await a.see('Northside Repairs');
    await a.tab('Home'); await a.tap('Change the kind of shop'); await a.tap('Phones and accessories'); await a.see('Northside Phones'); await a.gone('Repairs'); await a.tap('Prices'); await a.see('Buy and sell prices'); await a.gone('Parts');
  },
  async 'switching one part on or off, but never the last'(a) {
    await a.tab('Menu'); await a.tap('Settings'); await a.tap('Plugins'); await a.tap('Phones', 0); await a.tab('Home'); await a.see('A customer sells to you'); await a.tab('Menu'); await a.tap('Settings'); await a.tap('Plugins');
    await a.tap('Phones', 0); await a.tap('Parts', 0); await a.tap('Accessories', 0); await a.see('Keep at least one part on'); await a.tab('Home'); await a.see('Northside Accessories');
  },
  async 'a POS layout sets the buttons, first page and colours'(a) {
    const bar = () => a.page.locator('[role=tablist]').last().locator('[role=tab]').allInnerTexts(); assert.deepEqual(await bar(), ['Home', 'New sale', 'Prices', 'Stock', 'Menu']);
    await a.tab('Menu'); await a.tap('Settings'); await a.tap('POS layout'); await a.gone('Repair Station'); await a.tap('Till Express'); await a.tap('Use this one'); assert.deepEqual(await bar(), ['New sale', 'Home', 'Returns', 'Customers', 'Menu']);
    await a.page.goto('about:blank'); await a.page.goto(file + '?shop=parts&layout=till'); await a.page.getByPlaceholder('Item name or barcode').waitFor(); assert.equal(await a.page.getByText('Northside Parts').evaluate(x => { for (let q = x; q; q = q.parentElement) { const b = getComputedStyle(q).backgroundColor; if (b !== 'rgba(0, 0, 0, 0)') return b; } }), 'rgb(13, 79, 74)');
  },
  async 'every POS layout opens for every kind of shop'(a) {
    const keys = [...require('node:fs').readFileSync(join(__dirname, '../src/full/layouts.data.js'), 'utf8').matchAll(/"key":"([^"]+)"/g)].map(m => m[1]), errors = []; assert.ok(keys.length > 40); a.page.on('pageerror', e => errors.push(e.message));
    for (const shop of ['parts', 'repair', 'phones', 'mix']) for (const k of keys) { await a.page.goto(file + `?shop=${shop}&layout=${k}`); const t = await a.page.locator('[role=tablist]').last().locator('[role=tab]').allInnerTexts(); assert.ok(t.length === 5 && t.includes('Home') && t[4] === 'Menu' && new Set(t).size === 5, `${shop} ${k}: ${t}`); if (/parts|phones/.test(shop)) assert.ok(!t.some(x => /Repairs|Book|Board/.test(x)), `${shop} ${k}: ${t}`); }
    assert.deepEqual(errors, []);
  },
};
const jobs = [...Object.entries(mix).map(j => [...j, '?shop=mix']), ...Object.entries(parts).map(j => [...j, ''])];
(async () => {
  const browser = await chromium.launch(); let failed = 0; const list = jobs;
  const run = async () => { for (let j; (j = list.shift());) {
    const page = await browser.newPage({ viewport: { width: 390, height: 844 }, hasTouch: true }), sent = []; page.setDefaultTimeout(6000);
    page.on('request', r => { if (!/^(file|data|about):/.test(r.url())) sent.push(r.url()); });
    const at = (t, n) => { const l = page.locator('[role=button],[role=switch],[role=radio],[role=tab]').filter({ has: page.getByText(t, { exact: true }) }).or(page.getByLabel(t, { exact: true })).filter({ visible: true }); return n === 0 ? l.first() : l.last(); };
    const a = { page, sent, tap: (t, n) => at(t, n).click(), tab: t => page.locator('[role=tablist] >> [role=tab]').filter({ hasText: new RegExp('^' + t + '$') }).last().click(), see: t => page.getByText(t, typeof t === 'string' ? { exact: true } : {}).filter({ visible: true }).first().waitFor(), gone: async t => { await page.waitForTimeout(150); assert.equal(await page.getByText(t, { exact: true }).count(), 0, t + ' is still there'); }, fill: (l, v) => page.getByLabel(l, { exact: true }).last().fill(v) };
    a.see = (f => (t, exact) => (exact === undefined ? f(t) : page.getByText(t).first().waitFor()))(a.see);
    try { await page.goto(file + j[2]); await j[1](a); console.log('ok   ' + j[0]); } catch (e) { failed++; console.log('FAIL ' + j[0] + '\n     ' + e.message.split('\n').slice(0, 3).join(' ')); if (process.env.SHOTS) await page.screenshot({ path: join(process.env.SHOTS, 'fail-' + failed + '.png') }); }
    await page.close();
  } };
  await Promise.all([run(), run(), run()]); await browser.close(); process.exit(failed ? 1 : 0);
})();
