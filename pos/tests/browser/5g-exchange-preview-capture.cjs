// Replay existing PUBLIC 5G capture in a network-isolated browser. No real site request.
const {chromium}=require('playwright'), assert=require('node:assert/strict'), fs=require('node:fs');
const path=require('node:path');
const capture=process.env.CAPTURE_DIR;
if(!capture)throw Error('Set CAPTURE_DIR to an existing authorised public HTML/catalogue capture; no downloads');
const host='testweb.5gconnect.co.uk';
const raw=fs.readFileSync(path.join(capture,host+'.html'),'utf8');
assert.match(raw,/ra signed testweb basket UX/);
const catalogue=JSON.parse(fs.readFileSync(path.join(capture,host+'.json'),'utf8'));
const script=fs.readFileSync(path.resolve(__dirname,'../../resources/views/ra/website/5g-exchange-preview.js'),'utf8');
const html=raw.replace('</body>','<script>'+script+'</script></body>');
(async()=>{
 const browser=await chromium.launch({executablePath:process.env.CHROME||'/tmp/chromium',args:['--host-resolver-rules=MAP * ~NOTFOUND']});
 try {
  for(const width of [390,1440])for(const t of [{buy:'stock-2377',sell:'sell-331',start:'buy',net:'£1,203.99'},{buy:'stock-2391',sell:'sell-352',start:'sell',net:'£425.01'}]){
   const page=await browser.newPage({viewport:{width,height:844},isMobile:width===390,hasTouch:width===390,serviceWorkers:'block'});
   const nonGet=[],errors=[];
   page.on('pageerror',e=>errors.push(e.message));
   await page.route('**/*',r=>{
     if(r.request().method()!=='GET'){nonGet.push(r.request().method());return r.abort()}
     const u=new URL(r.request().url());if(u.hostname!==host)return r.abort();
     if(u.pathname==='/')return r.fulfill({contentType:'text/html',body:html});
     if(u.pathname==='/shop-catalogue.php')return r.fulfill({json:catalogue});
     return r.abort();
   });
   const click=async(a,v)=>page.locator('main [data-action="'+a+'"]'+(v?'[data-value="'+v+'"]':'')+':visible').first().click();
   const buy=async()=>{await page.evaluate(id=>go('#/buy/product/'+id),t.buy);await click('addbasket');await page.waitForURL('**/#/basket')};
   const sell=async()=>{
    await page.evaluate(id=>go('#/sell/product/'+id),t.sell);
    // Set the exact native variant where the model has several storage choices.
    const variant=page.locator('#sell-variant');
    if(await variant.count()) {
     const target=await page.evaluate(id=>{const p=find(id);return [...document.querySelectorAll('#sell-variant option')].map(o=>o.value).find(id=>sameSellVariant(find(id),p))},t.sell);
     if(target)await variant.selectOption(target);
    }
    await page.locator('[name="trade-condition"][value="'+t.sell+'"]').check();await click('estimate-apply');
   };
   try{
    page.setDefaultTimeout(9000);await page.goto('https://'+host+'/#/'+t.start+'/catalogue');
    await page.locator('[data-action=product]').first().waitFor();
    if(t.start==='buy'){await buy();await click('estimate-pick');await sell()}else{await sell();await buy()}
    const values=page.locator('[data-5g-estimate-values]');
    await values.waitFor();assert.ok((await values.innerText()).includes(t.net));
    assert.ok(await page.getByRole('heading',{name:'Fits your selected device'}).count());
    assert.equal(await page.locator('main [type=submit],main input').count(),0);
    assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=window.innerWidth+2),true);
    assert.deepEqual(nonGet,[]);assert.deepEqual(errors,[]);
    console.log('PASS existing public capture',width,t.start,t.net);
   }catch(e){console.error(width,t,page.url(),(await page.locator('body').innerText()).slice(0,1400));throw e}
   finally{await page.close()}
  }
 }finally{await browser.close()}
})().catch(e=>{console.error(e);process.exit(1)});
