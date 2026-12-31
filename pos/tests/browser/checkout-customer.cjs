// Find or add a customer during a sale, in real Chromium against a local server (see checkout-customer-server.php).
//   node tests/browser/checkout-customer.cjs [shots-dir]                 everything, a few minutes
//   PART=1 (to 6) node tests/browser/checkout-customer.cjs [shots-dir]   one part; the parts can run side by side
const {chromium} = require('playwright');
const assert = require('node:assert/strict'), fs = require('node:fs'), path = require('node:path'), {execFileSync, spawn} = require('node:child_process');
const pos = path.join(__dirname, '../..'), server = path.join(__dirname, 'checkout-customer-server.php'), shots = process.argv[2];
const tmp = fs.mkdtempSync(path.join(require('node:os').tmpdir(), 'till-customer-')), db = tmp+'/db.sqlite'; fs.writeFileSync(db, '');
const env = {...process.env, APP_ENV: 'local', APP_DEBUG: 'true', DB_CONNECTION: 'sqlite', DB_DATABASE: db, SESSION_DRIVER: 'file', CACHE_STORE: 'file', QUEUE_CONNECTION: 'sync', MAIL_MAILER: 'log', RA_MFA_ENFORCE: 'false',
  RA_TRADE_CREDIT: 'true', RA_CHECKOUT_CUSTOMERS_SHOPS: '190', RA_STARTER_MENUS: 'true', RA_REPAIR_LAYOUTS_SHOPS: 'all', RA_FINANCIAL_ACTIONS_ENABLED: 'true', RA_MARKETING_OPTIN: 'true', PHP_CLI_SERVER_WORKERS: '4'};
const PART = Number(process.env.PART || 0), part = k => !PART || PART === k;
const port = Number(process.env.PORT || 8793 + PART), php = (...a) => execFileSync('php', a, {cwd: pos, env, encoding: 'utf8'}), tool = (...a) => php(server, ...a), last = () => JSON.parse(tool('last'));
const SIZES = {phone: {width: 390, height: 844}, tablet: {width: 820, height: 1180}, computer: {width: 1366, height: 800}};
const start = extra => new Promise((ok, no) => { const p = spawn('php', ['-S', '127.0.0.1:'+port, '-t', 'public', server], {cwd: pos, env: {...env, ...extra}, stdio: ['ignore', 'ignore', 'pipe'], detached: true});
  p.stderr.on('data', d => /started/.test(d) && ok(p)); p.on('exit', c => no(Error('server stopped '+c))); });
const stop = p => { p.removeAllListeners('exit'); try { process.kill(-p.pid); } catch (_) {} };

