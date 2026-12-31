// Isolated synthetic House/West End preview checks. No public customer data or non-GET requests.
const {chromium}=require('playwright');
const assert=require('node:assert/strict');
const fs=require('node:fs'),path=require('node:path');
const {execFileSync}=require('node:child_process');
const pos=path.resolve(__dirname,'../..'), view=pos+'/resources/views/ra/website/';
const read=p=>fs.readFileSync(p,'utf8');
const overlay=execFileSync(process.env.PHP_BIN||'php',['-r',"require 'app/Services/RaTestwebCatalogueUx.php'; echo App\\Services\\RaTestwebCatalogueUx::render(file_get_contents('resources/views/ra/website/dedicated-shop.html'));"],{cwd:pos,encoding:'utf8',maxBuffer:5*1024*1024});
assert.match(overlay,/data-ra-testweb-empty-repair/);
const picker=read(view+'quick-models/picker.js').replace('__RA_MARKS__','{}'),css=read(view+'quick-models/picker.css');
const all=['repair','buy','sell','accessories'], houseUK='testweb.houseofrepairs.uk',houseCO='testweb.houseofrepairs.co.uk',west='testweb.westendrepairs.co.uk';
const hosts=[houseCO,houseUK,west];
const repair={id:'repair-model',channel:'repair',modelId:1,name:'Synthetic repair device',cat:'Mobile Phones',brand:'Apple',services:[['Battery replacement',50,'battery']]};
const quote={...repair,id:'quote-model',name:'Synthetic quote-only device',services:[],askQuote:['Custom repair assessment']};
function fixture(t){
 const branch={id:t.host===west?50:49,name:'Synthetic branch',address:'Synthetic Road',phone:'07700900123'};
 const copy={profile:{name:'Synthetic shop',branches:[branch],mainBranchId:branch.id,websiteSections:t.nav,policies:t.policies||{}},headline:'Synthetic repair',intro:'Fixture',canQuote:false};
 let html=(t.inject===false?read(view+'dedicated-shop.html'):overlay).replaceAll('__RA_NONCE__','fixture').replace('__RA_COPY_JSON__',JSON.stringify(copy)).replaceAll('__RA_TITLE_HTML__','Synthetic shop').replaceAll('__RA_HEADING_HTML__','Synthetic repair').replaceAll('__RA_INTRO_HTML__','Fixture').replaceAll('__RA_TOKEN_HTML__','fixture');
 if(t.theme)html=html.replace('</body>',()=>'<script>'+read(pos+'/resources/storefront-themes/_layout-kit.js')+'\n'+read(pos+'/resources/storefront-themes/own-navy-angle/1.0.0/look.js')+'\n'+read(pos+'/resources/storefront-themes/_own-look.js')+'\nif(document.querySelector("#main"))rerender();</script></body>');
 if(t.policyLegacy)html=html.replace('map(l=>FOOTER_POLICY[l]?','map(l=>false?');
 if(t.inject!==false)html=html.replace('</body>',()=>'<style>'+css+'</style><script>'+picker.replace('/*__RA_POLICY_ALIASES__*/[]',JSON.stringify(t.aliases||[]))+'</script></body>');
 return {html,branch,catalogue:{items:t.items||[],quotes:[],shop:{name:'Synthetic shop',mainBranchId:branch.id,branches:[branch],publicContact:{address:branch.address,phone:branch.phone},policies:t.policies||{}}}};
}
const tests=[];
for(const width of [390,1440]){
 for(const host of hosts)tests.push({name:'empty repair',host,width,nav:all,theme:host===west});
 tests.push({name:'quote only',host:houseCO,width,nav:all,items:[quote],theme:true});
 tests.push({name:'priced repair',host:west,width,nav:all,items:[repair]});
}
for(const width of [390,1440]){
 tests.push({name:'verified same-shop privacy alias',host:houseCO,width,nav:all,policyLegacy:true,aliases:['houseofrepairs.uk'],policies:{terms:'https://houseofrepairs.co.uk/terms-fixture',privacy:'https://houseofrepairs.uk/privacy-fixture'},expectedPrivacy:'https://houseofrepairs.uk/privacy-fixture'});
 tests.push({name:'unverified off-domain privacy rejected',host:houseCO,width,nav:all,policyLegacy:true,aliases:['houseofrepairs.uk'],policies:{terms:'https://houseofrepairs.co.uk/terms-fixture',privacy:'https://unrelated.example.test/privacy-fixture'},expectedPrivacy:null});
 tests.push({name:'other shop cannot inherit House privacy alias',host:west,width,nav:all,policyLegacy:true,policies:{terms:'https://westendrepairs.co.uk/terms-fixture',privacy:'https://houseofrepairs.uk/privacy-fixture'},expectedPrivacy:null});
}
tests.push({name:'service switches limited',host:houseUK,width:390,nav:['repair','buy']});
for(const host of ['houseofrepairs.co.uk','houseofrepairs.uk','westendrepairs.co.uk','testweb.houseofrepairs.com','testweb.westendrepairs.uk'])tests.push({name:'main/unverified alias',host,width:390,nav:all,inject:false});
tests.push({name:'unsigned preview',host:houseCO,width:390,nav:all,inject:false});
(async()=>{
 const browser=await chromium.launch({executablePath:process.env.CHROME||'/usr/bin/chromium',args:['--host-resolver-rules=MAP * ~NOTFOUND']});
 let count=0;
 try{for(const t of tests){
  const f=fixture(t),p=await browser.newPage({viewport:{width:t.width,height:844},isMobile:t.width===390,hasTouch:t.width===390,serviceWorkers:'block'});
  const errors=[],writes=[];p.on('pageerror',e=>errors.push(e.message));p.setDefaultTimeout(6500);
  await p.route('**/*',r=>{
   const u=new URL(r.request().url());
   if(r.request().method()!=='GET'){writes.push(r.request().method());return r.abort();}
   if(u.hostname!==t.host)return r.abort();
   if(u.pathname==='/')return r.fulfill({contentType:'text/html',body:f.html});
   if(u.pathname==='/shop-catalogue.php')return r.fulfill({json:f.catalogue});
   return r.abort();
  });
  try{
   await p.goto('https://'+t.host+'/#/');
   await p.waitForFunction(()=>typeof catalogueLoaded!=='undefined'&&catalogueLoaded);
   const fallback=p.locator('[data-ra-testweb-empty-repair]'), main=p.locator('main');
   if(t.policyLegacy){const privacy=p.locator('footer').getByText('Privacy Policy',{exact:true});if(t.expectedPrivacy){await privacy.waitFor();assert.equal(await privacy.getAttribute('href'),t.expectedPrivacy)}else assert.equal(await privacy.count(),0);assert.equal(await p.locator('footer').getByText('Terms & Conditions',{exact:true}).getAttribute('href'),t.policies.terms);}
   if(t.inject===false){
    assert.equal(await fallback.count(),0);
    await p.getByRole('button',{name:'Open menu'}).click();
    assert.equal(await p.locator('#mobilemenu .raq-services').count(),0);
   }else if(t.items?.length){
    assert.equal(await fallback.count(),0);
    // Real repair or quote-only model stays selectable in the native device catalogue.
    await p.goto('https://'+t.host+'/#/repair/devices?category=Mobile%20Phones&brand=Apple');
    await p.getByRole('button',{name:new RegExp(t.items[0].name)}).click();
    await p.waitForURL('**/#/repair/booking/2');
    assert.match(await main.innerText(),new RegExp(t.items[0].services.length?'Battery replacement':'Custom repair assessment'));
    if(t.items[0].services.length){
     assert.equal(await main.getByRole('button',{name:/Continue booking/}).count(),1);
    }else{
     assert.equal(await main.getByRole('button',{name:/Continue booking/}).count(),0);
     assert.equal(await main.getByRole('link',{name:/Ask for quote/}).getAttribute('href'),'#/stores');
    }
   }else{
    await fallback.waitFor();
    assert.equal(await main.getByRole('heading',{name:'Online repair prices are not listed yet'}).count(),1);
    assert.equal(await main.locator('#heroquery,[data-action="home-cta"],[data-action="repair-service-start"]').count(),0);
    assert.equal(await main.getByRole('link',{name:/Ask for a repair quote/}).count(),0);
    assert.equal(await p.locator('footer [data-value="Book a Service"],footer [data-value="Phone Repair"]').count(),0);
    // Existing direct device/wizard starts cannot advertise a nonexistent online repair.
    await p.goto('https://'+t.host+'/#/repair/devices?category=Mobile%20Phones');
    await fallback.waitFor();
    await p.goto('https://'+t.host+'/#/repair/booking/2');
    await p.waitForURL('**/#/repair/devices');
    await fallback.waitFor();
    await main.getByRole('button',{name:'Contact our store'}).click();
    await p.waitForURL('**/#/stores');
    assert.match(await main.innerText(),/Synthetic Road/);
    await p.goto('https://'+t.host+'/#/');
    await fallback.waitFor();
    await main.getByRole('button',{name:'Check repair status'}).click();
    await p.waitForURL('**/#/status');
    assert.equal(await p.locator('#request-status [data-field="reference"]').inputValue(),'');
    await p.goto('https://'+t.host+'/#/');
    await fallback.waitFor();
    if(t.width===390){
     const bar=p.locator('.bottomnav');
     assert.deepEqual(await bar.locator('button').evaluateAll(b=>b.map(x=>x.dataset.value)),t.nav);
     const drawer=p.locator('#mobilemenu.open');
     await p.getByRole('button',{name:'Open menu'}).click();
     await drawer.waitFor();
     const switches=drawer.locator('.raq-services button');
     await switches.first().waitFor();
     assert.deepEqual(await switches.evaluateAll(b=>b.map(x=>x.dataset.value)),t.nav);
     assert.equal(await drawer.locator('[data-action="stores"][data-value="Our Store"]').count(),1);
     assert.equal(await drawer.locator('[data-action="menu-item"][data-value="Mobile Phones"]').count(),0);
     await drawer.locator('[data-action="stores"][data-value="Our Store"]').click();
     await p.waitForURL('**/#/stores');
     // Verify configured service switches still navigate, then return to Repair.
     await p.goto('https://'+t.host+'/#/');
     await p.getByRole('button',{name:'Open menu'}).click();
     await drawer.locator('.raq-services [data-value="buy"]').click();
     await p.waitForURL('**/#/buy');
     await p.getByRole('button',{name:'Open menu'}).click();
     await drawer.locator('.raq-services [data-value="repair"]').click();
     await p.waitForURL('**/#/');
     await fallback.waitFor();
    }else{
     const nav=p.locator('header .navinner button:visible,.raq-rail .navinner button:visible');
     const names=await nav.evaluateAll(bs=>bs.map(x=>x.dataset.value));
     assert.ok(names.includes('Our Store'));
     assert.ok(!names.includes('Mobile Phones'));
     await nav.filter({hasText:'Our Store'}).first().click();
     await p.waitForURL('**/#/stores');
    }
   }
   assert.deepEqual(errors,[]);assert.deepEqual(writes,[]);
   console.log('PASS',t.host,t.width,t.name);count++;
  }catch(e){console.error(t.host,t.width,t.name,p.url(),(await p.locator('body').innerText()).slice(0,1100));throw e}
  finally{await p.close()}
 }}finally{await browser.close()}
 console.log(count,'House/West End preview cases passed');
})().catch(e=>{console.error(e);process.exit(1)});
