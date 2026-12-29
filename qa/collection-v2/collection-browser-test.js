const assert=require('node:assert/strict');
const fs=require('node:fs');
const {chromium}=require('playwright');
const html=fs.readFileSync(__dirname+'/pilot-injected.html','utf8')
 .replaceAll('__RA_NONCE__','syntheticnonce').replaceAll('__RA_TOKEN_HTML__','synthetictoken')
 .replaceAll('__RA_TITLE_HTML__','PhoneLabs Synthetic').replaceAll('__RA_HEADING_HTML__','Synthetic repairs').replaceAll('__RA_INTRO_HTML__','Synthetic fixture')
 .replaceAll('__RA_COPY_JSON__',JSON.stringify({profile:{name:'PhoneLabs Synthetic',mainBranchId:4,branches:[{id:4,name:'Synthetic branch',address:'Sample Street, Burnley'}]},headline:'Synthetic repairs',intro:'Synthetic fixture',canQuote:false}));
const fixture={shop:{name:'PhoneLabs Synthetic',mainBranchId:4,branches:[{id:4,name:'Synthetic branch',address:'Sample Street, Burnley',phone:'07700900012'}],
 policies:{terms:'https://synthetic.invalid/terms',privacy:'https://synthetic.invalid/privacy'},websiteFulfilment:{repair:{
 store:{enabled:true},postal:{standard:{enabled:true,feePayer:'customer',feePence:1000}},
 collectReturn:{enabled:true,feePayer:'customer',feeVaries:true,paymentRequired:true,onlinePaymentAvailable:true}}}},
 items:[{id:'repair-1',channel:'repair',name:'Sample Phone',cat:'Mobile Phones',brand:'Sample',services:[['Screen',80,'wrench']],branchRepairPrices:{Screen:{4:8000}}}],homeSections:{}};
