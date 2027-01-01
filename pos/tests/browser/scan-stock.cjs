// Stock In and Stock Out by IMEI scan, in real Chromium with a pretend camera: a box with a shop barcode and two IMEIs, a wrong
// barcode, a refused camera, and a computer where a handheld scanner types the digits and presses Enter.
// Made-up shop of checkout-customer-server.php.   node tests/browser/scan-stock.cjs [shots-dir]
const {chromium} = require('playwright');
const assert = require('node:assert/strict'), fs = require('node:fs'), path = require('node:path'), {execFileSync, spawn} = require('node:child_process');
const pos = path.join(__dirname, '../..'), server = path.join(__dirname, 'checkout-customer-server.php'), shots = process.argv[2], port = Number(process.env.PORT || 8798), base = 'http://127.0.0.1:'+port;
const tmp = fs.mkdtempSync(path.join(require('node:os').tmpdir(), 'scan-stock-')); fs.writeFileSync(tmp+'/db.sqlite', '');
const env = {...process.env, APP_ENV: 'local', DB_CONNECTION: 'sqlite', DB_DATABASE: tmp+'/db.sqlite', SESSION_DRIVER: 'file', CACHE_STORE: 'file', QUEUE_CONNECTION: 'sync', MAIL_MAILER: 'log', RA_MFA_ENFORCE: 'false', RA_SCAN_STOCK_SHOPS: '190', PHP_CLI_SERVER_WORKERS: '4', RA_CAMERA_SCAN: 'true', RA_STOCK_WIZARD_ENABLED: 'true', RA_STARTER_MENUS: 'true'};
const artisan = (...a) => execFileSync('php', [server, ...a], {cwd: pos, env, encoding: 'utf8'});
const imei = n => { const b = '35000000' + String(n).padStart(6, '0'); let t = 0; [...b].forEach((c, i) => { const x = +c * (i % 2 ? 2 : 1); t += x > 9 ? x - 9 : x; }); return b + (10 - t % 10) % 10; };

// Barcodes as printed on phone boxes (same makers as add-stock-camera.cjs), one under the other in the picture.
const W = ('212222 222122 222221 121223 121322 131222 122213 122312 132212 221213 221312 231212 112232 122132 122231 113222 123122 123221 223211 221132 221231 213212 223112 312131 311222 321122 321221 312212 322112 322211 212123 212321 232121 111323 131123 131321 112313 132113 132311 211313 231113 231311 112133 112331 132131 113123 113321 133121 313121 211331 231131 213113 213311 213131 311123 311321 331121 312113 312311 332111 314111 221411 431111 111224 111422 121124 121421 141122 141221 112214 112412 122114 122411 142112 142211 241211 221114 413111 241112 134111 111242 121142 121241 114212 124112 124211 411212 421112 421211 212141 214121 412121 111143 111341 131141 114113 114311 411113 411311 113141 114131 311141 411131 211412 211214 211232').split(' ');
const code128 = s => { const v = [105]; let i = 0; for (; i + 1 < s.length; i += 2) v.push(+s.slice(i, i + 2)); if (i < s.length) v.push(100, s.charCodeAt(i) - 32); v.push(v.reduce((t, x, n) => t + x * (n || 1), 0) % 103);
  return [...v.map(x => W[x]), '2331112'].map(w => [...w].map((n, k) => (k % 2 ? '0' : '1').repeat(+n)).join('')).join(''); };
const ean13 = s => { const L = ['0001101','0011001','0010011','0111101','0100011','0110001','0101111','0111011','0110111','0001011'], no = b => [...b].map(x => x === '1' ? '0' : '1').join(''), G = L.map(b => [...no(b)].reverse().join('')), P = ['LLLLLL','LLGLGG','LLGGLG','LLGGGL','LGLLGG','LGGLLG','LGGGLL','LGLGLG','LGLGGL','LGGLGL'][+s[0]], d = [...s].map(Number);
  return '101' + d.slice(1, 7).map((x, i) => (P[i] === 'L' ? L : G)[x]).join('') + '01010' + d.slice(7).map(x => no(L[x])).join('') + '101'; };
