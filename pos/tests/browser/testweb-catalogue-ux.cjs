// Network-isolated compatibility and empty-state tests against the patched native template.
const {chromium}=require('playwright');
const assert=require('node:assert/strict');
const {execFileSync}=require('node:child_process');
const path=require('node:path');
const pos=path.resolve(__dirname,'../..');
const rendered=execFileSync(process.env.PHP_BIN||'php',['-r',"require 'app/Services/RaTestwebCatalogueUx.php'; echo App\\Services\\RaTestwebCatalogueUx::render(file_get_contents('resources/views/ra/website/dedicated-shop.html'));"],{cwd:pos,encoding:'utf8',maxBuffer:5*1024*1024});
assert.match(rendered,/ra signed testweb compatibility/);
const branch={id:4,name:'Main branch',address:'Synthetic High Street',phone:'07700900123'};
const branch2={id:7,name:'Second branch',address:'Another Street'};
const phone={id:'device-17',channel:'buy',modelId:1853,name:'iPhone 17 Pro Max',cat:'Mobile Phones',brand:'Apple',price:100,stock:2,branchStock:{4:2,7:0},storage:'128GB',colour:'Black',grade:'Brand new',serialized:false,models:[]};
const fits={id:1853,name:'iPhone 17 Pro Max',type:'Mobile Phones',brand:'Apple'};
const keep={id:'valid-case',channel:'accessories',name:'Clear case for iPhone 17 Pro Max',cat:'Cases',brand:'Olixar',price:10,stock:5,branchStock:{4:5,7:0},models:[fits.name],compatibleDevices:[fits],universal:false};
const negative=[
 {...keep,id:'wrong-model',name:'iPhone 15 case',compatibleDevices:[{...fits,id:1500,name:'iPhone 15'}],universal:true},
 {...keep,id:'unproven-universal',name:'USB-C charger',compatibleDevices:[],universal:true},
 {...keep,id:'ambiguous-name',name:'iPhone 17 Pro Max case without identity',compatibleDevices:[],models:[fits.name],universal:false},
 {...keep,id:'wrong-branch',name:'Case at other branch',branchStock:{4:0,7:5}},
 {...keep,id:'no-branch-map',name:'Unverified aggregate stock',branchStock:null},
 {...keep,id:'zero-stock',name:'Out of stock case',stock:0,branchStock:{4:1}},
 {...keep,id:'zero-branch',name:'Out of branch stock case',branchStock:{4:0}},
 {...keep,id:'zero-price',name:'Quote-only case',price:0},
 {...keep,id:'qa-case',name:'TEST iPhone 17 Pro Max exact case'},
 {...keep,id:'hidden-case',name:'Hidden case',publish_website:false},
];
const positive2={...keep,id:'valid-protector',name:'Screen protector for iPhone 17 Pro Max',cat:'Screen Protectors',compatibleDevices:[{...fits,id:'1853'}]};
const cases=[
 {name:'Exact matches only',start:'buy',items:[phone,keep,positive2,...negative],related:[keep.id,positive2.id]},
 {name:'No compatibility',start:'buy',items:[phone,...negative],related:[]},
 {name:'No device identity',start:'buy',items:[{...phone,modelId:null},keep],related:[]},
 {name:'No shared selected branch stock',start:'buy',items:[{...phone,branchStock:{4:0,7:2}},keep],related:[]},
 {name:'Disabled accessories',start:'buy',items:[phone,keep],disabled:true,related:[]},
 {name:'Accessory without known selected device',start:'accessories',items:[phone,keep,positive2],related:[]},
 {name:'Empty Buy',start:'buy',items:[],empty:'No products are listed online yet',contact:'Contact our store'},
 {name:'Empty Accessories',start:'accessories',items:[],empty:'No products are listed online yet',contact:'Contact our store'},
 {name:'Empty Sell',start:'sell',items:[],empty:'Online trade-in prices are not listed yet',contact:'Find our store'},
 {name:'Empty Sell with no accepting branch',start:'sell',items:[],empty:'Online trade-in prices are not listed yet',closeBranch:true,contact:'Contact our store'},
 {name:'Nonmatching existing product filter',start:'buy',items:[phone],filter:true,empty:'No matching products',contact:'Contact our store'},
 {name:'Populated Sell stays intact',start:'sell',items:[{id:'priced-trade',channel:'sell',name:'Synthetic trade-in phone',cat:'Mobile Phones',brand:'Fixture',price:50,modelId:9,conditionId:7,condition:'Working',offerVersion:'fixture-version',storage:'128GB'}],populatedSell:true},
 {name:'Quote-only offer remains',start:'sell',items:[],quotes:[{channel:'sell',modelId:123,name:'Quote-only phone',cat:'Mobile Phones',brand:'Apple'}],quote:true},
];
function html(t) {
 const copy={profile:{name:'Synthetic shop',branches:[branch,branch2],mainBranchId:4,websiteSections:t.disabled?['repair','buy','sell']:['repair','buy','sell','accessories']},headline:'Synthetic repairs',intro:'Test fixture',canQuote:false};
 return rendered.replaceAll('__RA_NONCE__','synthetic').replace('__RA_COPY_JSON__',JSON.stringify(copy)).replaceAll('__RA_TITLE_HTML__','Synthetic shop').replaceAll('__RA_HEADING_HTML__','Synthetic repairs').replaceAll('__RA_INTRO_HTML__','Test fixture').replaceAll('__RA_TOKEN_HTML__','synthetic-token');
}
(async()=>{
 const browser=await chromium.launch({executablePath:process.env.CHROME||'/usr/bin/chromium',args:['--host-resolver-rules=MAP * ~NOTFOUND']});
 let count=0;
 try{
  for(const width of [390,1440]) for(const t of cases){
   const page=await browser.newPage({viewport:{width,height:844},isMobile:width===390,hasTouch:width===390,serviceWorkers:'block'});
   const errors=[],posts=[];
   page.on('pageerror',e=>errors.push(e.message));
   const catalogue={items:t.items,quotes:t.quotes||[],shop:{name:'Synthetic shop',mainBranchId:4,branches:[branch,branch2],publicContact:{address:branch.address,phone:branch.phone},tradeDisabled:t.closeBranch?[4,7]:[],channels:{buy:{collection:true,standard:false},accessories:{collection:true,standard:false}},policies:{terms:'https://fixture.invalid/terms',privacy:'https://fixture.invalid/privacy'}}};
   await page.route('**/*',r=>{
    const u=new URL(r.request().url());
    if(r.request().method()!=='GET'){posts.push(r.request().method());return r.abort()}
    if(u.hostname!=='fixture.invalid')return r.abort();
    if(u.pathname==='/')return r.fulfill({contentType:'text/html',body:html(t)});
    if(u.pathname==='/shop-catalogue.php')return r.fulfill({json:catalogue});
    return r.abort();
   });
   try{
    page.setDefaultTimeout(6500);
    await page.goto('https://fixture.invalid/#/'+t.start+'/catalogue');
    await page.locator('#catalogresults').waitFor();
    if(t.related){
     const id=t.start==='buy'?phone.id:keep.id;
     await page.locator('main [data-action="product"][data-value="'+id+'"]:visible').first().click();
     await page.waitForURL('**/product/'+id);
     const recommendations=page.locator('main section').filter({has:page.getByRole('heading',{name:'Complete your upgrade',exact:true})});
     if(t.related.length){
      assert.deepEqual(await recommendations.locator('[data-action="product"][data-value]').evaluateAll(es=>[...new Set(es.map(e=>e.dataset.value))]),t.related);
     }else assert.equal(await recommendations.count(),0);
     assert.ok(await page.locator('main [data-action="addbasket"]').count(),'native product action preserved');
    }else if(t.populatedSell){
     assert.equal(await page.locator('.cataloghero .eyebrow').innerText(),'GET AN ONLINE VALUATION');
     assert.match(await page.locator('main #catalogresults').innerText(),/Synthetic trade-in phone/);
    }else if(t.quote){
     assert.match(await page.locator('main #catalogresults').innerText(),/Quote-only phone/);
     assert.equal(await page.locator('[data-ra-testweb-empty]').count(),0);
    }else{
     if(t.filter)await page.locator('#catalogsearch').fill('does not match');
     const empty=page.locator('[data-ra-testweb-empty]');
     assert.equal(await empty.locator('h3').innerText(),t.empty);
     if(!t.filter)assert.equal(await page.locator('.cataloghero .eyebrow').innerText(),t.start==='sell'?'TRADE-IN ENQUIRIES':'PRODUCT ENQUIRIES');
     assert.equal(await empty.getByRole('button',{name:t.contact}).count(),1);
     assert.equal(await empty.getByRole('button',{name:'Reset filters'}).count(),Number(!!t.filter));
     await empty.getByRole('button',{name:t.contact}).click();
     await page.waitForURL('**/#/stores');
    }
    await page.goto('https://fixture.invalid/#/'+t.start);
    const emptyHome=page.locator('[data-ra-testweb-empty-home]');
    const populated=t.items.some(item=>item.channel===t.start);
    if(!populated){
     await emptyHome.waitFor();
     const heading=t.start==='sell'?'Online trade-in prices are not listed yet':'No products are listed online yet';
     assert.equal(await emptyHome.locator('h1').innerText(),heading);
     assert.doesNotMatch(await page.locator('main').innerText(),/Reserve online|Get an online valuation|Get my price|Get my valuation|Online valuation|Get your valuation in store/);
     if(t.quote){
      await emptyHome.getByRole('link',{name:'Browse items for enquiry'}).click();
      await page.waitForURL('**/#/sell/catalogue');
      assert.match(await page.locator('main #catalogresults').innerText(),/Quote-only phone/);
      assert.equal(await page.locator('.cataloghero .eyebrow').innerText(),'TRADE-IN ENQUIRIES');
     }else{
      const action=t.start==='sell'&&!t.closeBranch?'Find our store':'Contact our store';
      await emptyHome.getByRole('button',{name:action}).click();
      await page.waitForURL('**/#/stores');
     }
    }else{
     await page.locator('.hero h1').waitFor();
     assert.equal(await emptyHome.count(),0);
     if(t.populatedSell) assert.match(await page.locator('main').innerText(),/Get an online valuation today/);
    }
    assert.deepEqual(posts,[]);
    assert.deepEqual(errors,[]);
    console.log('PASS',width,t.name);++count;
   }catch(e){console.error(width,t.name,page.url(),(await page.locator('body').innerText()).slice(0,1500));throw e}
   finally{await page.close()}
  }
 }finally{await browser.close()}
 console.log(count,'synthetic catalogue cases passed');
})().catch(e=>{console.error(e);process.exit(1)});
