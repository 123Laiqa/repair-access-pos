// Screen protector and cover in both booking looks. Every request is intercepted: no shop, Stripe or mail contact.
// CHROME=/path/to/chromium node tests/browser/repair-extras.cjs [screenshot-folder]
const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path');
const {chromium}=require('playwright');
const pos=path.resolve(__dirname,'../..'),shots=process.argv[2],host='testweb.fixture.example',branch=24;
const looks={standard:'resources/views/ra/website/dedicated-shop.html',phonelabs:'resources/storefront-themes/phonelabs-v3/1.0.0/index.html'};
const offer=(id,name,pence,regular=pence)=>({id,name,regular_pence:regular,price_pence:pence});
const extras=(device,cover)=>({repairOffers:[offer('protector','Screen protector',999),offer('cover',cover,999)],repairOffersFor:device,
 repairOffersBoth:offer('both','Screen protector and '+(device==='iPad'?'iPad':device)+' cover',1799,1998)});
const model=(n,name,cat,more)=>({id:'repair-'+n,channel:'repair',name,cat,brand:'Fixture',services:[['Screen',50,'wrench']],branchRepairPrices:{Screen:{[branch]:5000}},repairOffers:[],...more});
const items=[model(1,'Fixture Phone','Mobile Phones',extras('phone','Phone cover')),model(2,'Fixture Tab','Tablets',extras('tablet','Tablet cover')),model(3,'iPad Fixture','Tablets',extras('iPad','iPad cover')),
 model(4,'Own Price Phone','Mobile Phones',{repairOffers:[offer('protector','Screen protector',500,1000)]}),model(5,'Plain Phone','Mobile Phones')];
