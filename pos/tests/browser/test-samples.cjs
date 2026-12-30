// Sample stock on the test websites, from the shelf to the receipt, against a local server (see test-samples-server.php).
//   node tests/browser/test-samples.cjs [shots-dir]                    the standard page, phone and computer
//   node tests/browser/test-samples.cjs [shots-dir] /private/captures  the same on captured testweb pages (HTML + JSON), replayed offline
const {chromium} = require('playwright');
const assert = require('node:assert/strict'), fs = require('node:fs'), http = require('node:http'), path = require('node:path'), {execFileSync, spawn} = require('node:child_process');
const pos = path.join(__dirname, '../..'), server = path.join(__dirname, 'test-samples-server.php'), port = Number(process.env.PORT || 8791);
const [shots, captures] = process.argv.slice(2);
const TEST = 'testweb.example-shop.example', MAIN = 'example-shop.example';
const LINE = 'Items marked “Sample” are for testing only. They are not real stock and will not go live.', TAG = 'Sample · for testing only';
const tmp = fs.mkdtempSync(path.join(require('node:os').tmpdir(), 'samples-'));
const env = {...process.env, APP_ENV: 'local', DB_CONNECTION: 'sqlite', DB_DATABASE: tmp+'/db.sqlite', SESSION_DRIVER: 'file', CACHE_STORE: 'file', QUEUE_CONNECTION: 'sync', MAIL_MAILER: 'log',
  RA_TEST_SAMPLE_STOCK_SHOPS: '190', SAMPLE_SITE: '1', PHP_CLI_SERVER_WORKERS: '4'};

const ask = (site, uri, method = 'GET', headers = {}, body = null) => new Promise((done, fail) => {
  const h = {...headers, 'x-sample-site': site}; delete h['accept-encoding'];
  const r = http.request({host: '127.0.0.1', port, path: uri, method, headers: h}, a => {
    const parts = []; a.on('data', d => parts.push(d)); a.on('end', () => {
      const out = {}; for (const [k, v] of Object.entries(a.headers)) if (!['transfer-encoding', 'connection'].includes(k)) out[k] = Array.isArray(v) ? v.join('\n') : v;
      done({status: a.statusCode, headers: out, body: Buffer.concat(parts)});
    });
  });
  r.on('error', fail); r.end(body ?? undefined);
});

async function open(browser, site, view, replay) {
  const page = await browser.newPage({viewport: view, isMobile: view.width < 700, hasTouch: view.width < 700, deviceScaleFactor: 2, serviceWorkers: 'block'});
  page.setDefaultTimeout(6000); page.errors = []; page.posts = [];
  page.on('pageerror', e => page.errors.push(e.message));
  await page.route('**/*', async r => {
    const q = r.request(), u = new URL(q.url());
    if (u.hostname !== site) return r.abort();
    if (q.method() === 'POST') page.posts.push(q.postDataJSON());
    if (!replay) return r.fulfill(await ask(site, u.pathname+u.search, q.method(), await q.allHeaders(), q.postDataBuffer()));
    if (q.method() === 'POST') { const p = page.posts.at(-1); return r.fulfill({json: {ref: 'TEST-0123456789AB', type: p.type, total: p.total, status: 'test', email: 'disabled', method: 'store', branch: 'Main', sample: true}}); }
    if (u.pathname === '/') return r.fulfill({contentType: 'text/html', body: replay.html});
    return u.pathname === '/shop-catalogue.php' && !u.search ? r.fulfill({json: replay.json}) : r.fulfill({status: 404, body: ''});
  });
  await page.goto('https://'+site+'/');
  await page.waitForFunction(() => typeof products !== 'undefined' && products.length > 0 || S.loaded, null, {timeout: 6000}).catch(() => {});
  return page;
}

const at = async (page, hash) => { await page.evaluate(h => { location.hash = h; }, hash); await page.waitForTimeout(350); };
const press = async (page, name) => { await page.locator('main button:visible').filter({hasText: name}).last().click(); await page.waitForTimeout(300); };
const labelled = async page => {
  assert.equal(await page.locator('.ra-sample-note').count(), 1); assert.equal(await page.locator('.ra-sample-note').innerText(), LINE);
  const cards = await page.evaluate(tag => [...document.querySelectorAll('main article')].filter(a => a.querySelector('[data-action="product"]')).map(a => [a.querySelector('[data-action="product"]').dataset.value.startsWith('sample-'), a.querySelectorAll('.ra-sample-tag').length, a.innerText.includes(tag)]), TAG);
  for (const [sample, tags, text] of cards) assert.deepEqual([tags, text], sample ? [1, true] : [0, false]);
  assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), 'no sideways scroll');
};
/** All ten samples are on the section's landing page, once each. The standard Buy page keeps brand new phones behind its own button. */
const landing = async (page, section) => {
  await at(page, '#/'+section); await labelled(page);
  const seen = await page.evaluate(() => { const cards = [...document.querySelectorAll('main .productgrid')].map(g => [...g.querySelectorAll('article')].map(a => a.querySelector('[data-action="product"]').dataset.value));
    return {grids: cards.length, twice: cards.some(c => new Set(c).size !== c.length), all: new Set(cards.flat().filter(id => id.startsWith('sample-'))).size}; });
  assert.equal(seen.twice, false); assert.equal(seen.all, seen.grids > 1 ? 9 : 10, section+' landing page');
};
const shot = async (page, name) => { if (shots) { await page.evaluate(() => scrollTo(0, 0)); await page.screenshot({animations: 'disabled', path: path.join(shots, name+'.png')}); } };

