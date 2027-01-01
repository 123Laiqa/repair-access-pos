// A booking the website did not answer, on a saved copy of a shop's test page against a pretend shop. Every request is intercepted.
//   CHROME=/path/to/chromium node tests/browser/booking-retry.cjs /private/page.html /private/catalogue.json [shots-dir]
const {chromium} = require('playwright'), assert = require('node:assert/strict'), fs = require('node:fs'), path = require('node:path');
const [file, data, shots] = process.argv.slice(2), HOST = 'testweb.example-shop.example', url = 'https://'+HOST+'/';
const js = fs.readFileSync(path.join(__dirname, '../../resources/views/ra/website/booking-retry.js'), 'utf8');
const html = fs.readFileSync(file, 'utf8'), cut = html.lastIndexOf('</body>'), nonce = html.match(/<script nonce="([^"]+)"/)?.[1] ?? '';
const page0 = html.slice(0, cut)+'<script nonce="'+nonce+'">'+js+'</script>'+html.slice(cut), cat = fs.readFileSync(data, 'utf8');
const CHECK = '<!doctype html><title>One moment, please...</title><p>Please wait while your request is being verified...</p>';
let checks = 0; const ok = (v, m) => { assert.ok(v, m); checks++; }, eq = (a, b, m) => { assert.deepEqual(a, b, m); checks++; };

async function open(browser, view, answers) {
  const page = await browser.newPage({viewport: view, isMobile: view.width < 700, hasTouch: view.width < 700, serviceWorkers: 'block'});
  page.setDefaultTimeout(7000);
  const shop = page.shop = {made: new Map(), posts: [], errors: [], left: []};
  page.on('pageerror', e => shop.errors.push(e.message));
  await page.route('**/*', async r => {
    const q = r.request(), u = new URL(q.url());
    if (u.hostname === 'checkout.stripe.com') { shop.left.push(q.url()); return r.fulfill({contentType: 'text/html', body: 'pay'}); }
    if (u.hostname !== HOST) return r.abort();
    if (u.pathname === '/') return r.fulfill({contentType: 'text/html', body: page0});
    if (u.pathname === '/shop-catalogue.php') {
      if (!u.search) return r.fulfill({contentType: 'application/json', body: cat});
      const days = {}; for (let i = 0; i < 14; i++) days[new Date(Date.parse(u.searchParams.get('from')) + i * 864e5).toISOString().slice(0, 10)] = ['10:00', '11:00', '12:00'];
      return r.fulfill({json: {days, hours: true}});
    }
    if (u.pathname !== '/shop-request.php') return r.fulfill({status: 404, body: ''});
    const p = q.postDataJSON();
    if (p.action === 'repair_quote') return r.fulfill({json: {available: true, method: p.method, feePence: 1000, feePayer: 'customer'}});
    shop.posts.push(p);
    const how = answers.shift() ?? 'ok';
    if (how === 'check') return r.fulfill({status: 200, contentType: 'text/html', body: CHECK});           // never reached the shop
    if (how === 'drop') return r.abort('connectionreset');                                                  // never reached the shop
    if (p.action === 'request_state') { const m = shop.made.get(p.key); return r.fulfill({json: m ? (m.online ? {found: false, waiting: true} : {found: true, ref: m.ref}) : {found: false}}); }
    if (how === 'refuse') return r.fulfill({status: 422, json: {error: 'Too many requests. Please try again in a minute.'}});
    if (!shop.made.has(p.key)) shop.made.set(p.key, {ref: ({buy: 'ORD', repair: 'REP', sell: 'TRD'})[p.type]+'-'+String(shop.made.size+1).padStart(12, '0'), type: p.type, online: !!p.inline_elements, total: p.total, status: 'pending', email: 'sent', method: p.method, branch: 'Example'});
    if (how === 'lost') return r.abort('connectionreset');                                                  // the shop has it, the answer was lost
    if (how === 'lost502') return r.fulfill({status: 502, contentType: 'text/html', body: 'Bad gateway'});
    const m = shop.made.get(p.key);
    return r.fulfill({json: {...m, ...(p.inline_elements && !p.hosted_klarna ? {payElements: {id: m.ref}} : {}), ...(p.hosted_klarna ? {payUrl: 'https://checkout.stripe.com/c/pay/cs_test_example'} : {})}});
  });
  await page.goto(url); await page.waitForFunction(() => catalogueLoaded);
  return page;
}