function j(route,data,status=200){return route.fulfill({status,contentType:'application/json',body:JSON.stringify(data)})}
function plusDate(iso,days){const d=new Date(iso+'T12:00:00Z');d.setUTCDate(d.getUTCDate()+days);return d.toISOString().slice(0,10)}
async function setup(browser,opts={}){
 const context=await browser.newContext({viewport:opts.mobile?{width:320,height:640}:{width:1280,height:850},deviceScaleFactor:1});
 const page=await context.newPage(),state={quotes:[],slots:[],lookups:[],submits:[],errors:[],paymentAttempts:0};
 page.on('pageerror',e=>state.errors.push(e.message));
 await page.route('**/*',async route=>{
   const req=route.request(),u=new URL(req.url());
   if(u.hostname==='checkout.stripe.com'){state.redirect=u.href;return route.fulfill({contentType:'text/html',body:'<h1>Synthetic payment destination (no live payment)</h1>'})}
   if(u.hostname!=='synthetic.invalid')return route.abort();
   if(u.pathname==='/shop-catalogue.php'){
     if(u.searchParams.get('times')==='1'){
       state.slots.push({branch:u.searchParams.get('branch'),from:u.searchParams.get('from')});
       const from=u.searchParams.get('from'),days={},windows={};for(let i=0;i<7;i++){const day=plusDate(from,i);days[day]=opts.noSlots?[]:(i===0?[]:['10:00','11:00']);windows[day]=i===0?[]:[{id:'early-pickup',label:'Early collection',start:'10:00',end:'11:59',available:!opts.noSlots},{id:'late-pickup',label:'Late collection',start:'13:00',end:'16:59',available:false}]}
       return j(route,{hours:true,days,collection_windows:{version:'a'.repeat(64),days:windows}});
     }
     const data=structuredClone(fixture);
     if(opts.paymentOff)delete data.shop.websiteFulfilment.repair.collectReturn.paymentRequired;
     if(opts.paymentMethods)data.shop.websiteFulfilment.repair.collectReturn.paymentMethods=opts.paymentMethods;
     if(opts.paymentUnavailable)data.shop.websiteFulfilment.repair.collectReturn.onlinePaymentAvailable=false;
     return j(route,data);
   }
   if(u.pathname==='/shop-postcode.php'){
     const pc=u.searchParams.get('postcode');state.lookups.push(pc);
     if(opts.noAddressList)return j(route,{data:{postcode:pc,addresses:[]},manual_entry:true});
     return j(route,{data:{postcode:pc,town:'Burnley',addresses:[{line1:'4 Sample Street',town:'Burnley',postcode:pc,label:'4 Sample Street, Burnley, '+pc},{line1:'Sample Building',town:'Burnley',postcode:pc,label:'Sample Building, Burnley, '+pc}]},manual_entry:true});
   }
   if(u.pathname==='/shop-request.php'){
     const payload=req.postDataJSON();if(payload.action==='repair_quote'){
       state.quotes.push(payload);const pc=payload.address.postcode.replace(/\s/g,'').toUpperCase(),q={BB111NH:[0,2.5],BB112AA:[1000,3.1],BB113AA:[1500,5.1],BB114AA:[2000,7.1]}[pc];
       if(!q)return j(route,{available:false,error:'Sorry, this address is outside our service area.'},422);
       return j(route,{available:true,method:'collect',feePence:q[0],miles:q[1],feePayer:'customer'});
     }
     state.submits.push(payload);state.paymentAttempts++;
     if(opts.submitRetry&&state.paymentAttempts===1)return j(route,{error:'Secure payment link unavailable. Retry with the same details.'},503);
     if(opts.badRedirect)return j(route,{ref:'REP-SYNTHETIC',type:'repair',method:'collect',total:payload.total,payUrl:'https://evil.invalid/pay'});
     return j(route,{ref:'REP-SYNTHETIC',type:'repair',method:'collect',total:payload.total,payUrl:'https://checkout.stripe.com/c/pay/synthetic-fixture'});
   }
   if(u.pathname==='/retail-account.js')return route.fulfill({contentType:'application/javascript',body:''});
   if(u.pathname==='/'||u.pathname==='/storefront-pos.html')return route.fulfill({contentType:'text/html',body:html});
   return route.fulfill({status:404,body:''});
 });
 await page.goto('https://synthetic.invalid/#/repair/product/repair-1');
 await page.waitForURL('**/booking/2');await page.locator('[data-action="next"]').click();
 await page.waitForURL('**/booking/3');return {context,page,state};
}
async function checkPopup(page,pc,fee){
 await page.locator('[data-action="method"][data-value="collect"]').click();
 await page.locator('#ra-collection-postcode').waitFor({state:'visible'});
 assert.equal(await page.locator('[data-ra-continue]').isVisible(),false);
 await page.locator('[data-ra-pc]').fill(pc);await page.locator('[data-ra-check]').click();
 await page.locator('[data-ra-continue]').waitFor({state:'visible'});
 assert.match(await page.locator('[data-ra-result]').textContent(),fee===0?/Free/:new RegExp('£'+(fee/100).toFixed(2).replace('.','\\.')));assert.equal(await page.locator('[data-ra-check]').isVisible(),false);const bounds=await page.locator('#ra-collection-postcode').boundingBox(),vp=page.viewportSize();assert.ok(bounds.x>=0&&bounds.width+bounds.x<=vp.width+1&&bounds.height<=vp.height);
}
async function addressTimeContact(page,state,pc,manual=false){
 await page.locator('[data-ra-continue]').click();await page.waitForURL('**/booking/4');
 assert.equal(await page.locator('[data-field="first"]').count(),0,'address screen has no contact inputs');
 assert.equal(await page.locator('#ra-address-postcode').inputValue(),pc);
 assert.equal(state.slots.length,0,'no capacity request before address confirmation');
 await page.locator('#address-pick').waitFor();assert.equal(await page.locator('#address-pick option').first().textContent(),'Select your address');assert.equal(await page.locator('#address-pick option').last().textContent(),'My address is not listed');assert.equal(await page.locator('[data-field="house"]').count(),0);
 if(manual){await page.locator('#address-pick').selectOption('manual');
   await page.locator('[data-field="house"]').fill('9');await page.locator('[data-field="street"]').fill('Manual Road');await page.locator('[data-field="town"]').fill('Burnley');
 }else{
   await page.locator('#address-pick').waitFor();await page.locator('#address-pick').selectOption('0');
   assert.equal(await page.locator('[data-field="house"]').count(),0);assert.equal(await page.locator('[data-field="street"]').count(),0);assert.match(await page.locator('[data-ra-selected-address]').innerText(),/4 Sample Street, Burnley/);
 }
 await page.locator('[data-action="ra-collection-address-next"]').click();await page.waitForURL('**/booking/5');
 await page.locator('[data-action="ra-collection-window"][data-value="early-pickup"]:enabled').waitFor({state:'visible'}); await page.locator('[data-action="ra-collection-window"][data-value="early-pickup"]').click(); assert.ok(state.slots.length);assert.equal(state.slots[0].branch,'4');
 await page.locator('[data-action="next"]').click();await page.waitForURL('**/booking/6');assert.equal(await page.locator('[data-field="house"]').count(),0,'contact screen has no address inputs');
 for(const [k,v] of Object.entries({first:'Synthetic',last:'Customer',email:'synthetic@example.test',phone:'07700900012'}))await page.locator('[data-field="'+k+'"]').fill(v);
 await page.locator('[data-action="details-next"]').click();await page.waitForURL('**/booking/7');
 assert.ok(await page.locator('[data-requested-time]').isVisible());assert.match(await page.locator('body').innerText(),/The shop will contact you to confirm the time/);
}
(async()=>{
 const browser=await chromium.launch({executablePath:'/usr/bin/chromium',headless:true,args:['--no-sandbox','--disable-dev-shm-usage']});
 try{
  // Immediate popup, invalid/outside checks, three separate screens, secure deposit, retry idempotence.
  const a=await setup(browser,{submitRetry:true,paymentMethods:['card','klarna','apple_pay','google_pay']});
  await a.page.locator('[data-action="method"][data-value="collect"]').click();
  await a.page.locator('#ra-collection-postcode').waitFor();
  await a.page.locator('[data-ra-pc]').fill('bad');await a.page.locator('[data-ra-check]').click();
  assert.match(await a.page.locator('[data-ra-result]').textContent(),/valid full UK postcode/);assert.equal(a.state.quotes.length,0);
  await a.page.locator('[data-ra-pc]').fill('M1 1AA');await a.page.locator('[data-ra-check]').click();
  await a.page.locator('[data-ra-alts]').waitFor();assert.match(await a.page.locator('[data-ra-result]').textContent(),/Outside our collection area/);
  assert.ok(await a.page.locator('[data-ra-alt="store"]').isVisible());assert.ok(await a.page.locator('[data-ra-alt="postal"]').isVisible());
  assert.equal(await a.page.locator('[data-ra-continue]').isVisible(),false);assert.equal(a.state.slots.length,0);
  await a.page.locator('[data-ra-pc]').fill('BB11 3AA');await a.page.locator('[data-ra-check]').click();await a.page.locator('[data-ra-continue]').waitFor();
  assert.match(await a.page.locator('[data-ra-result]').textContent(),/£15\.00/);assert.equal(await a.page.locator('[data-ra-check]').isVisible(),false);
  await addressTimeContact(a.page,a.state,'BB11 3AA');
  assert.equal(await a.page.locator('[data-action="submitrepair"]').isEnabled(),false);
  await a.page.locator('[data-action="ra-collection-payment"][data-value="deposit"]').click();
  assert.match(await a.page.locator('body').innerText(),/£9\.50/);assert.match(await a.page.locator('body').innerText(),/£85\.50/);assert.equal(await a.page.locator('[data-action="submitrepair"]').isEnabled(),false);for(const id of ['card','klarna','apple_pay','google_pay'])assert.ok(await a.page.locator('[data-action="ra-repair-payment-method"][data-value="'+id+'"]').isVisible());await a.page.locator('[data-action="ra-repair-payment-method"][data-value="card"]').click();assert.equal(await a.page.locator('[data-action="ra-repair-payment-method"][data-value="card"]').getAttribute('aria-pressed'),'true');
  await a.page.locator('[data-check="terms"]').check();await a.page.locator('[data-action="submitrepair"]').click();
  await a.page.waitForFunction(()=>document.body.innerText.includes('Retry with the same details'));
  assert.equal(a.state.submits.length,1);assert.equal(a.state.submits[0].collection_payment,'deposit');assert.equal(a.state.submits[0].total,9500);
  assert.ok(a.state.submits[0].visit);assert.equal(a.state.submits[0].collection_window,'early-pickup');assert.equal(a.state.submits[0].collection_window_version,'a'.repeat(64));assert.equal(a.state.submits[0].repair_payment_method,'card');assert.equal(a.state.submits[0].collection_amount,undefined);
  assert.equal(await a.page.evaluate(()=>sessionStorage.getItem('5gc-last')),null);
  await a.page.locator('[data-action="submitrepair"]').click();await a.page.waitForURL('https://checkout.stripe.com/c/pay/synthetic-fixture');
  assert.equal(a.state.submits.length,2);assert.equal(a.state.submits[0].key,a.state.submits[1].key);assert.equal(a.state.redirect,'https://checkout.stripe.com/c/pay/synthetic-fixture');
  assert.deepEqual(a.state.errors,[]);await a.context.close();console.log('PASS desktop: immediate popup, invalid/outside, fee, dropdown, real capacity, contact, deposit, no receipt before payment, same-key retry & synthetic Stripe redirect');
  // Mobile, free postcode, manual address fallback, absent payment flag holds final submission.
  const b=await setup(browser,{mobile:true,paymentOff:true,noAddressList:true});
  await checkPopup(b.page,'BB11 1NH',0);await addressTimeContact(b.page,b.state,'BB11 1NH',true);
  assert.match(await b.page.locator('body').innerText(),/Online payment setup is not ready/);assert.equal(await b.page.locator('[data-action="submitrepair"]').isEnabled(),false);
  assert.equal(b.state.submits.length,0);assert.deepEqual(b.state.errors,[]);await b.context.close();console.log('PASS mobile: free collection, manual address, capacity, separate contact, payment policy absent blocks submit');
  // Existing store/postal paths not changed by correction.
  const c=await setup(browser);await c.page.locator('[data-action="method"][data-value="postal"]').click();assert.equal(await c.page.locator('#ra-collection-postcode').count(),0);
  await c.page.locator('[data-action="next"]').click();await c.page.waitForURL('**/booking/6');assert.ok(await c.page.locator('[data-field="house"]').isVisible());assert.ok(await c.page.locator('[data-field="first"]').isVisible());
  assert.deepEqual(c.state.errors,[]);await c.context.close();console.log('PASS postal legacy combined contact/address untouched');
  const e=await setup(browser);await e.page.locator('[data-action="method"][data-value="store"]').click();assert.equal(await e.page.locator('#ra-collection-postcode').count(),0);await e.page.locator('[data-action="next"]').click();await e.page.waitForURL('**/booking/5');assert.ok(await e.page.locator('.sliderpanel').isVisible());assert.deepEqual(e.state.errors,[]);await e.context.close();console.log('PASS store legacy appointment untouched');
 }finally{await browser.close()}
})().catch(e=>{console.error(e);process.exitCode=1});
