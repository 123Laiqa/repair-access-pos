// Offline replay: supply a private signed native pilot HTML and catalogue capture.
const assert=require('node:assert/strict'), fs=require('node:fs'), {chromium}=require('playwright');
const path=require('node:path'),base=process.cwd();
const [htmlPath,cataloguePath,host='testweb.phonelabs.co.uk']=process.argv.slice(2);
const approvedSites={
  "testweb.phonelabs.co.uk": [
    "Phone Labs",
    4
  ],
  "testweb.5gconnect.co.uk": [
    "5G Connect",
    23
  ],
  "testweb.hexhalifax.co.uk": [
    "HEX Halifax",
    24
  ],
  "testweb.ifixrepairs.co.uk": [
    "iFix Phones",
    25
  ],
  "testweb.mobilewhiz.co.uk": [
    "Mobile Whiz Limited",
    26
  ],
  "testweb.topmobilerepair.co.uk": [
    "Top Mobile Repair",
    30
  ],
  "testweb.mobileboothsheffield.co.uk": [
    "Mobile Booth Sheffield",
    31
  ],
  "testweb.fonehutoldham.com": [
    "Fone Hut Oldham",
    35
  ],
  "testweb.icanfix.co.uk": [
    "I Can Fix",
    44
  ],
  "testweb.ifixscreens.uk": [
    "iFix Screens",
    47
  ],
  "testweb.werepairanyphone.co.uk": [
    "We Repair Any Phone",
    48
  ],
  "testweb.westendrepairs.co.uk": [
    "West End Repairs",
    50
  ]
};
const expected=approvedSites[host];
assert.ok(expected,'unsupported testweb host');
const [merchant,branchId]=expected;
const assetDir=process.env.RA_RECEIPT_ASSETS||path.join(__dirname,'../../resources/views/ra/website/quick-models');
const html=fs.readFileSync(htmlPath,'utf8');
const data=JSON.parse(fs.readFileSync(cataloguePath,'utf8'));
assert.equal(data.shop.name,merchant,'native capture matches merchant');
assert.equal(data.shop.mainBranchId,branchId,'signed public branch matches inventory');
const branch=data.shop.branches.find(b=>b.id===branchId)?.name;
assert.ok(branch,'verified branch name present');
const js=fs.readFileSync(path.join(assetDir,'picker.js'),'utf8'),css=fs.readFileSync(path.join(assetDir,'picker.css'),'utf8');
const needle='// Uses the native storefront';
const script=html.lastIndexOf('<script',html.indexOf(needle));
assert.ok(script>=0,'signed native pilot capture required');
const lastEnd=html.indexOf('</script>',script)+9;
const oldScript=html.slice(script,lastEnd);
const marks=oldScript.match(/const marks = (.*);/)[1];
const newHtml=html.slice(0,script)+'<style>'+css+'</style><script>'+js.replace('__RA_MARKS__',()=>marks)+'</script>'+html.slice(lastEnd);
const records=[
 {type:'repair',method:'store',branch,total:19900,email:'accepted',ref:'REP-EXAMPLE-0199'},
 {type:'repair',method:'collect',branch,total:11000,email:'pending',ref:'REP-EXAMPLE-0110'},
 {type:'repair',method:'postal',branch,total:12000,email:'disabled',ref:'REP-EXAMPLE-0120'},
 {type:'sell',method:'store',branch,total:19900,email:'pending',ref:'SELL-EXAMPLE-001'},
 null
];
(async()=>{const browser=await chromium.launch({executablePath:process.env.CHROME,args:['--no-sandbox']});
try {for (const w of [1440,390,320]) for(const [i,r] of records.entries()) {
  const page=await browser.newPage({viewport:{width:w,height:w===1440?900:844},isMobile:w<700,hasTouch:w<700,serviceWorkers:'block'});
  const pageErrors=[];page.on('pageerror',e=>pageErrors.push(e.message));
  await page.addInitScript(r=>{if(r)sessionStorage.setItem('5gc-last',JSON.stringify(r));},r);
  await page.route('**/*',async route=>{
    const u=new URL(route.request().url());
    if(route.request().method()!=='GET'||u.hostname!==host)return route.abort();
    if(u.pathname==='/')return route.fulfill({contentType:'text/html',body:newHtml});
    if(u.pathname==='/shop-catalogue.php')return route.fulfill({json:data});
    return route.abort();
  });
  await page.goto('https://'+host+'/#/confirmation');
  await page.locator('main h1').waitFor();
  assert.equal(await page.title(),merchant);
  const enhanced=page.locator('.raq-repair-receipt');
  if(r?.type==='repair'){
    await enhanced.waitFor();
    assert.equal(await enhanced.locator('.raq-receipt-label').textContent(),'Booking reference');
    assert.equal(await enhanced.locator('.notice b').textContent(),r.ref);
    const receipt=await enhanced.innerText();
    if (r.method==='store') assert.ok(receipt.includes('Selected branch · '+branch));
    assert.match(receipt,new RegExp(r.total/100+'.00'));
    assert.match(receipt,r.method==='store'?/Pay at store/:/Estimated total, nothing paid yet/);
    assert.match(receipt,r.email==='accepted'?/confirmation was sent/:r.email==='disabled'?/Save your reference to check your request status/:/confirmation email is pending/);
    assert.equal(await enhanced.locator('h1').count(),1);
    assert.equal(await enhanced.locator('.raq-receipt-actions > button').count(),2);
    assert.ok(await enhanced.locator('[data-receipt-link]').getAttribute('data-receipt-link')===r.ref);
    assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth));
    if(i===0&&w!==320) await page.screenshot({path:path.join(base,'confirmation-'+branch.replaceAll(' ','-')+'-'+w+'.png'),animations:'disabled'});
    if(i===2){await enhanced.getByRole('button',{name:'Return to homepage',exact:true}).click();await page.waitForURL('**/#/');}
    else{await enhanced.getByRole('button',{name:'Check status',exact:true}).click();await page.waitForURL('**/#/status');}
    assert.equal(await enhanced.count(),0);
  }else {
    assert.equal(await enhanced.count(),0);
  }
  assert.deepEqual(pageErrors,[]);
  console.log('PASS',w,r?.type||'missing receipt',r?.method||'',r?.email||'');
  await page.close();
}
for(const excluded of ['phonelabs.co.uk','testweb.phonelabsburnley.co.uk','testweb.houseofrepairs.co.uk','testweb.houseofrepairs.uk','testweb.azmobiles.co.uk','testweb.mobilewhiz.co.uk.invalid']){
const page=await browser.newPage();
await page.addInitScript(r=>sessionStorage.setItem('5gc-last',JSON.stringify(r)),records[0]);
await page.route('**/*',async route=>{
const u=new URL(route.request().url());if(route.request().method()!=='GET'||u.hostname!==excluded)return route.abort();
if(u.pathname==='/')return route.fulfill({contentType:'text/html',body:newHtml});
if(u.pathname==='/shop-catalogue.php')return route.fulfill({json:data});return route.abort();
});
await page.goto('https://'+excluded+'/#/confirmation');
await page.locator('main h1').waitFor();assert.equal(await page.locator('.raq-repair-receipt').count(),0);await page.close();
console.log('PASS negative hostname scope',excluded);
}
}finally{await browser.close()}})().catch(e=>{console.error(e);process.exitCode=1});
