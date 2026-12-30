// Run against private GET captures of the signed PhoneLabs homepage and shop-catalogue.php.
const {chromium} = require('playwright');
const assert = require('node:assert/strict');
const read = path => require('node:fs').readFileSync(path,'utf8');
const [htmlPath,jsonPath] = process.argv.slice(2);
const original = read(htmlPath), catalogue = read(jsonPath);
const dir = __dirname+'/../../resources/views/ra/website/quick-models/';
const css = original.indexOf(':is(.header,.raq-rail) .raq-tabs{');
const cssEnd = original.indexOf('</style>',css);
const js = original.indexOf('// Uses the native storefront',cssEnd);
const jsEnd = original.indexOf('</script>',js);
assert(css>0 && js>cssEnd && jsEnd>js);
const marks = original.slice(js,jsEnd).match(/const marks = (.*);/)[1];
const candidate = original.slice(0,css)+read(dir+'picker.css')+original.slice(cssEnd,js)
  +read(dir+'picker.js').replace('__RA_MARKS__',()=>marks)+original.slice(jsEnd);
(async()=>{
  const browser = await chromium.launch({executablePath:process.env.CHROME});
  try {
    const baseline = new Map();
    for (const [name,html] of [['before',original],['after',candidate]]) {
      const page = await browser.newPage({serviceWorkers:'block',viewport:{width:390,height:844},hasTouch:true});
      const errors = [];
      page.on('pageerror',e=>errors.push(e.message));
      page.setDefaultTimeout(4000);
      await page.route('**/*',r=>{
        const u = new URL(r.request().url());
        if (r.request().method()==='GET' && u.origin==='https://testweb.phonelabs.co.uk') {
          if (u.pathname==='/') return r.fulfill({contentType:'text/html',body:html});
          if (u.pathname==='/shop-catalogue.php') return r.fulfill({contentType:'application/json',body:catalogue});
        }
        return r.abort();
      });
      await page.goto('https://testweb.phonelabs.co.uk/');
      await page.locator('.navrow[data-raq] [data-value="Mobile Phones"]').waitFor();
      const bar = page.locator('.bottomnav');
      const top = page.locator('.raq-tabs');
      for (const width of [390,360,414,700,701,768,1440,390]) {
        await page.setViewportSize({width,height:844});
        await page.evaluate(()=>new Promise(resolve=>requestAnimationFrame(()=>requestAnimationFrame(()=>resolve(true)))));
        const mobile = width<=700;
        assert.equal(await bar.isVisible(),mobile);
        assert.equal(await top.isVisible(),width<=960 && (!mobile || (name==='before' && !original.includes('data-bottom-services'))));
        const state = await page.evaluate(()=>({
          width:document.documentElement.scrollWidth,
          footer:[...document.querySelectorAll('footer a')].filter(a=>
            !(a.matches('[data-action="footer-link"][href="#"]') &&
              ['About Us','Returns & Refunds','Delivery Information','FAQs','Tech Blog','Why Choose Us','Cookie Policy'].includes(a.dataset.value))
          ).map(a=>[a.textContent.trim(),a.href]),
          tools:[...document.querySelectorAll('.hamb,.logo,.headtools button,.navinner button,.headrow .maintabs')].map(b=>[b.offsetWidth,b.offsetHeight]),
          bar:document.querySelector('.bottomnav').innerHTML
        }));
        if (name==='before') baseline.set(width,state);
        else assert.deepEqual(state,baseline.get(width));
        console.log(name,width,state.width);
        if (width===390 || width===768) await page.screenshot({path:name+width+'.png',animations:'disabled'});
      }
      if (name==='after') {
        for (const selector of ['.hamb','.logo','.headtools [data-action="basket"]','.navinner [data-value="Mobile Phones"]'])
          assert(await page.locator(selector).first().isVisible(),selector);
        for (const section of ['buy','sell','accessories','repair']) {
          await bar.locator('[data-value="'+section+'"]').tap();
          await bar.locator('.active[data-value="'+section+'"]').waitFor();
          assert(!await top.isVisible());
        }
        const hamburger = page.locator('.hamb');
        const drawer = page.locator('#mobilemenu.open');
        const services = drawer.locator('.raq-services button');
        const openDrawer = async () => {
          await hamburger.tap();
          await services.first().waitFor();
          assert(await page.locator('#app').evaluate(el=>el.inert));
          assert.equal(await drawer.getAttribute('role'),'dialog');
          assert.equal(await hamburger.getAttribute('aria-expanded'),'true');
          assert.deepEqual(await services.evaluateAll(bs=>bs.map(b=>b.dataset.value)),
            await bar.locator('button').evaluateAll(bs=>bs.map(b=>b.dataset.value)));
          assert.deepEqual(await drawer.locator('[aria-current=page]').evaluateAll(bs=>bs.map(b=>b.dataset.value)),
            await bar.locator('.active').evaluateAll(bs=>bs.map(b=>b.dataset.value)));
        };
        for (const width of [320,360,414,700,390]) {
          await page.setViewportSize({width,height:844});
          await openDrawer();
          await drawer.evaluate(el=>Promise.allSettled(el.getAnimations({subtree:true}).map(a=>a.finished)));
          assert(await services.evaluateAll(bs=>bs.every(b=>{
            const rect=b.getBoundingClientRect();
            return rect.left>=0 && rect.right<=innerWidth && rect.height>=44;
          })));
          await drawer.locator('[data-action="close-menu"]').tap();
          await drawer.waitFor({state:'detached'});
        }
        await hamburger.press('Enter');
        await drawer.locator('[aria-current=page]:focus').waitFor();
        await page.keyboard.press('Escape');
        await page.locator('.hamb:focus').waitFor();
        await page.getByText('Book a Repair',{exact:true}).filter({visible:true}).first().tap();
        await page.waitForURL('**/#/repair/devices');
        for (const section of ['buy','sell','accessories','repair','repair']) {
          await openDrawer();
          if (section==='buy') await page.screenshot({path:'sidebar.png',animations:'disabled'});
          const button = drawer.locator('.raq-services [data-value="'+section+'"]');
          if (section==='sell') await button.press('Space');
          else await button.tap();
          await page.waitForURL('**/#/'+(section==='repair'?'':section));
          await drawer.waitFor({state:'detached'});
          await bar.locator('.active[data-value="'+section+'"]').waitFor();
          assert.equal(await hamburger.getAttribute('aria-expanded'),'false');
          assert(!await top.isVisible());
        }
        await openDrawer();
        await drawer.locator('[data-value="Mobile Phones"]').tap();
        await page.locator('.raq-panel').waitFor();
        await page.keyboard.press('Escape');
        await openDrawer();
        await page.setViewportSize({width:1440,height:844});
        await drawer.waitFor({state:'detached'});
        await page.locator('.headrow .maintabs').waitFor();
        assert(!await page.locator('#app').evaluate(el=>el.inert));
        await page.setViewportSize({width:390,height:844});
        // Exercise the renderer with every nonempty subset, including Parts.
        for (let mask=1;mask<32;mask++) {
          const expected = await page.evaluate(mask=>{
            const list = ['repair','buy','sell','accessories','parts'].filter((_,i)=>mask & (1<<i));
            navTabs.splice(0,navTabs.length,...list);
            S.section=list[0];
            S.view='basket';
            render();
            return list;
          },mask);
          assert.deepEqual(await bar.locator('button').evaluateAll(bs=>bs.map(b=>b.dataset.value)),expected);
          assert(!await top.isVisible(),String(mask));
          await openDrawer();
          assert.deepEqual(await services.evaluateAll(bs=>bs.map(b=>b.dataset.value)),expected);
          await page.keyboard.press('Escape');
          await drawer.waitFor({state:'detached'});
        }
        for (const fault of ['hidden','transparent','wrong-active','disabled','incomplete','missing']) {
          await page.evaluate(fault=>{
            render();
            const nav = document.querySelector('.bottomnav');
            if (fault==='hidden') nav.style.display='none';
            if (fault==='transparent') nav.style.opacity='0';
            if (fault==='wrong-active') nav.querySelector('button').classList.toggle('active');
            if (fault==='disabled') nav.querySelector('button').disabled=true;
            if (fault==='incomplete') nav.querySelector('button').remove();
            if (fault==='missing') nav.remove();
          },fault);
          await top.waitFor();
        }
      }
      assert.deepEqual(errors,[]);
      await page.close();
    }
  } finally { await browser.close() }
})().catch(e=>{console.error(e.stack.slice(0,550));process.exitCode=1});
