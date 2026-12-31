/* Eva's hands on two made-up pages: node tests/browser/eva-hands.cjs. No server, no Google, no shop. */
const {chromium} = require('playwright'), fs = require('fs'), path = require('path'), assert = require('assert');
const js = fs.readFileSync(path.join(__dirname, '../../public/js/ra-eva-hands.js'), 'utf8'), html = body => ({contentType: 'text/html', body: `<!doctype html><meta charset="utf-8"><title>x</title><main>${body}</main>`});
const row = (n, sku, price) => `<tr><td><strong>${n}</strong><div>${sku}</div></td><td><details><summary>Edit</summary><form method="POST" action="/save/${sku}"><label>Retail price £<input name="price" value="${price}"></label><label>Website price (£, optional)<input name="web"></label><button>Save changes</button></form></details></td></tr>`;
(async () => {
  const b = await chromium.launch(), p = await b.newPage(), posts = [];
  await p.route('**/*', r => {
    const q = r.request(), u = new URL(q.url()).pathname; if (q.method() === 'POST' && u.startsWith('/save')) posts.push([u, q.postData()]);
    if (u === '/labels') return r.fulfill({json: {known: q.postDataJSON().texts.filter(t => /^(Sell|Cash|Complete sale|Save changes|Edit|Retail price.*|Website price.*|Product name|Create product)$/.test(t))}});
    if (u === '/pos/checkout') return r.fulfill(html(`<a href="/pos/checkout">Sell</a><div id="ra-cart-items"><div class="panel"><select class="ra-product"><option value="1">USB-C cable 1m</option></select><input class="ra-qty" value="1"></div></div><span id="ra-cart-total">£7.99</span><button type="button">Cash</button><button type="button" id="done">Complete sale · £7.99</button>`));
    if (u === '/pos/products') return r.fulfill(html(`<form method="POST" action="/save/new"><label>Product name<input name="name"></label><label>Retail price (£, VAT-inclusive)<input name="price"></label><button>Create product</button></form><table><tbody>${row('USB-C cable 1m', 'CABLE-C', '7.99')}${row('20W charger', 'CHARGE-20', '14.99')}</tbody></table>`));
    return r.fulfill(html('<iframe style="width:900px;height:700px"></iframe>'));
  });
  await p.goto('http://eva.test/'); await p.addScriptTag({content: js});
  await p.evaluate(() => { const no = () => {}; window.cards = []; window.h = RaEvaHands({frame: document.querySelector('iframe'), csrf: 'x', labels: '/labels', routine: [], handsOff: [], spoken: ['/save/.*'], everyday: [], tells: [], pages: {Checkout: {url: '/pos/checkout'}, Products: {url: '/pos/products'}},
    el: (t, c) => { const e = document.createElement('b'); e.textContent = typeof c === 'string' ? c : ''; return e; }, on: new Proxy({card: c => c && cards.push(c.facts)}, {get: (t, k) => t[k] || no, set: () => true})}); h.start(no); });
  const run = (n, a = {}) => p.evaluate(async ([n, a]) => JSON.parse(JSON.stringify(await h.run(n, a))), [n, a]);
  // The till: the button with the total on it is told, and the Sell tab does not empty a basket.
  let r = await run('open_page', {page: 'Checkout'}); assert(r.buttons.includes('Complete sale'), JSON.stringify(r.buttons));
  r = await run('press', {button: 'Sell'}); assert.match(r.error, /empty the basket/); assert.equal(r.in_the_basket.total, '£7.99');
  // Products: a price typed in the add form is not saved by another form's button, and near finds the row.
  await run('open_page', {page: 'Products'}); await run('press', {button: 'Edit', near: 'USB-C cable 1m'});
  await run('fill', {fields: [{field: 'Retail price (£, VAT-inclusive)', value: '8.99'}]}); r = await run('press', {button: 'Save changes', near: 'USB-C cable 1m', agreed: 'yes'}); assert.match(r.error, /another form/); assert.equal(posts.length, 0);
  r = await run('fill', {fields: [{field: 'Retail price £', value: '8.99'}], near: 'USB-C cable 1m'}); assert.deepEqual(r.set, ['Retail price £'], JSON.stringify(r));
  await run('press', {button: 'Save changes', near: 'USB-C cable 1m', agreed: 'yes'}); assert.equal(posts.length, 1); assert.equal(posts[0][0], '/save/CABLE-C'); assert.match(posts[0][1], /price=8\.99/);
  console.log('Eva\'s hands: all checks passed'); await b.close();
})().catch(e => { console.error(e); process.exit(1); });
