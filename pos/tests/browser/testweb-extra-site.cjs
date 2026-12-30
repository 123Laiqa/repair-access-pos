// A test website added by setting (RA_TESTWEB_EXTRA_SITES) gets the shared mobile menu; an unknown host doesn't. No network.
const {chromium}=require('playwright');
const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path');
const {execFileSync}=require('node:child_process');
const pos=path.resolve(__dirname,'../..'),view=pos+'/resources/views/ra/website/',read=p=>fs.readFileSync(p,'utf8');
const shell=execFileSync(process.env.PHP_BIN||'php',['-r',"require 'app/Services/RaTestwebCatalogueUx.php'; echo App\\Services\\RaTestwebCatalogueUx::render(file_get_contents('resources/views/ra/website/dedicated-shop.html'));"],{cwd:pos,encoding:'utf8',maxBuffer:5e6});
const picker=read(view+'quick-models/picker.js').replace('__RA_MARKS__','{}'),css=read(view+'quick-models/picker.css');
const branch={id:290,name:'Synthetic branch',address:'Synthetic Road',phone:'07700900123'};
const copy={profile:{name:'Synthetic shop',branches:[branch],mainBranchId:290,websiteSections:['repair','buy']},headline:'Synthetic repair',intro:'Fixture',canQuote:false};
const base=shell.replaceAll('__RA_NONCE__','fixture').replace('__RA_COPY_JSON__',JSON.stringify(copy)).replaceAll('__RA_TITLE_HTML__','Synthetic shop').replaceAll('__RA_HEADING_HTML__','Synthetic repair').replaceAll('__RA_INTRO_HTML__','Fixture').replaceAll('__RA_CSRF__','fixture');
const items=[{id:'m1',channel:'repair',modelId:1,name:'Synthetic phone',cat:'Mobile Phones',brand:'Apple',services:[['Battery replacement',50,'battery']]}];
const catalogue={items,quotes:[],shop:{name:'Synthetic shop',mainBranchId:290,branches:[branch],publicContact:{address:branch.address,phone:branch.phone}}};
const host='testweb.sample-shop.example';
(async()=>{
 const browser=await chromium.launch({executablePath:process.env.CHROME||'/usr/bin/chromium',args:['--host-resolver-rules=MAP * ~NOTFOUND']});
 try{
  for(const enrolled of [true,false]) for(const width of [390,1440]){
   const page=await browser.newPage({viewport:{width,height:844},serviceWorkers:'block'}),errors=[];
   page.on('pageerror',e=>errors.push(e.message)); page.setDefaultTimeout(4000);
   const html=base.replace('</body>',()=>'<style>'+css+'</style><script>'+(enrolled?'window.raEnrolledTestweb=true;':'')+picker+'</script></body>');
   await page.context().route('**/*',r=>{const u=new URL(r.request().url());
    if(r.request().method()!=='GET'||u.hostname!==host)return r.abort();
    if(u.pathname==='/')return r.fulfill({contentType:'text/html',body:html});
    if(u.pathname==='/shop-catalogue.php')return r.fulfill({json:catalogue});
    return r.abort();});
   await page.goto('https://'+host+'/');
   await page.locator('.navrow[data-raq]').waitFor({state:'attached'});
   assert.equal(await page.locator('#mobilemenu').getAttribute('role'),enrolled?'dialog':null);
   assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),'no sideways scroll');
   if(width===390){
    assert.equal(await page.locator('.bottomnav:visible').count(),1);
    assert.equal(await page.locator('.raq-tabs:visible').count(),0,'no duplicate tabs');
    if(enrolled){
     await page.locator('.hamb').click();
     assert.deepEqual((await page.locator('#mobilemenu .raq-services button').allInnerTexts()).map(t=>t.trim().toLowerCase()),['repair','buy']);
    }
   }
   assert.deepEqual(errors,[]);
   await page.close();
  }
  console.log('PASS added test website: shared mobile menu only when enrolled, at 390 and 1440');
 }finally{await browser.close()}
})().catch(e=>{console.error(e);process.exit(1)});
