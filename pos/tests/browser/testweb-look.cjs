// Menu order, readable menu labels, booking colours and compact headings on private GET captures.
// Usage: node tests/browser/testweb-look.cjs /private/captures   (testweb.*.html with matching .json; nothing is sent)
const {chromium}=require('playwright');
const fs=require('node:fs'),assert=require('node:assert/strict');
const folder=process.argv[2],dir=__dirname+'/../../resources/views/ra/website/quick-models/';
const js=fs.readFileSync(dir+'picker.js','utf8'),css=fs.readFileSync(dir+'picker.css','utf8');
const lum=c=>{const [r,g,b]=c.match(/[\d.]+/g).map(v=>(v/=255)<=.03928?v/12.92:((v+.055)/1.055)**2.4);return .2126*r+.7152*g+.0722*b};
const contrast=(a,b)=>{a=lum(a);b=lum(b);return (Math.max(a,b)+.05)/(Math.min(a,b)+.05)};
const rank=b=>/^(apple|iphone|ipad)\b/i.test(b)?0:/^samsung\b/i.test(b)?1:2;
(async()=>{
 const browser=await chromium.launch({executablePath:process.env.CHROME||undefined,args:['--host-resolver-rules=MAP * ~NOTFOUND']});
 let checks=0;
 const run=async(host,width)=>{
  const data=JSON.parse(fs.readFileSync(folder+'/'+host+'.json','utf8'));
  let html=fs.readFileSync(folder+'/'+host+'.html','utf8');
  const marks=html.match(/const marks = (.*);/)[1];
  html=html.replace(/(<script[^>]*>)\/\/ Uses the native storefront[\s\S]*?<\/script>/,(_,t)=>t+js.replace('__RA_MARKS__',()=>marks)+'</script>')
   .replace(/(<style[^>]*>):is\(\.header,\.raq-rail\) \.raq-tabs\{display:none\}[\s\S]*?<\/style>/,(_,t)=>t+css+'</style>');
  const page=await browser.newPage({viewport:{width,height:900},serviceWorkers:'block'});
  page.setDefaultTimeout(5000);
  const errors=[];page.on('pageerror',e=>errors.push(e.message));
  await page.route('**/*',r=>{const u=new URL(r.request().url());
   if(r.request().method()!=='GET'||u.hostname!==host)return r.abort();
   if(u.pathname==='/')return r.fulfill({contentType:'text/html',body:html});
   if(u.pathname==='/shop-catalogue.php'&&!u.search)return r.fulfill({json:data});
   return r.abort()});
  const ok=(v,m)=>{assert.ok(v,host+' '+width+': '+m);checks++};
  await page.goto('https://'+host+'/');
  await page.waitForFunction(()=>catalogueLoaded);
  const hero=await page.evaluate(()=>{const h=document.querySelector('main h1'),a=h?.closest('section')?.querySelector('p > a.link');return a&&[getComputedStyle(h).color,getComputedStyle(a).color]});
  if(hero&&lum(hero[0])>.6)ok(lum(hero[1])>.6,'banner link can be read on a dark banner');
  const button=page.locator('.navrow[data-raq] [data-value="Mobile Phones"]');
  if(!await button.count()){await page.close();return} // a shop with no published repairs has no device menu
  await button.click();
  await page.waitForTimeout(250);
  const [text,back]=await button.evaluate(b=>[getComputedStyle(b).color,getComputedStyle(b.closest('.navrow')).backgroundColor]);
  ok(contrast(text,back)>=1.5,'open menu label can be read');
  const names=await page.locator('.raq-panel h3').allTextContents();
  ok(names.every((n,i)=>!i||rank(names[i-1])<=rank(n)),'menu starts with iPhone and Samsung');
  await page.keyboard.press('Escape');
  // The mouse still rests on the menu while the next page is drawn.
  await page.evaluate(()=>go(catalogPath('repair')));
  await page.locator('[data-action="repair-category"]').first().waitFor();
  await page.waitForTimeout(200);
  ok(await page.locator('.raq-panel').count()===0,'menu stays closed over a new page');
  if(width>700){
   const box=await button.boundingBox();
   await page.mouse.move(box.x+box.width/2+3,box.y+box.height/2+2);
   ok(await page.locator('.raq-panel').count()===1,'a real move opens the menu');
   await page.keyboard.press('Escape');
  }
  await page.locator('[data-action="repair-category"]').first().click();
  await page.locator('.repair-brand').first().waitFor();
  const brands=await page.locator('.repair-brand h3').allTextContents();
  ok(brands.length&&brands.every((n,i)=>!i||rank(brands[i-1])<=rank(n)),'brand step starts with iPhone and Samsung');
  await page.evaluate(()=>{startFlow('repair',products.find(p=>p.channel==='repair'&&p.services?.some(s=>s[0])).id,5)});
  await page.locator('.sliderpanel').waitFor();
  ok(await page.evaluate(()=>{const p=document.querySelector('.sliderpanel'),i=document.createElement('i');i.style.background='var(--soft)';p.append(i);
   const s=getComputedStyle(p);return s.backgroundImage==='none'&&s.backgroundColor===getComputedStyle(i).backgroundColor}),'appointment panel uses the shop colour');
  await page.evaluate(()=>go(wizardPath(6)));
  await page.locator('.pagehead').waitFor();
  ok((await page.locator('.pagehead').boundingBox()).height<=(width>700?160:140),'step heading is compact');
  const labels=await page.locator('main label').allTextContents();
  ok(labels.includes('Full name *')&&!labels.some(l=>/first name|last name/i.test(l)),'one Full name field');
  ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),'no sideways scroll');
  assert.deepEqual(errors,[]);
  await page.close();
 };
 try{
  const hosts=fs.readdirSync(folder).filter(f=>/^testweb\..*\.json$/.test(f)).map(f=>f.slice(0,-5)).filter(h=>fs.existsSync(folder+'/'+h+'.html'));
  assert.ok(hosts.length);
  for(const host of hosts)await Promise.all([1440,820,390,320].map(w=>run(host,w)));
  console.log('PASS '+checks+' checks on '+hosts.length+' sites');
 }finally{await browser.close()}
})().catch(e=>{console.error(e);process.exit(1)});
