// Connect a local Chromium page to the signed Laravel feature-test requests over pipes.
const {chromium}=require('playwright');
const assert=require('node:assert/strict');
const lines=require('node:readline').createInterface({input:process.stdin})[Symbol.asyncIterator]();
const read=async()=>JSON.parse((await lines.next()).value);
(async()=>{
 const browser=await chromium.launch({executablePath:process.env.CHROMIUM||'/usr/bin/chromium',headless:true});
 try {
  if(process.argv[2]==='payment'){
   const {html,catalogue,ref}=await read();
   const page=await browser.newPage({viewport:{width:390,height:844}});
   page.setDefaultTimeout(5000);
   page.on('pageerror',e=>console.error(e));
   await page.route('**/*',async r=>{
    const u=new URL(r.request().url());
    if(u.href==='https://checkout.stripe.com/c/pay/cs_test_Local1')return r.fulfill({body:'Intercepted test handoff'});
    if(u.hostname!=='pilot.invalid')return r.abort();
    if(u.pathname==='/')return r.fulfill({contentType:'text/html',body:html});
    if(u.pathname==='/shop-catalogue.php')return r.fulfill({json:catalogue});
    if(u.pathname!=='/shop-request.php')return r.abort();
    console.log(r.request().postData());
    return r.fulfill({json:await read()});
   });
   await page.goto('https://pilot.invalid/#/status?exchange='+ref);
   assert.equal(await page.locator('#reference').inputValue(),ref);
   await page.locator('#statusEmail').fill('person@example.test');
   await page.locator('#request-status [type=submit]').click();
   await page.getByRole('button',{name:'Pay £22.00 with Stripe'}).click();
   await page.waitForURL('https://checkout.stripe.com/c/pay/cs_test_Local1');
   console.log('ok');
   await page.close();
   return;
  }
  for(let i=0;i<6;i++){
   const {html,catalogue,start,net}=await read();
   const page=await browser.newPage({viewport:start==='buy'?{width:1280,height:850}:{width:390,height:844},deviceScaleFactor:process.env.RA_EXCHANGE_SHOTS?2:1});
   page.setDefaultTimeout(4000);
   page.on('pageerror',err=>console.error(err));
   let receipt,firstRequest;
   await page.route('**/*',async r=>{
    const u=new URL(r.request().url());
    if(u.hostname!=='pilot.invalid')return r.abort();
    if(u.pathname==='/')return r.fulfill({contentType:'text/html',body:html});
    if(u.pathname==='/shop-catalogue.php')return r.fulfill({json:catalogue});
    if(u.pathname!=='/shop-request.php')return r.abort();
    if(receipt) {
     assert.deepEqual(r.request().postDataJSON(),firstRequest);
     return r.fulfill({json:receipt});
    }
    firstRequest=r.request().postDataJSON();
    console.log(r.request().postData());
    receipt=await read();
    if(i===0)return r.abort(); // Simulate a lost response after commit.
    return r.fulfill({json:receipt});
   });
   const click=a=>page.locator('main [data-action="'+a+'"]:visible').first().click();
   const buy=async()=>{await click('product');await click('addbasket')};
   const sell=async()=>{await page.locator('[name="trade-condition"]').first().check();await click('exchange-apply')};
   try{
    await page.goto('https://pilot.invalid/#/'+start+'/catalogue');
    if(i===0){
     await page.locator('main [data-action=product]').first().waitFor();
     // Exercise the unmodified checkout renderer for each retail channel before adding a trade.
     const checks=await page.evaluate(()=>['buy','accessories'].map(channel=>{
       const old={cart:S.cart,step:S.step,fulfilment:S.fulfilment};
       try {
         const p=products.find(item=>item.channel===channel);
         S.cart=[{id:p.id,price:p.price,qty:1}];
         S.step=5;
         S.fulfilment='Click & collect';
         const html=buyCheckout();
         return [html.includes('ra-online'),html.includes('ra-retail-store')];
       } finally {Object.assign(S,old)}
     }));
     const repair=await page.evaluate(()=>{
       const old={flow:S.flow,method:S.method};
       try {
         S.flow='repair';
         S.method='store';
         return raNormalPaymentContract()?.online && raUsesElements('repair');
       } finally {Object.assign(S,old)}
     });
     assert.equal(repair,true);
     assert.equal(await page.locator('footer .raq-marks').count(),1);
     assert.deepEqual(checks,[[true,true],[true,true]]);
    }
    if(start==='buy'){await buy();await click('exchange-pick');await click('select-model');await sell()}
    else{await click('product');await sell();await buy()}
    await click('exchange-extra');
    await page.locator('[data-action=exchange-remove]').last().click();
    await click('exchange-extra');
    const form=page.locator('#exchange-order');
    await form.waitFor();
    assert.equal(await page.locator('footer .raq-marks:visible,footer .payments:visible').count(),0);
    assert.equal(await form.locator('[type=submit]').innerText(),'Reserve both, pay nothing today');
    if(net>0)assert.equal(await form.locator('[name=choice][value=card]').count(),1);
    assert.equal(await page.locator('main [data-action=ra-online]').count(),0);
    if(i===0&&process.env.RA_EXCHANGE_SHOTS){
     const style=await page.addStyleTag({content:'.header{position:static!important}.footer{display:none!important}'});
     await page.screenshot({path:process.env.RA_EXCHANGE_SHOTS+'/6-checkout-pay-online-shop.png',fullPage:true});
     await style.evaluate(x=>x.remove());
    }
    if(net)await form.locator('[name=choice][value='+(net>0?'pay_at_store':'bank')+']').check();
    else assert.equal(await form.locator('[name=choice]').count(),0);
    if(net<0){await form.locator('[name=bank_name]').fill('Local Test');await form.locator('[name=bank_sort]').fill('00-00-00');await form.locator('[name=bank_account]').fill('00000000')}
    await form.locator('[name=name]').fill('Local Test');
    await form.locator('[name=email]').fill('person@example.test');
    await form.locator('[name=phone]').fill('07700900001');
    await form.locator('[name=ownership]').check();
    await form.locator('[name=terms]').check();
    await form.locator('[type=submit]').click();
    if(i===0)await click('exchange-retry');
    await page.getByText('Pending inspection',{exact:false}).first().waitFor();
    assert.doesNotMatch(await page.locator('main').innerText(),/pay online|with Stripe/i);
    assert.equal(await page.locator('footer .raq-marks:visible,footer .payments:visible').count(),0);
    assert.ok((await page.locator('main').innerText()).includes(receipt.ref));
    console.log('ok');
   }catch(e){console.error(start,net,page.url(),(await page.locator('body').innerText()).slice(0,800));throw e}
   await page.close();
  }
 } finally {await browser.close()}
})().catch(e=>{console.error(e);process.exit(1)});

