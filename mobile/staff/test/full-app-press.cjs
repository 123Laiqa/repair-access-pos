// Presses every button on every page of the review build, and inside every pop-up, and reports any that error or do nothing.
// Also finds words that run off a 360 px phone, and words about work this kind of shop does not do.
// npm run build:review && node test/full-app-press.cjs [parts|repair|phones|mix] [more] [sideways]   (more: parts with every extra POS tool switched on)
// The buttons that change the kind of shop are left to full-app-jobs.cjs, because every page after them would be another shop's.
const { chromium } = require('playwright');
const { readFileSync } = require('node:fs');
const { join } = require('node:path');
const args = process.argv.slice(2), sideways = args.includes('sideways'), extra = args.includes('more'), shop = args.find(x => x !== 'sideways' && x !== 'more') || 'parts';
if (!['parts', 'repair', 'phones', 'mix'].includes(shop)) throw new Error('Unknown kind of shop: ' + shop);
const file = 'file://' + join(__dirname, '../../../deploy/admin-app-review/index.html') + '?shop=' + shop + (extra ? '&more=all' : '');
const rep = /repair(?!\s?(access|agent))|(?<!support )\btickets?\b|technician|\bbench\b/i, phone = /trade-in|\bIMEI|sell your phone|sell to you/i, wrong = { parts: [rep, phone], phones: [rep], repair: [/trade-in|sell your phone|sell to you/i], mix: [] }[shop].map(x => x.source);
const ids = [...readFileSync(join(__dirname, '../src/full/pages.data.js'), 'utf8').matchAll(/^@([^|]+)\|/gm)].map(m => m[1]).concat('deal', 'sellin');
const groups = ['sales', 'repairs', 'prices', 'stock', 'cust', 'reports', 'conn', 'mkt', 'msg', 'web', 'staff', 'cat', 'trade', 'whole', 'corp', 'set', 'acc', 'desk', 'appr', 'app'].map(a => ['group', a]);
const more = [['ticket', 2051], ['ticket', 2048], ['customer', 0], ['report', 'transactions'], ['doc', 'prices:sell'], ['doc', 'tills']];
const all = ids.map(p => [p]).concat(groups, more), lanes = 4;

