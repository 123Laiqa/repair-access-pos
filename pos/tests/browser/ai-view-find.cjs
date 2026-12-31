// "Find a page" in AI view, in real Chromium against the made-up shop of checkout-customer-server.php.
//   node tests/browser/ai-view-find.cjs [shots-dir]
const {chromium} = require('playwright');
const assert = require('node:assert/strict'), fs = require('node:fs'), path = require('node:path'), {execFileSync, spawn} = require('node:child_process');
const pos = path.join(__dirname, '../..'), server = path.join(__dirname, 'checkout-customer-server.php'), shots = process.argv[2], port = Number(process.env.PORT || 8799), base = 'http://127.0.0.1:'+port;
const tmp = fs.mkdtempSync(path.join(require('node:os').tmpdir(), 'ai-find-')); fs.writeFileSync(tmp+'/db.sqlite', '');
const env = {...process.env, APP_ENV: 'local', DB_CONNECTION: 'sqlite', DB_DATABASE: tmp+'/db.sqlite', SESSION_DRIVER: 'file', CACHE_STORE: 'file', QUEUE_CONNECTION: 'sync', MAIL_MAILER: 'log', RA_MFA_ENFORCE: 'false', PHP_CLI_SERVER_WORKERS: '4',
  RA_SUPPORT_CHAT_ENABLED: 'true', RA_AGENT_PRO: 'true', RA_AGENT_CHAT_SHOPS: '190', RA_AI_VIEW_FIND_SHOPS: '190', RA_STARTER_MENUS: 'true'};
let srv; process.on('exit', () => { try { srv && process.kill(-srv.pid); } catch (_) {} });
(async () => {
  execFileSync('php', ['artisan', 'migrate', '--force'], {cwd: pos, env}); assert.equal(execFileSync('php', [server, 'seed'], {cwd: pos, env, encoding: 'utf8'}), 'Seeded.');
  await new Promise((ok, no) => { srv = spawn('php', ['-S', '127.0.0.1:'+port, '-t', 'public', server], {cwd: pos, env, stdio: ['ignore', 'ignore', 'pipe'], detached: true}); srv.stderr.on('data', d => /started/.test(d) && ok()); srv.on('exit', no); });
  const browser = await chromium.launch(), one = await browser.newPage(); await one.goto(base+'/login'); await one.fill('#email', 'owner@example.test'); await one.fill('#password', 'browser-samples');
  await Promise.all([one.waitForURL(/\/pos/), one.click('button[type=submit]')]); const state = await one.context().storageState();
  for (const [size, viewport] of Object.entries({computer: {width: 1366, height: 800}, tablet: {width: 820, height: 1180}, phone: {width: 390, height: 844}})) {
    const small = size === 'phone', page = await (await browser.newContext({viewport, isMobile: small, hasTouch: small, deviceScaleFactor: 2, storageState: state})).newPage(), errors = [];
    page.setDefaultTimeout(8000); page.on('pageerror', e => errors.push(e.message)); await page.route(u => u.hostname !== '127.0.0.1', r => r.abort());
    const shot = async n => { if (shots) await page.screenshot({path: path.join(shots, `ai-${n}-${size}.png`), animations: 'disabled'}); };
    const q = page.locator('#ap-find-q'), links = page.locator('#ap-find-list a'), menu = async () => { if (small && !await q.isVisible()) await page.click('.ap-menu'); await q.waitFor(); };
    const inside = p => page.waitForFunction(p => { const f = document.querySelector('.rc-work iframe'); return f && f.contentDocument && f.contentWindow.location.pathname === p && f.contentDocument.readyState === 'complete'; }, p);
    await page.goto(base+'/pos/agent'); await menu(); await shot('menu');
    const at = await page.evaluate(() => ['.ap-shop', '#ap-find', '.ap-side .rc-new'].map(s => document.querySelector(s).getBoundingClientRect().top)); assert.ok(at[0] < at[1] && at[1] < at[2], 'under the shop name');
    // Results replace the menu while something is typed, and Escape brings it back.
    await q.fill('customers'); await links.first().waitFor(); assert.match(await links.first().innerText(), /customer/i); assert.equal(await page.locator('.ap-tiles').isVisible(), false); await shot('results');
    assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), 'no sideways scroll');
    await q.press('Escape'); assert.equal(await q.inputValue(), ''); assert.equal(await page.locator('.ap-tiles').isVisible(), true); assert.equal(await links.count(), 0);
    await q.fill('zzqqxx'); await page.getByText('Nothing found. Try another word.').waitFor(); await q.fill('custmers'); await page.getByText(/Showing "customer/).waitFor();
    // A result opens beside the chat, by tap or by keyboard; what was typed to Eva stays.
    await q.fill('customers'); await links.first().waitFor(); const to = new URL(await links.first().evaluate(a => a.href)).pathname;
    await page.evaluate(() => { document.querySelector('.rc-line textarea').value = 'half a message'; }); await links.first().click(); await inside(to);
    assert.equal(new URL(page.url()).pathname, '/pos/agent'); assert.equal(await q.inputValue(), ''); assert.equal(await page.inputValue('.rc-line textarea'), 'half a message'); if (small) assert.equal(await page.evaluate(() => document.body.classList.contains('ap-open')), false); await shot('opened');
    await menu(); await q.fill('staff'); await links.first().waitFor(); await q.press('ArrowDown'); const next = new URL(await page.locator('#ap-find-list a.on').evaluate(a => a.href)).pathname; await q.press('Enter'); await inside(next);
    // From the chat's own settings page a result opens in AI view too.
    await page.goto(base+'/pos/agent/usage'); await menu(); await q.fill('customers'); await links.first().waitFor(); await links.first().click(); await page.waitForURL(/\/pos\/agent\?page=/); await inside(to);
    // A lost connection says so, and typing again retries.
    await page.route('**/account/find-pages', r => r.abort()); await page.goto(base+'/pos/agent'); await menu(); await q.fill('sta'); await page.getByText('The list could not be loaded.').waitFor(); await page.unroute('**/account/find-pages'); await q.pressSequentially('ff'); await links.first().waitFor();
    assert.deepEqual(errors, []); await page.context().close();
  }
  console.log('AI view find: all checks passed at three sizes.'); await browser.close(); fs.rmSync(tmp, {recursive: true}); process.exit(0);
})().catch(e => { console.error(e); process.exit(1); });