async function details(page) {
  for (const [id, value] of Object.entries({name: 'Sam Sample', first: 'Sam', last: 'Sample', email: 'sam@example.test', phone: '07000000000'})) {
    const box = page.locator('main [data-field="'+id+'"]:visible'); if (await box.count()) await box.first().fill(value);
  }
}
const terms = async page => { for (const c of await page.locator('main input[type=checkbox]:visible').all()) if (!await c.isChecked()) { await c.click(); await page.waitForTimeout(150); } };
async function receipt(page, kind) {
  await page.getByText('Test order received').waitFor().catch(async () => assert.fail(page.url()+' has no receipt: '+(await page.locator('body').innerText()).slice(0, 1500)));
  const post = page.posts.at(-1), text = await page.locator('main').innerText();
  assert.equal(post.type, kind); assert.equal(post.method, 'store'); assert.ok([undefined, 'pay_at_store'].includes(post.retail_payment), 'Pay at Store');
  assert.match(text, /TEST-[0-9A-F]{12}/); assert.match(text, /No email is sent/); assert.doesNotMatch(text, /Pay now|card details/i);
  assert.equal(await page.locator('iframe').count(), 0);
}

/** Basket to receipt for one sample. */
async function buy(page, hash) {
  await at(page, hash); await labelled(page);
  await page.locator('main [data-action="addbasket"]:visible').first().click();
  await page.evaluate(() => { S.view = 'basket'; render(); }); await page.waitForTimeout(300); await labelled(page);
  assert.equal(await page.locator('main [data-action="exchange-pick"]').count(), 0);
  await press(page, /Proceed to checkout/);
  for (let i = 0; i < 7 && await page.evaluate(() => S.view) === 'checkout'; i++) {
    await details(page); await terms(page);
    assert.equal(await page.locator('.ra-sample-note').count(), 1);
    assert.doesNotMatch(await page.locator('main').innerText(), /Klarna|Pay online|Pay by card/i);
    const last = !/^\s*Continue/i.test(await page.locator('main button:visible').filter({hasText: /^\s*(Continue|Place|Confirm|Submit|Send|Reserve)/}).last().innerText());
    await press(page, /^\s*(Continue|Place|Confirm|Submit|Send|Reserve)/); if (last) break;
  }
  await receipt(page, 'buy');
}
async function sell(page) {
  await at(page, '#/sell/catalogue'); await labelled(page);
  await page.locator('main [data-action="product"][data-value^="sample-sell-"]:visible').first().click(); await page.waitForTimeout(300);
  for (let i = 0; i < 14 && await page.evaluate(() => S.view) === 'wizard'; i++) {
    assert.equal(await page.locator('.ra-sample-note').count(), 1); assert.equal(await page.locator('main [data-action="exchange-apply"]').count(), 0);
    await details(page); await terms(page);
    const next = page.locator('main button:visible').filter({hasText: /^\s*(Continue|Review|Confirm|Submit|Send|Place)/}).last();
    for (const c of await page.locator('main select:visible').all()) if (!await c.inputValue()) { await c.selectOption({index: 1}); await page.waitForTimeout(200); }
    if (await next.isDisabled()) await page.locator('main .choice:visible').first().click();
    await page.waitForTimeout(250);
    if (/^\s*Send/i.test(await next.innerText())) { await next.click(); break; }
    if (await next.isEnabled()) await next.click();
    await page.waitForTimeout(250);
  }
  await receipt(page, 'sell');
}

