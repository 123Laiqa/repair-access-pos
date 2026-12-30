// The combined Buy and Sell checkout. Injected only after the signed website and shop checks.
(() => {
 const methods = __EXCHANGE_METHODS__;
 const originalLookup = checkStatus;
 function prefillReference(){
   const returnRef = new URLSearchParams(location.hash.split('?')[1]).get('exchange');
   if (/^EX-[A-F0-9]{16}$/.test(returnRef||'')) {
     S.form.reference=returnRef;
     const field=document.getElementById('reference');
     if(field)field.value=returnRef;
   }
 }
 prefillReference();
 window.addEventListener('hashchange',prefillReference);
 checkStatus = async function(){
   const ref=(S.form.reference||'').trim().toUpperCase();
   if(!ref.startsWith('EX-')) return originalLookup();
   invalidateLookup();
   const revision=lookupRevision;
   const email=(S.form.statusEmail||'').trim();
   document.getElementById('lookup-result')?.setAttribute('data-exchange-review','');
   const lookup=async pay=>{
     showLookupMessage('Checking exchange…');
     try{
       const result=await submitShopRequest({action:pay?'exchange_pay':'exchange_status',ref,email});
       if(revision!==lookupRevision)return;
       if(pay&&result.payUrl){
         const target=new URL(result.payUrl);
         if(target.origin!=='https://checkout.stripe.com'||target.username||target.password)throw Error('Unverified checkout address.');
         return location.assign(target.href);
       }
       const messages={pending_inspection:'Reserved. Bring your old device to the shop to be checked.',payment_verified:'Paid. Collect your order from the shop.',
         checkout_starting:'Payment was interrupted. Try again to carry on.',checkout_open:'Payment not finished',
         payment_due:'Your old device is checked',payout_due:'Your old device is checked. The shop pays you '+pounds(-result.net_pence)+'.',
         even_ready:'Your old device is checked. Even swap, nothing to pay.',settled:'All done',cancelled:'Cancelled',
         checkout_expired:'The payment page expired. Contact the shop.'};
       const changed=result.trade_pence!==result.quoted_pence?' · The agreed price of your old device is now '+pounds(result.trade_pence)+' (it was '+pounds(result.quoted_pence)+').':'';
       showLookupMessage(ref+' · '+(messages[result.status]||result.status)+changed);
       if(result.net_pence>0&&['payment_due','checkout_open','checkout_starting'].includes(result.status)){
         const box=document.getElementById('lookup-result');
         if(result.choice==='pay_at_store') box.append(' · Pay '+pounds(result.net_pence)+' at the counter.');
         else if(result.canPay===true) {
           const payment=document.createElement('button');
           payment.type='button';payment.className='btn full';
           payment.textContent='Pay '+pounds(result.net_pence)+' with Stripe';
           payment.addEventListener('click',()=>lookup(true),{once:true});
           box.append(payment);
         }
       }
     }catch(e){if(revision===lookupRevision)showLookupMessage(e.message)}
   };
   return lookup(false);
 };
 const plainBasket = basket, plainSell = sellOptions, plainAction = action, plainRender = render, plainRoute = route;
 const plainCheckout = buyCheckout, plainCreate = createRecord;
 const STORE = 'ra-buy-sell';
 let trade, receipt, pending, uncertain, selectedBranch, picked, restored, contact = {}, bank = {};
 const pounds = p => money(p / 100);
 const frame = body => `<div class="pagebg" data-exchange-review><div class="wrap wizard stack">${body}</div></div>`;
 const line = (name, amount) => `<div class="listline"><span>${name}</span><b>${amount}</b></div>`;
 const command = (label, name, value='', kind='outline') => btn(label,'exchange-'+name,kind,'data-value="'+esc(String(value))+'"');
 const label = t => [t.name,t.storage,t.memory,t.colour,t.condition].filter(Boolean).map(esc).join(' · ');
 const buying = () => S.cart.find(x=>find(x.id)?.channel==='buy');
 const makeTrade = (p,model) => ({...p,name:p.raw.name,storage:p.raw.storage,colour:p.raw.colour,model});
 // Each side is offered only when this shop has prices for it.
 const canSell = () => navTabs.includes('sell') && storeList.some((b,i)=>acceptsTrade(i)) && products.some(p=>p.channel==='sell'&&p.price>0&&p.offerVersion);
 const canBuy = () => navTabs.includes('buy') && products.some(p=>p.channel==='buy'&&p.price>0);

 // Both sides survive a refresh in this tab: product numbers and quantities only, never contact or bank details.
 function save() {
   try {
     if (!S.cart.length && !trade && !receipt) return sessionStorage.removeItem(STORE);
     sessionStorage.setItem(STORE,JSON.stringify({cart:S.cart.map(({id,qty,options,price})=>({id,qty,options,price})),
       trade:trade?{id:trade.id,model:trade.model,price:trade.price}:null,branch:storeList[selectedBranch]?.id,receipt:receipt||null}));
   } catch {}
 }
 function restore() {
   restored = true;
   let old;
   try { old=JSON.parse(sessionStorage.getItem(STORE)); } catch {}
   if (!old || typeof old!=='object' || S.cart.length) return;
   let changed=false;
   for (const x of Array.isArray(old.cart)?old.cart.slice(0,30):[]) {
     const p=find(x.id), qty=Math.min(5,Number(x.qty)||0), before=S.cart.reduce((n,i)=>n+i.qty,0);
     if (!p || p.id!==x.id || !['buy','accessories'].includes(p.channel) || !(p.price>0)) {changed=true;continue}
     for (let i=0;i<qty && hasBasketStock(p.id);i++) addItem(p,p.price,String(x.options||''));
     if (p.price!==x.price || S.cart.reduce((n,i)=>n+i.qty,0)-before<qty) changed=true;
   }
   const p=old.trade&&find(old.trade.id);
   if (p && p.id===old.trade.id && p.channel==='sell' && p.price>0) {
     trade=makeTrade(p,find(old.trade.model)?.id===old.trade.model?old.trade.model:p.id);
     if (p.price!==old.trade.price) changed=true;
   } else if (old.trade) changed=true;
   const branch=storeList.findIndex(b=>b.id===old.branch);
   if (branch>=0) selectedBranch=branch;
   if (old.receipt && /^EX-[A-F0-9]{16}$/.test(old.receipt.ref) && !S.cart.length && !trade) receipt=old.receipt;
   if (changed) toast('Your basket now shows today’s prices and stock.');
 }
 route = function() {
   if (catalogueLoaded && !restored) restore();
   return plainRoute();
 };

 // The other side of the deal stays in sight on every page until it is finished or removed.
 function reminder() {
   const item=buying(), device=item&&find(item.id), selling=S.section==='sell'||S.flow==='sell'&&S.view==='wizard';
   if (pending || !['home','catalogue','detail','wizard','accessory-devices','confirmation'].includes(S.view) || S.section==='repair') return '';
   const bar=(text,buttons)=>`<div class="wrap" data-exchange-strip style="padding:14px 0 0"><div class="card soft row between" style="flex-wrap:wrap;padding:14px 18px"><p style="flex:1 1 260px;min-width:0;color:inherit">${text}</p><div class="row" style="flex-wrap:wrap;gap:8px">${buttons}</div></div></div>`;
   if (S.view==='confirmation') return item&&!trade?bar(`<b>Still in your basket:</b> ${device.name}`,command('Go to basket','open','','')):'';
   if (item && trade) return bar(`<b>Buying</b> ${device.name}<br><b>Selling</b> ${label(trade)}`,command('Go to checkout','open','',''));
   if (trade) return bar(`<b>You are selling</b> ${label(trade)}<br>Choose a device to buy and we take ${money(trade.price)} off.`,command('Sell only','sellonly')+command('Remove','clear'));
   if (item && selling) return bar(`<b>You are buying</b> ${device.name} · ${money(item.price)}<br>Choose your old device and we take its value off.`,command('Back to basket','open'));
   return '';
 }
 render = function() {
   plainRender();
   const strip=reminder();
   if (strip) $('#main')?.insertAdjacentHTML('afterbegin',brand(strip));
   save();
 };

 sellOptions = function() {
   const html=plainSell(), offer=selectedSellOffer(), next=/<button type="button" class="btn full" data-action="next" >Continue<\/button>/;
   if (!offer || !offer.price || !next.test(html)) return html;
   const item=buying(), only=(kind,text)=>`<button type="button" class="btn full ${kind}" data-action="next">${text}</button>`;
   if (trade) return html.replace(next,command('Use this device','apply','','full'));
   if (item) return html.replace(next,`<p><b>You are buying ${find(item.id).name}.</b> We take ${money(offer.price)} off and you check out once.</p>`
     +command(`Take ${money(offer.price)} off my purchase`,'apply','','full')+only('outline','Sell only, keep my basket for later'));
   if (!canBuy()) return html;
   return html.replace(next,only('','Sell only'))+`<div class="card soft stack"><h3>Buy a device too?</h3><p>We take ${money(offer.price)} off the price, in one checkout.</p>${command('Sell this and choose a device to buy','apply','','outline full')}</div>`;
 };

 function totals() {
   let purchase_pence=0, accessories_pence=0;
   for (const x of S.cart) {
     const amount = Math.round(x.price*100)*x.qty;
     if (find(x.id).channel==='buy') purchase_pence+=amount;
     else accessories_pence+=amount;
   }
   const trade_pence=Math.round(trade.price*100);
   return {purchase_pence,accessories_pence,trade_pence,net_pence:purchase_pence+accessories_pence-trade_pence};
 }
 function fits(p) {
   return p.compatibleDevices?.some(d=>S.cart.some(x=>find(x.id)?.channel==='buy' && find(x.id).modelId===d.id));
 }
 const summary = d => `<section class="card stack" data-exchange-balance="${d.net_pence>0?'pay':d.net_pence<0?'receive':'even'}">
   ${line('You are buying',pounds(d.purchase_pence))}
   ${d.accessories_pence?line('Accessories',pounds(d.accessories_pence)):''}
   ${line('Your old device','−'+pounds(d.trade_pence))}
   <div class="divider"></div>
   <h2>${d.net_pence>0?'You pay the difference · '+pounds(d.net_pence):d.net_pence<0?'We owe you · '+pounds(-d.net_pence):'Even swap · nothing to pay'}</h2>
   <p>Nothing to pay today. This is an estimate until we check your old device.</p></section>`;
 const steps = branch => `<section class="card soft stack"><h3>What happens next</h3><ol style="margin:0;padding-left:20px;display:grid;gap:8px">
   <li>You reserve now. No money moves today.</li>
   <li>Bring your old device and photo ID to ${esc(branch||'the shop')}. We check the device before anyone pays.</li>
   <li>If it is not as described, its price can change. We agree the new price with you first, and you can say no.</li></ol></section>`;
 function showReceipt(r) {
   return frame(`<section class="card stack"><div class="eyebrow">Reserved</div><h1 style="font-size:clamp(24px,5vw,36px);overflow-wrap:anywhere">${esc(r.ref)}</h1>
     <p>Keep this reference. Pending inspection at ${esc(r.branch)}.</p>
     ${r.items.map(x=>line('Buying · '+x.qty+' × '+esc(x.name),pounds(x.qty*x.unit_pence))).join('')}
     ${line('Selling · '+label(r.trade),'−'+pounds(r.trade_pence))}
     ${r.choice?line(r.direction==='pay'?'You chose to pay by':'You chose to be paid by',esc(methods[r.direction]?.[r.choice]||(r.choice==='pay_at_store'?'Pay at store':r.choice))):''}
     <a class="btn" href="#/status?exchange=${esc(r.ref)}">Check this order</a>
     </section>${summary(r)}${steps(r.branch)}<div class="row" style="flex-wrap:wrap">${command('Print','print')}${command('Done','done')}</div>`);
 }
 const about = {pay_at_store:'Pay at the counter once we have checked your old device.',card:'Pay by card on a secure page once we have checked your old device.',
   apple_pay:'Pay on a secure page once we have checked your old device.',google_pay:'Pay on a secure page once we have checked your old device.',klarna:'Pay with Klarna once we have checked your old device.',
   cash:'Collect it at the counter once we have checked your old device.',bank:'We send it to your bank account once we have checked your old device.',credit:'Kept on your account at this shop to spend later.'};
 function checkoutForm(balance) {
   let options=Object.entries(balance>0?methods.pay:methods.receive).filter(([k])=>balance<=0||balance>=30||k==='pay_at_store');
   if (balance>0&&balance<30&&!options.length&&methods.counterForPennies) options=[['pay_at_store','Pay at store']];
   if (balance && !options.length) return '<p>No payment method is available. Please contact the shop.</p>';
   if (!options.some(([k])=>k===picked)) picked=options.length===1?options[0][0]:'';
   return `<form id="exchange-order" class="card stack" autocomplete="on">
     ${balance?`<fieldset class="stack sell-conditions"><legend><h2>${balance>0?'How do you want to pay the '+pounds(balance)+'?':'How do you want us to pay you '+pounds(-balance)+'?'}</h2></legend>
       ${options.map(([k,v])=>`<label class="choice ${k===picked?'active':''}"><input type="radio" name="choice" value="${k}" required ${k===picked?'checked':''}><span class="txt"><strong>${esc(v)}</strong><small>${about[k]||''}</small></span></label>`).join('')}
       </fieldset>${balance<0&&methods.bankDetails?bankBox():''}`:''}
     <h2>Your details</h2>
     ${[['name','Full name','text','name'],['email','Email','email','email'],['phone','Phone','tel','tel']].map(([k,l,t,a])=>
       `<label class="field">${l}<input required name="${k}" type="${t}" autocomplete="${a}" value="${esc(contact[k]||'')}"></label>`).join('')}
     <label class="check"><input type="checkbox" required name="ownership">I own the device I am selling and have the right to sell it.</label>
     <label class="check"><input type="checkbox" required name="terms"><span>I accept the ${policyLink('terms','terms')} and ${policyLink('privacy','privacy policy')}, and that my old device is checked before the price is final.</span></label>
     <button class="btn full" type="submit">Reserve both, pay nothing today</button></form>`;
 }
 function bankBox() {
   const off=picked==='bank'?'':'disabled';
   return `<fieldset id="exchange-bank" class="paymentpanel stack" style="border:0;margin:0;min-width:0" ${off} ${off&&'hidden'}><b>Your bank details</b>
     <label class="field">Name on account<input required name="bank_name" maxlength="80" autocomplete="off" value="${esc(bank.name||'')}"></label>
     <div class="formgrid twocol"><label class="field">Sort code<input required name="bank_sort" inputmode="numeric" maxlength="8" pattern="[0-9]{2}[ \\-]?[0-9]{2}[ \\-]?[0-9]{2}" title="6 numbers, for example 00-00-00" placeholder="00-00-00" autocomplete="off" value="${esc(bank.sort||'')}"></label>
     <label class="field">Account number<input required name="bank_account" inputmode="numeric" maxlength="8" pattern="[0-9]{8}" title="8 numbers" placeholder="00000000" autocomplete="off" value="${esc(bank.account||'')}"></label></div>
     <small>We use these only to pay you. They are kept locked, shown only to the staff who pay you, and deleted once you are paid.</small></fieldset>`;
 }
 basket = function() {
   if (pending) return frame('<div class="card stack"><h2>Reserving your order</h2><p id="exchange-state">'+(uncertain?'No confirmation yet. '+command('Try again','retry'):'Please wait for your reference.')+'</p></div>');
   if (receipt && !S.cart.length && !trade) return showReceipt(receipt);
   if (!trade) {
     const html=plainBasket();
     if (!buying() || !canSell()) return html;
     // One clear offer near the top, in place of the page's own trade-in card.
     return html.replace(/<div class="card soft stack"><h2>(?:Sell your old device too\.|Trade in\. Pay less\.)<\/h2>.*?<\/div>/s,'')
       .replace('<div class="sectionhead"><h2>Your shopping basket</h2>',`<div class="card soft row between" style="flex-wrap:wrap;margin-bottom:18px"><div style="flex:1 1 240px"><h3>Sell your old device too?</h3><p>We take its value off this basket. You check out once.</p></div>${command('Sell my old device','pick','','')}</div><div class="sectionhead"><h2>Your shopping basket</h2>`);
   }
   const d=totals();
   const branches=storeList.map((b,i)=>({b,i})).filter(({i})=>acceptsTrade(i)&&pickupAllowed(i));
   if (!branches.some(({i})=>i===selectedBranch)) selectedBranch=branches[0]?.i;
   const extra=accessoryProducts.filter(p=>fits(p)&&p.price>0&&collectOk([p])&&hasBasketStock(p.id)
     &&productBranchStock(p,selectedBranch)>S.cart.filter(x=>x.id===p.id).reduce((n,x)=>n+x.qty,0)).slice(0,6);
   const mismatch=cartProducts().some(p=>p.channel==='accessories'&&!fits(p));
   return frame(`<h1 style="font-size:clamp(28px,5vw,44px)">${d.purchase_pence?'Buy and sell in one checkout':'Your exchange'}</h1>
     <section class="card stack"><h2>You are buying</h2>
     ${S.cart.map((x,i)=>{const p=find(x.id);return `<div class="stack">${line(x.qty+' × '+p.name+(p.storage?' · '+p.storage:''),pounds(Math.round(x.price*100)*x.qty))}
       <div class="row" style="gap:8px;flex-wrap:wrap">${p.serialized?'':command('−','minus',i)+command('+','plus',i)}${command('Remove','remove',i)}</div></div>`}).join('')}
     ${d.purchase_pence?'':'<p>Choose the device you want to buy. We take the value of your old one off.</p>'}
     <div class="row" style="gap:8px;flex-wrap:wrap">${command(d.purchase_pence?'Add another device':'Choose a device to buy','shop','',d.purchase_pence?'outline':'')}${d.purchase_pence||S.cart.length?'':command('Sell only','sellonly')}</div></section>
     <section class="card stack"><h2>You are selling</h2>${line(label(trade),'−'+pounds(d.trade_pence))}
     <div class="row" style="gap:8px;flex-wrap:wrap">${command('Change device','pick')}${command('Remove','clear')}</div></section>
     ${branches.length>1?`<label class="field">Shop to visit<select id="exchange-branch">
        ${branches.map(({b,i})=>`<option value="${i}" ${selectedBranch===i?'selected':''}>${esc(b.name)}</option>`).join('')}</select></label>`:''}
     ${d.purchase_pence?summary(d):''}
     ${extra.length?`<section class="card stack"><h2>Fits your purchase</h2>${extra.map(p=>line(p.name+' · '+money(p.price),command('Add','extra',p.id))).join('')}</section>`:''}
     ${mismatch&&d.purchase_pence?'<p>Remove the accessories that do not fit the device you are buying.</p>':!d.purchase_pence?'':!branches.length?'<p>No shop has everything in this basket ready to collect. Change your basket or contact us.</p>':steps(storeList[selectedBranch].name)+checkoutForm(d.net_pence)}`);
 };
 buyCheckout = function(){return trade||pending?basket():plainCheckout()};
 createRecord = function(type){
   if ((trade||pending) && ['buy','sell'].includes(type)) return go('#/basket');
   return plainCreate(type);
 };
 action = function(a,v,el) {
   if (pending && a!=='exchange-retry') return;
   if (trade && a==='next' && S.flow==='sell' && S.step===2) return go('#/basket');
   if (!a.startsWith('exchange-')) return plainAction(a,v,el);
   switch(a.slice(9)) {
     case 'open': return go('#/basket');
     case 'pick': return go('#/sell/booking/1');
     case 'apply': {
       const t=selectedSellOffer();
       if(!t) return;
       receipt=null;
       trade=makeTrade(t,S.model);
       return go(S.cart.length?'#/basket':'#/buy/catalogue');
     }
     case 'sellonly': {
       // Carry the chosen device and condition into the normal sale, so nothing is asked twice.
       if(!trade) return;
       const t=trade;
       trade=null;
       S.flow='sell';S.section='sell';S.model=t.model;S.sellVariant=S.sellOffer=t.id;
       return go('#/sell/booking/3');
     }
     case 'shop': return go('#/buy/catalogue');
     case 'clear': trade=null; if(S.view==='basket') return go('#/basket'); break;
     case 'extra': addItem(find(v),find(v).price); break;
     case 'minus': if(--S.cart[v].qty>0) break;
     case 'remove': S.cart.splice(Number(v),1); break;
     case 'plus': if(S.cart[v].qty<5&&hasBasketStock(S.cart[v].id)) S.cart[v].qty++; break;
     case 'print': return window.print();
     case 'done': receipt=null; save(); return go('#/buy');
     case 'retry': return send();
   }
   rerender();
 };
 document.addEventListener('change',e=>{
   if(e.target.id==='exchange-branch'){selectedBranch=Number(e.target.value);rerender()}
   if(e.target.form?.id==='exchange-order'&&e.target.name==='choice'){
     picked=e.target.value;
     for(const x of e.target.form.querySelectorAll('.choice')) x.classList.toggle('active',x.contains(e.target));
     const box=document.getElementById('exchange-bank');
     if(box) box.hidden=box.disabled=picked!=='bank';
     if(box?.disabled){bank={};box.querySelectorAll('input').forEach(x=>x.value='')}
   }
 });
 document.addEventListener('input',e=>{
   if(e.target.form?.id!=='exchange-order') return;
   if(['name','phone','email'].includes(e.target.name)) contact[e.target.name]=e.target.value;
   if(e.target.name.startsWith('bank_')) bank[e.target.name.slice(5)]=e.target.value;
 });
 document.addEventListener('submit',e=>{
   if(e.target.id!=='exchange-order') return;
   e.preventDefault();
   if(pending||!trade) return;
   const form=new FormData(e.target), lines=new Map();
   for(const x of S.cart) lines.set(x.id,{id:x.id,qty:(lines.get(x.id)?.qty||0)+x.qty,price:Math.round(x.price*100)});
   pending={type:'exchange',method:'store',branch:storeList[selectedBranch].id,
     name:form.get('name'),email:form.get('email'),phone:form.get('phone'),ownership:form.has('ownership'),terms:form.has('terms'),
     model:trade.id,condition_id:trade.conditionId,offer_version:trade.offerVersion,
     items:[...lines.values()],net_pence:totals().net_pence,choice:form.get('choice')};
   if(form.has('bank_sort')) pending.bank={name:form.get('bank_name'),sort:form.get('bank_sort'),account:form.get('bank_account')};
   send();
 });
 async function send(){
   if(submitting) return;
   submitting=true;
   uncertain=false;
   rerender();
   try {
     // Keep only an opaque retry key and the basket digest across a reload, never contact details. Bank details are not even in the digest.
     const {bank:unused,...order}=pending;
     const bytes=await crypto.subtle.digest('SHA-256',new TextEncoder().encode(JSON.stringify(order)));
     const slot='exchange-'+Array.from(new Uint8Array(bytes),b=>b.toString(16).padStart(2,'0')).join('');
     let key;
     try {
       key=sessionStorage.getItem(slot)||crypto.randomUUID();
       sessionStorage.setItem(slot,key);
     } catch {
       throw Object.assign(Error('Enable session storage to save a safe retry reference.'),{exchangeRejected:true});
     }
     const r=await submitShopRequest({...pending,key});
     if(!r.ref||r.net_pence!==pending.net_pence||r.type!=='exchange') throw Error('Missing exchange reference.');
     try{sessionStorage.removeItem(slot)}catch{}
     receipt=r;
     pending=trade=null;
     contact={};
     bank={};
     picked='';
     S.cart=[];
     go('#/basket');
   } catch(error) {
     if(error.exchangeRejected){pending=null;rerender();toast(error.message)}
     else {
       uncertain=true;
       const status=document.getElementById('exchange-state');
       if(status) status.innerHTML='No confirmation yet. Try again and we will find your reference. '+command('Try again','retry');
     }
   } finally {submitting=false}
 }
})();
