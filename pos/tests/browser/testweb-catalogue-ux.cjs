// Network-isolated compatibility and empty-state tests against the patched native template.
const {chromium}=require('playwright');
const assert=require('node:assert/strict');
const {execFileSync}=require('node:child_process');
const path=require('node:path');
const fs=require('node:fs');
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
const trade={id:'priced-trade',channel:'sell',name:'Synthetic trade-in phone',cat:'Mobile Phones',brand:'Fixture',price:50,modelId:9,conditionId:7,condition:'Working',offerVersion:'fixture-version',storage:'128GB'};
for(const theme of ['own','layout'])for(const section of ['buy','sell','accessories']){
 cases.push({name:theme+' empty '+section,start:section,items:[],theme,empty:section==='sell'?'Online trade-in prices are not listed yet':'No products are listed online yet',contact:section==='sell'?'Find our store':'Contact our store'});
 cases.push({name:theme+' populated '+section,start:section,items:[section==='buy'?phone:section==='sell'?trade:keep],theme,populated:true});
}
for(const theme of [null,'own','layout']){
 cases.push({name:(theme||'native')+' populated Buy / empty Sell',start:'buy',items:[phone],theme,populated:true,checkTrade:true});
 cases.push({name:(theme||'native')+' populated Buy / quote-only Sell',start:'buy',items:[phone],quotes:[{channel:'sell',modelId:123,name:'Quote-only phone',cat:'Mobile Phones',brand:'Apple'}],theme,populated:true,checkTrade:true});
 cases.push({name:(theme||'native')+' populated Buy / priced standalone Sell',start:'buy',items:[phone,trade],theme,populated:true,checkTrade:true,standalone:true});
}
cases.push({name:'native populated Buy / zero Sell',start:'buy',items:[phone,{...trade,price:0}],populated:true,checkTrade:true});
cases.push({name:'native populated Buy / Sell closed at all branches',start:'buy',items:[phone,trade],closeBranch:true,populated:true,checkTrade:true});
// These nine LOOK variants match the currently reached public signed previews.
// The test uses their repository theme source and synthetic product/branch data only.
for(const look of ['own-navy-angle','own-ocean-bar','own-teal-wave','own-copper-lab','own-mint-night','own-garnet-night','own-cyan-glow','own-coral-beam','own-ruby-screen']){
 cases.push({name:look+' actual variant / empty Sell',start:'sell',items:[],theme:'own',look,empty:'Online trade-in prices are not listed yet',contact:'Find our store'});
 cases.push({name:look+' actual variant / populated Buy',start:'buy',items:[phone],theme:'own',look,populated:true,checkTrade:true});
}
for(const look of ['own-navy-angle','own-cyan-glow','own-garnet-night'])for(const section of ['buy','accessories']){
 cases.push({name:look+' actual variant / empty '+section,start:section,items:[],theme:'own',look,empty:'No products are listed online yet',contact:'Contact our store'});
}
function html(t) {
 const copy={profile:{name:'Synthetic shop',branches:[branch,branch2],mainBranchId:4,websiteSections:t.disabled?['repair','buy','sell']:['repair','buy','sell','accessories']},headline:'Synthetic repairs',intro:'Test fixture',canQuote:false};
 const themed=t.theme?rendered.replace('</body>',()=>'<script>'+fs.readFileSync(pos+'/resources/storefront-themes/_layout-kit.js','utf8')+'\n'+(t.theme==='own'?fs.readFileSync(pos+'/resources/storefront-themes/'+(t.look||'own-sky-angle')+'/1.0.0/look.js','utf8')+'\n'+fs.readFileSync(pos+'/resources/storefront-themes/_own-look.js','utf8'):fs.readFileSync(pos+'/resources/storefront-themes/front-page/1.0.0/layout.js','utf8'))+'\nif(document.querySelector("#main"))rerender();</script></body>'):rendered;
 return themed.replaceAll('__RA_NONCE__','synthetic').replace('__RA_COPY_JSON__',JSON.stringify(copy)).replaceAll('__RA_TITLE_HTML__','Synthetic shop').replaceAll('__RA_HEADING_HTML__','Synthetic repairs').replaceAll('__RA_INTRO_HTML__','Test fixture').replaceAll('__RA_TOKEN_HTML__','synthetic-token');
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
    }else if(t.populated){
     assert.ok(await page.locator('main #catalogresults [data-action="product"]').count());
     assert.equal(await page.locator('[data-ra-testweb-empty]').count(),0);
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
     if(t.start==='sell'){
      await page.getByRole('button',{name:'Check sell order status',exact:true}).click();
      await page.waitForURL('**/#/status');
      assert.equal(await page.locator('#request-status').count(),1);
      assert.equal(await page.locator('#request-status [data-field="reference"]').inputValue(),'');
      await page.goto('https://fixture.invalid/#/sell');
      await emptyHome.waitFor();
      if(width===390){
       await page.getByRole('button',{name:'Open menu',exact:true}).click();
       await page.locator('#mobilemenu [data-action="menu-item"][data-value="Check Status"]').click();
      }else await page.getByRole('button',{name:'Check status',exact:true}).click();
      await page.waitForURL('**/#/status');
      assert.equal(await page.locator('#request-status [data-field="reference"]').inputValue(),'');
      await page.goto('https://fixture.invalid/#/sell');
      await emptyHome.waitFor();
     }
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
     await page.locator('main h1').first().waitFor();
     assert.equal(await emptyHome.count(),0);
     if(t.theme)assert.equal(await page.locator(t.theme==='own'?'.o-hero':'.fp-lead').count(),1);
     if(t.populatedSell) assert.match(await page.locator('main').innerText(),/Get an online valuation today/);
     if(t.checkTrade){
      const unsupported=/Value my old device|approved credit|accepted value towards|Upgrade for less with trade-in|Trade in[.] Upgrade for less/i;
      assert.doesNotMatch(await page.locator('main').innerText(),unsupported);
      // Custom home layouts can omit the standalone callout; the product detail is core.
      if(!t.theme)assert.equal(await page.locator('main [data-action="sell-home"]').count(),Number(t.standalone||false));
      if(t.standalone&&!t.theme){
       await page.getByRole('button',{name:'Explore Sell prices',exact:true}).click();
       await page.waitForURL('**/#/sell');
       assert.equal(await page.locator('[data-ra-testweb-empty-home]').count(),0);
      }
      await page.goto('https://fixture.invalid/#/buy/catalogue');
      await page.locator('main [data-action="product"][data-value="'+phone.id+'"]:visible').first().click();
      await page.waitForURL('**/product/'+phone.id);
      assert.doesNotMatch(await page.locator('main').innerText(),unsupported);
      // The native detail's old phone-only block is currently disabled. Do not activate it.
      assert.equal(await page.locator('main [data-action="sell-home"]').count(),0);
      if(t.standalone){
       await page.goto('https://fixture.invalid/#/sell/catalogue');
       await page.locator('main #catalogresults [data-action="product"]').first().waitFor();
       assert.equal(await page.locator('.cataloghero .eyebrow').innerText(),'GET AN ONLINE VALUATION');
       assert.match(await page.locator('main #catalogresults').innerText(),/Synthetic trade-in phone/);
      }
     }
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
