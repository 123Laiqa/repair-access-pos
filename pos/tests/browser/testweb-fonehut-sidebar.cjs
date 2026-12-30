// Synthetic-only Fone Hut drawer regression. No network and no private captures.
const {chromium}=require('playwright');
const assert=require('node:assert/strict');
const fs=require('node:fs'), path=require('node:path');
const pos=path.resolve(__dirname,'../..'), view=pos+'/resources/views/ra/website/';
const read=p=>fs.readFileSync(p,'utf8'), branch={id:35,name:'Synthetic store',address:'Synthetic Road'};
const model={id:'model-1',channel:'repair',modelId:1,name:'Synthetic model',cat:'Mobile Phones',brand:'Apple',services:[['Battery replacement',50,'battery']]};
const all=['repair','buy','sell','accessories'];
const picker=read(view+'quick-models/picker.js').replace('__RA_MARKS__','{}'),css=read(view+'quick-models/picker.css');
function rendered(nav,inject=true){
 const copy={profile:{name:'Synthetic shop',branches:[branch],mainBranchId:35,websiteSections:nav},headline:'Synthetic repair',intro:'Fixture',canQuote:false};
 const html=read(view+'dedicated-shop.html').replaceAll('__RA_NONCE__','fixture').replace('__RA_COPY_JSON__',JSON.stringify(copy)).replaceAll('__RA_TITLE_HTML__','Synthetic shop').replaceAll('__RA_HEADING_HTML__','Synthetic repair').replaceAll('__RA_INTRO_HTML__','Fixture').replaceAll('__RA_TOKEN_HTML__','fixture');
 return inject?html.replace('</body>',()=>'<style>'+css+'</style><script>'+picker+'</script></body>'):html;
}
(async()=>{
 const browser=await chromium.launch({executablePath:process.env.CHROME||'/usr/bin/chromium',args:['--host-resolver-rules=MAP * ~NOTFOUND']});
 let checks=0;
 try{for(const test of [
  {host:'testweb.fonehutoldham.com',width:390,nav:all,drawer:true},
  {host:'testweb.fonehutoldham.com',width:390,nav:['repair','buy'],drawer:true},
  {host:'testweb.fonehutoldham.com',width:1440,nav:all,desktop:true},
  {host:'fonehutoldham.com',width:390,nav:all,drawer:false},
  // The server decides which signed testwebs get the file; any testweb that has it shows its services.
  {host:'testweb.alias.example',width:390,nav:all,drawer:true},
  {host:'testweb.fonehutoldham.com',width:390,nav:all,drawer:false,inject:false},
 ]){
  const p=await browser.newPage({viewport:{width:test.width,height:844},isMobile:test.width===390,hasTouch:test.width===390,serviceWorkers:'block'});
  const errors=[],writes=[];p.on('pageerror',e=>errors.push(e.message));p.setDefaultTimeout(6000);
  const catalogue={items:[model],quotes:[],shop:{name:'Synthetic shop',mainBranchId:35,branches:[branch]}};
  await p.route('**/*',r=>{
   const u=new URL(r.request().url());
   if(r.request().method()!=='GET'){writes.push(r.request().method());return r.abort()}
   if(u.hostname!==test.host)return r.abort();
   if(u.pathname==='/')return r.fulfill({contentType:'text/html',body:rendered(test.nav,test.inject!==false)});
   if(u.pathname==='/shop-catalogue.php')return r.fulfill({json:catalogue});
   return r.abort();
  });
  try{
   await p.goto('https://'+test.host+'/');
   await p.waitForFunction(()=>typeof catalogueLoaded!=='undefined'&&catalogueLoaded);
   if(test.desktop){await p.locator('.headrow .maintabs').waitFor();assert.equal(await p.locator('.hamb:visible').count(),0);}
   else{
    const bar=p.locator('.bottomnav'),hamb=p.locator('.hamb'),drawer=p.locator('#mobilemenu.open');
    const keys=loc=>loc.evaluateAll(bs=>bs.map(b=>b.dataset.value));
    assert.deepEqual(await keys(bar.locator('button')),test.nav);
    for(const key of test.drawer?[...test.nav.slice(1),test.nav[0]]:['repair']){
     await hamb.tap();await drawer.waitFor();
     const services=drawer.locator('.raq-services button');
     if(!test.drawer){assert.equal(await services.count(),0);await drawer.locator('[data-action="close-menu"]').tap();break}
     await services.first().waitFor();
     assert.deepEqual(await keys(services),test.nav);
     assert.deepEqual(await keys(drawer.locator('[aria-current=page]')),await keys(bar.locator('.active')));
     await drawer.locator('.raq-services [data-value="'+key+'"]').tap();
     await drawer.waitFor({state:'detached'});await p.waitForURL('**/#/'+(key==='repair'?'':key));
     await bar.locator('.active[data-value="'+key+'"]').waitFor();assert.equal(await hamb.getAttribute('aria-expanded'),'false');
    }
   }
   assert.deepEqual(errors,[]);assert.deepEqual(writes,[]);console.log('PASS',test.host,test.width,test.nav.join(','),test.inject!==false);checks++;
  }finally{await p.close()}
 }}finally{await browser.close()}
 console.log(checks,'Fone Hut drawer cases passed');
})().catch(e=>{console.error(e);process.exit(1)});