async function lane(browser, size, jobs) {
  const page = await browser.newPage({ viewport: size }), bad = [], errors = [], skipped = [];
  let where = '', pressed = 0;
  page.on('pageerror', e => errors.push(`${where}: ${e.message}`));
  page.on('console', m => { if (m.type() === 'error') errors.push(`${where}: ${m.text().slice(0, 200)}`); });
  await page.goto(file); await page.waitForSelector('[role=tablist]');
  for (const [p, a] of jobs) {
    where = p + (a === undefined ? '' : ':' + a);
    const r = await page.evaluate(async ([p, a, wrong]) => {
      const tick = () => new Promise(f => { const c = new MessageChannel(); c.port1.onmessage = () => setTimeout(f, 0); c.port2.postMessage(0); });
      const set = stack => { for (let i = 0; i < 3; i++) dispatchEvent(new PopStateEvent('popstate', { state: { stack } })); };
      const open = async () => { const back = [...document.querySelectorAll('[role=button]')].find(x => x.textContent === 'Back to Sam'); if (back) back.click(); set([{ p: 'ra.sounds.mine' }]); await tick(); set([{ p: 'ra.pos' }, { p, a }]); await tick(); };
      const box = () => document.querySelector('[role=dialog]');
      const main = () => { const s = [...document.querySelectorAll('#root div')].filter(x => getComputedStyle(x).overflowY === 'auto' && !x.closest('[role=dialog]')); return s[0]; };
      const live = '[role=button]:not([aria-disabled=true]):not([aria-pressed=true]),[role=switch],[role=radio]:not([aria-checked=true]),[role=tab]:not([aria-selected=true])';
      const words = [], rude = s => wrong.forEach(w => { const m = s.match(new RegExp('.{0,25}(' + w + ').{0,25}', 'i')); if (m && !words.includes(m[0])) words.push(m[0]); });
      const kinds = x => { const q = x.closest('[role=dialog]'); return (p === 'ra.features.shop' && /^(Parts|Repairs|Phones|Accessories|The public|Other shops|Both)/.test(x.getAttribute('aria-label') || x.textContent)) || (p === 'ra.features.shop' && x.getAttribute('role') === 'switch' && document.body.textContent.includes('More from the POS')) || (q && /^Whose app/.test(q.textContent)); };
      const btns = root => (root ? [...root.querySelectorAll(live)].filter(x => x.getAttribute('aria-label') !== 'Close' && x.textContent !== 'Sign out' && x.textContent !== 'Look as Alex' && !kinds(x)) : []);
      const name = x => x.getAttribute('aria-label') || x.textContent.slice(0, 50);
      const html = () => document.getElementById('root').innerHTML, dead = [], skipped = [], lost = []; let n = 0, used = false;
      const press = async (x, path) => { const was = html(); n++; x.click(); await tick(); if (html() === was) { await new Promise(f => setTimeout(f, 60)); if (html() === was && ![...document.querySelectorAll('[role=alert]')].some(q => /^(Fill in|Type |An IMEI|Add an item|Choose at|".*needs a number)|: saved$/.test(q.textContent))) dead.push(path); } if (used && /does not use this page/.test(main().textContent)) lost.push(path); };
      await open(); used = !main().textContent.includes('does not use this page');
      const off = [...main().querySelectorAll('*')].filter(x => x.childNodes.length && [...x.childNodes].some(y => y.nodeType === 3 && y.data.trim())).filter(x => { const r = x.getBoundingClientRect(); if (r.right <= innerWidth + 1 && r.left >= -1) return false; for (let q = x.parentElement; q; q = q.parentElement) if (/auto|scroll/.test(getComputedStyle(q).overflowX) && q.scrollWidth > q.clientWidth + 1) return false; return true; }).map(x => x.textContent.slice(0, 40));
      if (!/^(ra.features.shop|ra.layouts)$/.test(p) && !main().textContent.includes('does not use this page')) rude(main().innerText); const empty = !main().textContent.trim(), count = btns(main()).length;
      for (let i = 0; i < count; i++) {
        await open(); const x = btns(main())[i]; if (!x) continue; const a1 = name(x); await press(x, a1);
        if (!document.querySelector('[role=tablist]')) throw new Error('signed out');
        if (!box()) { // a form or a list of choices that opened on the page itself
          const now = btns(main()), cancel = now.findIndex(q => q.textContent === 'Cancel'), choice = main().querySelector('[role=radiogroup] [role=radio][aria-checked=false]');
          if (choice) await press(choice, a1 + ' > ' + name(choice)); else if (cancel > 0) await press(now[cancel - 1], a1 + ' > ' + name(now[cancel - 1]));
          continue;
        }
        if (!/Whose app/.test(box().textContent)) rude(box().innerText); const m = btns(box()).length;
        for (let j = 0; j < m; j++) {
          await open(); const y = btns(main())[i]; if (!y || name(y).slice(0, 9) !== a1.slice(0, 9)) { skipped.push(a1); break; } y.click(); await tick(); const z = btns(box())[j]; if (!z) continue; const a2 = name(z), old = box(); await press(z, a1 + ' > ' + a2);
          if (box() && box().innerHTML !== '' && box() && btns(box()).length) { const l = btns(box()), last = l.filter(q => !/^(Cancel|Close|Back|Not now|Keep it|Go back)$/.test(name(q))).pop(); if (last && old) await press(last, a1 + ' > ' + a2 + ' > ' + name(last)); }
        }
      }
      return { lost, dead, off, empty, n, skipped, words };
    }, [p, a, wrong]);
    if (p === 'ra.layouts') { await page.goto('about:blank'); await page.goto(file); await page.waitForSelector('[role=tablist]'); }
    pressed += r.n; if (process.env.COUNT) console.log(where, r.n);
    r.skipped.forEach(d => skipped.push(where + ': ' + d));
    if (r.empty) bad.push(where + ' is empty'); r.lost.forEach(d => bad.push(`${where} leads to a page this shop does not have: ${d}`)); r.dead.forEach(d => bad.push(`${where} does nothing: ${d}`)); r.words.forEach(d => bad.push(`${where} has words for another shop: ${d}`)); r.off.forEach(d => bad.push(`${where} runs off the screen: ${d}`));
  }
  await page.close();
  return { bad, errors, pressed, skipped };
}
(async () => {
  const browser = await chromium.launch(), size = sideways ? { width: 740, height: 360 } : { width: 360, height: 740 };
  const rs = await Promise.all(Array.from({ length: lanes }, (_, i) => lane(browser, size, all.filter((x, n) => n % lanes === i))));
  await browser.close();
  const bad = rs.flatMap(r => r.bad), errors = [...new Set(rs.flatMap(r => r.errors))];
  console.log([...bad, ...errors.map(e => 'ERROR ' + e)].join('\n'));
  const gone = rs.flatMap(r => r.skipped); if (gone.length) console.log('Not finished, because the line was removed or moved:\n  ' + gone.join('\n  '));
  console.log(`${shop}${extra ? ' with everything on' : ''}${sideways ? ', sideways' : ''}: ${all.length} screens, ${rs.reduce((t, r) => t + r.pressed, 0)} presses, ${bad.length} problems, ${errors.length} errors`);
  process.exit(bad.length + errors.length ? 1 : 0);
})();
