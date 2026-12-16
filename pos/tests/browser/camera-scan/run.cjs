const {chromium}=require('playwright'); const http=require('http'),fs=require('fs'),path=require('path');
const pub=path.join(__dirname,'../../../public');
const root=__dirname;
const srv=http.createServer((q,r)=>{const u=q.url.split('?')[0];const f=u==='/'?path.join(root,'index.html'):path.join(pub,path.normalize(u).replace(/^([.][.][\/])+/,''));fs.readFile(f,(e,d)=>{if(e){r.writeHead(404);return r.end();}r.writeHead(200,{'Content-Type':f.endsWith('.js')?'text/javascript':'text/html'});r.end(d);});}).listen(8765);
// Usage: node make.cjs && NODE_PATH=$(npm root -g) node run.cjs  (Chromium with a fake camera showing an EAN-13)
(async()=>{
 const b=await chromium.launch({args:['--use-fake-ui-for-media-stream','--use-fake-device-for-media-stream','--use-file-for-fake-video-capture='+path.join(__dirname,'cam.y4m')]});
 const ctx=await b.newContext({permissions:['camera']}); const p=await ctx.newPage();
 p.on('console',m=>console.log('console:',m.text())); p.on('pageerror',e=>console.log('pageerror:',e.message));
 await p.goto('http://localhost:8765/');
 console.log('native detector:', await p.evaluate(()=>'BarcodeDetector' in window));
 const btns=await p.locator('.ra-camscan-open').count(); console.log('buttons',btns);
 await p.locator('.ra-camscan-open').first().click();
 await p.waitForFunction(()=>document.getElementById('s').value!=='',null,{timeout:15000});
 console.log('input:',await p.inputValue('#s'),'enters:',await p.evaluate(()=>window.enters),'overlay:',await p.evaluate(()=>document.querySelector('.ra-camscan').style.display));
 await p.locator('.ra-camscan-open').nth(1).click();
 await p.waitForFunction(()=>document.getElementById('t').value!=='',null,{timeout:15000});
 await p.locator('.ra-camscan-open').nth(1).click();
 await p.waitForTimeout(1500);
 const t=await p.inputValue('#t'); console.log('textarea:',JSON.stringify(t));
 if(await p.inputValue('#s')!=='5012345678900'||t!=='5012345678900\n'||await p.evaluate(()=>window.enters)!==1) throw new Error('unexpected result');
 console.log('PASS');
 await b.close(); srv.close();
})().catch(e=>{console.error('FAIL',e.message);process.exit(1);});
