// The phone trader's view against a running POS with made-up records: opens every screen, then does every job for real.
//   DIR=<web export folder> POS=<port of a local test POS> TOKEN=<a sign-in made for its sample owner> node test/trade-connected.cjs [folder for pictures]
// The POS needs RA_MOBILE_STAFF_API_ENABLED, RA_MOBILE_FULL_APP, RA_MOBILE_APP_PAGES_SHOPS, RA_PHONE_TRADE_SHOPS, RA_MOBILE_TRADE_SHOPS and RA_FINANCIAL_ACTIONS_ENABLED,
// twelve sample phones (350000010000012 and on: eight Apple iPhone 13 128GB, four Samsung Galaxy S23, 250 pounds) and one open till with 50 pounds in it.
const { chromium } = require('playwright'), http = require('http'), fs = require('fs'), path = require('path'), { DIR, POS, TOKEN } = process.env, PORT = +(process.env.PORT || 8142), OUT = process.argv[2];
// The web export and the POS on one address, with a ready made sign-in for the test phone.
const T = { '.js': 'text/javascript', '.html': 'text/html', '.ico': 'image/x-icon', '.json': 'application/json', '.ttf': 'font/ttf', '.png': 'image/png' };
http.createServer((q, r) => {
  const p = q.url.split('?')[0], j = o => { r.writeHead(200, { 'Content-Type': 'application/json' }); r.end(JSON.stringify(o)); };
  if (p.endsWith('/auth/login')) return j({ challenge_token: 'x', mfa_required: true });
  if (p.endsWith('/auth/mfa')) { const token = TOKEN; return http.get({ port: POS, path: '/api/v1/staff/context', headers: { Authorization: 'Bearer ' + token, Accept: 'application/json' } }, a => { let b = ''; a.on('data', d => b += d).on('end', () => j({ token, ...JSON.parse(b) })); }); }
  if (/^\/(api|pos|login)/.test(p)) return q.pipe(http.request({ port: POS, method: q.method, path: q.url, headers: { ...q.headers, host: '127.0.0.1:' + POS } }, a => { r.writeHead(a.statusCode, a.headers); a.pipe(r); }).on('error', () => r.writeHead(502).end()));
  const f = path.join(DIR, p === '/' ? 'index.html' : p); fs.readFile(f, (e, b) => { if (e) { r.writeHead(404); return r.end(); } r.writeHead(200, { 'Content-Type': T[path.extname(f)] || 'application/octet-stream' }); r.end(b); });
}).listen(PORT);
const run = async fn => {
  const b = await chromium.launch(), errors = []; let bad = 0;
  const p = await (await b.newContext({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 1 })).newPage();
  p.on('pageerror', e => errors.push('PAGE ' + e.message)); p.on('console', m => { if (m.type() === 'error' && !/favicon|Failed to load/.test(m.text())) errors.push(m.text().slice(0, 300)); }); p.on('response', async r => { if (r.status() >= 400 && /api/.test(r.url())) errors.push(r.status() + ' ' + r.request().method() + ' ' + r.url().split('/staff')[1] + ' ' + (await r.text().catch(() => '')).slice(0, 300) + ' SENT ' + (r.request().postData() || '').slice(0, 600)); });
  const ok = (n, x) => { console.log((x ? 'ok   ' : 'FAIL ') + n); if (!x) bad++; };
  p.sees = (t, ms = 9000) => p.getByText(t).first().waitFor({ timeout: ms }).then(() => true, () => false);
  p.btn = (n, i = 'last') => p.getByRole('button', { name: n, exact: typeof n === 'string' })[i]().click({ timeout: 9000 });
  p.tab = n => p.getByRole('tab', { name: n, exact: true }).last().click({ timeout: 9000 }); p.box = (l, v) => p.getByLabel(l, { exact: true }).last().fill(String(v), { timeout: 9000 }); p.chip = n => p.getByRole('radio', { name: n, exact: true }).last().click({ timeout: 9000 });
  p.pic = async n => OUT && p.screenshot({ path: OUT + '/' + n + '.png' });
  p.scan = async (button, text, end) => { await p.btn(button); await p.getByLabel('Paste IMEIs').fill(text); await p.btn(end ? 'Put them on the list' : 'Use this number'); if (end) await p.btn(end); };
  await p.goto('http://127.0.0.1:' + PORT); await p.getByText('Welcome back').waitFor(); const c = p.getByText('Use a different POS address'); if (await c.count()) await c.click();
  const f = p.locator('input'); await f.nth(0).fill('http://127.0.0.1:' + PORT); await f.nth(1).fill('a@b.test'); await f.nth(2).fill('test-password-1'); await p.getByText('Continue').click(); await p.getByText('Enter your code').waitFor(); await p.locator('input').first().fill('123456'); await p.getByText('Sign in', { exact: true }).last().click();
  const w = p.getByText(/^(High Street|Main)$/); if (await w.first().waitFor({ timeout: 6000 }).then(() => 1, () => 0) && await p.getByText('Where are you working?').count()) await w.first().click();
  try { await fn(p, ok, errors); } catch (e) { bad++; console.log('STOP ' + e.message.split('\n').slice(0, 3).join(' | ')); await p.pic('stop'); }
  console.log(bad + ' failed;', errors.length, 'errors', [...new Set(errors)].slice(0, 12)); await b.close(); process.exit(bad || errors.length ? 1 : 0);
};
const I = ["350000010000012","350000010000020","350000010000038","350000010000046","350000010000053","350000010000061","350000010000079","350000010000087","350000010000095","350000010000103"];
const luhn = n => { const b = '35000002' + String(n).padStart(6, '0'); let t = 0; [...b].forEach((c, i) => { const x = +c * (i % 2 ? 2 : 1); t += x > 9 ? x - 9 : x; }); return b + (10 - t % 10) % 10; }, R = Math.floor(Math.random() * 90000), N = i => luhn(R * 10 + i);
run(async (p, ok) => {
  // Every screen opens.
  ok('home', await p.sees('Quick links')); ok('home figures', await p.sees('Top sellers')); await p.waitForTimeout(500); await p.pic('home'); 
  ok('no Eva', !(await p.getByText(/Eva/).count()));
  await p.btn('Alerts'); await p.waitForTimeout(700); await p.pic('alerts'); await p.btn('Close');
  await p.tab('Stock'); ok('stock', await p.sees(/iPhone 13/)); await p.pic('stock'); await p.getByText('Apple iPhone 13 128GB').first().click(); ok('kind', await p.sees('350000010000012')); await p.pic('kind'); await p.getByText('350000010000012').click(); ok('phone', await p.sees('What happened to it')); await p.pic('phone');
  await p.tab('Sell'); ok('sell', await p.sees('Scan phones')); await p.pic('sell'); await p.tab('Accounts'); ok('accounts', await p.sees('They owe you')); await p.pic('accounts');
  await p.tab('Menu'); ok('menu', await p.sees('Prices and costs')); await p.btn('Accounts'); await p.pic('menu');
  const menu = p.getByLabel('Search the menu');
  for (const [w, n, see] of [['open deliveries', 'Open deliveries', 'New delivery'], ['add a delivery', 'Add a delivery', 'Check these'], ['move, with', 'Move, with cost or info', 'Move to'], ['drafts', null], ['draft sales', 'Draft sales', /draft|item/i], ['sales list', 'Sales list', 'New sale'], ['book in', 'Book in', 'Device 1'], ['repairs pending', 'Repairs pending', 'Waiting'], ['they owe you', 'They owe you', 'Customers owe you'], ['end of day', 'End of day', 'What the shop took'], ['receive', 'Receive a payment', 'Save payment'], ['invoice wording', 'Invoice wording', 'opens here on the phone']]) {
    if (!n) continue; await p.tab('Menu'); await menu.fill(w); await p.btn(n === 'Book in' || n === 'End of day' ? n : new RegExp('^' + n)); ok(n, await p.sees(see)); await p.waitForTimeout(250); await p.pic('m-' + n.replace(/\W/g, '')); }
  await p.tab('Home'); await p.btn('Trade-in'); ok('trade-in', await p.sees('Declaration and payment')); await p.pic('tradein'); await p.tab('Home'); await p.btn('Bulk return'); ok('return', await p.sees('A few words about why')); await p.pic('return');
  // Every job saves.
  const W = 'Trader ' + R;
  // Bulk sale: new account, scan, a price per model, a percentage off, on account.
  await p.tab('Sell'); await p.sees('Scan phones'); await p.btn('New'); await p.box('Name', W); await p.box('Phone', '07700900111'); await p.btn('Save account'); ok('new account chosen', await p.sees(W));
  await p.scan('Scan phones', [I[0], I[0], I[2], I[8], N(1)].join('\n'), 'Add 4 phones'); ok('phones on the list', await p.sees('One price per model')); ok('unknown phone offered', await p.sees('Not in stock yet')); await p.pic('j-sale');
  await p.getByRole('button', { name: 'Leave out ' + N(1) }).click().catch(() => {});
  await p.box('Price for every Apple iPhone 13 128GB A', '240'); ok('total follows', await p.sees('£730.00')); ok('draft kept', await p.sees('Draft kept'));
  await p.btn('Confirm amount'); await p.sees('Take the money'); await p.box('Discount', '10'); await p.chip('%'); ok('percent off', await p.sees('£657.00')); await p.chip('Split'); await p.box('Cash £', '100'); await p.box('Card £', '57'); ok('rest on account', await p.sees('£500.00')); await p.pic('j-pay'); await p.btn('Create sale');
  ok('sale saved', await p.sees('Sale saved')); ok('right total', await p.sees('£657.00')); await p.waitForTimeout(500); await p.pic('j-done');
  await p.btn('Receipt'); ok('receipt opens the POS page', await p.sees(/POS page \/pos\/sales\/\d+ opens/)); await p.btn('Back'); await p.sees('Start another sale');
  await p.btn('Email'); await p.box('Email to', 'buyer@example.test'); await p.chip('Both'); await p.pic('j-email'); await p.btn('Send email'); ok('invoice emailed', await p.sees('Invoice emailed to buyer@example.test.')); await p.waitForTimeout(400);
  await p.btn('A4 invoice'); ok('invoice opens the POS page', await p.sees(/POS page \/pos\/accounts\/sales\/\d+\/pdf/)); await p.btn('Back'); await p.sees('Start another sale'); await p.btn('Start another sale'); ok('empty again', await p.sees('Nothing scanned yet'));
  // A half finished sale survives other pages, and the draft opens again.
  await p.scan('Scan phones', I[1], 'Add 1 phone'); await p.sees('One price per model'); await p.tab('Home'); await p.sees('Quick links'); await p.waitForTimeout(600); await p.tab('Sell'); ok('half a sale is kept', await p.sees('One price per model')); await p.btn('Start again'); await p.btn('Start again'); ok('cleared', await p.sees('Nothing scanned yet'));
  await p.tab('Menu'); await p.getByLabel('Search the menu').fill('draft sales'); await p.btn(/^Draft sales/); ok('draft listed', await p.sees('Walk-in')); await p.getByRole('button', { name: /^Walk-in/ }).first().click(); ok('draft opens', await p.sees('One price per model'));
  await p.btn('Confirm amount'); await p.sees('Take the money'); await p.box('Cash given (leave empty for the exact amount)', '300'); ok('change shown', await p.sees('Change')); await p.btn('Create sale'); ok('draft sold', await p.sees('Sale saved'));
  // Payment on the account.
  await p.tab('Accounts'); await p.box('Name or phone', W); await p.btn('Find'); await p.getByRole('button', { name: new RegExp('^' + W) }).first().click(); ok('ledger owes 500', await p.sees('£500.00')); await p.pic('j-ledger'); await p.btn('Receive'); ok('balance shown', await p.sees('They owe you £500.00')); await p.box('Amount £', '200'); ok('after this', await p.sees('They owe you £300.00')); await p.btn('Save payment'); ok('payment landed', await p.sees('Statement') && await p.sees('£300.00'));
  // Return one phone.
  await p.tab('Home'); await p.btn('Bulk return'); await p.scan('Scan phones', I[0] + ' ' + I[5], 'Add 2 phones'); await p.chip('QC'); await p.chip('Keep it on their account'); await p.box('A few words about why', 'Battery fault'); await p.btn('Check these'); ok('one can, one cannot', await p.sees("Can't be returned") && await p.sees('Return 1 phone')); await p.pic('j-return'); await p.btn('Return 1 phone'); ok('returned', await p.sees('1 phone returned.'));
  // Move and a cost.
  await p.tab('Stock'); await p.btn('Excel'); ok('Excel opens the POS page', await p.sees(/POS page \/pos\/phones(\?place=\w+)? opens/)); await p.btn('Back'); await p.sees('Move phones'); await p.btn('Move phones'); await p.scan('Scan phones', I[0], 'Add 1 phone'); await p.chip('Stock'); await p.chip('Passed'); await p.box('Extra cost each £', '15'); await p.box('What for', 'Battery'); await p.btn('Save'); ok('moved', await p.sees('1 phone moved to Stock'));
  await p.btn('Find a phone'); await p.getByPlaceholder('IMEI, serial number or model').fill(I[0]); await p.btn('Find'); ok('history has the cost', await p.sees('Extra costs')); await p.btn('Edit'); await p.box('Sale price £', '260'); await p.btn('Save'); ok('price changed', await p.sees('£260.00')); await p.pic('j-phone');
  // Delivery.
  await p.tab('Menu'); await p.getByLabel('Search the menu').fill('add a delivery'); await p.btn(/^Add a delivery/); await p.sees('Check these'); await p.box('New supplier', 'Lantern ' + R); await p.box('Phones expected', '3'); await p.chip('Unprocessed'); await p.scan('Scan phones', [N(1), N(2)].join('\n'), 'Add 2 phones'); await p.getByLabel('IMEIs, one on each line').fill([N(1), N(2), '123'].join('\n')); await p.box('Make', 'Apple'); await p.box('Model', 'iPhone 14'); await p.box('Bought for, each £', '300'); await p.box('Sale price, each £', '380'); await p.btn('Check these');
  ok('red row named', await p.sees('Leave out the red rows and save 2')); await p.pic('j-check'); await p.btn('Leave out the red rows and save 2'); ok('delivery opens', await p.sees('2 of 3 phones in')); await p.pic('j-delivery'); await p.btn('Finish'); await p.btn('Finish delivery'); ok('finished', await p.sees('Delivery finished.'));
  // Trade-in, paid in cash.
  await p.tab('Home'); await p.btn('Trade-in'); await p.box('Name', 'Dan ' + R); await p.box('IMEI or serial', '123456789012345'); await p.box('Make', 'Apple'); await p.box('Model', 'iPhone 12'); await p.box('You give £', '95'); await p.box('You will sell it for £', '149'); await p.btn('Add'); ok('wrong IMEI refused', await p.sees('That is not a phone IMEI'));
  await p.box('IMEI or serial', N(3)); await p.btn('Add'); ok('owed shown', await p.sees('You owe them £95.00')); await p.btn('Confirm'); ok('needs the ID tick', await p.sees("Tick that you checked the seller's ID.")); await p.getByRole('checkbox').first().click(); await p.pic('j-tradein'); await p.btn('Confirm'); ok('trade-in saved', await p.sees('£95.00 written down as paid to them'));
  // Repair: book, then hand over.
  await p.tab('Home'); await p.btn('New repair'); await p.box('Name', 'Kofi ' + R); await p.box('Phone', '07700900188'); await p.box('Make', 'Apple'); await p.box('Model', 'iPhone 11'); await p.box('Fault', 'Screen'); await p.box('Price £', '65'); await p.btn('Ready by: Choose'); await p.sees('Mo'); await p.pic('j-cal'); await p.btn('31 Dec 2026'); await p.btn('Book in'); ok('booked', await p.sees('Booked in.')); await p.pic('j-booking');
  await p.getByRole('button', { name: /iPhone 11/ }).first().click(); ok('ticket opens', await p.sees('Change status')); await p.pic('j-ticket'); await p.btn('Back'); await p.btn('Hand over'); ok('on the hand over list', await p.sees('Paid already')); await p.chip('Repaired'); await p.btn('Hand over'); await p.sees('Who is collecting'); await p.getByRole('checkbox').first().click(); await p.chip('Card'); await p.pic('j-hand'); await p.btn('Hand over'); ok('handed over', await p.sees(/handed over to Kofi/));
  // End of day.
  await p.tab('Menu'); await p.getByLabel('Search the menu').fill('end of day'); await p.btn(/^End of day/); { ok('coins shown', await p.sees('Count the drawer')); await p.box('£20', '3'); await p.box('Envelope £', '40'); ok('float left', await p.sees('£20.00')); await p.pic('j-day'); await p.btn('Save and close the till'); await p.sees('Close the till with £60.00 counted?'); await p.btn('Close the till'); ok('till closed', await p.sees('Till closed.')); }
});
