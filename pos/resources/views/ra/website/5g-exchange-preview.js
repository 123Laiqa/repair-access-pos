// ra 5G exchange estimate only; injected after exact signed shop/branch check.
(() => {
 'use strict';
 const host='testweb.5gconnect.co.uk', branch=23;
 if(location.host!==host) return;
 const plain={basket,sellOptions,wizard,buyCheckout,createRecord,action};
 let trade=null, checked=null, requested=null, generation=0, expiry=null, inflight=null;
 // Store only the fact that a preview was active, never prices, cart, trade or personal data.
 const resetKey='ra-5g-estimate-in-progress';
 let resetOpen=false;
 try{resetOpen=sessionStorage.getItem(resetKey)==='1'}catch{}
 function activeMarker(){resetOpen=false;try{sessionStorage.setItem(resetKey,'1')}catch{}}
 function clearMarker(){resetOpen=false;try{sessionStorage.removeItem(resetKey)}catch{}}
 const age=60000;
 const pence=value=>{
   if(typeof value!=='number'||!Number.isFinite(value)||value<=0)return null;
   const n=Math.round(value*100);
   return Number.isSafeInteger(n)&&Math.abs(n-value*100)<0.00001?n:null;
 };
 const moneyP=n=>new Intl.NumberFormat('en-GB',{style:'currency',currency:'GBP'}).format(n/100);
 const enabled=p=>p&&![p.active,p.enabled,p.publish_website,p.categoryEnabled].some(x=>x===false||x===0||x==='0');
 const stock=p=>Number.isSafeInteger(p?.branchStock?.[branch])?p.branchStock[branch]:0;
 const validTrade=p=>enabled(p)&&p.channel==='sell'&&Number.isInteger(Number(p.modelId))&&Number(p.modelId)>0
   &&Number.isInteger(Number(p.conditionId))&&Number(p.conditionId)>0&&p.condition&&typeof p.offerVersion==='string'&&p.offerVersion.length>0
   &&pence(p.price)!==null;
 const inScope=()=>SHOP.mainId===branch&&storeList.some(b=>b.id===branch)&&!SHOP.tradeDisabled.map(Number).includes(branch)
   &&navTabs.includes('buy')&&navTabs.includes('sell');
 const identity=p=>[p.id,Number(p.modelId),Number(p.conditionId),p.offerVersion,pence(p.price)];
 const line=(name,amount)=>'<div class="listline"><span>'+esc(name)+'</span><b>'+esc(amount)+'</b></div>';
 const command=(label,action,value='')=>btn(label,'estimate-'+action,'outline','data-value="'+esc(String(value))+'"');
 const frame=body=>'<div class="pagebg" data-5g-exchange-preview><div class="wrap wizard stack">'+body+'</div></div>';
 const currentKey=()=>JSON.stringify([trade?.identity,S.cart.map(x=>[x.id,x.qty,x.price,x.offer,x.parent])]);
 const validBasketDevice=()=>S.cart.some(x=>!x.offer&&find(x.id)?.channel==='buy');
 const compatible=(p,devices)=>Array.isArray(p.compatibleDevices)&&p.compatibleDevices.some(d=>devices.some(b=>Number(b.modelId)>0&&Number(b.modelId)===Number(d.id)));
 const safeAccessory=(p,devices)=>enabled(p)&&p.channel==='accessories'&&pence(p.price)!==null&&stock(p)>0
   &&!/^TEST\b/i.test(String(p.name))&&compatible(p,devices);
 const issue=message=>({message});
 function reviewCatalogue(data,selected,cart){
   const shop=data?.shop, rows=data?.items;
   if(Number(shop?.mainBranchId)!==branch||!Array.isArray(shop?.branches)||!shop.branches.some(b=>Number(b.id)===branch)
      ||!Array.isArray(rows)||!Array.isArray(shop?.tradeDisabled)||shop.tradeDisabled.map(Number).includes(branch))
      return issue('This branch cannot currently provide a combined estimate.');
   const byId=new Map();
   for(const x of rows){if(byId.has(x.id))return issue('Catalogue items could not be verified. Please refresh.');byId.set(x.id,x)}
   const valuation=byId.get(selected.identity[0]);
   if(!validTrade(valuation)||JSON.stringify(identity(valuation))!==JSON.stringify(selected.identity))
     return issue('This trade-in estimate changed or is no longer available. Choose the device and condition again.');
   const quantities=new Map(), devices=[], lines=[];
   let gross=0, accessories=0, purchase=0;
   for(const item of cart){
     const product=byId.get(item.id), n=pence(product?.price);
     if(item.offer||item.parent)return issue('Remove promotional bundles to review a standard-price estimate.');
     if(!enabled(product)||!['buy','accessories'].includes(product.channel)||n===null||pence(item.price)!==n
        ||!Number.isInteger(item.qty)||item.qty<1)
       return issue('A basket item or price changed. Remove it and select the current product again.');
     if(shop.channels?.[product.channel]?.collection!==true)
       return issue('This item is no longer available for collection at the branch.');
     const qty=(quantities.get(item.id)||0)+item.qty;
     if(qty>Math.min(5,stock(product))||(product.serialized&&qty>1))return issue('A basket item is no longer available in the requested quantity. Update the basket.');
     quantities.set(item.id,qty);
     if(product.channel==='buy'){devices.push(product);purchase+=n*item.qty}
     else accessories+=n*item.qty;
     gross+=n*item.qty;
     lines.push({name:product.name,qty:item.qty,total:n*item.qty,product});
   }
   if(!purchase)return issue('Choose a device to calculate a combined estimate.');
   if(lines.some(x=>x.product.channel==='accessories'&&!safeAccessory(x.product,devices)))
     return issue('Remove accessories without a verified compatibility match to your selected device.');
   const tradeP=pence(valuation.price);
   if(!Number.isSafeInteger(gross)||!Number.isSafeInteger(gross-tradeP))return issue('The basket amount could not be verified.');
   const extras=rows.filter(p=>safeAccessory(p,devices)&&shop.channels?.accessories?.collection===true
      &&stock(p)>Math.min(5,quantities.get(p.id)||0)&&(!p.serialized||!quantities.has(p.id))&&(quantities.get(p.id)||0)<5).slice(0,8);
   return {purchase,accessories,gross,tradeP,net:gross-tradeP,lines,extras,valuation};
 }
 function invalidate(){generation++;requested=null;checked=null;clearTimeout(expiry);inflight?.abort();inflight=null}
 async function refresh(){
   if(!trade)return;
   const key=currentKey(), serial=++generation;
   requested=key;checked=null;inflight?.abort();
   const controller=new AbortController();inflight=controller;const timeout=setTimeout(()=>controller.abort(),12000);
   if(S.view==='basket'||S.view==='checkout')rerender();
   try{
     const res=await fetch('/shop-catalogue.php',{method:'GET',cache:'no-store',credentials:'same-origin',signal:controller.signal});
     if(!res.ok)throw Error('Catalogue unavailable');
     const result=reviewCatalogue(await res.json(),trade,S.cart);
     if(serial!==generation||key!==currentKey())return;
     checked={key,result,until:Date.now()+age};
   }catch{
     if(serial!==generation||key!==currentKey())return;
     checked={key,result:issue('Current prices could not be checked. Refresh the estimate.'),until:Date.now()+age};
   }finally{clearTimeout(timeout);if(inflight===controller)inflight=null}
   if(S.view==='basket'||S.view==='checkout')rerender();
   clearTimeout(expiry);
   expiry=setTimeout(()=>{if(serial===generation&&(S.view==='basket'||S.view==='checkout'))rerender()},age+10);
 }
 function ensureChecked(){
   const key=currentKey();
   if(validBasketDevice()&&requested!==key){requested=key;setTimeout(()=>{if(trade&&currentKey()===key)void refresh()},0)}
 }
 const chooseLabel=()=>validBasketDevice()?'Change trade-in':'Choose a trade-in';
 function resetNotice(){
   return frame('<h1>Your previous estimate was cleared</h1><p>A full page reload clears the combined estimate and its selected items. No order, reservation, payment or payout was made. Start a new estimate or explicitly choose separate shopping.</p>'+
      (inScope()?command('Start a new estimate','pick'):'')+' '+command('Continue with separate shopping','clear'));
 }
 basket=function(){
   if(resetOpen&&!trade)return resetNotice();
   if(!inScope())return trade?frame('<h1>Combined estimate unavailable</h1><p>This branch or service is unavailable.</p>'+command('Remove trade-in and shop separately','clear')):plain.basket();
   if(!trade){
     const html=plain.basket();
     if(!validBasketDevice()||!products.some(validTrade))return html;
     return html.replace('<h2>Your shopping basket</h2>','<h2>Your shopping basket</h2><section class="card stack" data-5g-estimate-entry><h3>Estimate this purchase with a trade-in</h3><p>Compare the difference without placing an order.</p>'+command('Add a trade-in estimate','pick')+'</section>');
   }
   ensureChecked();
   const result=checked?.key===currentKey()&&checked.until>Date.now()?checked.result:null;
   const waiting=requested===currentKey()&&!checked;
   const status=!validBasketDevice()?'Choose a device to calculate a combined estimate.':waiting?'Checking current prices and availability…':
     result?.message||(!result?'Refresh the estimate to check current availability.':'');
   const amounts=result&&!result.message?'<section class="card stack" data-5g-estimate-values>'+line('Devices',moneyP(result.purchase))+
     line('Compatible accessories',moneyP(result.accessories))+line('Purchase total',moneyP(result.gross))+line('Estimated trade-in credit','−'+moneyP(result.tradeP))+
     '<h2>'+(result.net>0?'Estimated amount you would pay':result.net<0?'Estimated amount the shop would owe':'Even exchange')+' · '+esc(moneyP(Math.abs(result.net)))+'</h2></section>':'';
   const extras=result&&!result.message&&result.extras.length?'<section class="card stack"><h2>Fits your selected device</h2>'+
     result.extras.map(p=>'<div class="listline"><span>'+esc(p.name)+' · '+esc(moneyP(pence(p.price)))+'</span>'+command('Add compatible accessory','extra',p.id)+'</div>').join('')+'</section>':'';
   return frame('<h1>Combined basket estimate</h1><p>Review only. Prices and trade-in value are subject to availability and in-store inspection. No order, reservation, payment or payout is made. Your selections stay in this open page while browsing. A full page reload clears the estimate.</p>'+
     '<section class="card stack"><h2>What you are buying</h2>'+S.cart.map((x,i)=>'<div class="stack">'+line((x.qty||0)+' × '+(find(x.id)?.raw?.name||'Unavailable item'),result&&!result.message&&result.lines[i]?moneyP(result.lines[i].total):'Price not checked')+
       '<div>'+command('Remove','remove',i)+' '+command('Decrease quantity','minus',i)+' '+command('Increase quantity','plus',i)+'</div></div>').join('')+
     command('Choose another device','shop')+'</section><section class="card stack"><h2>What you are trading in</h2><p>'+esc(trade.label)+'</p>'+
     command(chooseLabel(),'pick')+' '+command('Remove trade-in and shop separately','clear')+'</section>'+
     (status?'<p role="status">'+esc(status)+'</p>':'')+amounts+extras+command('Refresh estimate','refresh'));
 };
 sellOptions=function(){
   let html=plain.sellOptions();
   if(!inScope())return html;
   const offer=selectedSellOffer();
   if(trade||resetOpen)html=html.replace('>Continue</button>','>Return to estimate</button>');
   else if(validTrade(offer))html=html.replace('>Continue</button>','>Sell separately</button>');
   if(!validTrade(offer))return html;
   return html+'<div class="card stack"><h3>Estimate a combined trade-in</h3><p>Review the difference without placing an order.</p>'+command(validBasketDevice()?'Apply trade-in estimate to basket':'Trade in and browse devices','apply')+'</div>';
 };
 wizard=function(){return (trade||resetOpen)&&S.flow==='sell'&&S.step>2?basket():plain.wizard()};
 buyCheckout=function(){return trade||resetOpen?basket():plain.buyCheckout()};
 createRecord=function(type){if((trade||resetOpen)&&['buy','sell','exchange'].includes(type))return go('#/basket');return plain.createRecord(type)};
 // Browser back/forward cache can restore the original document rather than reload it.
 // Retain its in-memory selection, but force a new catalogue check before displaying an estimate.
 window.addEventListener('pageshow',event=>{
   if(event.persisted&&trade){invalidate();if(S.view==='basket'||S.view==='checkout')rerender()}
 });
 document.addEventListener('visibilitychange',()=>{
   if(document.visibilityState==='visible'&&trade&&(S.view==='basket'||S.view==='checkout'))rerender()
 });
 action=function(a,v,el){
   if((trade||resetOpen)&&((S.flow==='sell'&&S.step>=2&&a==='next')||['checkout-start','submitbuy','submitsell'].includes(a)))return go('#/basket');
   if(!a.startsWith('estimate-'))return plain.action(a,v,el);
   if(a==='estimate-clear'){invalidate();trade=null;clearMarker();return go('#/basket')}
   if(!inScope())return;
   switch(a.slice(9)){
     case 'pick':return go('#/sell/booking/1');
     case 'apply':{
       const p=selectedSellOffer();if(!validTrade(p))return;
       invalidate();trade={identity:identity(p),label:[p.raw.name,p.raw.storage,p.memory,p.raw.colour,p.condition].filter(Boolean).join(' · ')};activeMarker();
       return go(validBasketDevice()?'#/basket':'#/buy/catalogue');
     }
     case 'shop':return go('#/buy/catalogue');
     case 'refresh':return void refresh();
     case 'extra':{
       const fresh=checked?.key===currentKey()&&checked.until>Date.now()?checked.result?.extras?.find(p=>p.id===v):null;
       const p=find(v);if(fresh&&p&&pence(p.price)===pence(fresh.price))addItem(p,p.price);
       break;
     }
     case 'remove':if(S.cart[Number(v)]){const key=S.cart[Number(v)].key;S.cart=S.cart.filter((x,i)=>i!==Number(v)&&x.parent!==key)}break;
     case 'minus':if(S.cart[Number(v)]?.qty>1)S.cart[Number(v)].qty--;break;
     case 'plus':{const item=S.cart[Number(v)];if(item&&!item.offer&&hasBasketStock(item.id)&&item.qty<5)item.qty++;break}
     default:return;
   }
   invalidate();rerender();
 };
})();