/** The review step with everything filled in, reached through the page's own steps. */
async function review(page, method = 'store', pay = 'pay_at_store') {
  await page.evaluate(async ([method, pay]) => {
    startFlow('repair', products.find(p => p.channel === 'repair').id, 2);
    S.service = repairServicesForModel(S.model)[0][0]; chooseMethod(method); S.repairPrice = repairPriceAt(S.branch);
    Object.assign(S.form, {first: 'Sam Example', email: 'sam@example.test', phone: '07000000000', house: '1', street: 'Example Street', town: 'Exampletown', postcode: 'ZZ1 1ZZ'}); S.form.notes = 'Cracked corner';
    S.addressLookup = {postcode: 'ZZ11ZZ', manual: true, selected: null, rows: []};
    if (method === 'store') { await loadVisitTimes(); S.dateIndex = 2; S.visitTime = '11:00'; S.visitPicked = true; } else await quoteRepairWay();
    S.repairPaymentChoice = pay; S.repairPaymentMethod = 'card'; S.hostedKlarna = pay === 'online' ? 'repair' : null;
    if (pay === 'card') { S.repairPaymentChoice = 'online'; window.Stripe = () => { throw Error('not used here'); }; window.cardBoxes = []; raInlineElementsMount = async (p, type, total) => { cardBoxes.push([p.id, total]); }; }
    S.terms = true; go(wizardPath(7));
  }, [method, pay]);
  await page.waitForTimeout(400);
  eq(await page.evaluate(() => [S.view, S.step]), ['wizard', 7], 'on the review step');
}
const send = async page => { await page.locator('main [data-action="submitrepair"]').last().click(); await page.waitForTimeout(500); };
const note = page => page.locator('.ra-retry');
const again = async page => { await note(page).getByRole('button', {name: 'Try again'}).click(); await page.waitForTimeout(900); };
const kept = page => page.evaluate(() => sessionStorage.getItem('ra-booking-kept'));
const done = async (page, n, refs = 1) => {
  eq(page.shop.made.size, n, 'bookings made'); eq(page.shop.errors, []); eq(await kept(page), null, 'nothing left behind');
  const text = await page.locator('main').innerText(); ok([...page.shop.made.values()].some(m => text.includes(m.ref)), 'reference shown'); await page.close();
};

