// Run against private GET captures or rendered test fixtures. Block all network access.
const {chromium}=require('playwright');
const fs=require('node:fs'),assert=require('node:assert/strict');
const folder=process.argv[2], rendered=process.argv[3]==='rendered';
const read=path=>fs.readFileSync(path,'utf8');
const dir=__dirname+'/../../resources/views/ra/website/quick-models/';
const source=read(dir+'picker.js');
const css=read(dir+'picker.css');
(async()=>{
 const browser=await chromium.launch({executablePath:process.env.CHROME,args:['--host-resolver-rules=MAP * ~NOTFOUND']});
 let count=0;
 try{
  const names=fs.readdirSync(folder).filter(f=>f.endsWith('.html') && (rendered||f.startsWith('testweb.')));
  assert.ok(names.length);
  for(const file of names.sort()){
   const host=rendered?'testweb.fixture.invalid':file.slice(0,-5);
   const data=JSON.parse(read(folder+'/'+host+'.json'));
   const html=read(folder+'/'+file);
   // Replace an already injected picker in private captures, never run it twice.
   const captured=html.includes('// Uses the native storefront');
   const marks=captured ? html.match(/const marks = (.*);/)[1] : '{}';
   const script=source.replace('__RA_MARKS__',()=>marks);
   const fixture=rendered?html:captured?html.replace(/(<script[^>]*>)\/\/ Uses the native storefront[\s\S]*?<\/script>/,
     (_,tag)=>tag+script+'</script>'):html.replace('</body>',()=>'<style>'+css+'</style><script>'+script+'</script></body>');
   for(const width of [390,1366]){
    const page=await browser.newPage({viewport:{width,height:844},isMobile:width===390,hasTouch:width===390,serviceWorkers:'block'});
    const errors=[];
    page.on('pageerror',e=>errors.push(e.message));
    page.setDefaultTimeout(3000);
    await page.context().route('**/*',r=>{
     const u=new URL(r.request().url());
     if(r.request().method()!=='GET'||u.hostname!==host)return r.abort();
     if(u.pathname==='/')return r.fulfill({contentType:'text/html',body:fixture});
     if(u.pathname==='/shop-catalogue.php')return r.fulfill({json:data});
     return r.abort();
    });
    try{
     await page.goto('https://'+host+'/');
     await page.locator('.navrow[data-raq]').waitFor({state:'attached'});
     if (width===390) {
       assert.equal(await page.locator('.bottomnav:visible').count(),1,'mobile service bar');
       assert.equal(await page.locator('.raq-tabs:visible').count(),0,'duplicate service tabs');
     }
     if (captured && !rendered && width===390) {
       const bar=page.locator('.bottomnav');
       const drawer=page.locator('#mobilemenu.open');
       const keys=buttons=>buttons.evaluateAll(bs=>bs.map(b=>b.dataset.value));
       const enabled=await keys(bar.locator('button'));
       for(const key of [...enabled.slice(1),enabled[0]]) {
         await page.locator('.hamb').tap();
         const services=drawer.locator('.raq-services button:visible');
         await services.first().waitFor();
         assert.deepEqual(await keys(services),enabled);
         assert.deepEqual(await keys(drawer.locator('[aria-current="page"]')),await keys(bar.locator('.active')));
         await drawer.locator('.raq-services [data-value="'+key+'"]').tap();
         await drawer.waitFor({state:'detached'});
         await page.waitForURL('**/#/'+(key==='repair'?'':key));
         await bar.locator('.active[data-value="'+key+'"]').waitFor();
         assert.equal(await page.locator('.raq-tabs:visible').count(),0);
       }
     }
     assert.deepEqual(await page.locator('footer [data-action="footer-link"][href="#"]').evaluateAll(
       links=>links.map(a=>a.dataset.value).filter(label=>/about|returns|delivery|faq|blog|why choose us|cookie/i.test(label))),[]);
     if(captured && !rendered) {
       assert.equal(await page.locator('footer [data-value="Warranty Information"]').count(),1);
     }
     const footer=await page.locator('footer a').evaluateAll(links=>links.map(a=>a.href));
     for(const key of ['terms','privacy']){
       const url=data.shop.policies?.[key];
       if(url)assert.ok(footer.includes(url),key+' link missing');
     }
     assert.equal(await page.locator('footer .paylogo').count(),0);
     if(rendered) {
       const fields=await page.evaluate(()=>['repair','buy','sell','accessories'].map(flow=>detailsForm(flow)));
       for(const content of fields) {
         assert.match(content,/Full name/);
         assert.doesNotMatch(content,/Last name \*|First name \*/);
       }
     }
     const button=page.locator('.navrow[data-raq] [data-value="Mobile Phones"]');
     await button.click();
     const brands=await page.locator('.raq-brand h3').allTextContents();
     const priority=brands.map(b=>/^(apple|iphone)\b/i.test(b)?0:/^samsung\b/i.test(b)?1:2);
     assert.deepEqual(priority,[...priority].sort());
     assert.deepEqual(await page.locator('.raq-bar option').allTextContents(),['All brands',...brands]);
     const columns=await page.locator('.raq-brand').evaluateAll(cols=>cols.map(col=>[
       col.querySelector('h3').textContent,[...col.querySelectorAll('.raq-item a')].map(a=>a.hash)
     ]));
     for(const [brand,urls] of columns)assert.ok(urls.every(url=>data.items.some(i=>
       i.channel==='repair' && i.brand.trim()===brand && url==='#/repair/product/'+i.id)),brand);
     if(host==='testweb.hexhalifax.co.uk')console.log('HEX',brands.join(', '));
     const links=await page.locator('.raq-item a').evaluateAll(list=>list.map(a=>a.hash));
     assert.ok(links.length>0);
     assert.ok(links.every(hash=>data.items.some(i=>i.channel==='repair'&&i.services?.length&&hash==='#/repair/product/'+i.id)));
     const quote=page.locator('.raq-quote a');
     const enabled=await page.evaluate(()=>MERCHANT_COPY.canQuote===true);
     assert.equal(await quote.count(),Number(enabled));
     if(enabled)assert.equal(await quote.getAttribute('href'),'/storefront/account/repair-quotations');
     assert.deepEqual(errors,[]);
     count++;
     if(width===390)console.log(file,links.length,'repair links, quote',enabled);
    }catch(e){console.error('FAIL',file,width,errors,e.message.slice(0,160));process.exitCode=1}
    finally{await page.close()}
   }
  }
  console.log(count,'of',names.length*2,'desktop/mobile checks passed');
 }finally{await browser.close()}
})().catch(e=>{console.error(e);process.exitCode=1});
