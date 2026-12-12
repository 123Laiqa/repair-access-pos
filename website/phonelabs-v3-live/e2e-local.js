const {chromium}=require('playwright');const fs=require('fs');
const html=fs.readFileSync(__dirname+'/out/index.html','utf8');
const cat={items:[
 {id:'stock-11',channel:'buy',modelId:5,name:'Sample Phone X 128GB',brand:'Sample',cat:'Mobile Phones',price:199,stock:1,branchStock:{4:1},serialized:true,storage:'128GB',colour:'Black',grade:'Good',compatibleDevices:[],universal:true,models:[]},
 {id:'stock-12',channel:'buy',modelId:6,name:'Sample Tab 64GB',brand:'Sample',cat:'Tablets',price:149.5,stock:2,branchStock:{4:2},serialized:true,storage:'64GB',colour:'Silver',grade:'Excellent',compatibleDevices:[],universal:true,models:[]},
 {id:'stock-13',channel:'buy',modelId:7,name:'Out Of Stock Phone',brand:'Sample',cat:'Mobile Phones',price:99,stock:0,branchStock:{4:0},serialized:true,storage:'',colour:'',grade:'',compatibleDevices:[],universal:true,models:[]},
 {id:'stock-21',channel:'accessories',modelId:null,name:'Sample Case',brand:'Sample',cat:'Cases & Covers',price:12,stock:9,branchStock:{4:9},serialized:false,storage:'',colour:'Clear',grade:'',compatibleDevices:[{id:5,name:'Sample Phone X'}],universal:false,models:['Sample Phone X']},
 {id:'repair-5',channel:'repair',repairOffers:[{id:'protector',name:'Screen protector',regular_pence:1000,price_pence:500}],name:'Sample Phone X',cat:'Mobile Phones',brand:'Sample',services:[['Screen',89,'wrench'],['Battery',49,'wrench']],branchRepairPrices:{Screen:{4:8900},Battery:{4:4900}}},
 {id:'repair-8',channel:'repair',repairOffers:[],name:'Sample Console',cat:'Gaming Consoles',brand:'Konsole',services:[['HDMI port',79,'wrench']],branchRepairPrices:{'HDMI port':{4:7900}}}],
 homeSections:[],shop:{name:'Phone Labs',mainBranchId:4,branches:[{id:4,name:'Phone Labs'}],publicContact:{address:'1 Sample Street, Burnley',phone:'01234 000000'},channels:{buy:{collection:true,standard:false},accessories:{collection:true,standard:false}},tradeDisabled:[],sellPostal:null}};