(async () => {
  fs.writeFileSync(tmp+'/db.sqlite', '');
  execFileSync('php', ['artisan', 'migrate', '--force'], {cwd: pos, env}); execFileSync('php', [server, 'seed'], {cwd: pos, env});
  const php = spawn('php', ['-S', '127.0.0.1:'+port, server], {cwd: pos, env, stdio: 'ignore', detached: true});
  const browser = await chromium.launch({executablePath: process.env.CHROME});
  try {
    for (let i = 0; i < 40; i++) { try { await ask(TEST, '/shop-catalogue.php'); break; } catch { await new Promise(r => setTimeout(r, 250)); } }
    const samples = JSON.parse((await ask(TEST, '/shop-catalogue.php')).body).items;
    assert.equal(samples.length, 53);
    const views = [{width: 1280, height: 900}, {width: 390, height: 844}];
    // A few pages at a time.
    const work = [], pool = async () => { for (let job; (job = work.shift());) await job(); };
    if (!captures) for (const view of views) work.push(async () => {
      const page = await open(browser, TEST, view), w = view.width;
      for (const s of ['buy', 'sell', 'accessories']) { await landing(page, s); await at(page, '#/'+s+'/catalogue'); await labelled(page); await shot(page, s+'-'+w); }
      await buy(page, '#/buy/product/sample-buy-1'); await shot(page, 'receipt-'+w);
      const ref = (await page.locator('main').innerText()).match(/TEST-[0-9A-F]{12}/)[0];
      assert.match(JSON.parse((await ask(TEST, '/shop-request.php', 'POST', {'content-type': 'application/json', origin: 'https://'+TEST}, JSON.stringify({action: 'status', ref, email: 'sam@example.test'}))).body).status ?? '', /Test order received/);
      await buy(page, '#/accessories/product/sample-accessory-1'); await sell(page);
      assert.deepEqual(page.errors, []); await page.close();
      const main = await open(browser, MAIN, view);
      for (const s of ['buy', 'sell', 'accessories']) { await at(main, '#/'+s+'/catalogue'); assert.doesNotMatch(await main.locator('body').innerText(), /sample/i); assert.equal(await main.locator('.ra-sample-note,.ra-sample-tag').count(), 0); }
      assert.deepEqual(main.errors, []); await main.close();
      console.log('OK standard page', w);
    });
    if (captures) for (const file of fs.readdirSync(captures).filter(f => /^testweb\..+\.html$/.test(f))) {
      const site = file.slice(0, -5), json = JSON.parse(fs.readFileSync(path.join(captures, site+'.json'), 'utf8')), own = new Set((json.quotes || []).map(q => q.channel));
      for (const i of json.items) if (i.channel === 'sell' || i.stock > 0) own.add(i.channel);
      const branch = json.shop.branches.map(b => b.id), show = json.shop.websiteSections || ['buy', 'sell', 'accessories'];
      const add = samples.filter(s => !own.has(s.channel) && show.includes(s.channel) && !(s.channel === 'sell' && branch.every(b => json.shop.tradeDisabled?.includes(b)))).map(s => s.branchStock ? {...s, branchStock: Object.fromEntries(branch.map(b => [b, 5]))} : s);
      const has = c => add.some(s => s.channel === c), js = fs.readFileSync(path.join(pos, 'resources/views/ra/website/test-samples.js'), 'utf8');
      const html = fs.readFileSync(path.join(captures, file), 'utf8'), cut = html.lastIndexOf('</body>'), nonce = html.match(/<script nonce="([^"]+)"/)?.[1] ?? '';
      const replay = {json: {...json, items: [...json.items, ...add]}, html: html.slice(0, cut)+'<script nonce="'+nonce+'">'+js+'</script>'+html.slice(cut)};
      for (const view of views) work.push(async () => {
        const page = await open(browser, site, view, replay);
        for (const s of ['buy', 'sell', 'accessories']) if (has(s)) { await landing(page, s); await shot(page, site+'-'+s+'-landing-'+view.width); await at(page, '#/'+s+'/catalogue'); await labelled(page); await shot(page, site+'-'+s+'-'+view.width); }
        if (has('buy')) { await buy(page, '#/buy/product/sample-buy-1'); await shot(page, site+'-receipt-'+view.width); }
        if (has('accessories')) await buy(page, '#/accessories/product/sample-accessory-1');
        if (has('sell')) await sell(page);
        // Real stock and samples do not mix.
        const real = json.items.find(i => i.channel === 'buy' && i.stock > 0);
        if (real && has('accessories')) {
          await at(page, '#/accessories/product/sample-accessory-1'); await page.locator('main [data-action="addbasket"]:visible').first().click();
          await at(page, '#/buy/product/'+real.id); assert.equal(await page.locator('main .ra-sample-tag.big').count(), 0);
          await page.locator('main [data-action="addbasket"]:visible').first().click(); await page.waitForTimeout(200);
          assert.deepEqual(await page.evaluate(() => S.cart.map(x => String(x.id).startsWith('sample-'))), [true]);
        }
        assert.deepEqual(page.errors, []); await page.close();
        console.log('OK', site, view.width, [...new Set(add.map(s => s.channel))].join(', ') || 'keeps its own stock everywhere');
      });
    }
    await Promise.all([pool(), pool(), pool()]);
  } finally { await browser.close(); process.kill(-php.pid); fs.rmSync(tmp, {recursive: true, force: true}); }
})().catch(e => { console.error(e); process.exitCode = 1; });