const later=(iso,i)=>{const d=new Date(iso+'T12:00:00Z');d.setUTCDate(d.getUTCDate()+i);return d.toISOString().slice(0,10)};
// The enrolled test websites: the standard page with the local booking, address and menu layers the POS adds.
const layered=()=>require('node:child_process').execFileSync(process.env.PHP_BIN||'php',['-r',String.raw`
namespace App\Services {
 final class RaCollectionRollout {public static function eligible(int $shop):bool{return false;}}
 final class RaQuickModels {public static function eligible(int $shop):bool{return true;}}
 final class RaLocalPostcodeLookup {public static function enabledFor(int $shop):bool{return true;}}
 final class RaCollectionOnlinePay {public static function normalEnabled(int $shop):bool{return true;}}
}
namespace App\Support {final class StorefrontTenant {public static function domain():string{return 'testweb.fixture.example';}}}
namespace {function config($key){return 3;} function resource_path($p){return getcwd().'/resources/'.$p;} function report($e){throw $e;}
 foreach(['RaLocalBookingPage','RaTestwebBasketUx','RaTestwebCatalogueUx'] as $c)require 'app/Services/'.$c.'.php';
 $h=\App\Services\RaLocalBookingPage::apply(file_get_contents('resources/views/ra/website/dedicated-shop.html'),20);
 $h=\App\Services\RaTestwebCatalogueUx::render(\App\Services\RaTestwebBasketUx::render($h));
 $d='resources/views/ra/website/quick-models/';
 echo substr_replace($h,'<style>'.file_get_contents($d.'picker.css').'</style><script>'.str_replace('__RA_MARKS__','{}',file_get_contents($d.'picker.js')).'</script>',strripos($h,'</body>'),0);
}`],{cwd:pos,encoding:'utf8',maxBuffer:8*1024*1024});
(async()=>{
 const browser=await chromium.launch({executablePath:process.env.CHROME||undefined});let checks=0;
 const ok=(a,b,m)=>{assert.deepEqual(a,b,m);checks++};
 async function open(look,width){
  const profile={name:'Fixture shop',mainBranchId:branch,branches:[{id:branch,name:'Main',address:'Fixture road',phone:'07700900123'}],policies:{}};
  const html=(look==='layered'?layered():fs.readFileSync(pos+'/'+looks[look],'utf8')).replaceAll('__RA_NONCE__','fixture').replaceAll('__RA_TOKEN_HTML__','fixture').replaceAll('__RA_TITLE_HTML__','Fixture shop')
   .replaceAll('__RA_HEADING_HTML__','Fixture').replaceAll('__RA_INTRO_HTML__','Fixture').replaceAll('__RA_COPY_JSON__',()=>JSON.stringify({profile,headline:'Fixture',intro:'Fixture',canQuote:false}));
  const page=await browser.newPage({viewport:{width,height:900},deviceScaleFactor:shots?2:1}),state={errors:[],posts:[]};
  page.setDefaultTimeout(6000);page.on('pageerror',e=>state.errors.push(e.message));
  await page.route('**/*',r=>{const u=new URL(r.request().url());
   if(u.hostname!==host)return r.abort();
   if(u.pathname==='/')return r.fulfill({contentType:'text/html',body:html});
   if(u.searchParams.get('times')==='1'){const days={};for(let i=0;i<14;i++)days[later(u.searchParams.get('from'),i)]=['10:00'];return r.fulfill({json:{hours:true,days}})}
   if(u.pathname==='/shop-catalogue.php')return r.fulfill({json:{shop:profile,homeSections:{},items}});
   if(u.pathname==='/shop-request.php'){const b=r.request().postDataJSON();state.posts.push(b);return r.fulfill({json:{ref:'REP-AAAAAAAAAAAA',type:'repair',total:b.total,status:'pending',email:'pending',method:'store',branch:'Main'}})}
   return r.abort()});
  await page.goto('https://'+host+'/');await page.waitForLoadState('networkidle');
  return {page,state};
 }
 for(const look of [...Object.keys(looks),'layered'])for(const width of [1280,390]){
  const {page,state}=await open(look,width),labs=look==='phonelabs',attr=labs?'data-plextra':'data-offer';
  const box=id=>page.locator(`[${attr}="${labs?'':'repair:'}${id}"]`);
  const ticks=async()=>Promise.all(['protector','cover','both'].map(id=>box(id).isChecked()));
  const start=async n=>{
   if(!labs){await page.evaluate(n=>{location.hash='#/repair/product/repair-'+n},n);await page.locator('main,#app').getByText('What needs repairing?').waitFor()}
   else{await page.evaluate(n=>{location.hash='#/service/'+encodeURIComponent(n)},items[n-1].name);await page.locator('[data-selectservice]').first().click()}
  };
  const total=async()=>(await page.locator(labs?'.flowsummary .total b':'.summary .price').first().textContent()).trim();
  const summary=()=>page.locator(labs?'.flowsummary':'.summary').first().innerText();
  for(const [n,cover] of [[1,'Phone cover'],[2,'Tablet cover'],[3,'iPad cover']]){
   await start(n);await box('both').waitFor();
   ok(await ticks(),[false,false,false],look+': nothing ticked');ok(await total(),'£50.00');
   const text=await page.locator('main,#app,body').first().innerText();
   ok([text.includes(cover),text.includes('£9.99'),text.includes('£17.99'),/half the price|50% off/i.test(text),/£19\.98.*£19\.98/.test(text)],[true,true,true,false,false],look+' wording '+cover);
   if(n>1)ok(/phone cover|your phone/i.test(text),false,look+' no phone wording on a tablet');
   await box('protector').click();ok(await ticks(),[true,false,false]);ok(await total(),'£59.99');
   if(shots&&n!==2)await page.screenshot({path:`${shots}/${look}-${width}-${n}-one.png`,fullPage:true});
   await box('cover').click();ok(await ticks(),[true,true,true],look+': one by one is both');ok(await total(),'£67.99');
   ok(/£17\.99/.test(await summary()),true);
   await box('both').click();ok(await ticks(),[false,false,false]);ok(await total(),'£50.00');
   await box('both').click();ok(await ticks(),[true,true,true]);ok(await total(),'£67.99');
   if(shots&&n!==2)await page.screenshot({path:`${shots}/${look}-${width}-${n}-both.png`,fullPage:true});
   await box('protector').click();ok(await ticks(),[false,true,false]);ok(await total(),'£59.99');
   await box('cover').click();ok(await ticks(),[false,false,false]);
   ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true,look+' no sideways scroll');
  }
  if(look==='layered'){
   await start(3);await box('both').click();
   ok(await page.evaluate(()=>[Math.round(repairTotal()*100),chosenRepairOffers().map(o=>o.id),raCollectionTotalPence()]),[6799,['protector','cover'],6799],'layered total');
  }else{
  // Finish the iPad booking with both chosen.
  await start(3);await box('both').click();
  if(look==='standard'){
   await page.getByRole('button',{name:/Continue booking/}).click();await page.getByRole('button',{name:/^Continue/}).first().click();
   await page.evaluate(()=>go(wizardPath(5)));await page.waitForFunction(()=>dayTimes(S.dateIndex)?.length);
   await page.evaluate(()=>{S.visitTime='10:00';Object.assign(S.form,{first:'Synthetic',last:'Tester',email:'fixture@example.test',phone:'07700900123'});S.terms=true;go(wizardPath(7))});
   await page.locator('[data-action="submitrepair"]').click();
  }else{
   await page.getByRole('button',{name:'Continue'}).first().click();
   await page.locator('select[name=date]').selectOption({index:1});await page.locator('select[name=time] option:nth-child(2)').waitFor({state:'attached'});await page.locator('select[name=time]').selectOption('10:00');
   await page.locator('form button[type=submit]').click();
   for(const [k,v] of [['name','Synthetic Tester'],['email','fixture@example.test'],['phone','07700900123']])await page.locator(`form [name=${k}]`).fill(v);
   await page.getByRole('button',{name:/Review booking/}).click();await page.locator('[name=terms]').check();await page.getByRole('button',{name:/Send repair request/}).click();
  }
  for(let i=0;i<30&&!state.posts.length;i++)await page.waitForTimeout(100);
  ok(state.posts.map(p=>[p.model,[...p.addons].sort(),p.total]),[['repair-3',['cover','protector'],6799]],look+' request');
  await page.getByText('REP-AAAAAAAAAAAA').first().waitFor();
  }
  // A model with its own price keeps the old offer; a model without offers shows none.
  await start(4);await box('protector').waitFor();ok(await box('both').count(),0);
  ok(/£5\.00/.test(await page.locator('body').innerText()),true);await box('protector').click();ok(await total(),'£55.00');
  if(!labs){await start(5);ok(await page.locator('.offerbox').count(),0)}
  ok(state.errors,[],look+' errors');await page.close();
 }
 await browser.close();console.log('PASS '+checks+' checks');
})().catch(e=>{console.error(e);process.exit(1)});
