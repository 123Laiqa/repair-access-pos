// The combined Buy and Sell checkout in real Chromium, against signed Laravel feature-test requests over pipes.
// Every run starts on one side, adds the other, leaves and comes back, refreshes, then checks out once for both.
const {chromium}=require('playwright');
const assert=require('node:assert/strict');
const lines=require('node:readline').createInterface({input:process.stdin})[Symbol.asyncIterator]();
const read=async()=>JSON.parse((await lines.next()).value);
const shots=process.env.RA_EXCHANGE_SHOTS;
(async()=>{
 const browser=await chromium.launch({executablePath:process.env.CHROMIUM||'/usr/bin/chromium',headless:true});
 try {
  for(let i=0;i<12;i++){
   const {html,catalogue,start,net,size}=await read();
   const page=await browser.newPage({viewport:size==='desktop'?{width:1280,height:850}:{width:390,height:844},deviceScaleFactor:shots?2:1});
   page.setDefaultTimeout(5000);
   const errors=[];
   page.on('pageerror',e=>errors.push(String(e)));
   let receipt;
   await page.route('**/*',async r=>{
    const u=new URL(r.request().url());
    if(u.hostname!=='shop.invalid')return r.abort();
    if(u.pathname==='/')return r.fulfill({contentType:'text/html',body:html});
    if(u.pathname==='/shop-catalogue.php')return r.fulfill({json:catalogue});
    if(u.pathname!=='/shop-request.php')return r.abort();
    console.log(r.request().postData());
    receipt=await read();
    return r.fulfill({json:receipt});
   });
   const main=page.locator('main');
   const click=a=>page.locator('main [data-action="'+a+'"]:visible').first().click();
   const text=async()=>(await main.innerText()).replace(/\s+/g,' ');
   const has=async t=>{await main.getByText(t,{exact:false}).first().waitFor();};
   const fits=async()=>assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),'sideways scroll');
   const shot=async name=>{ // for people: the whole page, with the menu bars where they belong
    if(!shots)return;
    const style=await page.addStyleTag({content:'.header{position:static!important}.bottomnav,.footer{display:none!important}body{padding-bottom:0!important}'}).catch(()=>null);
    await page.evaluate(()=>{document.activeElement?.blur();scrollTo(0,0)});
    await page.screenshot({path:`${shots}/${name}-${size}.png`,fullPage:true});
    await style?.evaluate(x=>x.remove());
   };
   const pickOld=async()=>{await page.locator('[name="trade-condition"]').first().check()};
   try{
    if(start==='buy'){
     await page.goto('https://shop.invalid/#/buy/catalogue');
     await click('product');await click('addbasket');
     await has('Sell your old device too?');
     assert.equal(await main.getByText('separate requests').count(),0);
     assert.equal(await main.getByText('Sell your old device too',{exact:false}).count(),1);
     if(net>0)await shot('1-basket-offers-to-sell');
     await click('exchange-pick');
     await has('You are buying');                         // the purchase is still in sight on the sell pages
     await click('select-model');await pickOld();
     await has('Take ');
     if(net>0)await shot('2-sell-page-remembers');
     assert.equal(await page.getByRole('button',{name:'Sell only, keep my basket for later'}).count(),1);
     await click('exchange-apply');
    }else{
     await page.goto('https://shop.invalid/#/sell/catalogue');
     await click('product');await pickOld();
     await has('Buy a device too?');
     if(net>0)await shot('3-sell-first-offers-to-buy');
     assert.equal(await page.getByRole('button',{name:'Sell only'}).count(),1);
     await click('exchange-apply');
     await has('You are selling');
     await page.reload();                                 // refresh before anything is in the basket
     await has('You are selling');
     await click('product');
     await has('You are selling');
     await click('addbasket');
    }
    await has('Buy and sell in one checkout');
    // Back and forth, then a refresh: neither side is forgotten.
    await page.goBack();await page.goForward();
    await page.evaluate(()=>{location.hash='#/buy'});
    await main.locator('[data-exchange-strip]').waitFor();
    assert.match(await main.locator('[data-exchange-strip]').innerText(),/Buying[\s\S]+Selling/);
    await fits();
    await page.reload();
    await main.locator('[data-exchange-strip]').waitFor();
    await click('exchange-open');
    await page.reload();
    await has('Buy and sell in one checkout');
    const both=await text();
    assert.match(both,/You are buying .*Example Phone 13.*You are selling .*Example Phone 11/);
    const kind=net>0?'pay':net<0?'receive':'even';
    assert.equal(await page.locator('[data-exchange-balance='+kind+']').count(),1);
    assert.ok(both.includes(net>0?'You pay the difference · £110.00':net<0?'We owe you · £50.00':'Even swap · nothing to pay'),both);
    assert.match(both,/We check the device before anyone pays/);
    assert.match(both,/its price can change/);
    const form=page.locator('#exchange-order');
    if(net>0){
     // This shop takes no payment online, so the counter is the only way and is already chosen.
     assert.deepEqual(await form.locator('[name=choice]').evaluateAll(x=>x.map(e=>[e.value,e.checked])),[['pay_at_store',true]]);
     assert.equal(await form.locator('[name^=bank_]').count(),0);
    }else if(net<0){
     const box=form.locator('#exchange-bank');
     assert.equal(await box.isVisible(),false);
     await form.locator('[name=choice][value=cash]').check();
     assert.equal(await box.isVisible(),false);
     await form.locator('[name=choice][value=bank]').check();
     assert.equal(await box.isVisible(),true);
     await form.locator('[name=bank_name]').fill('Sample Person');
     await form.locator('[name=bank_sort]').fill('00-00-00');
     await form.locator('[name=bank_account]').fill('00000000');
    }else assert.equal(await form.locator('[name=choice]').count(),0);
    await form.locator('[name=name]').fill('Sample Person');
    await form.locator('[name=email]').fill('person@example.test');
    await form.locator('[name=phone]').fill('07700900001');
    await form.locator('[name=ownership]').check();
    await form.locator('[name=terms]').check();
    await fits();
    const kept=()=>page.evaluate(()=>JSON.stringify(sessionStorage)+JSON.stringify(localStorage));
    for(const secret of ['00000000','00-00-00','person@example.test','07700900001'])assert.ok(!(await kept()).includes(secret),'kept '+secret);
    await shot('4-checkout-'+kind+(start==='sell'?'-from-sell':''));
    await form.locator('[type=submit]').click();
    await has('Pending inspection');
    assert.ok((await text()).includes(receipt.ref));
    await fits();
    await shot('5-receipt-'+kind);
    await page.reload();                                  // the reference survives a refresh too
    await has(receipt.ref);
    for(const secret of ['00000000','person@example.test'])assert.ok(!(await kept()).includes(secret),'kept '+secret);
    await click('exchange-done');
    await page.reload();
    await main.locator('h1,h2').first().waitFor();
    assert.equal(await main.locator('[data-exchange-strip]').count(),0);
    assert.deepEqual(errors,[]);
    console.log('ok');
   }catch(e){console.error(size,start,net,page.url(),errors,(await page.locator('body').innerText()).slice(0,1500));throw e}
   await page.close();
  }
 } finally {await browser.close()}
})().catch(e=>{console.error(e);process.exit(1)});
