const assert=require('node:assert/strict');
const {chromium}=require('playwright');
const {execFileSync}=require('node:child_process');
const path=require('node:path');
const pos=path.resolve(__dirname,'../..');
const php=String.raw`
namespace App\Services {
 final class RaCollectionRollout {public static function eligible(int $shop):bool{return false;}}
 final class RaQuickModels {public static function eligible(int $shop):bool{return true;}}
 final class RaLocalPostcodeLookup {public static function enabledFor(int $shop):bool{return true;}}
 final class RaCollectionOnlinePay {public static function normalEnabled(int $shop):bool{return false;}}
}
namespace App\Support {final class StorefrontTenant {public static function domain():string{return 'testweb.mobileboothsheffield.co.uk';}}}
namespace {function config($key){return 3;} function resource_path($p){return getcwd().'/resources/'.$p;} function report($e){throw $e;}
 require 'app/Services/RaLocalBookingPage.php';
 echo \App\Services\RaLocalBookingPage::apply(file_get_contents('resources/views/ra/website/dedicated-shop.html'),27);
}
`;
const candidate=execFileSync(process.env.PHP_BIN||'php',['-r',php],{cwd:pos,encoding:'utf8',maxBuffer:5*1024*1024});
assert.match(candidate,/function raCollectionPopup\(/);assert.match(candidate,/function raSignedListedRepairAddress\(/);
const fixtures=[
 {host:'testweb.mobileboothsheffield.co.uk',branch:31},
 {host:'testweb.topmobilerepair.co.uk',branch:30},
 {host:'testweb.houseofrepairs.uk',branch:49},
 {host:'testweb.westendrepairs.co.uk',branch:50},
];
const json=(route,data,status=200)=>route.fulfill({status,contentType:'application/json',body:JSON.stringify(data)});
const dateOffset=(iso,i)=>{const d=new Date(iso+'T12:00:00Z');d.setUTCDate(d.getUTCDate()+i);return d.toISOString().slice(0,10)};
async function setup(browser,{host,branch},width,modes,missing=false,emptyLookup=false){
 const profile={name:'Fixture shop',mainBranchId:branch,branches:[{id:branch,name:'Fixture main',address:'Fixture road',phone:'07700900123'}],
 policies:{terms:'https://'+host+'/terms',privacy:'https://'+host+'/privacy'}};
 const html=candidate.replaceAll('__RA_NONCE__','fixture').replaceAll('__RA_TOKEN_HTML__','fixture').replaceAll('__RA_TITLE_HTML__','Fixture shop')
 .replaceAll('__RA_HEADING_HTML__','Fixture repair').replaceAll('__RA_INTRO_HTML__','Fixture only')
 .replaceAll('__RA_COPY_JSON__',JSON.stringify({profile,headline:'Fixture repair',intro:'Fixture only',canQuote:false}));
 const page=await browser.newPage({viewport:{width,height:844},isMobile:width===390,hasTouch:width===390});
 const state={errors:[],writes:[],quotes:[]};page.on('pageerror',e=>state.errors.push(e.message));
 const fulfilment={store:{enabled:modes.includes('store')},postal:{enabled:modes.includes('postal'),standard:{enabled:modes.includes('postal'),feePayer:'customer',feePence:1000}},
 collectReturn:{enabled:modes.includes('collect'),feePayer:'customer',feeVaries:true,paymentRequired:true,onlinePaymentAvailable:false},
 atHome:{enabled:modes.includes('home'),feePayer:'customer',feeVaries:true}};
 if(missing)fulfilment.atHome.unavailableReason='Fix at My Address: contact the shop to confirm coverage and charges.';
 await page.route('**/*',async r=>{
  const u=new URL(r.request().url());if(u.hostname!==host)return r.abort();
  if(u.pathname==='/shop-catalogue.php'){
   if(u.searchParams.get('times')==='1'){
    const days={},windows={};for(let i=0;i<7;i++){const d=dateOffset(u.searchParams.get('from'),i);days[d]=['10:00','11:00'];windows[d]=[{id:'early',label:'Early collection',start:'09:00',end:'11:59',available:true}];}
    return json(r,{hours:true,days,collection_windows:{version:'a'.repeat(64),days:windows}});
   }
   return json(r,{shop:{...profile,websiteFulfilment:{repair:fulfilment}},items:[{id:'repair-1',channel:'repair',modelId:1,name:'Fixture Phone',cat:'Mobile Phones',brand:'Apple',services:[['Screen',80,'wrench']],branchRepairPrices:{Screen:{[branch]:8000}}}],homeSections:{}});
  }
  if(u.pathname==='/shop-postcode.php'){
   const pc=u.searchParams.get('postcode');return json(r,{data:{postcode:pc,town:'Fixture Town',addresses:emptyLookup?[]:[{line1:'Fixture Building',town:'Fixture Town',postcode:pc,label:'Fixture Building, Fixture Town'}]},manual_entry:true});
  }
  if(u.pathname==='/shop-request.php'){
   const body=r.request().postDataJSON();if(body.action!=='repair_quote'){state.writes.push(body);return r.abort();}
   state.quotes.push(body);return json(r,{available:true,method:body.method,feePence:body.method==='postal'?1000:body.method==='home'?1250:0,miles:1.5});
  }
  if(u.pathname==='/')return r.fulfill({contentType:'text/html',body:html});
  if(u.pathname==='/retail-account.js')return r.fulfill({contentType:'application/javascript',body:''});
  return r.abort();
 });
 await page.goto('https://'+host+'/#/repair/product/repair-1');await page.waitForURL('**/booking/2');
 assert.equal(await page.locator('[data-ra-unavailable-summary]').count(),0,'earlier repair summary stays native');
 await page.locator('[data-action="next"]').click();await page.waitForURL('**/booking/3');
 for(const m of ['store','postal','collect','home']) assert.equal(await page.locator('[data-action="method"][data-value="'+m+'"]').count(),modes.includes(m)?1:0);
 return {page,state};
}
(async()=>{
 const browser=await chromium.launch({executablePath:process.env.CHROME||'/usr/bin/chromium',args:['--no-sandbox','--host-resolver-rules=MAP * ~NOTFOUND']});
 let n=0;
 try{
  for(const fixture of fixtures)for(const width of [390,1440]){
   let {page:p,state:s}=await setup(browser,fixture,width,[],true);
   assert.match(await p.locator('body').innerText(),/Online repair bookings are not available/);
   assert.match(await p.locator('body').innerText(),/contact the shop to confirm coverage/);
   const summary=p.locator('aside[data-ra-unavailable-summary]');
   assert.equal(await summary.count(),1);
   const text=await summary.innerText();
   assert.match(text,/Repair service\s*£80(?:\.00)?/);
   assert.match(text,/Estimated total\s*£80(?:\.00)?/);
   assert.doesNotMatch(text,/Service\s*Free|What happens next\?|\bStore\b|staff will confirm|request shares/i);
   assert.equal(await p.locator('[data-action="next"]').count(),0);
   assert.deepEqual(s.errors,[]);assert.deepEqual(s.writes,[]);await p.close();n++;
   ({page:p,state:s}=await setup(browser,fixture,width,['store','postal','collect','home']));
   await p.locator('[data-action="method"][data-value="collect"]').click();
   await p.locator('[data-ra-pc]').fill('BB11 1AA');await p.locator('[data-ra-check]').click();
   await p.locator('[data-ra-continue]').click();await p.waitForURL('**/booking/4');
   await p.locator('#address-pick').selectOption('0');assert.equal(await p.locator('[data-field=house]').count(),0);
   await p.locator('[data-action="ra-collection-address-next"]').click();await p.waitForURL('**/booking/5');
   await p.locator('[data-action="ra-collection-window"][data-value="early"]:enabled').click();
   assert.match(await p.locator('body').innerText(),/Early collection/);
   await p.locator('[data-action="next"]').click();await p.waitForURL('**/booking/6');
   for(const [k,v] of Object.entries({first:'Fixture Customer',email:'fixture@example.test',phone:'07700900012'}))await p.locator('[data-field="'+k+'"]').fill(v);
   await p.locator('[data-action="details-next"]').click();await p.waitForURL('**/booking/7');
   assert.equal(await p.locator('[data-action="submitrepair"]').isEnabled(),false);
   assert.deepEqual(s.errors,[]);assert.deepEqual(s.writes,[]);await p.close();n++;
   for(const method of ['postal','home']){
    ({page:p,state:s}=await setup(browser,fixture,width,[method],false,method==='home'));
    await p.locator('[data-action="next"]').click();await p.waitForURL('**/booking/6');
    assert.equal(await p.locator('[data-field=house]').count(),0);
    await p.locator('[data-field=postcode]').fill('BB11 1AA');await p.locator('[data-action=addresslookup]').click();
    await p.locator('#address-pick').waitFor();
    if(method==='postal'){
     await p.locator('#address-pick').selectOption('0');assert.equal(await p.locator('[data-field=house]').count(),0);
    }else{
     await p.locator('#address-pick').selectOption('manual');await p.locator('[data-field=house]').fill('1');
     await p.locator('[data-field=street]').fill('Manual Road');await p.locator('[data-field=town]').fill('Fixture Town');
    }
    for(const [k,v] of Object.entries({first:'Fixture',last:'Customer',email:'fixture@example.test',phone:'07700900012'}))await p.locator('[data-field="'+k+'"]').fill(v);
    await p.locator('[data-action="details-next"]').click();await p.waitForURL('**/booking/7');
    assert.equal(s.quotes.at(-1).method,method);
    assert.deepEqual(s.errors,[]);assert.deepEqual(s.writes,[]);await p.close();n++;
   }
  }
  console.log('PASS '+n+' signed service visibility and booking-review journeys (synthetic, no submit/payment)');
 }finally{await browser.close()}
})().catch(e=>{console.error(e);process.exitCode=1});
