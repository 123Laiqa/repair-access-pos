// Checkout, payment change and confirmation on a signed test website. Every request is intercepted: no shop, Stripe or mail contact.
// CHROME=/path/to/chromium node tests/browser/testweb-checkout.cjs [screenshot-folder]
const assert=require('node:assert/strict');
const {chromium}=require('playwright');
const {execFileSync}=require('node:child_process');
const path=require('node:path');
const pos=path.resolve(__dirname,'../..'),shots=process.argv[2];
const php=String.raw`
namespace App\Services {
 final class RaCollectionRollout {public static function eligible(int $shop):bool{return false;}}
 final class RaQuickModels {public static function eligible(int $shop):bool{return true;}}
 final class RaLocalPostcodeLookup {public static function enabledFor(int $shop):bool{return true;}}
 final class RaCollectionOnlinePay {public static function normalEnabled(int $shop):bool{return true;}}
}
namespace App\Support {final class StorefrontTenant {public static function domain():string{return 'testweb.hexhalifax.co.uk';}}}
namespace {function config($key){return 3;} function resource_path($p){return getcwd().'/resources/'.$p;} function report($e){throw $e;}
 require 'app/Services/RaLocalBookingPage.php';
 echo \App\Services\RaLocalBookingPage::apply(file_get_contents('resources/views/ra/website/dedicated-shop.html'),20);
}`;
const template=execFileSync(process.env.PHP_BIN||'php',['-r',php],{cwd:pos,encoding:'utf8',maxBuffer:5*1024*1024});
const host='testweb.hexhalifax.co.uk',branch=24;
const json=(r,d,status=200)=>r.fulfill({status,contentType:'application/json',body:JSON.stringify(d)});
const later=(iso,i)=>{const d=new Date(iso+'T12:00:00Z');d.setUTCDate(d.getUTCDate()+i);return d.toISOString().slice(0,10)};
const uuid=/^[a-f0-9-]{36}$/;
async function setup(browser,width,stripe,answer,counter=true,klarna=true,height=844){
 const profile={name:'Fixture shop',mainBranchId:branch,branches:[{id:branch,name:'Fixture main',address:'Fixture road',phone:'07700900123'}],
  policies:{terms:'https://'+host+'/terms',privacy:'https://'+host+'/privacy'}};
 const html=template.replaceAll('__RA_NONCE__','fixture').replaceAll('__RA_TOKEN_HTML__','fixture').replaceAll('__RA_TITLE_HTML__','Fixture shop')
  .replaceAll('__RA_HEADING_HTML__','Fixture').replaceAll('__RA_INTRO_HTML__','Fixture').replaceAll('__RA_COPY_JSON__',JSON.stringify({profile,headline:'Fixture',intro:'Fixture',canQuote:false}));
 // Same shapes as RaCollectionOnlinePay::normalOptions() and retailOptions().
 const online={online:stripe,methods:stripe?(klarna?['card','klarna']:['card']):[]};
 const repair={store:{enabled:true},postal:{enabled:true,standard:{enabled:true,feePence:1000,feePayer:'customer'}},collectReturn:{enabled:true,feePayer:'customer',feeVaries:true,paymentRequired:true,onlinePaymentAvailable:stripe,inlineElements:stripe,paymentMethods:online.methods},
  paymentOptions:{signedPolicy:true,...(stripe?{store:{payAtStore:true,...online}}:{}),home:{payLater:true,...online},postal:{payLater:true,...online}},
  retailPayment:{payAtStore:counter,...online},inlineRepair:stripe,paymentMode:'live',hostedKlarna:{repair:stripe&&klarna,buy:stripe&&klarna}};
 const context=await browser.newContext({viewport:{width,height},isMobile:width===390,hasTouch:width===390,deviceScaleFactor:shots?2:1});
 const page=await context.newPage(),state={errors:[],posts:[],n:0};
 page.setDefaultTimeout(6000);page.on('pageerror',e=>state.errors.push(e.message));
 await page.addInitScript(()=>{window.Stripe=(key,options)=>({initCheckoutElementsSdk:({clientSecret})=>({
  loadActions:async()=>({type:'success',actions:{getSession:()=>({id:clientSecret.split('_secret_')[0],livemode:true,status:{type:'open'},currency:'gbp',
   total:{total:{minorUnitsAmount:window.fixtureDue,amount:'£'+(window.fixtureDue/100).toFixed(2)}},canConfirm:true}),confirm:async()=>({type:'success'})}}),
  on(){},createPaymentElement:()=>({on(){},mount(el){el.textContent='Stripe card form ('+options.locale+')'},destroy(){}})})})});
 await page.route('**/*',async r=>{
  const u=new URL(r.request().url());
  if(u.hostname==='checkout.stripe.com')return r.fulfill({contentType:'text/html',body:'<h1>Intercepted Stripe page</h1>'});
  if(u.hostname!==host)return r.abort();
  if(u.pathname==='/shop-catalogue.php'){
   if(u.searchParams.get('times')==='1'){
    const days={},windows={};for(let i=0;i<7;i++){const d=later(u.searchParams.get('from'),i);days[d]=['10:00','11:00'];windows[d]=[{id:'early',label:'Early collection',start:'09:00',end:'11:59',available:true}]}
    return json(r,{hours:true,days,collection_windows:{version:'a'.repeat(64),days:windows}});
   }
   return json(r,{shop:{...profile,websiteFulfilment:{repair}},homeSections:{},items:[
    {id:'repair-1',channel:'repair',modelId:1,name:'Fixture Phone',cat:'Mobile Phones',brand:'Apple',services:[['Screen',80,'wrench']],branchRepairPrices:{Screen:{[branch]:8000}}},
    {id:'stock-3',channel:'accessories',name:'Fixture case',cat:'Cases',brand:'Apple',stock:5,price:12,branchStock:{[branch]:5}}]});
  }
  if(u.pathname==='/shop-postcode.php'){const pc=u.searchParams.get('postcode');return json(r,{data:{postcode:pc,town:'Fixture Town',addresses:[{line1:'Fixture Building',town:'Fixture Town',postcode:pc,label:'Fixture Building, Fixture Town'}]},manual_entry:true})}
  if(u.pathname==='/shop-request.php'){
   const b=r.request().postDataJSON();if(b.action==='repair_quote')return json(r,{available:true,method:b.method,feePence:1000,miles:1.5});
   state.posts.push(b);return answer(r,b,state,page);
  }
  if(u.pathname==='/shop-paid.php')return r.fulfill({contentType:'text/html',body:'<h1>Intercepted return</h1>'});
  if(u.pathname==='/')return r.fulfill({contentType:'text/html',body:html});
  return r.abort();
 });
 return {page,state,context};
}
async function card(r,b,state,page){
 const due=b.collection_payment==='deposit'?Math.floor((b.total+5)/10):b.total;state.n++;
 const id='cs_live_fixture'+state.n,ref=(b.type==='buy'?'ORD':'REP')+'-ABCDEF12345'+state.n;
 await page.evaluate(v=>{window.fixtureDue=v},due);
 return json(r,{ref,type:b.type,method:b.method,total:b.total,payElements:{mode:'live',host,sessionId:id,publishableKey:'pk_live_fixture',clientSecret:id+'_secret_fixture',ref,duePence:due,wallets:{applePay:false,googlePay:false}}});
}
const contact=async(p,full=true)=>{for(const [k,v] of Object.entries({first:'Fixture',...(full?{}:{last:'Customer'}),email:'fixture@example.test',phone:'07700900012'}))await p.locator('[data-field="'+k+'"]').fill(v);await p.locator('[data-action="details-next"]').click()};
const start=async p=>{await p.goto('https://'+host+'/#/repair/product/repair-1');await p.waitForURL('**/booking/2');await p.locator('[data-action="next"]').click();await p.waitForURL('**/booking/3')};
async function collect(p){
 await start(p);await p.locator('[data-action="method"][data-value="collect"]').click();
 await p.locator('[data-ra-pc]').fill('BB11 1AA');await p.locator('[data-ra-check]').click();await p.locator('[data-ra-continue]').click();
 await p.locator('#address-pick').selectOption('0');await p.locator('[data-action="ra-collection-address-next"]').click();
 await p.locator('[data-action="ra-collection-window"][data-value="early"]:enabled').click();await p.locator('[data-action="next"]').click();
 await p.waitForURL('**/booking/6');await contact(p);await p.waitForURL('**/booking/7');
}
const shot=async(p,name)=>{if(shots)await p.screenshot({path:path.join(shots,name+'.png'),fullPage:true})};
const amount=(p,v)=>p.locator('[data-action="ra-collection-payment"][data-value="'+v+'"]');
const submit=async(p,type)=>{const t=p.locator('[data-check="terms"]');if(!await t.isChecked())await t.check();await p.locator('[data-action="submit'+type+'"]').click()};
// Before any request, consent and Continue are right below the selected card option, not after Klarna.
const beforeCard=async(p,type)=>{
 await p.waitForTimeout(900);
 const v=await p.evaluate(type=>{const o=document.querySelector('[data-action="ra-online"][aria-pressed="true"]'),entry=document.querySelector('[data-ra-inline-payment-entry]'),t=document.querySelector('[data-check="terms"]'),b=document.querySelector('[data-action="submit'+type+'"]'),nav=document.querySelector('.bottomnav');return {next:o?.nextElementSibling===entry,consent:entry?.contains(t),cta:entry?.contains(b),checked:t?.checked,form:!!document.querySelector('#ra-inline-payment'),ctaVisible:b.getBoundingClientRect().bottom<=innerHeight-(nav?.getClientRects().length?nav.getBoundingClientRect().height:0)+1}},type);
 assert.deepEqual(v,{next:true,consent:true,cta:true,checked:false,form:false,ctaVisible:true});
};
// The card fields sit straight under the picked option, on screen without scrolling, and the old button is really gone.
const under=async(p,type,name,width)=>{
 await p.waitForTimeout(900);
 const v=await p.evaluate(type=>{const o=document.querySelector('[data-action="ra-online"][aria-pressed="true"]'),x=document.querySelector('#ra-inline-payment'),f=document.querySelector('#ra-stripe-payment-element').getBoundingClientRect(),head=document.querySelector('header').getBoundingClientRect(),shown=t=>{const b=[...document.querySelectorAll('button')].find(b=>b.textContent===t);return !!b&&b.offsetParent!==null};
  return {next:o?.nextElementSibling===x,gap:x.getBoundingClientRect().top-o.getBoundingClientRect().bottom,option:o.getBoundingClientRect().top>=head.bottom-1,seen:f.top>=0&&f.bottom<=innerHeight,retry:shown('Retry secure payment'),submit:document.querySelector('[data-action="submit'+type+'"]').offsetParent!==null,wide:document.documentElement.scrollWidth<=innerWidth}},type);
 assert.ok(v.gap>=0&&v.gap<30,'gap '+v.gap);delete v.gap;
 assert.deepEqual(v,{next:true,option:true,seen:true,retry:false,submit:false,wide:true},name+' '+width);
 if(shots)await p.screenshot({path:path.join(shots,name+'-screen-'+width+'.png')});await shot(p,name+'-'+width);
};
(async()=>{
 const browser=await chromium.launch({executablePath:process.env.CHROME||'/opt/pw-browsers/chromium',args:['--no-sandbox','--host-resolver-rules=MAP * ~NOTFOUND']});
 let n=0;const done=async(x,name)=>{assert.deepEqual(x.state.errors,[]);await x.context.close();n++;console.log('PASS '+name)};
 try{for(const width of [390,1440]){
  const accepted=(r,b)=>json(r,{ref:(b.type==='buy'?'ORD':'REP')+'-ABCDEF123456',type:b.type,method:'store',total:b.total,status:'pending',email:b.type==='buy'?'accepted':'failed',branch:'Fixture main'});
  // 1. A shop with no Stripe keys and no saved payment settings.
  let x=await setup(browser,width,false,accepted),p=x.page;
  await start(p);await p.locator('[data-action="method"][data-value="store"]').click();
  assert.equal(await p.locator('[data-action="method"][data-value="collect"]').count(),0,'collection needs online payment');
  await p.locator('[data-action="next"]').click();
  await p.waitForURL('**/booking/5');await p.locator('[data-action="next"]').click(); // one branch: straight to the time
  await p.waitForURL('**/booking/6');await contact(p,false);await p.waitForURL('**/booking/7');await shot(p,'store-repair-checkout-'+width);
  await submit(p,'repair');await p.waitForURL('**/confirmation');
  let text=await p.locator('main,body').first().innerText();
  assert.match(text,/REP-ABCDEF123456/);assert.match(text,/Pay at store · £80/);assert.match(text,/Fixture main/);assert.doesNotMatch(text,/was sent/);
  assert.equal(x.state.posts.length,1);assert.equal(x.state.posts[0].repair_payment,undefined);
  assert.equal(await p.locator('main .card').getByRole('button',{name:'Check status'}).count(),1);assert.equal(await p.locator('main .card').getByRole('button',{name:'Return to homepage'}).count(),1);
  await shot(p,'store-repair-confirmation-'+width);await done(x,'no Stripe keys: in-store repair '+width);
  x=await setup(browser,width,false,accepted);p=x.page;
  await p.goto('https://'+host+'/#/accessories');await p.waitForFunction(()=>typeof find==='function'&&!!find('stock-3'));
  await p.evaluate(()=>{addItem(find('stock-3'),12);go('#/checkout/4')});await p.waitForURL('**/checkout/4');await contact(p,await p.locator('[data-field="last"]').count()===0);await p.waitForURL('**/checkout/5');
  assert.equal(await p.locator('[data-action="ra-online"],[data-action="ra-klarna"]').count(),0);
  assert.equal(await p.locator('[data-action="ra-retail-store"]').getAttribute('aria-pressed'),'true');
  assert.equal(await p.locator('[data-action="submitbuy"]').innerText(),'Confirm collection');
  assert.equal(await p.locator('[data-check="terms"]').isChecked(),false);assert.equal(x.state.posts.length,0);
  await submit(p,'buy');await p.waitForURL('**/confirmation');
  assert.equal(x.state.posts[0].retail_payment,'pay_at_store');assert.match(await p.locator('body').innerText(),/was sent to your email address/);
  await done(x,'no Stripe keys: accessory, pay at store '+width);
  // Genuine inventory with no enabled counter or online tender cannot promise secure payment.
  x=await setup(browser,width,false,accepted,false);p=x.page;
  await p.goto('https://'+host+'/#/accessories');await p.waitForFunction(()=>typeof find==='function'&&!!find('stock-3'));
  await p.evaluate(()=>{addItem(find('stock-3'),12);go('#/checkout/4')});await p.waitForURL('**/checkout/4');await contact(p,await p.locator('[data-field="last"]').count()===0);await p.waitForURL('**/checkout/5');
  assert.match(await p.locator('main').innerText(),/No payment method available/);
  assert.equal(await p.locator('[data-action="submitbuy"]').isEnabled(),false);
  assert.equal(await p.locator('[data-action="submitbuy"]').innerText(),'Payment unavailable');
  assert.equal(x.state.posts.length,0);await done(x,'no retail tender: review cannot submit '+width);
  // A postal repair with no Stripe keys: Pay at Store, nothing taken online.
  x=await setup(browser,width,false,(r,b)=>json(r,{ref:'REP-ABCDEF654321',type:b.type,method:b.method,total:b.total,status:'pending',email:'accepted',branch:'Fixture main'}));p=x.page;
  await start(p);assert.equal(await p.getByText(/Postal[^.]*enquiry only/).count(),0);
  await p.locator('[data-action="method"][data-value="postal"]').click();
  while(!await p.locator('[data-field="email"]').count()){const at=p.url();await p.locator('[data-action="next"]').click();await p.waitForFunction(u=>location.href!==u,at)}
  for(const [k,v] of Object.entries({first:'Fixture',last:'Customer',email:'fixture@example.test',phone:'07700900012',postcode:'BB11 1AA'}))await p.locator('[data-field="'+k+'"]').fill(v);
  await p.getByRole('button',{name:'Find address'}).click();await p.locator('main select').selectOption({index:1});await p.locator('[data-action="details-next"]').click();
  await p.waitForURL('**/booking/7');assert.equal(await p.locator('[data-action="ra-online"],[data-action="ra-klarna"]').count(),0);
  const later=p.locator('[data-action="ra-repair-deferred-payment"]');assert.match(await later.innerText(),/Pay at Store/);await later.click();await shot(p,'postal-checkout-'+width);
  await submit(p,'repair');await p.waitForURL('**/confirmation');text=await p.locator('main .card').first().innerText();
  assert.equal(x.state.posts[0].repair_payment,'pay_later');assert.match(text,/REP-ABCDEF654321/);assert.match(text,/Fixture main/);assert.match(text,/nothing paid yet/);
  await shot(p,'postal-confirmation-'+width);await done(x,'no Stripe keys: postal repair, pay at store '+width);
  // 2. Collect My Device: tabs, card form, change to full, then to Klarna.
  x=await setup(browser,width,true,(r,b,s,p)=>b.hosted_klarna?json(r,{ref:'REP-ABCDEF999999',type:b.type,method:b.method,total:b.total,payUrl:'https://checkout.stripe.com/c/pay/fixture'}):card(r,b,s,p));p=x.page;
  await collect(p);assert.equal(await p.locator('[data-action="ra-retail-store"],[data-action="ra-repair-deferred-payment"]').count(),0,'no Pay at Store for collection');
  await amount(p,'deposit').click();await beforeCard(p,'repair');assert.equal(x.state.posts.length,0);await shot(p,'collect-payment-'+width);await submit(p,'repair');
  const pay=p.getByRole('button',{name:'Pay securely',exact:true});await pay.waitFor();assert.match(await p.locator('#ra-inline-payment').innerText(),/£9\.00[\s\S]*en-GB/);await under(p,'repair','collect-card-form',width);
  assert.equal(await amount(p,'full').isEnabled(),false);
  await p.getByRole('button',{name:'Change payment option'}).click();await amount(p,'full').click();await submit(p,'repair');await pay.waitFor();
  assert.match(await p.locator('#ra-inline-payment').innerText(),/£90\.00/);
  let [a,b]=x.state.posts;assert.match(b.key,uuid);assert.notEqual(a.key,b.key);assert.equal(b.previous_key,a.key);assert.equal(a.previous_key,undefined);
  await p.getByRole('button',{name:'Change payment option'}).click();await p.locator('[data-action="ra-klarna"]').click();await submit(p,'repair');
  await p.waitForURL('https://checkout.stripe.com/**');const k=x.state.posts[2];assert.equal(k.hosted_klarna,true);assert.equal(k.collection_payment,'full');
  await done(x,'collection: deposit, full, then Klarna '+width);
  // 2b. Shop order: the card fields under Card or wallet, then Change payment option brings everything back.
  x=await setup(browser,width,true,card);p=x.page;
  await p.goto('https://'+host+'/#/accessories');await p.waitForFunction(()=>typeof find==='function'&&!!find('stock-3'));
  await p.evaluate(()=>{addItem(find('stock-3'),12);go('#/checkout/4')});await p.waitForURL('**/checkout/4');await contact(p,await p.locator('[data-field="last"]').count()===0);await p.waitForURL('**/checkout/5');
  assert.equal(await p.locator('[data-action="submitbuy"]').innerText(),'Choose a payment method');assert.equal(await p.locator('[data-action="submitbuy"]').isEnabled(),false);
  await p.locator('[data-action="ra-online"]').click();await beforeCard(p,'buy');assert.equal(x.state.posts.length,0);assert.equal(await p.locator('[data-action="submitbuy"]').isEnabled(),true);await submit(p,'buy');await p.locator('#ra-inline-payment').waitFor();await under(p,'buy','buy-card-form',width);
  await p.getByRole('button',{name:'Change payment option'}).click();assert.equal(await p.locator('#ra-inline-payment').count(),0);
  assert.equal(await p.locator('[data-action="submitbuy"]').isVisible(),true);assert.equal(await p.locator('[data-action="ra-klarna"]').isEnabled(),true);
  await done(x,'shop order: card fields under the option '+width);
  // Card-only collection used to lack a Card/Wallet choice. On a short mobile screen, the original consent and
  // Continue must appear just underneath it before any session is made; then the fake provider mounts there.
  x=await setup(browser,width,true,card,true,false,width===390?640:844);p=x.page;
  await collect(p);await amount(p,'deposit').click();assert.equal(await p.locator('[data-action="ra-klarna"]').count(),0);
  await beforeCard(p,'repair');assert.equal(x.state.posts.length,0);await submit(p,'repair');await p.locator('#ra-inline-payment').waitFor();await under(p,'repair','collect-card-only',width);
  await done(x,'card-only collection prerequisites directly under choice '+width);
  // 3. The server says the old hold is gone: one automatic new start.
  x=await setup(browser,width,true,(r,b,s,p)=>s.posts.length===1?json(r,{restart:true}):card(r,b,s,p));p=x.page;
  await collect(p);await amount(p,'deposit').click();await submit(p,'repair');await p.getByRole('button',{name:'Pay securely',exact:true}).waitFor();
  assert.equal(x.state.posts.length,2);assert.notEqual(x.state.posts[0].key,x.state.posts[1].key);
  await p.getByRole('button',{name:'Pay securely',exact:true}).click();await p.waitForURL('**/shop-paid.php?ref=REP-ABCDEF123451&session_id=cs_live_fixture1');
  await done(x,'expired hold starts again once '+width);
  // 4. Earlier payment went through, and a broken answer: never a second payment or a raw browser error.
  x=await setup(browser,width,true,(r,b,s,p)=>s.posts.length===1?r.fulfill({status:503,contentType:'text/html',body:'<html>Unavailable</html>'}):json(r,{paidRef:'REP-ABCDEF777777'}));p=x.page;
  await collect(p);await amount(p,'full').click();await submit(p,'repair');await p.getByText(/did not answer properly/).waitFor();
  assert.doesNotMatch(await p.locator('body').innerText(),/JSON|Unexpected token/);
  await submit(p,'repair');await p.waitForURL('**/shop-paid.php?ref=REP-ABCDEF777777');assert.equal(x.state.posts[0].key,x.state.posts[1].key);
  await done(x,'broken answer and earlier payment '+width);
 }
 console.log('PASS '+n+' checkout journeys (synthetic, nothing sent)');
 }finally{await browser.close()}
})().catch(e=>{console.error(e);process.exitCode=1});
