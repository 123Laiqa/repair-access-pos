// Local synthetic fixture only. PHP_BIN can name the installed PHP executable.
const {chromium}=require('playwright');
const assert=require('node:assert/strict');
const {execFileSync}=require('node:child_process');
const path=require('node:path');
const pos=path.resolve(__dirname,'../..');
const original=execFileSync(process.env.PHP_BIN||'php',['-r',"require 'app/Services/RaTestwebBasketUx.php'; require 'app/Services/RaTestwebCatalogueUx.php'; echo App\\Services\\RaTestwebCatalogueUx::render(App\\Services\\RaTestwebBasketUx::render(file_get_contents('resources/views/ra/website/dedicated-shop.html')));"],{cwd:pos,encoding:'utf8',maxBuffer:5*1024*1024});
assert.match(original,/ra signed testweb basket UX/);
const item={id:'fixture-device',channel:'buy',name:'Synthetic smartphone',cat:'Mobile Phones',brand:'Fixture',price:100,stock:2,branchStock:{4:2},storage:'128GB',colour:'Black',grade:'Brand new',serialized:false,models:[]};
const accessory={id:'fixture-accessory',channel:'accessories',name:'Synthetic screen protector',cat:'Screen Protectors',brand:'Fixture',price:3,stock:5,branchStock:{4:5},models:[],universal:true};
const trade={id:'fixture-valuation',channel:'sell',name:'Synthetic used device',cat:'Mobile Phones',brand:'Fixture',price:50,modelId:9,conditionId:7,condition:'Working',offerVersion:'fixture-version',storage:'128GB'};
const branch={id:4,name:'Fixture branch',address:'Synthetic High Street',phone:'07700900123',email:'shop@example.test'};
const tests=[
 {name:'accessories only despite genuine valuation',start:'accessories',trade,cta:false,contact:false,review:true},
 {name:'device without online valuation',start:'buy',cta:false,contact:true,review:true},
 {name:'device with positive priced valuation',start:'buy',trade,cta:true,contact:false},
 {name:'device zero price valuation',start:'buy',trade:{...trade,price:0},cta:false,contact:true},
 {name:'device no offer identity',start:'buy',trade:{...trade,offerVersion:''},cta:false,contact:true},
 {name:'device with disabled valuation',start:'buy',trade:{...trade,active:false},cta:false,contact:true},
 {name:'device shop Sell disabled',start:'buy',trade,disabled:true,cta:false,contact:false},
 {name:'device branch trade disabled',start:'buy',trade,noBranch:true,cta:false,contact:false},
 {name:'mixed basket',start:'buy',trade,mixed:true,cta:true,contact:false},
 {name:'legitimate promotional offer retains its existing row',start:'buy',trade,promo:true,cta:true,contact:false},
];
function html(t) {
 const copy={profile:{name:'Synthetic shop',branches:[branch],mainBranchId:4,websiteSections:t.disabled?['repair','buy','accessories']:['repair','buy','sell','accessories']},headline:'Synthetic repairs',intro:'Test fixture',canQuote:false};
 return original.replaceAll('__RA_NONCE__','fixture').replace('__RA_COPY_JSON__',JSON.stringify(copy)).replaceAll('__RA_TITLE_HTML__','Synthetic shop').replaceAll('__RA_HEADING_HTML__','Synthetic repairs').replaceAll('__RA_INTRO_HTML__','Test fixture').replaceAll('__RA_TOKEN_HTML__','fixture-token');
}
(async()=>{
 const browser=await chromium.launch({executablePath:process.env.CHROME||'/usr/bin/chromium',args:['--host-resolver-rules=MAP * ~NOTFOUND']});
 let count=0;
 try{
  for(const width of [390,1440]) for(const t of tests){
   const page=await browser.newPage({viewport:{width,height:844},isMobile:width===390,hasTouch:width===390,serviceWorkers:'block'});
   const errors=[], nonGet=[];
   page.on('pageerror',e=>errors.push(e.message));
   const catalogue={items:[item,accessory,...(t.trade?[t.trade]:[])],shop:{name:'Synthetic shop',mainBranchId:4,branches:[branch],publicContact:{address:branch.address,phone:branch.phone},tradeDisabled:t.noBranch?[4]:[],channels:{buy:{collection:true,standard:false},accessories:{collection:true,standard:false}},policies:{terms:'https://fixture.invalid/terms',privacy:'https://fixture.invalid/privacy'}}};
   await page.route('**/*',r=>{
    const u=new URL(r.request().url());
    if(r.request().method()!=='GET'){nonGet.push(r.request().method());return r.abort()}
    if(u.hostname!=='fixture.invalid')return r.abort();
    if(u.pathname==='/')return r.fulfill({contentType:'text/html',body:html(t)});
    if(u.pathname==='/shop-catalogue.php')return r.fulfill({json:catalogue});
    return r.abort();
   });
   const click=async(a,v)=>page.locator('main [data-action="'+a+'"]'+(v?'[data-value="'+v+'"]':'')+':visible').first().click();
   try{
    page.setDefaultTimeout(6500);
    await page.goto('https://fixture.invalid/#/'+t.start+'/catalogue');
    await click('product',t.start==='buy'?item.id:accessory.id);
    await click('addbasket');
    await page.waitForURL('**/#/basket');
    if(t.mixed){
     await page.locator((width===390?'.bottomnav':'header .maintabs')+' [data-value="accessories"]').click();
     // Native product is selected from the already loaded accessory section.
     await page.goto('https://fixture.invalid/#/accessories/catalogue');
     await click('product',accessory.id); await click('addbasket');
     await page.waitForURL('**/#/basket');
    }
    if(t.promo){
     await page.evaluate(()=>{offerData.push({id:'fixture-accessory',name:'Synthetic promotional accessory',price:1.5,regular:3,art:'glass',hex:'#aaa'});rerender()});
    }
    const basket=page.locator('main');
    const text=await basket.innerText();
    assert.equal(await page.locator('[data-action="sell-home"]:visible').count(),Number(t.cta));
    assert.doesNotMatch(text,/Trade in[.] Pay less[.]|approved credit|towards your new purchase/i);
    assert.equal(await basket.getByRole('heading',{name:'Sell your device separately.'}).count(),Number(t.cta));
    assert.equal(await page.getByRole('heading',{name:'Get your valuation in store'}).count(),Number(t.contact));
    assert.equal(await page.getByRole('heading',{name:'Complete your upgrade'}).count(),Number(!!t.promo));
    if(t.contact) assert.equal(await page.getByRole('button',{name:'Find our store'}).count(),1);
    if(t.start==='accessories'||t.mixed){
     const accessoryLine=page.locator('.basketline').filter({hasText:accessory.name});
     assert.ok(await accessoryLine.count());
     assert.equal(await accessoryLine.locator('.pill').count(),0);
     assert.equal(await page.getByText('Edit accessory',{exact:true}).count(),1);
     if(t.start==='accessories')assert.doesNotMatch(text,/Refurbished|Edit device|Trade in\. Pay less\./);
    }
    if(t.start==='buy'){
     const deviceLine=page.locator('.basketline').filter({hasText:item.name});
     assert.equal(await deviceLine.locator('.pill').innerText(),'Brand new');
     assert.equal(await page.getByText('Edit device',{exact:true}).count(),1);
    }
    if(t.review){
     const amount=t.start==='buy'?'£100.00':'£3.00';
     assert.match(await page.locator('.summary').innerText(),new RegExp(amount.replace('.','\\.')));
     if(t.start==='accessories'){
      await click('qtyplus');assert.match(await page.locator('.summary').innerText(),/£6\.00/);await click('qtyminus');
     }
     await click('checkout-start');await click('auth-next');
     if(page.url().includes('/checkout/3'))await click('buy-delivery-next');
     await page.locator('[data-field="first"]').fill('Fixture Person');if(await page.locator('[data-field="last"]').count())await page.locator('[data-field="last"]').fill('Fixture');await page.locator('[data-field="email"]').fill('fixture@example.test');await page.locator('[data-field="phone"]').fill('07700900123');
     await click('details-next');await page.waitForURL('**/#/checkout/5');
     assert.match(await page.locator('main').innerText(),/Pay at Store/);
     assert.match(await page.locator('main').innerText(),new RegExp(amount.replace('.','\\.')));
     assert.equal(await page.locator('[data-check="terms"]').isChecked(),false);
    }
    assert.deepEqual(nonGet,[]);
    assert.deepEqual(errors,[]);
    console.log('PASS',width,t.name); ++count;
   }catch(e){console.error(width,t.name,page.url(),(await page.locator('body').innerText()).slice(0,1200));throw e}
   finally{await page.close()}
  }
 }finally{await browser.close()}
 console.log(count,'synthetic basket cases passed');
})().catch(e=>{console.error(e);process.exit(1)});
