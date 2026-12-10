const { chromium } = require('playwright');
const base = process.argv[2] || 'http://127.0.0.1:8099';
const out = process.env.SHOT_DIR || './';
const email = process.argv[3] || ('demo' + Date.now() + '@example.test');
const slug = 'demo-shop-' + Date.now().toString(36);
const crypto = require('crypto');
function totp(b32) { const a = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567'; let bits = ''; for (const c of b32.toUpperCase()) { const v = a.indexOf(c); if (v >= 0) bits += v.toString(2).padStart(5, '0'); }
  const key = Buffer.from(bits.match(/.{8}/g).map(x => parseInt(x, 2))); const ctr = Buffer.alloc(8); ctr.writeBigUInt64BE(BigInt(Math.floor(Date.now() / 30000)));
  const h = crypto.createHmac('sha1', key).update(ctr).digest(); const o = h[h.length - 1] & 15; return String(((h.readUInt32BE(o) & 0x7fffffff) % 1000000)).padStart(6, '0'); }
(async () => {
  const b = await chromium.launch();
  const ctx = await b.newContext({ ignoreHTTPSErrors: true, httpCredentials: process.env.BASIC_USER ? { username: process.env.BASIC_USER, password: process.env.BASIC_PASS } : undefined });
  const p = await ctx.newPage(); const errs = [];
  p.on('pageerror', e => errs.push(e.message)); p.on('console', m => { if (m.type() === 'error' && !m.text().startsWith('Failed to load resource')) errs.push(m.text()); });
  p.on('response', r => { if (r.status() >= 400 && !r.url().includes('/pos/website-requests/order-alerts')) errs.push(r.status() + ' ' + new URL(r.url()).pathname); });
  const ok = (c, msg) => { console.log((c ? 'PASS ' : 'FAIL ') + msg); if (!c) process.exitCode = 1; };
  await p.goto(base + '/'); await p.screenshot({ path: out + '1-home.png', fullPage: true });
  ok(await p.getByRole('link', { name: 'Start your free month' }).isVisible(), 'home shows trial CTA');
  for (const path of ['/features', '/pricing', '/demo']) { const r = await p.goto(base + path); ok(r.status() === 200, path + ' 200'); }
  await p.screenshot({ path: out + '2-demo.png', fullPage: true });
  await p.goto(base + '/pricing'); await p.screenshot({ path: out + '3-pricing.png', fullPage: true });
  await p.getByRole('link', { name: 'Start free trial' }).first().click();
  await p.fill('#shop_name', 'Demo Phone Repairs');
  await p.fill('#slug', slug);
  await p.waitForTimeout(800);
  ok((await p.textContent('#slug-hint')).includes('available'), 'short name check says available');
  await p.fill('#owner_name', 'Demo Owner'); await p.fill('#email', email);
  await p.fill('#password', 'demo-password-123'); await p.fill('#password_confirmation', 'demo-password-123');
  await p.check('input[name=terms]'); await p.screenshot({ path: out + '4-signup.png', fullPage: true });
  await p.click('button[type=submit]');
  ok(p.url().includes('/start-trial/check-email'), 'reached check-email');
  await p.screenshot({ path: out + '5-sent.png', fullPage: true });
  await p.click('#test-verify-link');
  ok(p.url().includes('/payment'), 'verify link opened payment step');
  ok(await p.locator('#first-charge').isVisible(), 'first charge date shown: ' + (await p.textContent('#first-charge')).trim());
  await p.screenshot({ path: out + '6-payment.png', fullPage: true });
  await p.check('input[name=charge_terms]'); await p.click('button[type=submit]');
  if (p.url().includes('/test-card')) {
    await p.fill('#card', '4242 4242 4242 4242'); await p.fill('#expiry', '12/30'); await p.fill('#cvc', '123');
    await p.screenshot({ path: out + '7-card.png', fullPage: true });
    await p.click('button[type=submit]');
  } else if (p.url().includes('stripe.com')) {
    console.log('INFO Stripe test checkout at ' + p.url().split('?')[0]);
    await p.fill('#email', email).catch(()=>{});
    await p.fill('#cardNumber', '4242424242424242'); await p.fill('#cardExpiry', '12 / 30'); await p.fill('#cardCvc', '123');
    await p.fill('#billingName', 'Demo Owner').catch(()=>{});
    await p.fill('#billingPostalCode', 'BB11 1AA').catch(()=>{});
    await p.screenshot({ path: out + '7-stripe.png', fullPage: true });
    await p.click('button[type=submit]'); await p.waitForURL(/\/welcome/, { timeout: 60000 });
  }
  ok(p.url().endsWith('/welcome'), 'welcome page after payment method');
  await p.screenshot({ path: out + '8-welcome.png', fullPage: true });
  await p.click('#open-pos'); await p.waitForLoadState();
  console.log('INFO after Open my POS: ' + new URL(p.url()).pathname);
  await p.screenshot({ path: out + '9-after-open.png', fullPage: true });
  ok(/\/(pos|account\/two-step)/.test(p.url()), 'POS or two-step setup opened on the platform address');
  if (p.url().includes('/two-step/setup')) {
    const key = (await p.textContent('p.mono')).replace(/\s/g, '');
    await p.fill('#code', totp(key)); await p.fill('#password', 'demo-password-123'); await p.click('button.btn:has-text("Turn on")');
    await p.waitForLoadState(); console.log('INFO after two-step setup: ' + new URL(p.url()).pathname);
    await p.screenshot({ path: out + '9b-codes.png', fullPage: true });
    await p.goto(base + '/pos'); console.log('INFO /pos -> ' + new URL(p.url()).pathname);
    await p.screenshot({ path: out + '9c-pos.png', fullPage: true });
    ok(new URL(p.url()).pathname === '/pos', 'POS dashboard opens after two-step setup');
    ok((await p.content()).includes('Demo Phone Repairs'), 'POS shows the new shop name');
    global.KEY = key;
  }
  // sign out and back in with the chosen password
  await ctx.clearCookies(); await p.goto(base + '/login');
  await p.fill('input[name=email]', email); await p.fill('input[name=password]', 'demo-password-123'); await p.click('button[type=submit]');
  await p.waitForLoadState(); console.log('INFO after sign-in: ' + new URL(p.url()).pathname);
  if (global.KEY && p.url().includes('two-step')) { await p.waitForTimeout(31000); await p.fill('input[name=code]', totp(global.KEY)); await p.click('button.btn:has-text("Verify")'); await p.waitForLoadState(); }
  console.log('INFO after second sign-in: ' + new URL(p.url()).pathname);
  ok(new URL(p.url()).pathname === '/pos', 'owner can sign in again with password and code');
  // Homepage settings on the new shop, then its own storefront preview
  await p.goto(base + '/pos/website-management'); await p.waitForTimeout(500);
  ok((await p.content()).includes('Homepage and repair options'), 'website hub shows Homepage and repair options');
  let hr = await p.goto(base + '/pos/website/home-content?page=repair'); ok(hr.status() === 200, 'homepage settings page opens');
  await p.fill('#s0-eyebrow', 'New shop'); await p.fill('#s0-title', 'Demo slide saved in POS'); await p.fill('#s0-copy', 'Saved by the staging check.');
  await p.fill('#s0-button', 'Book now'); await p.fill('#s0-image', 'assets/workshop.webp');
  await p.click('#home-channel-form button.btn'); await p.waitForLoadState();
  ok((await p.content()).includes('Repair page saved.'), 'repair page slide saved');
  await p.screenshot({ path: out + '11-home-content.png', fullPage: true });
  hr = await p.goto(base + '/pos/website/home-content?page=repair_options'); ok(hr.status() === 200, 'repair options tab opens');
  ok((await p.content()).includes('Not shown to customers.'), 'Klarna shows as not shown');
  await p.screenshot({ path: out + '12-repair-options.png', fullPage: true });
  const pv = await p.getAttribute('#storefront-preview-link', 'href'); ok(!!pv, 'preview link shown to owner');
  if (pv) { const cat = await (await ctx.request.get(pv + '/shop-catalogue.php')).json();
    ok((cat.shop.websiteHome.repair.slides[0] || {}).title === 'Demo slide saved in POS', 'saved slide reaches the shop catalogue');
    console.log('INFO owner preview ' + pv.replace(/[a-f0-9]{32}/, '<token>')); }
  // mobile layout
  const m = await b.newContext({ viewport: { width: 390, height: 844 }, ignoreHTTPSErrors: true, httpCredentials: process.env.BASIC_USER ? { username: process.env.BASIC_USER, password: process.env.BASIC_PASS } : undefined });
  const mp = await m.newPage(); await mp.goto(base + '/'); await mp.screenshot({ path: out + '10-mobile-home.png', fullPage: true });
  const w = await mp.evaluate(() => document.documentElement.scrollWidth); ok(w <= 390, 'mobile home has no sideways scroll (' + w + ')');
  await mp.goto(base + '/start-trial'); const w2 = await mp.evaluate(() => document.documentElement.scrollWidth); ok(w2 <= 390, 'mobile signup no sideways scroll (' + w2 + ')');
  ok(errs.length === 0, 'no browser errors ' + JSON.stringify(errs.slice(0, 3)));
  console.log('INFO email ' + email);
  await b.close();
})();