(async () => {
  const browser = await chromium.launch({executablePath: process.env.CHROME});
  try {
    for (const view of [{width: 1280, height: 900}, {width: 390, height: 844}]) {
      const shot = async (page, n) => { if (shots) await page.screenshot({path: path.join(shots, n+'-'+view.width+'.png'), animations: 'disabled'}); };
      // Nothing wrong: exactly as before.
      let p = await open(browser, view, []); await review(p); await send(p); eq(await note(p).count(), 0); eq(p.shop.posts.length, 1); await done(p, 1);

      // The visitor check answers instead of the shop: said clearly, kept through the refresh it needs, then booked once.
      p = await open(browser, view, ['check']); await review(p); await send(p);
      ok(/couldn't confirm your booking/.test(await note(p).innerText())); eq(p.shop.made.size, 0); eq(await p.locator('#toast').innerText(), '');
      ok(await p.evaluate(() => document.documentElement.scrollWidth <= innerWidth), 'fits'); await shot(p, 'failed');
      await again(p); await p.waitForFunction(() => catalogueLoaded); await p.waitForTimeout(400);
      ok(/Your details are back/.test(await note(p).innerText())); await shot(p, 'back');
      eq(await p.evaluate(() => [S.step, S.form.first, S.form.email, S.form.phone, S.form.notes, S.visitTime, S.dateIndex, S.terms]), [7, 'Sam Example', 'sam@example.test', '07000000000', 'Cracked corner', '11:00', 2, true]);
      await note(p).getByRole('button', {name: 'Try again'}).click().catch(() => {}); await p.waitForTimeout(700);
      eq(new Set(p.shop.posts.map(x => x.key)).size, 1, 'one key'); await done(p, 1);

      // The shop took the booking but its answer was lost. Trying again brings back the same reference.
      for (const lost of ['lost', 'lost502']) {
        p = await open(browser, view, [lost]); await review(p); await send(p); eq(p.shop.made.size, 1); ok(await note(p).count());
        await again(p); if (lost === 'lost502') { await p.waitForFunction(() => catalogueLoaded); await p.waitForTimeout(300); await again(p); } await done(p, 1);
      }
      // Lost answer, then the customer changes the day: told about the first one, and no second one.
      p = await open(browser, view, ['lost']); await review(p); await send(p);
      await p.evaluate(() => { S.visitTime = '12:00'; rerender(); }); await send(p);
      ok(/first booking did go through/.test(await note(p).innerText())); ok((await note(p).innerText()).includes('REP-000000000001')); await shot(p, 'first-went-through');
      eq(p.shop.made.size, 1); eq(await kept(p), null); await p.close();

      // An absent status is ambiguous: the changed day must not be sent, even if the old POST never reached the mock.
      p = await open(browser, view, ['drop']); await review(p); await send(p); await p.evaluate(() => { S.visitTime = '12:00'; rerender(); }); await send(p);
      eq(p.shop.made.size, 0); eq(p.shop.posts.length, 2); eq(p.shop.posts[1].action, 'request_state');
      await note(p).getByRole('button', {name:'Review original details'}).click(); eq(await p.evaluate(() => S.visitTime), '11:00');
      await again(p); eq(p.shop.posts[0].key, p.shop.posts[2].key); await done(p, 1);
      // Changed, and the question itself gets no answer either: still nothing sent twice.
      p = await open(browser, view, ['lost', 'drop']); await review(p); await send(p); await p.evaluate(() => { S.visitTime = '12:00'; rerender(); }); await send(p); eq(p.shop.made.size, 1);
      ok(/earlier booking is not confirmed/.test(await note(p).innerText()));
      await note(p).getByRole('button', {name:'Review original details'}).click(); await again(p); await done(p, 1);
      // Lost answer, then the retry is refused: the first one is found.
      p = await open(browser, view, ['lost', 'refuse']); await review(p); await send(p); await again(p); ok(/did go through/.test(await note(p).innerText())); eq(p.shop.made.size, 1); await p.close();
      // A plain refusal looks as it always did.
      p = await open(browser, view, ['refuse']); await review(p); await send(p); eq(await note(p).count(), 0); ok(/Too many requests/.test(await p.locator('#toast').innerText())); eq(await kept(p), null); await p.close();

      // Klarna by post: lost at each kind of failure, then one hold and one trip to the payment page.
      for (const how of ['check', 'lost']) {
        p = await open(browser, view, [how]); await review(p, 'postal', 'online'); await send(p); ok(await note(p).count(), 'Klarna '+how+': '+await p.evaluate(() => S.view+S.step)+await p.locator('#toast').innerText()); eq(p.shop.left.length, 0);
        await again(p); if (how === 'check') { await p.waitForFunction(() => catalogueLoaded && document.querySelector('.ra-retry')); ok(/details are back/.test(await note(p).innerText())); await again(p).catch(() => {}); }
        await p.waitForURL('https://checkout.stripe.com/**').catch(async () => console.log(how, await p.locator('main').innerText().catch(() => ''), p.shop.posts)); eq(p.shop.left.length, 1, 'one payment page '+how); eq(p.shop.made.size, 1); eq(new Set(p.shop.posts.map(x => x.key)).size, 1); eq(p.shop.errors, []); await p.close();
      }
      // Card on the page: an unanswered online hold uses the original key; previous_key is not a fence for the unknown hold.
      for (const change of [false, true]) {
        p = await open(browser, view, ['lost']); await review(p, 'store', 'card'); await send(p);
        ok(await note(p).count(), 'card: '+await p.locator('#toast').innerText()); eq(await p.evaluate(() => cardBoxes.length), 0);
        if (change) await p.evaluate(() => { S.form.notes = 'Cracked corner and no sound'; rerender(); });
        await again(p);
        if (change) {
          eq(p.shop.posts.length, 2); eq(p.shop.posts[1].action, 'request_state');
          await note(p).getByRole('button', {name:'Review original details'}).click();
          eq(await p.evaluate(() => S.form.notes), 'Cracked corner'); await again(p);
        }
        const bookings = p.shop.posts.filter(x => !x.action);
        eq(await p.evaluate(() => cardBoxes.length), 1, 'one card box');
        ok(bookings.every(x => x.inline_elements && x.type === 'repair')); eq(bookings.length, 2); eq(bookings[0].key, bookings[1].key); eq(bookings[1].previous_key, undefined);
        eq(await note(p).count(), 0); eq(await kept(p), null); eq(p.shop.errors, []); await p.close();
      }
      // Half an hour later, or on another page, the details do not come back.
      p = await open(browser, view, ['drop']); await review(p); await send(p);
      await p.evaluate(() => { const k = JSON.parse(sessionStorage.getItem('ra-booking-kept')); k.at -= 31 * 60e3; sessionStorage.setItem('ra-booking-kept', JSON.stringify(k)); });
      await p.reload(); await p.waitForFunction(() => catalogueLoaded); eq(await note(p).count(), 0); eq(await kept(p), null); eq(await p.evaluate(() => S.form.email), undefined); await p.close();
      console.log('OK', view.width);
    }
  } finally { await browser.close(); }
  console.log('PASS', checks, 'checks');
})().catch(e => { console.error(e); process.exitCode = 1; });
