// Booking retry guard on a synthetic signed test website. Every request intercepted; no real shop, payment, or booking.
// CHROME=/path/to/chromium node tests/browser/booking-retry-guard-ui.cjs [screenshot-folder]
const assert=require('node:assert/strict');
const {chromium}=require('playwright');
const {execFileSync}=require('node:child_process');
const path=require('node:path'),fs=require('node:fs');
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
const template=execFileSync(process.env.PHP_BIN||'php',['-r',php],{cwd:pos,encoding:'utf8',maxBuffer:5*1024*1024}).replace('</body>','<script nonce="__RA_NONCE__">'+fs.readFileSync(path.join(pos,'resources/views/ra/website/booking-retry.js'),'utf8')+'</script></body>');
const host='testweb.hexhalifax.co.uk',branch=24;
const json=(r,d,status=200)=>r.fulfill({status,contentType:'application/json',body:JSON.stringify(d)});
const later=(iso,i)=>{const d=new Date(iso+'T12:00:00Z');d.setUTCDate(d.getUTCDate()+i);return d.toISOString().slice(0,10)};
const uuid=/^[a-f0-9-]{36}$/;
async function setup(browser,width,stripe,answer){
 const profile={name:'Fixture shop',mainBranchId:branch,branches:[{id:branch,name:'Fixture main',address:'Fixture road',phone:'07700900123'}],
  policies:{terms:'https://'+host+'/terms',privacy:'https://'+host+'/privacy'}};
 const html=template.replaceAll('__RA_NONCE__','fixture').replaceAll('__RA_TOKEN_HTML__','fixture').replaceAll('__RA_TITLE_HTML__','Fixture shop')
  .replaceAll('__RA_HEADING_HTML__','Fixture').replaceAll('__RA_INTRO_HTML__','Fixture').replaceAll('__RA_COPY_JSON__',JSON.stringify({profile,headline:'Fixture',intro:'Fixture',canQuote:false}));
 // Same shapes as RaCollectionOnlinePay::normalOptions() and retailOptions().
 const online={online:stripe,methods:stripe?['card','klarna']:[]};
 const repair={store:{enabled:true},postal:{enabled:true,standard:{enabled:true,feePence:1000,feePayer:'customer'}},collectReturn:{enabled:true,feePayer:'customer',feeVaries:true,paymentRequired:true,onlinePaymentAvailable:stripe,inlineElements:stripe,paymentMethods:online.methods},
  paymentOptions:{signedPolicy:true,...(stripe?{store:{payAtStore:true,...online}}:{}),home:{payLater:true,...online},postal:{payLater:true,...online}},
  retailPayment:{payAtStore:true,...online},inlineRepair:stripe,paymentMode:'live',hostedKlarna:{repair:stripe,buy:stripe}};
 const context=await browser.newContext({viewport:{width,height:844},isMobile:width===390,hasTouch:width===390,deviceScaleFactor:shots?2:1});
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
 await p.waitForURL('**/booking/6');await contact(p);await p.waitForURL('**/booking/7');await p.locator('[data-action="submitrepair"]').waitFor();
}
const shot=async(p,name)=>{if(shots)await p.screenshot({path:path.join(shots,name+'.png'),fullPage:true})};
const amount=(p,v)=>p.locator('[data-action="ra-collection-payment"][data-value="'+v+'"]');
const submit=async(p,type)=>{const t=p.locator('[data-check="terms"]');if(!await t.isChecked())await t.check();await p.locator('[data-action="submit'+type+'"]').click()};

async function storeReview(p) {
  await start(p);
  await p.locator('[data-action="method"][data-value="store"]').click();
  await p.locator('[data-action="next"]').click();
  await p.waitForURL('**/booking/5');
  await p.locator('[data-action="next"]').click();
  await p.waitForURL('**/booking/6');
  await contact(p,false);
  await p.waitForURL('**/booking/7');
  await p.locator('[data-action="submitrepair"]').waitFor();
}
const kept=p=>p.evaluate(()=>sessionStorage.getItem('ra-booking-kept'));
const note=p=>p.locator('.ra-retry');
const receipt=(r,b)=>json(r,{ref:'REP-ABCDEF123456',type:b.type,method:b.method,total:b.total,status:'pending',email:'accepted',branch:'Fixture main'});
(async()=>{
 const browser=await chromium.launch({executablePath:process.env.CHROME,args:['--no-sandbox','--host-resolver-rules=MAP * ~NOTFOUND']});
 try {for (const width of [390,1440]){
   let x=await setup(browser,width,false,(r,b,s)=>b.action==='request_state'?json(r,{found:false}):s.posts.length===1?r.abort('connectionreset'):receipt(r,b)),p=x.page;
   await storeReview(p);await submit(p,'repair');await note(p).waitFor();
   const before=await kept(p),first=x.state.posts[0];assert.ok(before);assert.equal(JSON.parse(before).key,first.key);
   await p.evaluate(()=>{S.form.notes='Edited review';rerender()});await submit(p,'repair');
   await note(p).getByRole('button',{name:'Review original details'}).waitFor();
   assert.equal(await kept(p),before);assert.equal(x.state.posts.length,2);assert.equal(x.state.posts[1].action,'request_state');
   await note(p).getByRole('button',{name:'Review original details'}).click();
   assert.equal(await p.evaluate(()=>S.form.notes),JSON.parse(before).S.form.notes);
   await note(p).getByRole('button',{name:'Try again'}).click();
   await p.waitForURL('**/confirmation');assert.equal(x.state.posts[2].key,first.key);assert.deepEqual(x.state.posts[2],first);assert.equal(await kept(p),null);
   assert.deepEqual(x.state.errors,[]);await x.context.close();
   console.log('PASS store changed guard, original review, same-key receipt '+width);

   x=await setup(browser,width,true,(r,b,s,page)=>b.action==='request_state'?json(r,{found:false,waiting:true}):s.posts.length===1?r.abort('connectionreset'):card(r,b,s,page));p=x.page;
   await collect(p);await amount(p,'deposit').click();await submit(p,'repair');await note(p).waitFor();
   const original=await kept(p),a=x.state.posts[0];assert.ok(original);
   await amount(p,'full').click();await submit(p,'repair');
   await note(p).getByRole('button',{name:'Review original details'}).waitFor();assert.equal(await kept(p),original);
   assert.equal(x.state.posts.length,2);assert.equal(x.state.posts[1].action,'request_state');
   await note(p).getByRole('button',{name:'Review original details'}).click();
   assert.equal(await p.evaluate(()=>S.collectionPaymentChoice),'deposit');
   await note(p).getByRole('button',{name:'Try again'}).click();
   await p.getByRole('button',{name:'Pay securely',exact:true}).waitFor();
   assert.equal(x.state.posts[2].key,a.key);assert.deepEqual(x.state.posts[2],a);assert.equal(await kept(p),null);
   assert.deepEqual(x.state.errors,[]);await x.context.close();
   console.log('PASS online changed amount guarded, original amount restored without payment '+width);
 }}finally{await browser.close()}
})().catch(e=>{console.error(e);process.exitCode=1});