const posts=[];const errors=[];
(async()=>{const b=await chromium.launch();const p=await b.newPage({viewport:{width:1280,height:900}});
p.on('pageerror',e=>errors.push(e.message));p.on('console',m=>{if(m.type()==='error')errors.push(m.text())});
await p.route('**/*',async r=>{const u=new URL(r.request().url());
 if(u.pathname==='/'||u.pathname==='/index.html')return r.fulfill({body:html,contentType:'text/html'});
 if(u.pathname==='/shop-catalogue.php')return r.fulfill({body:JSON.stringify(cat),contentType:'application/json'});
 if(u.pathname==='/shop-request.php'){const j=JSON.parse(r.request().postData());posts.push(j);if(j.action==='status')return r.fulfill({status:200,body:JSON.stringify({ref:j.ref,status:'in_progress'}),contentType:'application/json'});return r.fulfill({status:200,body:JSON.stringify({ref:(j.type==='buy'?'ORD':'REP')+'-TEST01'}),contentType:'application/json'})}
 return r.fulfill({status:404,body:''})});
const ok=(c,m)=>console.log((c?'PASS ':'FAIL ')+m);
await p.goto('http://testweb.local/');await p.waitForSelector('#devices');
const body=await p.textContent('body');
ok(!/DESIGN PREVIEW|sample data|Sample settings/i.test(await p.innerText('body')),'no preview wording visible');
ok(await p.isHidden('.previewbar'),'preview bar hidden');
ok((await p.$$eval('#devices .devicecard',e=>e.map(x=>x.innerText.split('\n')[0]))).join('|')==='Gaming Consoles|Mobile Phones','repair categories from POS');
ok(!(await p.isVisible('nav [data-preview="Sell"]')),'Sell hidden');
// Repair flow
await p.click('#devices .devicecard:has-text("Mobile Phones")');await p.click('.modelcard:has-text("Sample")');await p.waitForSelector('#modelGrid .modelcard');
await p.click('#modelGrid .modelcard:has-text("Sample Phone X")');await p.waitForSelector('.servicechoice');
ok((await p.innerText('.servicechoice')).includes('£89.00'),'branch repair price shown');
await p.click('[data-selectservice="Screen"]');await p.waitForSelector('[data-plextra]');await p.check('[data-plextra="protector"]');
ok((await p.innerText('.flowsummary')).includes('£94.00'),'summary includes add-on');
await p.click('[data-v3="repairNext"]');await p.selectOption('select[name=date]',{index:2});await p.selectOption('select[name=time]','10:30');await p.click('form[data-form="plRepairVisit"] button');
await p.fill('input[name=name]','Test Person');await p.fill('input[name=email]','test@example.test');await p.fill('input[name=phone]','01234 567890');await p.click('form[data-form="plRepairContact"] button');
await p.check('input[name=terms]');await p.click('form[data-form="plRepairSubmit"] button');await p.waitForSelector('text=REP-TEST01');
const rp=posts.find(x=>x.type==='repair');
ok(rp&&rp.model==='repair-5'&&rp.service==='Screen'&&rp.method==='store'&&rp.total===9400&&JSON.stringify(rp.addons)==='["protector"]'&&/^\d{4}-\d\d-\d\d 10:30$/.test(rp.visit)&&rp.terms===true&&/^[0-9a-f-]{36}$/.test(rp.key),'repair payload '+JSON.stringify(rp));
await p.screenshot({path:__dirname+'/shot-repair-done.png'});
// Buy flow
await p.click('nav [data-preview="Buy"]');await p.waitForSelector('.retailhero');
ok(!(await p.innerText('#page')).includes('Out Of Stock Phone'),'zero stock hidden');
await p.click('[data-v3="catalog"]');await p.click('.modelcard:has-text("Sample Phone X 128GB")');await p.click('form[data-form="plAdd"] button');
await p.click('[data-v3="qty"][data-val="0:1"]').catch(()=>{});
ok((await p.innerText('.basketrow')).includes('1'),'serialized qty stays 1');
await p.click('[data-v3="checkout"]');
await p.fill('input[name=name]','Test Person');await p.fill('input[name=email]','test@example.test');await p.fill('input[name=phone]','01234 567890');await p.click('form[data-form="plBuyContact"] button');
ok((await p.innerText('#page')).includes('Collect in store')&&!(await p.innerText('#page')).match(/Klarna|Standard delivery|Instant/),'collect only, no online payment');
await p.check('input[name=terms]');await p.click('form[data-form="plBuySubmit"] button');await p.waitForSelector('text=ORD-TEST01');
const bp=posts.find(x=>x.type==='buy');
ok(bp&&bp.method==='store'&&bp.total===19900&&bp.items.length===1&&bp.items[0].id==='stock-11'&&bp.items[0].price===19900&&bp.items[0].qty===1,'buy payload '+JSON.stringify(bp));
// Accessories by device
await p.click('nav [data-preview="Accessories"]');await p.waitForSelector('.retailhero');await p.click('[data-v3="accDevice"]');await p.waitForSelector('[data-v3="accModel"]');await p.click('[data-v3="accModel"]');await p.waitForSelector('text=Compatible with');ok((await p.innerText('#page')).includes('Sample Case'),'accessory compat filter');
// Store + status
await p.click('[data-preview="Our store"]');ok((await p.innerText('#modal')).includes('1 Sample Street'),'store info from POS');await p.click('#modalDone');
await p.click('.headtools [data-preview="Check Status"]');await p.fill('#modal input[name=ref]','REP-TEST01');await p.fill('#modal input[name=email]','test@example.test');await p.click('#modal form button');await p.waitForSelector('#plStatusMsg:has-text("in progress")');ok(true,'status lookup');await p.click('#modalDone');
// Mobile shot
await p.setViewportSize({width:390,height:844});await p.goto('http://testweb.local/#/');await p.waitForSelector('#devices');await p.screenshot({path:__dirname+'/shot-mobile-home.png'});
ok(errors.length===0,'no console errors '+JSON.stringify(errors));
console.log('posts',posts.length);await b.close()})();
