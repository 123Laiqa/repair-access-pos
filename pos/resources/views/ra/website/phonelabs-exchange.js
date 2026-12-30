// Injected only after the signed pilot and tenant checks.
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
       const messages={pending_inspection:'Waiting for inspection',payment_verified:'Payment verified. Ready for staff handover.',
         checkout_starting:'Checkout interrupted. Retry to resume.',checkout_open:'Checkout pending',
         payment_due:'Inspection passed',payout_due:'Inspection passed. Staff must confirm the payout.',
         even_ready:'Even exchange. Ready for handover.',settled:'Exchange completed',cancelled:'Cancelled',
         checkout_expired:'Checkout expired. Contact the shop.'};
       showLookupMessage(ref+' · '+(messages[result.status]||result.status));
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
 const plainBasket = basket, plainSell = sellOptions, plainAction = action;
 const plainCheckout = buyCheckout, plainCreate = createRecord;
 let trade, receipt, pending, uncertain, selectedBranch, contact = {};
 const pounds = p => money(p / 100);
 const frame = body => `<div class="pagebg" data-exchange-review><div class="wrap wizard stack">${body}</div></div>`;
 const line = (name, amount) => `<div class="listline"><span>${name}</span><b>${amount}</b></div>`;
 const command = (label, name, value='') => btn(label,'exchange-'+name,'outline','data-value="'+esc(String(value))+'"');
 const summary = d => `<section class="card stack">
   ${line('Devices',pounds(d.purchase_pence))}
   ${line('Accessories',pounds(d.accessories_pence))}
   ${line('Trade-in','−'+pounds(d.trade_pence))}
   <h2>${d.net_pence>0?'Estimated amount due':d.net_pence<0?'Estimated payout':'Even exchange'} · ${pounds(Math.abs(d.net_pence))}</h2>
   <p>Subject to device inspection in store. No payment is taken when you reserve.</p></section>`;
 const label = t => [t.name,t.storage,t.memory,t.colour,t.condition].filter(Boolean).map(esc).join(' · ');

 sellOptions = function() {
   const offer = selectedSellOffer();
   if (!offer || !offer.price) return plainSell();
   return plainSell().replace('>Continue</button>', '>'+ (trade?'Return to exchange':'Sell only') +'</button>')
     + '<div class="card stack">'+btn(S.cart.length?'Apply trade-in to basket':'Trade in and shop','exchange-apply','full')+'</div>';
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
 function showReceipt(r) {
   return frame(`<section class="card stack"><h1>Exchange ${esc(r.ref)}</h1>
     <b>${esc(r.status==='pending_inspection'?'Pending inspection':r.status.replaceAll('_',' '))} · ${esc(r.branch)}</b>
     ${r.items.map(x=>line(x.qty+' × '+esc(x.name),pounds(x.qty*x.unit_pence))).join('')}
     <p>Trade-in · ${label(r.trade)}</p>
     ${r.choice?'<p>Requested method · '+esc(methods[r.direction]?.[r.choice]||r.choice)+'</p>':''}
     <p>Keep this reference and bring your device to the store. After inspection, use your reference and email to check the confirmed balance.</p>
     <a class="btn" href="#/status?exchange=${esc(r.ref)}">Check exchange status</a>
     </section>${summary(r)}${command('Print receipt','print')}${command('Done','done')}`);
 }
 function checkoutForm(balance) {
   const options=Object.entries(balance>0?methods.pay:methods.receive)
     .filter(([k])=>balance<=0||balance>=30||k==='pay_at_store');
   if (balance && !options.length) return '<p>No enabled payment method is available. Please contact the store.</p>';
   return `<form id="exchange-order" class="card stack"><h2>In-store exchange</h2>
     ${balance?`<label class="field">${balance>0?'Preferred payment after inspection':'Payout after inspection'}
       <select name="choice" required><option value="">Choose method</option>
       ${options.map(([k,v])=>`<option value="${k}">${esc(v)}</option>`).join('')}</select></label>`:''}
     ${[['name','Full name','text'],['email','Email','email'],['phone','Phone','tel']].map(([k,l,t])=>
       `<label class="field">${l}<input required name="${k}" type="${t}" value="${esc(contact[k]||'')}"></label>`).join('')}
     <label class="check"><input type="checkbox" required name="ownership">I own the trade-in and have the right to sell it.</label>
     <label class="check"><input type="checkbox" required name="terms">I accept the ${policyLink('terms','terms')} and understand the estimate depends on inspection.</label>
     <button class="btn full" type="submit">Reserve for inspection</button></form>`;
 }
 basket = function() {
   if (pending) return frame('<div class="card stack"><h2>Checking your exchange</h2><p id="exchange-state">'+(uncertain?'No confirmation yet. '+command('Retrieve reference','retry'):'Please wait for your reference.')+'</p></div>');
   if (receipt && !S.cart.length) return showReceipt(receipt);
   if (!trade) {
     const html=plainBasket();
     if (!cartProducts().some(p=>p.channel==='buy')) return html;
     return html.replace('<h2>Your shopping basket</h2>', '<h2>Your shopping basket</h2>'+command('Add a trade-in','pick'));
   }
   const d=totals();
   const branches=storeList.map((b,i)=>({b,i})).filter(({b,i})=>Number(b.id)===__EXCHANGE_BRANCH__&&acceptsTrade(i)&&pickupAllowed(i));
   if (!branches.some(({i})=>i===selectedBranch)) selectedBranch=branches[0]?.i;
   const extra=accessoryProducts.filter(p=>fits(p)&&p.price>0&&collectOk([p])&&hasBasketStock(p.id)
     &&productBranchStock(p,selectedBranch)>S.cart.filter(x=>x.id===p.id).reduce((n,x)=>n+x.qty,0));
   const mismatch=cartProducts().some(p=>p.channel==='accessories'&&!fits(p));
   return frame(`<h1>Your exchange</h1><section class="card stack">
     ${S.cart.map((x,i)=>`<div class="stack">${line(x.qty+' × '+find(x.id).name,pounds(Math.round(x.price*100)*x.qty))}
       <div>${command('−','minus',i)} ${command('+','plus',i)} ${command('Remove','remove',i)}</div></div>`).join('')}
     ${command(d.purchase_pence?'Add another device':'Choose a device','shop')}
     <h2>Trade-in</h2>${line(label(trade),'−'+pounds(d.trade_pence))}
     <div>${command('Change device or condition','pick')} ${command('Remove trade-in','clear')}</div></section>
     ${branches.length?`<label class="field">Visit in store<select id="exchange-branch">
        ${branches.map(({b,i})=>`<option value="${i}" ${selectedBranch===i?'selected':''}>${esc(b.name)}</option>`).join('')}</select></label>`:''}
     ${extra.length?`<section class="card stack"><h2>Fits your purchase</h2>${extra.map(p=>line(p.name+' · '+money(p.price),command('Add','extra',p.id))).join('')}</section>`:''}
     ${summary(d)}
     ${mismatch?'<p>Remove accessories without a confirmed model match.</p>':!d.purchase_pence?'':!branches.length?'<p>No trade-in branch has this whole basket available. Update your items.</p>':checkoutForm(d.net_pence)}`);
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
     case 'pick': return go('#/sell/booking/1');
     case 'apply': {
       const t=selectedSellOffer();
       if(!t) return;
       receipt=null;
       trade={...t,name:t.raw.name,storage:t.raw.storage,colour:t.raw.colour};
       return go(S.cart.length?'#/basket':'#/buy/catalogue');
     }
     case 'shop': return go('#/buy/catalogue');
     case 'clear': trade=null; return go('#/basket');
     case 'extra': addItem(find(v),find(v).price); break;
     case 'minus': if(--S.cart[v].qty>0) break;
     case 'remove': S.cart.splice(Number(v),1); break;
     case 'plus': if(hasBasketStock(S.cart[v].id)) S.cart[v].qty++; break;
     case 'print': return window.print();
     case 'done': receipt=null; return go('#/buy');
     case 'retry': return send();
   }
   rerender();
 };
 document.addEventListener('change',e=>{
   if(e.target.id==='exchange-branch'){selectedBranch=Number(e.target.value);rerender()}
 });
 document.addEventListener('input',e=>{
   if(e.target.form?.id==='exchange-order'&&['name','phone','email'].includes(e.target.name)) contact[e.target.name]=e.target.value;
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
   send();
 });
 async function send(){
   if(submitting) return;
   submitting=true;
   uncertain=false;
   rerender();
   try {
     // Keep only an opaque retry key and the basket digest across a reload, never contact details.
     const bytes=await crypto.subtle.digest('SHA-256',new TextEncoder().encode(JSON.stringify(pending)));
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
     S.cart=[];
     go('#/basket');
   } catch(error) {
     if(error.exchangeRejected){pending=null;rerender();toast(error.message)}
     else {
       uncertain=true;
       const status=document.getElementById('exchange-state');
       if(status) status.innerHTML='No confirmation yet. Retry the same request to retrieve your reference. '+command('Retry','retry');
     }
   } finally {submitting=false}
 }
})();
