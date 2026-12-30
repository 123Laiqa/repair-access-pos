// Offline replay only. Pass a private testweb HTML and JSON catalogue capture.
const fs = require('node:fs'), assert = require('node:assert/strict');
const {chromium} = require('playwright');
const dir = __dirname+'/../../resources/views/ra/website/quick-models/';
const read = name => fs.readFileSync(name,'utf8');
const [htmlPath, jsonPath] = process.argv.slice(2);
const html = read(htmlPath), catalogue = JSON.parse(read(jsonPath));
const css = read(dir+'picker.css'), js = read(dir+'picker.js');
(async () => {
  const browser = await chromium.launch({executablePath:process.env.CHROME});
  try {
    for (const [width,height] of [[1440,900],[414,896],[390,844],[360,800],[320,640]]) {
      const page = await browser.newPage({viewport:{width,height},isMobile:width<700,hasTouch:width<700,serviceWorkers:'block'});
      const errors = [];
      page.on('pageerror',e => errors.push(e.message));
      page.setDefaultTimeout(4500);
      const marks = width===320 ? '{}' : read(dir+'marks.json');
      const data=structuredClone(catalogue);
      const repair=data.items.find(p=>p.channel==='repair');
      data.items.push({...repair,cat:'Smartwatches',enabled:false,id:'disabled-watch'},
        {...repair,cat:'Laptops',services:[],id:'empty-repair'},
        {...data.items.find(p=>p.channel==='buy'),cat:'Smartwatches',stock:0,id:'empty-watch'});
      const fixture = html.replace('</body>',()=>'<style>'+css+'</style><script>'+js.replace('__RA_MARKS__',marks)+'</script></body>');
      await page.route('**/*',r=>{
        const u = new URL(r.request().url());
        if (r.request().method()!=='GET' || u.hostname!=='fixture.invalid') return r.abort();
        if (u.pathname==='/') return r.fulfill({contentType:'text/html',body:fixture});
        if (u.pathname==='/shop-catalogue.php') return r.fulfill({json:data});
        return r.abort();
      });
      await page.goto('https://fixture.invalid/');
      const tabs = page.locator(width<=700 ? '.bottomnav:visible button' : 'header .maintabs:visible button');
      const phones = page.locator('header .navinner [data-value="Mobile Phones"]');
      await phones.waitFor();
      const categories=page.locator('header .navinner button');
      assert.deepEqual((await categories.allTextContents()).map(s=>s.trim()),['Mobile Phones','Tablets','Our Store']);
      if(width<700){
        await page.locator('header .hamb').click();
        assert.doesNotMatch(await page.locator('#mobilemenu').innerText(),/Smartwatches|Gaming|Laptops/);
        await page.locator('#mobilemenu [data-value="Mobile Phones"]').click();
        await page.locator('.raq-panel').waitFor();
        await page.keyboard.press('Escape');
      }
      assert.deepEqual(await tabs.allTextContents(),['Repair','Buy','Sell','Accessories']);
      assert.equal(await page.locator('.raq-marks svg').count(),width===320?0:5);
      assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth));
      await phones.click();
      const brands = page.locator('.raq-brand h3');
      await brands.first().waitFor();
      assert.deepEqual((await brands.allTextContents()).slice(0,2),['Apple','Samsung']);
      const apple = await page.locator('.raq-brand').first().locator('.raq-item a').allTextContents();
      const proMax = apple.findIndex(name=>/iPhone 17 Pro Max$/i.test(name));
      const economy = apple.findIndex(name=>/iPhone 17\s*E$/i.test(name));
      assert.ok(proMax >= 0 && economy > proMax, '17 Pro Max precedes 17E');
      const first = page.locator('.raq-item a').first();
      const expected = await first.getAttribute('href');
      assert.ok(catalogue.items.some(p=>p.channel==='repair'&&expected==='#/repair/product/'+p.id));
      assert.doesNotMatch(await page.locator('header').innerText(), /Smartwatches|Laptops|Gaming/);
      await page.screenshot({animations:'disabled',path:'quick-model-'+width+'.png'});
      const box = await page.locator('.raq-panel').boundingBox();
      assert.ok(box.x>=-1 && box.x+box.width<=width+1 && box.y+box.height<=height);
      await page.locator('.raq-bar select').selectOption('Samsung');
      assert.deepEqual(await page.locator('.raq-brand:visible h3').allTextContents(),['Samsung']);
      await page.locator('.raq-bar input').fill('not-a-real-model');
      assert.equal(await page.locator('.raq-item:visible').count(),0);
      await page.keyboard.press('Escape');
      assert.equal(await page.locator('.raq-panel').count(),0);
      await phones.click();
      await first.click();
      await page.waitForURL('**/repair/booking/2');
      await tabs.getByText('Buy',{exact:true}).click();
      await page.waitForURL('**/#/buy');
      assert.doesNotMatch(await page.locator('header .navinner').innerText(),/Smartwatches/);
      await phones.click();
      await page.locator('.raq-item summary').first().click();
      const links = await page.locator('.raq-item a').evaluateAll(list=>list.map(a=>a.hash));
      assert.ok(links.length && links.every(link=>catalogue.items.some(p=>p.channel==='buy' && p.stock>0 && link==='#/buy/product/'+p.id)));
      await page.locator('details.raq-item[open] a').first().click();
      await page.waitForURL('**/buy/product/*');
      for(const name of ['Sell','Accessories']){
        await tabs.getByText(name,{exact:true}).click();
        await page.waitForURL('**/#/'+name.toLowerCase());
        assert.equal(await page.locator('.raq-panel').count(),0);
        assert.equal(await categories.count(),0);
      }
      if(width!==320) await page.locator('.raq-marks').screenshot({path:'quick-footer-'+width+'.png'});
      // Isolated positive and negative visibility fixtures without any API writes.
      await page.evaluate(() => {
        const r=products.find(p=>p.channel==='repair');
        products.push({...r,id:'repair-mock',raw:{...r.raw,cat:'Smartwatches'}});
      });
      await tabs.getByText('Repair',{exact:true}).click();
      await page.waitForURL('**/#/');
      await page.locator('header .navinner [data-value="Smartwatches"]').waitFor();
      await page.evaluate(()=>{products.length=0;render()});
      assert.equal(await page.locator('header .navinner [data-value="Smartwatches"]').count(),0);
      assert.equal(await page.locator('header .navinner [data-value="Mobile Phones"]').count(),0);
      assert.deepEqual(errors,[]);
      console.log('PASS',width,links.length,'buy listings');
      await page.close();
    }
  } finally {await browser.close()}
})().catch(e=>{console.error(e);process.exitCode=1});
