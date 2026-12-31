// Add stock with the phone camera, in real Chromium with a pretend camera that shows a product barcode, then two IMEI labels.
// Made-up shop of checkout-customer-server.php.   node tests/browser/add-stock-camera.cjs [shots-dir]
const {chromium} = require('playwright');
const assert = require('node:assert/strict'), fs = require('node:fs'), path = require('node:path'), {execFileSync, spawn} = require('node:child_process');
const pos = path.join(__dirname, '../..'), server = path.join(__dirname, 'checkout-customer-server.php'), shots = process.argv[2], port = Number(process.env.PORT || 8797), base = 'http://127.0.0.1:'+port;
const tmp = fs.mkdtempSync(path.join(require('node:os').tmpdir(), 'add-stock-')); fs.writeFileSync(tmp+'/db.sqlite', '');
const env = {...process.env, APP_ENV: 'local', DB_CONNECTION: 'sqlite', DB_DATABASE: tmp+'/db.sqlite', SESSION_DRIVER: 'file', CACHE_STORE: 'file', QUEUE_CONNECTION: 'sync', MAIL_MAILER: 'log', RA_MFA_ENFORCE: 'false', PHP_CLI_SERVER_WORKERS: '4', RA_CAMERA_SCAN: 'true', RA_STOCK_WIZARD_ENABLED: 'true', RA_STARTER_MENUS: 'true'};
const artisan = (...a) => execFileSync('php', [server, ...a], {cwd: pos, env, encoding: 'utf8'});

// Code 128 (set C pairs, then B for an odd last digit), as printed on phone boxes. Bar widths per symbol value.
const W = ('212222 222122 222221 121223 121322 131222 122213 122312 132212 221213 221312 231212 112232 122132 122231 113222 123122 123221 223211 221132 221231 213212 223112 312131 311222 321122 321221 312212 322112 322211 212123 212321 232121 111323 131123 131321 112313 132113 132311 211313 231113 231311 112133 112331 132131 113123 113321 133121 313121 211331 231131 213113 213311 213131 311123 311321 331121 312113 312311 332111 314111 221411 431111 111224 111422 121124 121421 141122 141221 112214 112412 122114 122411 142112 142211 241211 221114 413111 241112 134111 111242 121142 121241 114212 124112 124211 411212 421112 421211 212141 214121 412121 111143 111341 131141 114113 114311 411113 411311 113141 114131 311141 411131 211412 211214 211232').split(' ');
const code128 = s => { const v = [105]; let i = 0; for (; i + 1 < s.length; i += 2) v.push(+s.slice(i, i + 2)); if (i < s.length) v.push(100, s.charCodeAt(i) - 32); v.push(v.reduce((t, x, n) => t + x * (n || 1), 0) % 103);
  return [...v.map(x => W[x]), '2331112'].map(w => [...w].map((n, k) => (k % 2 ? '0' : '1').repeat(+n)).join('')).join(''); };
const ean13 = s => { const L = ['0001101','0011001','0010011','0111101','0100011','0110001','0101111','0111011','0110111','0001011'], no = b => [...b].map(x => x === '1' ? '0' : '1').join(''), G = L.map(b => [...no(b)].reverse().join('')), P = ['LLLLLL','LLGLGG','LLGGLG','LLGGGL','LGLLGG','LGGLLG','LGGGLL','LGLGLG','LGLGGL','LGGLGL'][+s[0]], d = [...s].map(Number);
  return '101' + d.slice(1, 7).map((x, i) => (P[i] === 'L' ? L : G)[x]).join('') + '01010' + d.slice(7).map(x => no(L[x])).join('') + '101'; };
const video = (name, bits) => { const w = 640, h = 480, m = Math.floor(560 / bits.length), x0 = (w - bits.length * m) >> 1, Y = Buffer.alloc(w * h, 255);
  for (let y = 140; y < 340; y++) for (let i = 0; i < bits.length * m; i++) if (bits[Math.floor(i / m)] === '1') Y[y * w + x0 + i] = 0;
  const f = path.join(tmp, name + '.y4m'); fs.writeFileSync(f, Buffer.concat([Buffer.from(`YUV4MPEG2 W${w} H${h} F10:1 Ip A1:1 C420jpeg\n`), ...Array(10).fill([Buffer.from('FRAME\n'), Y, Buffer.alloc(w * h / 2, 128)]).flat()])); return f; };

