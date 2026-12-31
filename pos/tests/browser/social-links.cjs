// The social pages row on any storefront design. Give saved storefront pages (html files) or test website addresses; without any, a tiny page is used.
// Contrast: the footer's own colours are used, so a brand footer with white on a mid blue scores lower, like its other links.
// node social-links.cjs [address...]   Every POST is stopped, nothing is saved.
const {chromium}=require('playwright'),fs=require('fs'),path=require('path');
const js='window.RA_SOCIAL='+JSON.stringify([['Facebook','https://www.facebook.com/sample'],['Instagram','https://www.instagram.com/sample'],['TikTok','https://www.tiktok.com/@sample'],['YouTube','https://www.youtube.com/@sample'],['X','https://x.com/sample']])+';'+fs.readFileSync(path.join(__dirname,'../../resources/views/ra/website/social-links.js'),'utf8');
(async()=>{const b=await chromium.launch({executablePath:process.env.CHROME||undefined,proxy:process.env.HTTPS_PROXY?{server:process.env.HTTPS_PROXY}:undefined});let bad=0;
for(const h of process.argv.slice(2).length?process.argv.slice(2):['']) for(const w of [1280,390]){
  const p=await b.newPage({viewport:{width:w,height:844},bypassCSP:true,serviceWorkers:'block'}),er=[];p.on('pageerror',e=>er.push(e.message.slice(0,100)));
  await p.route('**/*',r=>r.request().method()==='GET'?r.continue():r.abort());
  try{
    if(h){await p.goto('https://'+h+'/',{waitUntil:'domcontentloaded'});await p.waitForFunction(()=>typeof catalogueLoaded!=='undefined'&&catalogueLoaded,null,{timeout:40000})}
    else await p.setContent('<main></main><footer><p>Sample shop</p></footer>');
    const wide=()=>p.evaluate(()=>document.documentElement.scrollWidth-innerWidth),before=await wide();
    await p.evaluate(js);await p.waitForTimeout(300);
    if(h){await p.evaluate(()=>go('#/stores'));await p.waitForTimeout(700)}else await p.evaluate(()=>{document.querySelector('footer').outerHTML='<footer><p>Drawn again</p></footer>'}),await p.waitForTimeout(200);
    const n=p.locator('[data-ra-social]');
    const r={rows:await n.count(),links:await n.locator('a').count(),safe:await n.locator('a[target=_blank][rel*=noopener]').count(),low:Math.min(...await n.locator('a').evaluateAll(a=>a.map(x=>x.getBoundingClientRect().height))),seen:await n.isVisible(),wider:await wide()-before,
      look:await n.locator('a').first().evaluate(a=>{let e=a,bg='rgba(0, 0, 0, 0)';while(e&&/, 0\)$/.test(bg=getComputedStyle(e).backgroundColor))e=e.parentElement;const l=c=>{const v=c.match(/[\d.]+/g).slice(0,3).map(x=>(x/=255)<=.03928?x/12.92:((x+.055)/1.055)**2.4);return .2126*v[0]+.7152*v[1]+.0722*v[2]},x=l(getComputedStyle(a).color),y=l(e?bg:'rgb(255,255,255)');return +((Math.max(x,y)+.05)/(Math.min(x,y)+.05)).toFixed(1)})};
    const ok=r.rows===1&&r.links===5&&r.safe===5&&r.low>=44&&r.seen&&r.wider<=0&&(r.look>=4.5||r.look>=2.5&&h)&&!er.length;if(!ok)bad++;
    console.log(ok?'PASS':'FAIL',h||'tiny page',w,JSON.stringify(r),er.join(';'));
    if(process.env.SHOT)await n.locator('xpath=ancestor::footer').screenshot({path:process.env.SHOT+'/'+(h||'tiny')+'-'+w+'.png'});
  }catch(e){bad++;console.log('FAIL',h,w,e.message.slice(0,200))}
  await p.close()}
await b.close();process.exit(bad?1:0)})();
