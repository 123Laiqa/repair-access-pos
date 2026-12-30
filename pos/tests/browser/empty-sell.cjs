const {chromium}=require('playwright');
const {html,catalogue}=JSON.parse(require('node:fs').readFileSync(0));
(async()=>{
 const browser=await chromium.launch({executablePath:process.env.CHROMIUM||'/usr/bin/chromium'});
 try {
  const page=await browser.newPage();
  page.setDefaultTimeout(3500);
  await page.route('**/*',r=>{
   const u=new URL(r.request().url());
   if(u.hostname!=='pilot.invalid'||r.request().method()!=='GET')return r.abort();
   if(u.pathname==='/')return r.fulfill({contentType:'text/html',body:html});
   if(u.pathname==='/shop-catalogue.php')return r.fulfill({json:catalogue});
   return r.abort();
  });
  await page.goto('https://pilot.invalid/#/sell');
  await page.getByText('Explore devices',{exact:true}).first().click();
  await page.waitForURL('**/#/buy');
 } finally {await browser.close()}
})();
