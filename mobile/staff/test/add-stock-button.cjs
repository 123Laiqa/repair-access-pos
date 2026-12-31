// The Stock button's page in the everyday app has "+ Add stock", which opens the POS's Add stock page. Made-up shop of pos/tests/browser/checkout-customer-server.php.
//   DIR=<web export folder> node test/add-stock-button.cjs [folder for pictures]
const { chromium } = require('playwright'), http = require('http'), fs = require('fs'), path = require('path'), os = require('os'), assert = require('node:assert/strict'), { execFileSync, spawn } = require('child_process');
const DIR = process.env.DIR, PORT = +(process.env.PORT || 8152), POS = PORT + 1, OUT = process.argv[2], pos = process.env.POS_DIR || path.join(__dirname, '../../../pos'), server = pos + '/tests/browser/checkout-customer-server.php', tmp = fs.mkdtempSync(path.join(os.tmpdir(), 'app-stock-'));
fs.writeFileSync(tmp + '/db.sqlite', ''); let srv; process.on('exit', () => { try { srv && process.kill(-srv.pid); } catch (_) {} fs.rmSync(tmp, { recursive: true, force: true }); });
const base = { ...process.env, APP_ENV: 'local', DB_CONNECTION: 'sqlite', DB_DATABASE: tmp + '/db.sqlite', SESSION_DRIVER: 'file', CACHE_STORE: 'file', QUEUE_CONNECTION: 'sync', MAIL_MAILER: 'log', PHP_CLI_SERVER_WORKERS: '4', RA_MOBILE_STAFF_API_ENABLED: 'true', RA_MOBILE_FULL_APP: 'true', RA_MOBILE_APP_PAGES_SHOPS: '190', RA_STARTER_MENUS: 'true' };
const T = { '.js': 'text/javascript', '.html': 'text/html', '.ttf': 'font/ttf', '.png': 'image/png' }, php = (env, ...a) => execFileSync('php', a, { cwd: pos, env, encoding: 'utf8' });
(async () => {
  php(base, 'artisan', 'migrate', '--force'); php(base, server, 'seed'); php(base, server, 'stock'); const token = php(base, server, 'phone');
  http.createServer((q, r) => {
    const p = q.url.split('?')[0], j = o => { r.writeHead(200, { 'Content-Type': 'application/json' }); r.end(JSON.stringify(o)); };
    if (p.endsWith('/auth/login')) return j({ challenge_token: 'x', mfa_required: true });
    if (p.endsWith('/auth/mfa')) return http.get({ host: '127.0.0.1', port: POS, path: '/api/v1/staff/context', headers: { Authorization: 'Bearer ' + token, Accept: 'application/json' } }, a => { let b = ''; a.on('data', d => b += d).on('end', () => j({ token, ...JSON.parse(b) })); });
    if (/^\/api/.test(p)) return q.pipe(http.request({ host: '127.0.0.1', port: POS, method: q.method, path: q.url, headers: { ...q.headers, host: '127.0.0.1:' + POS } }, a => { r.writeHead(a.statusCode, a.headers); a.pipe(r); }).on('error', () => r.writeHead(502).end()));
    fs.readFile(path.join(DIR, p === '/' ? 'index.html' : p), (e, b) => { if (e) { r.writeHead(404); return r.end(); } r.writeHead(200, { 'Content-Type': T[path.extname(p)] || (p === '/' ? 'text/html' : 'application/octet-stream') }); r.end(b); });
  }).listen(PORT);
  const browser = await chromium.launch(), errors = [];
  // With Add stock on, then off for the shop.
  for (const on of [true, false]) {
    const env = { ...base, RA_STOCK_WIZARD_ENABLED: String(on) };
    await new Promise((ok, no) => { srv = spawn('php', ['-S', '127.0.0.1:' + POS, '-t', 'public', server], { cwd: pos, env, stdio: ['ignore', 'ignore', 'pipe'], detached: true }); srv.stderr.on('data', d => /started/.test(d) && ok()); srv.on('error', no); });
    const p = await (await browser.newContext({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 2 })).newPage(); p.setDefaultTimeout(9000); p.on('pageerror', e => errors.push(e.message));
    await p.goto('http://127.0.0.1:' + PORT); await p.getByText('Welcome back').waitFor(); const c = p.getByText('Use a different POS address'); if (await c.count()) await c.click();
    const f = p.locator('input'); await f.nth(0).fill('http://127.0.0.1:' + PORT); await f.nth(1).fill('a@b.test'); await f.nth(2).fill('test-password-1'); await p.getByText('Continue').click(); await p.getByText('Enter your code').waitFor(); await p.locator('input').first().fill('123456'); await p.getByText('Sign in', { exact: true }).last().click();
    if (await p.getByText('Where are you working?').waitFor({ timeout: 4000 }).then(() => 1, () => 0)) await p.getByText('High Street').first().click();
    await p.getByText(/^Hello, /).waitFor(); await p.waitForTimeout(800); await p.getByRole('tab', { name: 'Stock', exact: true }).click(); await p.getByText('Search shows stock at your current branch.').waitFor();
    if (OUT) await p.screenshot({ path: `${OUT}/app-stock-${on ? 'on' : 'off'}.png` });
    const add = p.getByRole('button', { name: '+ Add stock', exact: true }); assert.equal(await add.count(), on ? 1 : 0);
    if (on) { await add.click(); await p.getByText('POS page /pos/stock/add opens here on the phone.').waitFor(); await p.getByRole('button', { name: 'Back', exact: true }).click(); await p.getByText('Search shows stock at your current branch.').waitFor(); }
    await p.context().close(); await new Promise(ok => { srv.on('exit', ok); process.kill(-srv.pid); }); srv = null; console.log(on ? 'Add stock on: ok' : 'Add stock off: ok');
  }
  assert.deepEqual(errors, []); console.log('App add stock button: all checks passed.'); process.exit(0);
})().catch(e => { console.error(e); process.exit(1); });