const video = (name, ...codes) => { const w = 640, h = 480, Y = Buffer.alloc(w * h, 255), band = Math.floor(h / codes.length);
  codes.forEach((bits, k) => { const m = Math.floor(560 / bits.length), x0 = (w - bits.length * m) >> 1;
    for (let y = band * k + 25; y < band * (k + 1) - 25; y++) for (let i = 0; i < bits.length * m; i++) if (bits[Math.floor(i / m)] === '1') Y[y * w + x0 + i] = 0; });
  const f = path.join(tmp, name + '.y4m'); fs.writeFileSync(f, Buffer.concat([Buffer.from(`YUV4MPEG2 W${w} H${h} F10:1 Ip A1:1 C420jpeg\n`), ...Array(10).fill([Buffer.from('FRAME\n'), Y, Buffer.alloc(w * h / 2, 128)]).flat()])); return f; };

let srv; process.on('exit', () => { try { srv && process.kill(-srv.pid); } catch (_) {} fs.rmSync(tmp, {recursive: true, force: true}); });
(async () => {
  execFileSync('php', ['artisan', 'migrate', '--force'], {cwd: pos, env}); assert.equal(artisan('seed'), 'Seeded.');
  await new Promise((ok, no) => { srv = spawn('php', ['-S', '127.0.0.1:'+port, '-t', 'public', server], {cwd: pos, env, stdio: ['ignore', 'ignore', 'pipe'], detached: true}); srv.stderr.on('data', d => /started/.test(d) && ok()); srv.on('exit', no); });
  const errors = []; let state;
  const PHONE = [{width: 390, height: 844}, true], DESK = [{width: 1366, height: 800}, false];
  const open = async (file, [viewport, phone], init) => { const b = await chromium.launch({args: file ? ['--use-fake-ui-for-media-stream', '--use-fake-device-for-media-stream', '--use-file-for-fake-video-capture='+file] : []});
    const c = await b.newContext({viewport, isMobile: phone, hasTouch: phone, deviceScaleFactor: 2, storageState: state, permissions: file ? ['camera'] : []}); if (init) await c.addInitScript(init);
    const p = await c.newPage(); p.setDefaultTimeout(15000); p.on('pageerror', e => errors.push(String(e))); return p; };
  const done = async p => { if (!p.url().startsWith('about')) state = await p.context().storageState(); await p.context().browser().close(); }, shot = (p, n) => shots && p.screenshot({path: path.join(shots, n+'.png'), fullPage: true});
  const wide = async p => assert.ok(await p.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), 'no sideways scroll');
  const units = () => JSON.parse(artisan('units')), unit = i => units().find(u => u.serial === i);
  const login = await open(null, DESK); await login.goto(base+'/login'); await login.fill('#email', 'owner@example.test'); await login.fill('#password', 'browser-samples'); await Promise.all([login.waitForURL(/\/pos/), login.keyboard.press('Enter')]); await done(login);
  const details = async (p, price) => { await p.fill('#ss-make', 'Apple'); await p.fill('#ss-model', 'iPhone 13'); await p.selectOption('#ss-storage', '128GB'); await p.fill('#ss-colour', 'Blue'); await p.selectOption('#ss-condition', 'Good'); await p.fill('#ss-price', price); await p.getByLabel('Stock I already had').check(); };
  const box = [ean13('5012345678900'), code128(imei(1)), code128(imei(2))];

  // 1. Phone: the Stock In card opens straight into the camera; the shop barcode is ignored and both IMEIs are kept as one phone.
  let p = await open(video('box', ...box), PHONE); await p.goto(base+'/pos'); await shot(p, '0-cards-phone');
  await p.locator('.ra-action a.main', {hasText: 'Stock In'}).click(); await p.waitForURL(/imei=/); await p.locator('#ss-add').waitFor();
  assert.deepEqual((await p.locator('#ss-rows input[type=hidden]').evaluateAll(a => a.map(i => i.value))).sort(), [imei(1), imei(2)].sort(), 'both IMEIs, one phone'); await wide(p);
  const first = await p.locator('input[name="items[0][imei]"]').inputValue(), other = first === imei(1) ? imei(2) : imei(1);
  await p.getByRole('button', {name: 'These are two phones'}).click(); assert.equal(await p.locator('#ss-count').textContent(), '2 phones');
  await p.getByRole('button', {name: 'Same phone as above, its second IMEI'}).click(); assert.equal(await p.locator('#ss-count').textContent(), '1 phone');
  await details(p, '250'); await shot(p, '1-in-form-phone'); await p.click('#ss-save'); await p.getByText('Added Apple iPhone 13 128GB Blue Good to High Street').first().waitFor();
  assert.equal(await p.locator('.ra-camscan').count(), 0, 'the camera does not cover the message'); await shot(p, '2-in-added-phone'); await done(p);
  assert.deepEqual([unit(first).status, unit(first).second], ['in_stock', other]); console.log('phone, box with two IMEIs ok');

  // 2. The same with the browser's own barcode reader, as on Android.
  p = await open(video('blank', '0'.repeat(100)), PHONE, `window.BarcodeDetector = class { static getSupportedFormats() { return Promise.resolve(['ean_13', 'code_128']); } detect() { return Promise.resolve(['5012345678900', '${imei(3)}', '${imei(4)}'].map(rawValue => ({rawValue}))); } };`);
  await p.goto(base+'/pos/stock/in'); await p.waitForURL(/imei=/); assert.deepEqual(await p.locator('#ss-rows input[type=hidden]').evaluateAll(a => a.map(i => i.value)), [imei(3), imei(4)]); await p.getByText('This looks like Apple iPhone 13.').waitFor(); await shot(p, '3-in-known-model-phone'); await done(p);

  // 3. A wrong barcode alone is never taken. Closing the camera leaves the box to type in.
  p = await open(video('wrong', ean13('5012345678900')), PHONE); await p.goto(base+'/pos/stock/in'); await p.locator('.ra-camscan-status').filter({hasText: 'another barcode'}).waitFor(); await p.waitForTimeout(2000); assert.ok(!/imei=/.test(p.url()), 'not taken'); await shot(p, '4-wrong-barcode-phone');
  await p.getByRole('button', {name: 'Close'}).click(); await p.fill('#ss-imei', '5012345678900'); await p.getByRole('button', {name: 'Find'}).click(); await p.getByText('That is not an IMEI').waitFor(); await done(p);

  // 4. The camera won't open: the page says so and the same box takes the IMEI.
  p = await open(null, PHONE, "navigator.mediaDevices.getUserMedia = () => Promise.reject(new DOMException('no', 'NotAllowedError'));"); await p.goto(base+'/pos/stock/in'); await p.getByText('The camera did not open. Type the IMEI in the box.').waitFor(); await shot(p, '5-camera-refused-phone');
  await p.fill('#ss-imei', first); await p.keyboard.press('Enter'); await p.getByRole('heading', {name: 'Already in stock'}).waitFor(); await shot(p, '6-already-phone'); await done(p); assert.equal(units().length, 1); console.log('wrong barcode, camera refused, already in stock ok');

  // 5. Computer: ready to type or scan by hand, wherever the cursor is.
  p = await open(null, DESK); await p.goto(base+'/pos/stock/in'); assert.equal(await p.evaluate(() => document.activeElement.id), 'ss-imei', 'ready for the handheld scanner');
  const scan = async i => { await p.keyboard.type(i); await p.keyboard.press('Enter'); };
  await scan(imei(5)); await p.locator('#ss-add').waitFor(); await wide(p);
  const n = t => p.waitForFunction(x => document.getElementById('ss-count').textContent === x, t);
  await p.evaluate(() => document.activeElement.blur()); await scan(imei(6)); await n('2 phones'); // nothing selected
  await p.locator('#ss-had button').first().click(); assert.equal(await p.inputValue('#ss-price'), '250.00');
  await p.click('#ss-price'); await p.keyboard.press('End'); await scan(imei(7)); await n('3 phones'); assert.equal(await p.inputValue('#ss-price'), '250.00', 'a scan into the price goes to the list');
  await p.click('#ss-next'); await scan(imei(7)); await p.getByText('already on this list').waitFor(); await scan(first); await p.locator('#ss-next-say').filter({hasText: 'Already in stock'}).waitFor(); await scan('5012345678900'); await p.locator('#ss-next-say').filter({hasText: 'not an IMEI'}).waitFor();
  assert.equal(units().length, 1, 'nothing saved by a scan'); await p.getByRole('button', {name: 'Remove IMEI '+imei(6)}).click(); await n('2 phones');
  await p.getByLabel('Stock I already had').check(); await shot(p, '7-in-list-computer'); await p.getByRole('button', {name: 'Add 2 phones to stock'}).click(); await p.getByText('Added 2 ×').first().waitFor(); assert.equal(units().length, 3);
  // Search by name.
  await p.goto(base+'/pos/stock/in?imei='+imei(8)); await p.fill('#ss-find', 'iphone 13'); await p.locator('#ss-found button', {hasText: 'Blue Good'}).click(); assert.ok(await p.locator('#ss-chosen').isVisible()); assert.ok(!(await p.locator('#ss-details').isVisible()));
  await p.getByRole('button', {name: 'Change the details'}).click(); assert.equal(await p.inputValue('#ss-model'), 'iPhone 13'); assert.equal(await p.inputValue('#ss-storage'), '128GB'); await p.selectOption('#ss-condition', 'Fair'); await p.fill('#ss-price', '200');
  await p.getByLabel('Bought from a customer').check(); assert.equal(await p.locator('#ss-save').textContent(), 'Next: who sold it'); await p.click('#ss-save'); await p.waitForURL(/tab=intakes/); await p.locator('#intake-serial').waitFor(); assert.equal(await p.inputValue('#intake-serial'), imei(8));
  assert.match(await p.locator('#intake-product option:checked').textContent(), /iPhone 13 128GB Blue Fair/); await shot(p, '8-buy-a-device-computer');
  // At the other branch.
  await p.goto(base+'/pos/stock/in?imei='+imei(9)); await p.locator('#ss-had button').first().click(); await p.getByLabel('Stock I already had').check(); await p.selectOption('#ss-branch', '291'); await p.click('#ss-save'); await p.getByText('to Market.').first().waitFor(); console.log('computer, handheld typing, search, buy a device ok');

  // 6. Stock Out on the computer: into the basket, one more scanned there, the rest explained, and the sale.
  await p.goto(base+'/pos/checkout/scan'); await scan(other); await p.getByText('In stock at High Street').waitFor(); await wide(p); await shot(p, '9-out-computer'); await p.click('#ss-sell'); await p.waitForURL(/\/pos\/checkout\?/);
  const cart = () => p.locator('#ra-cart-items input[name$="[serial]"]').evaluateAll(a => a.map(i => i.value).filter(Boolean)), inCart = k => p.waitForFunction(x => [...document.querySelectorAll('#ra-cart-items input[name$="[serial]"]')].filter(i => i.value).length === x, k), says = t => p.locator('#ra-cart-search-status').filter({hasText: t}).waitFor();
  await inCart(1); assert.deepEqual(await cart(), [first]); assert.equal(unit(first).status, 'in_stock', 'still in stock until the sale is finished');
  const add = async i => { await p.fill('#ra-cart-search', i); await p.press('#ra-cart-search', 'Enter'); };
  await add(imei(5)); await inCart(2); await add(imei(9)); await says('Market'); await add(imei(20)); await says('Not in your stock.'); await add(first); await says('already in the cart'); await shot(p, '10-basket-computer');
  await p.locator('#ra-tendered').fill('500'); await p.locator('#ra-complete-sale').click(); await p.waitForURL(/sales\//); assert.deepEqual([unit(first).status, unit(imei(5)).status, unit(imei(7)).status], ['sold', 'sold', 'in_stock']);
  await p.goto(base+'/pos/checkout?branch=290'); await p.check('#ra-cart-scan'); await add(first); await says("can't be sold twice"); await done(p); console.log('basket and sale ok');

  // 7. Stock Out on a phone: the second IMEI alone; sold; then a phone taken out without a sale.
  p = await open(video('second', code128(other)), PHONE); await p.goto(base+'/pos'); await p.locator('.ra-action a.main', {hasText: 'Stock Out'}).click(); await p.getByRole('heading', {name: 'Already sold'}).waitFor(); await wide(p); await shot(p, '11-sold-out-phone');
  await p.goto(base+'/pos/stock/in?imei='+first); await p.getByRole('link', {name: 'Bought back'}).waitFor(); await shot(p, '12-sold-in-phone');
  await p.goto(base+'/pos/checkout/scan?imei='+imei(7)); await shot(p, '13-out-phone'); await p.getByText('Take it out without a sale').click(); await p.getByLabel('Faulty').check(); await p.fill('#ss-why', 'Screen dead'); await shot(p, '14-take-out-phone'); await p.getByRole('button', {name: 'Take out of stock'}).click(); await p.getByText('was taken out of stock at High Street').first().waitFor(); assert.equal(unit(imei(7)).status, 'removed');
  await p.goto(base+'/pos/checkout/scan?imei='+imei(21)); await p.getByRole('link', {name: 'Add it to stock'}).waitFor(); await shot(p, '15-not-in-stock-phone'); await done(p); console.log('phone, stock out ok');

  assert.deepEqual(errors, []); console.log('Stock In and Stock Out by scan: all checks passed.'); process.exit(0);
})().catch(e => { console.error(e); process.exit(1); });
