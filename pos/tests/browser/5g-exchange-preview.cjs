// Intercept all traffic. Synthetic test only; no actual site, data or credentials.
const {chromium}=require('playwright'), assert=require('node:assert/strict'), fs=require('node:fs');
const {execFileSync}=require('node:child_process'), path=require('node:path');
const pos=path.resolve(__dirname,'../..');
const host='testweb.5gconnect.co.uk';
const base=execFileSync(process.env.PHP_BIN||'php',['-r',"require 'app/Services/RaTestwebBasketUx.php'; require 'app/Services/RaTestwebCatalogueUx.php'; echo App\\Services\\RaTestwebCatalogueUx::render(App\\Services\\RaTestwebBasketUx::render(file_get_contents('resources/views/ra/website/dedicated-shop.html')));"],{cwd:pos,encoding:'utf8',maxBuffer:5*1024*1024});
const script=fs.readFileSync(path.join(pos,'resources/views/ra/website/5g-exchange-preview.js'),'utf8');
const branch={id:23,name:'Synthetic branch',address:'Synthetic street',phone:'07700900123',email:'shop@example.test'};
const device={id:'fixture-device',channel:'buy',modelId:14,name:'Synthetic smartphone',cat:'Mobile Phones',brand:'Fixture',price:100,stock:2,branchStock:{23:2},storage:'128GB',colour:'Black',grade:'Brand new',serialized:false,models:[]};
const good={id:'fixture-good',channel:'accessories',name:'Compatible screen protector',cat:'Screen Protectors',brand:'Fixture',price:3,stock:5,branchStock:{23:5},models:[],compatibleDevices:[{id:14,name:device.name}]};
const bad={...good,id:'fixture-bad',name:'Wrong model case',compatibleDevices:[{id:15,name:'Other model'}]};
const fake={...good,id:'fixture-fake',name:'TEST fake compatible accessory'};
const offer={id:'fixture-trade',channel:'sell',name:'Synthetic old phone',cat:'Mobile Phones',brand:'Fixture',modelId:9,conditionId:7,condition:'Working',offerVersion:'fixture-version',storage:'128GB'};
const tests=[];
for(const start of ['buy','sell'])for(const price of [50,100,150])tests.push({start,price,net:100-price});
tests.push({start:'buy',price:138,purchase:1390,net:1252,example:true},{start:'sell',price:138,purchase:1390,net:1252,example:true});
tests.push({start:'buy',price:50,invalid:'stock'},{start:'buy',price:50,invalid:'offer'},{start:'buy',price:50,invalid:'branch'},
 {start:'buy',price:50,invalid:'incompatible'},{start:'buy',price:50,invalid:'price'},{start:'buy',price:50,invalid:'qty'},
 {start:'buy',price:50,invalid:'expired'},{start:'buy',price:50,invalid:'serialized'});
const html=base.replaceAll('__RA_NONCE__','fixture').replace('__RA_COPY_JSON__',JSON.stringify({profile:{name:'Synthetic shop',branches:[branch],mainBranchId:23,websiteSections:['repair','buy','sell','accessories']},headline:'Synthetic repairs',intro:'Fixture',canQuote:false}))
 .replaceAll('__RA_TITLE_HTML__','Synthetic shop').replaceAll('__RA_HEADING_HTML__','Synthetic repairs').replaceAll('__RA_INTRO_HTML__','Fixture').replaceAll('__RA_TOKEN_HTML__','fixture')
 .replace('</body>','<script>'+script+'</script></body>');