let srv;
(async () => {
  php('artisan', 'migrate', '--force'); assert.equal(tool('seed'), 'Seeded.');
  srv = await start(); let n = 0; const browser = await chromium.launch(), base = 'http://127.0.0.1:'+port;
  const login = await browser.newPage(); await login.goto(base+'/login'); await login.fill('#email', 'owner@example.test'); await login.fill('#password', 'browser-samples');
  await Promise.all([login.waitForURL(/\/pos/), login.click('button[type=submit]')]); const state = await login.context().storageState(); await login.close();

  const open = async (size, url = '/pos/checkout?branch=290') => {
    const ctx = await browser.newContext({viewport: SIZES[size], isMobile: size !== 'computer', hasTouch: size !== 'computer', deviceScaleFactor: 2, storageState: state}), page = await ctx.newPage();
    page.setDefaultTimeout(8000); page.errors = []; page.on('pageerror', e => page.errors.push(e.message)); page.on('dialog', d => d.accept());
    await page.route(u => u.hostname !== '127.0.0.1', r => r.abort());
    await page.goto(base+url); page.size = size; return page;
  };
  const done = async page => { assert.deepEqual(page.errors, []); await page.context().close(); };
  const shot = async (page, name) => { if (shots) await page.screenshot({path: path.join(shots, name+'-'+page.size+'.png'), animations: 'disabled'}); };
  const fits = async page => assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), 'no sideways scroll');
  const chosen = page => page.locator('#ra-checkout-customer option:checked').innerText();
  const put = async (page, name) => { await page.evaluate(n => { const t = window.raCheckoutTiles.list().find(t => t.text.startsWith(n)); window.raCheckoutTiles.add({...t, name: n}); }, name); };
  const total = (page, t) => page.waitForFunction(t => document.getElementById('ra-cart-total').textContent === t && !document.getElementById('ra-cart-total').dataset.checking, t);
  const pay = async (page, method) => page.evaluate(m => { document.getElementById('ck-go')?.offsetParent && document.getElementById('ck-go').click(); const s = document.getElementById('ra-method'); s.value = m; s.dispatchEvent(new Event('change', {bubbles: true})); }, method);
  const finish = async page => { await Promise.all([page.waitForURL(/\/pos\/sales\/\d+/), page.click('#ra-complete-sale')]); };
  const add = async (page, name, phone = '', email = '') => { await page.click('[data-cust=new]'); await page.fill('#rc-name', name); await page.fill('#rc-phone', phone); await page.fill('#rc-email', email); await page.click('#rc-save'); };
  const find = async (page, q) => { await page.click('[data-cust=find]'); await page.fill('#rc-q', q); };
  const buttons = async page => { // Both buttons are on screen, big enough to tap, and not under anything.
    for (const b of ['find', 'new']) { const l = page.locator(`[data-cust=${b}]`); await l.scrollIntoViewIfNeeded(); const r = await l.boundingBox(); assert.ok(r && r.height >= 43.5 && r.x >= 0 && r.x + r.width <= page.viewportSize().width + 1, b+' button '+JSON.stringify(r)); await l.click({trial: true}); }
  };

  /** Everything typed before the new customer is still there afterwards. */
  const showing = async (page, layout) => assert.equal(await page.locator('#ra-sale-form.ck2').count(), ['standard', 'earlier'].includes(layout) ? 0 : 1, layout+' is showing');
  const journey = async (size, layout) => {
    let page = await open(size); await showing(page, layout); const who = `New ${layout} ${size}`, phone = `07700 95${String(++n).padStart(4, '0')}`;
    assert.equal(await chosen(page), 'Walk-in customer'); assert.equal(await page.locator('#ra-checkout-customer').inputValue(), ''); await buttons(page); await fits(page);
    await put(page, 'Clear case'); await put(page, 'Fast plug'); await total(page, '£32.00'); await pay(page, 'split_recorded');
    await page.fill('.ra-tender-amount', '10.00'); await page.evaluate(() => { document.getElementById('ra-draft-label').value = 'Kept words'; document.querySelector('[name=marketing_opt_in]').checked = true; });
    const before = await page.evaluate(() => [...new FormData(document.getElementById('ra-sale-form'))].filter(([k]) => k !== 'customer_id'));
    await shot(page, layout+'-field');
    await page.click('[data-cust=new]'); assert.equal(await page.evaluate(() => document.activeElement.id), 'rc-name'); await shot(page, layout+'-new'); await fits(page);
    await page.click('#rc-save'); assert.match(await page.innerText('#rc-err'), /Enter the customer/);
    // A known phone number offers that customer, however it is spaced, and nothing is saved.
    await page.fill('#rc-name', who); await page.fill('#rc-phone', '07700-900222'); await page.click('#rc-save'); await page.locator('#rc-match-list button').waitFor(); assert.match(await page.innerText('#rc-match-list'), /Sam Sample[\s\S]*Same phone/); await shot(page, layout+'-match');
    await page.fill('#rc-phone', phone); assert.equal(await page.locator('#rc-matches').isVisible(), false); await page.fill('#rc-email', `n${n}@example.test`);
    await page.locator('#rc-save').dblclick(); await page.locator('#ra-cust').waitFor({state: 'hidden'});
    assert.equal(await chosen(page), `${who} — ${phone}`); assert.equal(await page.evaluate(() => document.activeElement.dataset.cust), 'new', 'back to the button');
    assert.deepEqual(await page.evaluate(() => [...new FormData(document.getElementById('ra-sale-form'))].filter(([k]) => k !== 'customer_id')), before, 'nothing typed was lost');
    assert.equal(new URL(page.url()).pathname, '/pos/checkout'); await shot(page, layout+'-chosen');
    // Balance due, owed by the new customer.
    await page.evaluate(() => { const b = document.getElementById('ra-allow-balance'); b.checked = true; b.dispatchEvent(new Event('change', {bubbles: true})); }); await finish(page);
    const s = last(); assert.deepEqual([s.customer, s.total, s.method, s.branch], [who, 3200, 'split_recorded', 290]); assert.equal(s.optin.marketing_email, 'granted', JSON.stringify(s)); await done(page); return s.customers;
  };

  if (part(1)) { const count = await journey('computer', 'standard'); assert.equal(count, 423, 'a double click saves one customer');
  await journey('phone', 'standard'); await journey('tablet', 'standard'); }

  // Search, price lists and a sale on account.
  if (part(1)) for (const size of ['computer', 'phone']) {
    const page = await open(size); await put(page, 'Fast plug'); await total(page, '£20.00');
    await find(page, '07700900111'); await page.locator('#rc-results button').filter({hasText: 'Tess Trade'}).waitFor(); await shot(page, 'search'); await page.press('#rc-q', 'Enter');
    await page.locator('#ra-cust').waitFor({state: 'hidden'}); assert.match(await chosen(page), /^Tess Trade/); await total(page, '£10.00');
    await add(page, 'Retail '+size, '', `retail-${size}@example.test`); await page.locator('#ra-cust').waitFor({state: 'hidden'}); await total(page, '£20.00');
    await find(page, 'tess'); await page.locator('#rc-results button').first().click(); await total(page, '£10.00'); await pay(page, 'on_account'); await finish(page);
    assert.deepEqual([last().customer, last().total, last().account], ['Tess Trade', 1000, 1000]); await done(page);
  }

  if (part(2)) { // Past the first 400, no result becomes a new customer, a lost connection is retried once, and a saved cart keeps the choice.
    const page = await open('phone'); await put(page, 'USB-C'); await find(page, 'Bulk 420'); await page.locator('#rc-results button').click(); assert.match(await chosen(page), /^Bulk 420/);
    await find(page, 'Zelda New'); await page.getByText('No customer found.').waitFor(); await page.click('#rc-to-new'); assert.equal(await page.inputValue('#rc-name'), 'Zelda New');
    const keys = []; let drop = true;
    await page.route('**/pos/checkout/customers', async r => { keys.push(r.request().postDataJSON().customer_request_key); if (!drop) return r.continue(); drop = false; await r.fetch(); return r.abort(); });
    await page.click('#rc-save'); await page.getByText('No connection. Try again.').waitFor(); await page.click('#rc-save'); await page.locator('#ra-cust').waitFor({state: 'hidden'});
    assert.equal(keys[0], keys[1]); assert.match(await chosen(page), /^Zelda New/);
    await page.evaluate(() => { for (let d = document.getElementById('ra-save-draft').closest('details'); d; d = d.parentElement.closest('details')) d.open = true; });
    await Promise.all([page.waitForNavigation(), page.click('#ra-save-draft')]);
    await page.goto(base+await page.evaluate(() => new URL([...document.querySelectorAll('a[href*="draft="]')][0].href).pathname+new URL([...document.querySelectorAll('a[href*="draft="]')][0].href).search));
    assert.match(await chosen(page), /^Zelda New/); await total(page, '£8.00'); await done(page);
  }

  if (part(2)) { // While the terminal waits for a card, adding a customer neither stops it nor sends it again. Then the shop's own till dialog still opens.
    const page = await open('computer'); let sent = 0, status = 'pending';
    await page.route('**/pos/terminal-payments', r => { sent++; return r.fulfill({json: {id: 7, provider: 'dojo', status: 'pending'}}); }); await page.route('**/pos/terminal-payments/7', r => r.fulfill({json: {id: 7, status}}));
    await put(page, 'Clear case'); await total(page, '£12.00'); await pay(page, 'card_recorded'); await page.click('#ra-terminal-send'); await page.getByText('Waiting for the customer').waitFor();
    await add(page, 'Terminal Person', '07700 960001'); await page.locator('#ra-cust').waitFor({state: 'hidden'}); status = 'successful'; await page.getByText('Card approved. Complete the sale now.').waitFor();
    assert.equal(sent, 1); assert.equal(await page.inputValue('#ra-terminal-payment'), '7'); assert.equal(await page.inputValue('#ra-method'), 'card_recorded'); await total(page, '£12.00');
    await page.locator('[data-tx=quick]').first().click(); assert.equal(await page.locator('#tx').evaluate(d => d.open), true); await page.keyboard.press('Escape'); await done(page);
  }

  // "More" opens notes, address and how they heard about the shop. Not opening it is as quick as before.
  if (part(6)) for (const [i, size] of ['phone', 'tablet', 'computer'].entries()) {
    const page = await open(size), more = page.locator('#rc-more-btn'), box = page.locator('#rc-more'), text = ['Prefers a call\nafter 5', '1 Sample Street\nSampletown']; await put(page, 'Clear case'); await total(page, '£12.00');
    await page.click('[data-cust=new]'); assert.equal(await box.isVisible(), false); assert.equal(await more.innerText(), 'More'); await shot(page, 'more-closed');
    await page.fill('#rc-name', 'More '+size); await page.fill('#rc-phone', '07700 900222'); await more.click(); assert.equal(await page.evaluate(() => document.activeElement.id), 'rc-notes'); assert.equal(await more.getAttribute('aria-expanded'), 'true');
    await page.fill('#rc-notes', text[0]); await page.fill('#rc-address', text[1]); await page.selectOption('#rc-source', {index: 1}); const source = await page.inputValue('#rc-source'); await fits(page); await shot(page, 'more-open');
    for (const id of ['#rc-notes', '#rc-source', '#rc-save']) { await page.locator(id).scrollIntoViewIfNeeded(); const r = await page.locator(id).boundingBox(), d = await page.locator('#ra-cust').boundingBox(); assert.ok(r.height >= 43.5 && r.x >= d.x && r.x + r.width <= d.x + d.width && r.y + r.height <= SIZES[size].height + 1, id+' in reach'); }
    // Closing More, or a customer already on file, loses nothing that was typed.
    await more.click(); assert.equal(await box.isVisible(), false); await more.click(); assert.equal(await page.inputValue('#rc-notes'), text[0]);
    await page.click('#rc-save'); await page.locator('#rc-match-list button').waitFor(); assert.equal(await page.locator('#rc-lost').isVisible(), true); assert.equal(await page.inputValue('#rc-address'), text[1]);
    await page.fill('#rc-phone', '07700 97000'+i); await page.click('#rc-save'); await page.locator('#ra-cust').waitFor({state: 'hidden'}); assert.match(await chosen(page), new RegExp('^More '+size)); await total(page, '£12.00');
    // The next customer starts empty and closed.
    await page.click('[data-cust=new]'); assert.equal(await box.isVisible(), false); assert.equal(await page.inputValue('#rc-notes')+await page.inputValue('#rc-address')+await page.inputValue('#rc-source'), ''); await page.locator('#rc-new [data-rc-close]').click();
    await pay(page, 'card_recorded'); await finish(page); assert.deepEqual([last().customer, last().total, last().more], ['More '+size, 1200, [...text, source]]); n++; await done(page);
  }

  // Exchanges: a walk-in one may add a customer; one with an original customer is locked to them.
  if (part(2)) { let page = await open('computer'); await put(page, 'Clear case'); await pay(page, 'card_recorded'); await finish(page); assert.equal(last().customer, null); await done(page);
    const ret = tool('return'); page = await open('phone', '/pos/checkout?original_return_id='+ret); assert.equal(await chosen(page), 'Walk-in customer'); await buttons(page); await fits(page);
    await page.selectOption('.ra-product', {label: await page.locator('.ra-product option').nth(1).innerText()}); await add(page, 'Exchange Person', '07700 960002'); await page.locator('#ra-cust').waitFor({state: 'hidden'}); await shot(page, 'exchange');
    await page.selectOption('#ra-method', 'card_recorded'); await Promise.all([page.waitForNavigation(), page.click('#ra-complete-sale')]); assert.equal(last().customer, 'Exchange Person'); await done(page);
    const locked = tool('return'); page = await open('computer', '/pos/checkout?original_return_id='+locked); assert.match(await chosen(page), /^Exchange Person/); assert.equal(await page.locator('[data-cust]').count(), 0); await done(page); }

  // The chosen layouts: buttons in reach at each size, and one whole sale on a few that place the customer differently.
  const layouts = Object.keys(JSON.parse(php('-r', 'function env($k,$d=null){return $d;} echo json_encode((require "config/ra_layouts2.php")["list"]);')));
  for (const [i, key] of layouts.entries()) if (part(3 + i % 2)) { tool('layout', key); for (const size of ['computer', 'phone']) { const page = await open(size); await showing(page, key); assert.equal(await chosen(page), 'Walk-in customer', key); try { await buttons(page); await fits(page); } catch (e) { await shot(page, 'FAILED-'+key); throw Error(key+' '+size+': '+e.message); } await done(page); } }
  if (part(5)) for (const [key, sizes] of [['till', ['computer', 'phone', 'tablet']], ['corner-shelf', ['computer']], ['job-order', ['computer', 'phone']], ['smooth-handset', ['computer']]]) { tool('layout', key); for (const s of sizes) await journey(s, key); }
  tool('layout', 'none');

  // The earlier layout is still there behind RA_SIMPLE_CHECKOUT.
  if (part(5)) { stop(srv); srv = await start({RA_SIMPLE_CHECKOUT: 'false'}); for (const s of ['computer', 'phone', 'tablet']) await journey(s, 'earlier'); }
  console.log(`Checkout customer${PART ? ', part '+PART : ''}: all checks passed (${n} whole sales).`);
  await browser.close(); fs.rmSync(tmp, {recursive: true}); process.exit(0);
})().catch(e => { console.error(e); process.exit(1); });
process.on('exit', () => srv && stop(srv));