let srv; process.on('exit', () => { try { srv && process.kill(-srv.pid); } catch (_) {} fs.rmSync(tmp, {recursive: true, force: true}); });
(async () => {
  execFileSync('php', ['artisan', 'migrate', '--force'], {cwd: pos, env}); assert.equal(artisan('seed'), 'Seeded.'); artisan('stock');
  await new Promise((ok, no) => { srv = spawn('php', ['-S', '127.0.0.1:'+port, '-t', 'public', server], {cwd: pos, env, stdio: ['ignore', 'ignore', 'pipe'], detached: true}); srv.stderr.on('data', d => /started/.test(d) && ok()); srv.on('exit', no); });
  const errors = []; let state;
  // Each picture needs its own browser: Chromium takes one camera file at start.
  const open = async (file, viewport, phone) => { const b = await chromium.launch({args: file ? ['--use-fake-ui-for-media-stream', '--use-fake-device-for-media-stream', '--use-file-for-fake-video-capture='+file] : []});
    const c = await b.newContext({viewport, isMobile: phone, hasTouch: phone, deviceScaleFactor: 2, storageState: state, permissions: file ? ['camera'] : []}), p = await c.newPage(); p.setDefaultTimeout(15000); p.on('pageerror', e => errors.push(e.message)); await p.route(u => u.hostname !== '127.0.0.1', r => r.abort()); return p; };
  const done = p => p.context().browser().close(), shot = (p, n) => shots && p.screenshot({path: path.join(shots, n+'.png')});
  const login = await open(null, {width: 1366, height: 800}, false); await login.goto(base+'/login'); await login.fill('#email', 'owner@example.test'); await login.fill('#password', 'browser-samples'); await Promise.all([login.waitForURL(/\/pos/), login.click('button[type=submit]')]); state = await login.context().storageState(); await done(login);
  const button = p => p.getByRole('button', {name: /with camera$/});

  for (const [size, viewport, phone, a, b] of [['phone', {width: 390, height: 844}, true, '350000010000012', '350000010000020'], ['computer', {width: 1366, height: 800}, false, '350000010000038', '350000010000046']]) {
    let p = await open(video('ean', ean13('5012345678900')), viewport, phone);
    await p.goto(base+'/pos/stock/add'); assert.equal(await button(p).count(), 1, 'one camera button on step 1'); await shot(p, 'add-1-'+size);
    assert.ok(await p.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), 'no sideways scroll');
    await Promise.all([p.waitForURL(/q=5012345678900/), button(p).click()]); await p.getByText('Sample handset').waitFor(); await shot(p, 'add-2-'+size);
    await p.getByRole('link', {name: 'Choose', exact: true}).click(); await p.waitForURL(/product=/); const step2 = p.url(); await done(p);

    p = await open(video('one', code128(a)), viewport, phone); await p.goto(step2); assert.equal(await button(p).count(), 1, 'one camera button on step 2');
    const box = p.locator('#sw-serials'), scan = async want => { await button(p).click(); await p.waitForFunction(() => document.querySelector('.ra-camscan').style.display === 'none'); assert.equal(await box.inputValue(), want); };
    await scan(a+'\n'); await scan(a+'\n'); await shot(p, 'add-3-'+size); const kept = await box.inputValue(); await done(p); // the same label twice counts once
    p = await open(video('two', code128(b)), viewport, phone); await p.goto(step2); await p.fill('#sw-serials', kept); await button(p).click(); await p.waitForFunction(x => document.getElementById('sw-serials').value === x, a+'\n'+b+'\n');
    await p.getByRole('button', {name: 'Next: check'}).click(); await p.getByText(a+', '+b).waitFor(); await p.getByRole('button', {name: 'Add to stock'}).click(); await p.getByText('Added 2 × Sample handset').first().waitFor(); await done(p);
    const saved = JSON.parse(artisan('serials')); assert.deepEqual(saved.slice(-2), [a, b]); console.log(size, 'ok');
  }
  // Camera refused: it says so, and typing still works.
  const no = await open(null, {width: 390, height: 844}, true); await no.goto(base+'/pos/stock/add'); await button(no).click(); await no.locator('.ra-camscan-status').filter({hasText: /type the code|Type the code/}).waitFor(); await no.getByRole('button', {name: 'Close'}).click(); await no.fill('#sw-q', 'handset'); await no.getByRole('button', {name: 'Find', exact: true}).click(); await no.getByText('Sample handset').waitFor(); await done(no);
  assert.deepEqual(errors, []); console.log('Add stock camera: all checks passed.'); process.exit(0);
})().catch(e => { console.error(e); process.exit(1); });