(async()=>{
 const browser=await chromium.launch({executablePath:process.env.CHROME||'/tmp/chromium',args:['--host-resolver-rules=MAP * ~NOTFOUND']});
 let count=0;
 try{
  for(const width of [390,1440])for(const t of tests){
   const context=await browser.newContext({viewport:{width,height:844},isMobile:width===390,hasTouch:width===390,serviceWorkers:'block'});
   const page=await context.newPage();
   const nonGet=[],errors=[];
   page.on('pageerror',e=>errors.push(e.message));
   let gets=0;
   const purchase=t.purchase||100;
   const format=n=>new Intl.NumberFormat('en-GB',{style:'currency',currency:'GBP'}).format(n);
   const catalogue=()=>({items:[{...device,name:t.example?'Synthetic iPhone 17 Pro Max':device.name,branchStock:{23:gets>1&&t.invalid==='stock'?0:2},price:gets>1&&t.invalid==='price'?101:purchase,serialized:t.invalid==='serialized'},good,bad,fake,
        {...offer,name:t.example?'Synthetic iPhone 12 Pro Max':offer.name,price:t.price,offerVersion:gets>1&&t.invalid==='offer'?'changed-version':offer.offerVersion}],
      shop:{name:'Synthetic shop',mainBranchId:gets>1&&t.invalid==='branch'?24:23,branches:[branch],publicContact:{address:branch.address,phone:branch.phone},tradeDisabled:[],
      channels:{buy:{collection:true,standard:false},accessories:{collection:true,standard:false}}}});
   await page.route('**/*',r=>{
    if(r.request().method()!=='GET'){nonGet.push(r.request().method());return r.abort()}
    const u=new URL(r.request().url());
    if(u.hostname!==host)return r.abort();
    if(u.pathname==='/')return r.fulfill({contentType:'text/html',body:html});
    if(u.pathname==='/shop-catalogue.php'){gets++;return r.fulfill({json:catalogue()})}
    return r.abort();
   });
   const click=async(a,v)=>page.locator('main [data-action="'+a+'"]'+(v?'[data-value="'+v+'"]':'')+':visible').first().click();
   const buy=async()=>{await click('product',device.id);await click('addbasket');await page.waitForURL('**/#/basket')};
   const apply=async()=>{await page.locator('[name="trade-condition"]').first().check();await click('estimate-apply')};
   const preview=page.locator('[data-5g-exchange-preview]');
   const values=page.locator('[data-5g-estimate-values]');
   try{
    page.setDefaultTimeout(6500);
    await page.goto('https://'+host+'/#/'+t.start+'/catalogue');
    if(t.start==='buy'){
      await buy();
      if(t.invalid==='incompatible')await page.evaluate(()=>addItem(find('fixture-bad'),3));
      if(t.invalid==='qty')await page.evaluate(()=>S.cart[0].qty=3);
      if(t.invalid==='serialized')await page.evaluate(()=>S.cart[0].qty=2);
      await click('estimate-pick');await click('select-model');await apply();
    }else{await click('product');await apply();await buy()}
    await preview.waitFor();
    if(t.invalid==='expired'){
      await values.waitFor();
      // Force browser clock forward without a 60-second real wait.
      await page.evaluate(()=>{Date.now=()=>new Date().getTime()+120000;rerender()});
      assert.equal(await values.count(),0);
      assert.match(await preview.innerText(),/Refresh the estimate/);
    }else if(t.invalid){
      await preview.getByText({stock:'A basket item is no longer available',offer:'This trade-in estimate changed',branch:'This branch cannot currently provide',
        incompatible:'Remove accessories without',price:'A basket item or price changed',qty:'A basket item is no longer available',serialized:'A basket item is no longer available'}[t.invalid],{exact:false}).waitFor();
      assert.equal(await values.count(),0);
    }else{
      await values.waitFor();
      assert.match(await values.innerText(),new RegExp((t.net>0?'Estimated amount you would pay':t.net<0?'Estimated amount the shop would owe':'Even exchange')+' · '+format(Math.abs(t.net)).replace(/[£.]/g,'\\$&')));
      assert.equal(await preview.getByText(good.name,{exact:false}).count(),1);assert.equal(await preview.getByText(bad.name,{exact:false}).count(),0);assert.equal(await preview.getByText(fake.name,{exact:false}).count(),0);
      await click('estimate-extra',good.id);
      await values.getByText(format(purchase+3),{exact:true}).waitFor();
      await click('estimate-plus');
      await values.getByText(format(purchase*2+3),{exact:true}).waitFor();
      await click('estimate-minus');
      await values.getByText(format(purchase+3),{exact:true}).waitFor();
      await page.evaluate(()=>go('#/checkout/5'));
      await preview.waitFor();
      assert.equal(await page.locator('main input').count(),0);
      assert.equal(await page.locator('main [type=submit],main [data-action=submitbuy],main [data-action=submitsell]').count(),0);
      await page.evaluate(()=>createRecord('buy'));
      await page.waitForURL('**/#/basket');
      if(t.example){
       assert.ok((await values.innerText()).includes('£1,255.00'));
       // Switching sections, and switching to an independent browser tab, keep the open page's memory.
       await page.evaluate(()=>go('#/buy'));
       await page.evaluate(()=>go('#/basket'));await values.waitFor();
       assert.ok((await values.innerText()).includes('£1,255.00'));
       const other=await page.context().newPage();
       try{await other.goto('about:blank');await other.bringToFront();await page.bringToFront();assert.ok((await values.innerText()).includes('£1,255.00'))}
       finally{await other.close()}
       // Navigation away and back may use the original document or a full restore; both must be safe.
       await page.goto('about:blank');await page.goBack();await preview.waitFor();
       const restored=await preview.innerText();
       if(restored.includes('Your previous estimate was cleared')){
        assert.equal(await values.count(),0);
       }else{
        await values.waitFor();assert.ok((await values.innerText()).includes('£1,255.00'));
       }
       // Force a full reload. The marker alone survives; no items/prices or checkout advance.
       await page.reload();await preview.getByRole('heading',{name:'Your previous estimate was cleared'}).waitFor();
       assert.equal(await values.count(),0);
       await page.evaluate(()=>go('#/checkout/5'));
       await preview.getByRole('heading',{name:'Your previous estimate was cleared'}).waitFor();
       assert.equal(await page.locator('main input,main [type=submit]').count(),0);
       assert.equal(await page.evaluate(()=>S.cart.length),0);
       await page.evaluate(()=>createRecord('sell'));
       await preview.getByRole('heading',{name:'Your previous estimate was cleared'}).waitFor();
       assert.equal(await page.evaluate(()=>sessionStorage.getItem('ra-5g-estimate-in-progress')),'1');
       await click('estimate-clear');
       assert.equal(await preview.count(),0);
       assert.equal(await page.evaluate(()=>sessionStorage.getItem('ra-5g-estimate-in-progress')),null);
       assert.match(await page.locator('main').innerText(),/Your basket is empty/);
      }else{
       await click('estimate-clear');
       assert.equal(await preview.count(),0);
       assert.match(await page.locator('main').innerText(),/Synthetic smartphone/);
      }
    }
    assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=window.innerWidth+2),true);
    assert.deepEqual(nonGet,[]);assert.deepEqual(errors,[]);
    assert.ok(gets>=2);count++;console.log('PASS',width,t.start,t.price,t.invalid||t.net);
   }catch(e){console.error(width,t,page.url(),(await page.locator('body').innerText()).slice(0,1500));throw e}finally{await context.close()}
  }
 }finally{await browser.close()}
 console.log(count+' isolated estimate scenarios passed; no non-GET requests');
})().catch(e=>{console.error(e);process.exit(1)});
