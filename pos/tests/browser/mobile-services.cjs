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
        assert.equal(await top.isVisible(),width<=960 && (!mobile || name==='before'));
        const state = await page.evaluate(()=>({
          width:document.documentElement.scrollWidth,
          footer:[...document.querySelectorAll('footer a')].map(a=>a.href),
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
})().catch(e=>{console.error(e.message.slice(0,350));process.exitCode=1});
