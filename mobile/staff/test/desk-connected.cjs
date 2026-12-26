// The connected dashboard app against a running POS with made-up records (RA_SPT_SAMPLE_SHOP_IDS), signing in for real:
//   POS=http://localhost:8123 APP=http://localhost:8124 node test/desk-connected.cjs [folder for pictures]
// Needs three sample people (password test-password-123456, one shared sample code secret): see docs/qa/admin-app-front-end-20261226.md.
const { chromium } = require('playwright'), crypto = require('crypto');
const POS = process.env.POS, APP = process.env.APP, out = process.argv[2], SECRET = 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP';
if (!/^http:\/\/(localhost|127\.)/.test(POS || '')) throw new Error('Local test servers only.');
const code = () => { const bits = [...SECRET].map(x => 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567'.indexOf(x).toString(2).padStart(5, '0')).join(''), key = Buffer.from(bits.match(/.{8}/g).map(b => parseInt(b, 2))), n = Buffer.alloc(8); n.writeBigUInt64BE(BigInt(Math.floor(Date.now() / 30000))); const h = crypto.createHmac('sha1', key).update(n).digest(), o = h[19] & 15; return String((h.readUInt32BE(o) & 0x7fffffff) % 1e6).padStart(6, '0'); };
(async () => {
  const browser = await chromium.launch(); let bad = 0; const used = {}; const errors = [];
  const ok = (n, x) => { console.log((x ? 'ok   ' : 'FAIL ') + n); if (!x) bad++; };
  const open = async (email, size = { width: 390, height: 844 }) => {
    const p = await (await browser.newContext({ viewport: size, deviceScaleFactor: 2 })).newPage(); p.on('pageerror', e => errors.push(e.message));
    await p.goto(APP); await p.getByText('Welcome back').waitFor(); await p.getByText('Use a different POS address').click(); const f = p.locator('input'); await f.nth(0).fill(POS); await f.nth(1).fill(email); await f.nth(2).fill('test-password-123456'); await p.getByText('Continue').click();
    await p.getByText('Enter your code').waitFor(); if (used[email] === Math.floor(Date.now() / 30000)) await p.waitForTimeout(30500 - (Date.now() % 30000)); used[email] = Math.floor(Date.now() / 30000); await p.locator('input').first().fill(code()); // a code works once
    await p.getByText('Sign in', { exact: true }).last().click();
    p.sees = t => p.getByText(t).first().waitFor({ timeout: 15000 }).then(() => true, () => false); p.tap = t => p.getByText(t, { exact: true }).last().click({ timeout: 15000 }); p.tab = t => p.getByRole('tab', { name: t }).click(); p.pic = n => out && p.screenshot({ path: `${out}/${n}.png` });
    return p;
  };
  const p = await open('owner@parts.example.test');
  ok('the dashboard shop opens its own view', await p.sees('Hello, Sample')); ok('practice copy says so', await p.sees('Practice copy')); await p.pic('home');
  await p.tab(/^Orders/); ok('orders list', await p.sees('SAMPLE-2')); await p.pic('orders'); await p.getByText(/SAMPLE-2 ·/).first().click(); await p.sees('Start packing'); await p.pic('order'); await p.tap('Start packing');
  ok('order moved on', await p.sees('SAMPLE-2 is now processing'));
  await p.getByText(/SAMPLE-3 ·/).first().click(); await p.getByRole('button', { name: /Or change the status/ }).click(); await p.getByRole('radio', { name: 'Cancelled' }).click(); ok('cancelling asks first', await p.sees('Cancel this order?')); await p.tap('Yes, cancel it'); ok('order cancelled', await p.sees('SAMPLE-3 is now cancelled'));
  await p.tab(/^Approvals/); await p.getByText('Sample Lantern Phones').first().click(); await p.tap('Approve'); ok('approving needs a price list', await p.sees('Choose a price list first.')); await p.getByRole('button', { name: /^Price list/ }).click(); await p.getByRole('radio', { name: 'Sample trade' }).click(); await p.pic('approve'); await p.tap('Approve'); ok('shop approved', await p.sees('is approved, on Sample trade prices'));
  await p.tab(/New devices/); await p.getByText('Android phone').first().click(); await p.tap('Approve'); ok('device let in', await p.sees('can sign in on the new device'));
  await p.tab('Prices'); await p.getByRole('button', { name: /iPhone 15, OLED screen/ }).click(); await p.getByLabel('Your price £').fill('44.50'); await p.tap('Save'); ok('web price saved', await p.sees('£44.50 on Sample retail, Web'));
  await p.tab('App price'); await p.getByRole('button', { name: /iPhone 15, OLED screen/ }).click(); await p.getByLabel('Your price £').fill('41'); await p.tap('Save'); ok('app price asks first', await p.sees('Save £41.00 for the App?')); await p.pic('ask'); await p.tap('Yes, save it'); ok('app price saved', await p.sees('£41.00 on Sample retail, App')); await p.waitForTimeout(3400); await p.pic('prices');
  ok('the grid shows it', await p.getByRole('button', { name: 'iPhone 15, OLED screen: £41.00' }).isVisible()); await p.getByRole('tab', { name: 'Accessories' }).click(); ok('accessories', await p.sees('Sample clear case'));
  await p.tab('Menu'); await p.pic('menu'); await p.tap('Support tickets'); await p.getByText('Can I add to my order?').first().click(); await p.getByLabel('Your reply').fill('Yes, we will add them.'); await p.tap('Send reply'); ok('reply sent', await p.sees('Reply sent')); ok('reply shows', await p.sees('Yes, we will add them.')); await p.getByLabel('Close').last().click();
  await p.tab('Menu'); await p.tap('App customers'); await p.getByText('Sample Buyer').first().click(); await p.tap('Discount'); await p.getByLabel('How much').fill('5'); await p.tap('Save discount'); ok('discount saved', await p.sees('discount saved')); ok('discount shows', await p.sees('5% off'));
  for (const t of ['Products in your app', 'Accessories in your app', 'Your price lists', 'Website prices', 'Delivery types', 'Referral program', 'Brands', 'Device families', 'Models', 'Accessory categories', 'App pages', 'Banner in the app', 'Dashboard users', 'Dashboard roles', 'Push notifications']) { await p.tab('Menu'); await p.tap(t); await p.waitForTimeout(500); if (await p.getByText('Loading…').count() || await p.getByText('did not answer').count()) ok('page ' + t, false); }
  await p.tab('Home'); ok('price change on the first page', await p.sees('iPhone 15 OLED screen')); await p.reload(); await p.waitForTimeout(500);
  // Selling a tracked phone: no IMEI, a wrong IMEI, then the right one.
  const f = await open('owner@fix.example.test'); ok('another shop gets its regular app', await f.sees('Open repairs')); ok('and no dashboard', !(await f.getByText('Approvals').count())); await f.pic('regular');
  await f.tab('Sell'); await f.getByPlaceholder(/Item name/).fill('Phone X'); await f.tap('Find item'); await f.getByText('Sample Phone X').first().click(); await f.getByLabel('Cash handed over (£)').or(f.locator('input').last()).last().fill('10'); await f.tap('Take cash'); ok('asks for the IMEI', await f.sees('Enter the IMEI'));
  const imei = f.locator('input').nth(1); await imei.fill('350000000000009'); await f.tap('Take cash'); ok('a refused sale says so', await f.sees('Not sold.')); ok('and never says recorded', !(await f.getByText('Sale recorded').count())); await f.pic('refused');
  await imei.fill('350000000000001'); await f.tap('Take cash'); ok('the right IMEI is sold', await f.sees('Sale recorded on the till.')); await f.pic('sold');
  const t = await open('cashier@parts.example.test'); ok('counter staff get the everyday app', await t.sees('Low stock lines')); ok('without the dashboard', !(await t.getByText('Approvals').count()));
  const s = await open('owner@parts.example.test', { width: 844, height: 390 }).catch(e => { console.log(e.message.split('\n')[0]); return null; }); if (s) { await s.sees('Hello, Sample'); await s.tab('Prices'); ok('sideways: every model in a table', await s.sees('Galaxy') || await s.sees('iPhone 13')); await s.waitForTimeout(400); await s.pic('sideways'); }
  console.log(bad + ' failed, ' + errors.length + ' page errors', errors.slice(0, 3)); await browser.close(); process.exit(bad || errors.length ? 1 : 0);
})();
