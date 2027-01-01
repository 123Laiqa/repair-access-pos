/* Signed PhoneLabs Stripe Elements: provider iframe, no raw card fields, no client secret storage.
   Loaded into the approved native collection runtime only. */
function raUsesElements(type){
 return type==='buy'?SHOP.repairWays?.retailPayment?.online===true:SHOP.repairWays?.inlineRepair===true;
}
function raCardAvailable(type){
 const ways=SHOP.repairWays;
 if(!ways?.paymentOptions?.signedPolicy)return true;
 const methods=type==='buy'?ways.retailPayment?.methods:raCollectionActive()?ways.collectReturn?.paymentMethods:ways.paymentOptions[S.method]?.methods;
 return methods?.includes('card')===true;
}
function raTenderReady(type){
 return S.hostedKlarna===type?raKlarnaAvailable(type):raCardAvailable(type);
}
// Show services with no usable online payment as enquiries before collecting contact details.
if(typeof repairMethodList==='function'&&typeof methodPage==='function'){
 const choices=repairMethodList,page=methodPage;
 const blocked=id=>{
  const ways=SHOP.repairWays,options=ways?.paymentOptions;
  if(!options?.signedPolicy)return false;
  if(id==='collect')return !ways.collectReturn?.onlinePaymentAvailable;
  const p=options[id];return !!p&&!p.online&&!p.payAtStore&&!p.payLater;
 };
 repairMethodList=()=>choices().filter(m=>!blocked(m[0]));
 methodPage=function(){
  if(S.flow!=='repair')return page();
  const unavailable=choices().filter(m=>blocked(m[0]));
  return unavailable.map(m=>'<p role="status" class="notice">'+esc(m[1])+' is available for enquiry only. Contact the shop to arrange payment or choose another available service.</p>').join('')+page();
 };
}
// The branch doing a postal or at-home repair belongs on its confirmation too.
if(typeof confirmation==='function'){
 const page=confirmation;
 confirmation=function(){
  const r=confirmationReceipt(),html=page();
  return r?.type==='repair'&&r.branch&&['postal','home'].includes(r.method)?html.replace('<div class="notice"><b>',m=>'<p>Repair branch · <b>'+esc(r.branch)+'</b></p>'+m):html;
 };
}
function raAmountTabs(total){
 const deposit=raCollectionDue('deposit',total);
 const tab=(id,title,pence)=>'<button type="button" class="btn '+(S.collectionPaymentChoice===id?'':'outline')+'" aria-pressed="'+(S.collectionPaymentChoice===id)+'" data-action="ra-collection-payment" data-value="'+id+'" '+(pence<30?'disabled':'')+'>'+title+' · '+money(pence/100)+'</button>';
 const due=raCollectionDue(S.collectionPaymentChoice,total);
 return '<div class="card stack"><h2>Payment amount</h2><div role="group" aria-label="Payment amount" style="display:grid;grid-template-columns:1fr 1fr;gap:6px">'+tab('deposit','10% deposit',deposit)+tab('full','Pay in full',total)+'</div>'+
 (due?'<div class="listline"><b>Pay today</b><b>'+money(due/100)+'</b></div><div class="listline"><span>Remaining balance</span><b>'+money((total-due)/100)+'</b></div>':'<small>Choose how much to pay today.</small>')+
 (due?raOnlineChoice('online'):'')+'</div>';
}
function raKlarnaAvailable(type){
 if(SHOP.repairWays?.hostedKlarna?.[type]!==true||SHOP.repairWays.paymentMode!=='live')return false;
 const due=type==='buy'?Math.round(cartTotal()*100):raCollectionActive()?raCollectionDue(S.collectionPaymentChoice):raCollectionTotalPence();
 return Number.isSafeInteger(due)&&due>=100&&due<=800000;
}
function raOnlineChoice(selected,type='repair'){
 const klarna=raKlarnaAvailable(type),cardSelected=selected==='online'&&(!klarna||S.hostedKlarna!==type);
 // Render one inline area under the card choice; selection itself never creates a provider session.
 const card=raCardAvailable(type)?raPaymentChoice('Card or wallet','Pay securely here with Stripe. Wallets depend on your device.','card',cardSelected,'ra-online','online')+
  (cardSelected&&raUsesElements(type)?'<div class="stack" data-ra-inline-payment-entry></div>':''):'';
 if(klarna)return card+raPaymentChoice('Klarna','Continue to Stripe Checkout. Subject to eligibility.','card',selected==='online'&&!cardSelected,'ra-klarna',type,'',raPaymentBadge('klarna'));
 return card||'<p role="alert">Klarna is unavailable for this amount. Choose another amount or contact the shop.</p>';
}
function raRetailReady(){
 const f=SHOP.repairWays?.retailPayment;
 return !!f&&(S.retailPayment==='online'&&f.online&&raTenderReady('buy')&&Math.round(cartTotal()*100)>=30||S.retailPayment==='pay_at_store'&&f.payAtStore&&S.fulfilment==='Click & collect');
}
function raRetailSubmitLabel(){
 if(raRetailReady())return S.retailPayment==='pay_at_store'?'Confirm collection':'Continue to secure payment';
 const f=SHOP.repairWays?.retailPayment;
 const counter=f?.payAtStore&&S.fulfilment==='Click & collect';
 const online=f?.online&&Math.round(cartTotal()*100)>=30&&(raCardAvailable('buy')||raKlarnaAvailable('buy'));
 return counter||online?'Choose a payment method':'Payment unavailable';
}
payForOrder=function(){
 const f=SHOP.repairWays?.retailPayment;
 const store=f?.payAtStore&&S.fulfilment==='Click & collect', online=f?.online&&Math.round(cartTotal()*100)>=30;
 // A counter-only order should not look like an online payment. Select the only available counter option,
 // but never accept terms or submit for the customer. Clear a stale tender if fulfilment or availability changes.
 const previous=S.retailPayment;
 if(store&&!online)S.retailPayment='pay_at_store';
 else if((previous==='pay_at_store'&&!store)||(previous==='online'&&!online))S.retailPayment='';
 if(previous!==S.retailPayment){S.terms=false;S.hostedKlarna='';}
 return '<div class="card stack"><h2>Payment method</h2>'+
 (store?raPaymentChoice('Pay at Store','Pay when you collect your order.','store',S.retailPayment==='pay_at_store','ra-retail-store','pay_at_store'):'')+
 (online?raOnlineChoice(S.retailPayment,'buy'):'')+(!store&&!online?'<p role="alert">No payment method available. Please contact the shop.</p>':'')+'</div>';
};
// Leave a review with no currently eligible tender readable, but do not imply that payment can be started.
const raRetailPaymentRender=render;
render=function(){
 const result=raRetailPaymentRender.apply(this,arguments);
 const main=document.querySelector('main'),retail=S.view==='checkout'&&S.step===5;
 const submit=main?.querySelector(retail?'[data-action="submitbuy"]':'[data-action="submitrepair"]');
 if(retail&&submit&&!raRetailReady())submit.disabled=true;
 // Move the existing consent and Continue, not copies, beside the card before the customer has to scroll.
 const entries=main?.querySelectorAll('[data-ra-inline-payment-entry]');
 const terms=main?.querySelector('[data-check="terms"]')?.closest('.card');
 if(entries?.length===1&&submit&&terms&&terms.parentNode===submit.parentNode)entries[0].append(terms,submit);
 return result;
};
function raBringEntry(result){
 requestAnimationFrame(()=>{
  const entry=document.querySelector('main [data-ra-inline-payment-entry]');
  const submit=entry?.querySelector('[data-action="submitrepair"],[data-action="submitbuy"]');
  const mobileNav=document.querySelector('.bottomnav'),covered=mobileNav&&mobileNav.getClientRects().length?mobileNav.getBoundingClientRect().height:0;
  if(submit&&submit.getBoundingClientRect().bottom>innerHeight-covered-12)raShowPayment(entry.previousElementSibling||entry);
 });
 return result;
}
const raPaymentAction=action;
action=function(a,v,el){
 if(a==='ra-online'&&!raCardAvailable(S.view==='checkout'?'buy':'repair'))return;
 if(a==='ra-klarna'){
  if(!raKlarnaAvailable(v))return;
  S.hostedKlarna=v;S.terms=false;
  if(v==='buy')S.retailPayment='online';
  else if(!raCollectionActive()){S.repairPaymentChoice='online';S.repairPaymentMethod=''}
  return rerender();
 }
 if(['ra-online','ra-collection-payment','ra-retail-store','ra-repair-deferred-payment'].includes(a)){
  S.hostedKlarna='';S.terms=false;
  if(a==='ra-online'&&raCollectionActive())return raBringEntry(rerender());
 }
 if((a==='ra-retail-store'||a==='ra-online')&&S.view==='checkout'){
  S.retailPayment=a==='ra-online'?'online':'pay_at_store';S.terms=false;const result=rerender();return a==='ra-online'?raBringEntry(result):result;
 }
 const result=raPaymentAction(a,v,el);
 return ['ra-online','ra-collection-payment'].includes(a)?raBringEntry(result):result;
};
// Sends the booking. When the customer changed the amount or the way to pay, the server releases their own unpaid
// hold first; an expired hold is started again once with a new key. Only random keys are kept, in this tab.
async function raSubmitPayment(payload,slot,online){
 const open='ra-open-payment',read=()=>{try{return sessionStorage.getItem(open)}catch{return null}};
 const note=key=>{try{key?sessionStorage.setItem(open,key):sessionStorage.removeItem(open)}catch{}};
 const send=async body=>{
  const previous=read();
  if(online)note(body.key);
  let r;
  try{r=await submitShopRequest(previous&&previous!==body.key?{...body,previous_key:previous}:body)}
  catch(e){
   // Keep pointing at the earlier hold: this one may never have been made.
   if(online&&previous)note(previous);
   if(e instanceof SyntaxError)throw Error('The website did not answer properly. No payment is confirmed. Please try again in a minute.');
   throw e;
  }
  if(typeof r?.paidRef==='string'&&/^(?:REP|ORD)-[A-F0-9]{12}$/.test(r.paidRef)){
   note(null);location.assign('/shop-paid.php?ref='+encodeURIComponent(r.paidRef));
   throw Error('Your earlier payment went through. Opening it now.');
  }
  return r;
 };
 if(payload.type==='sell')return submitShopRequest(payload);
 let r=await send(payload);
 if(r?.restart===true){
  const key=crypto.randomUUID();
  sessionStorage.setItem(slot,key);
  r=await send({...payload,key});
  if(r?.restart===true)throw Error('Secure payment could not be opened. No payment is confirmed. Please try again in a minute.');
 }
 if(!online)note(null);
 return r;
}
// Buttons here set their own display, which beats the hidden attribute.
function raHide(el,off){el.hidden=off;el.style.display=off?'none':''}
// The card fields open directly under the option the customer picked, not at the end of the page.
function raPaymentSpot(submit){
 const entry=submit.closest('[data-ra-inline-payment-entry]'),picked=entry?.previousElementSibling;
 if(picked?.matches('[data-action="ra-online"][aria-pressed="true"]'))return picked;
 const root=submit.parentNode,option=root.querySelector?.('[data-action="ra-online"][aria-pressed="true"]');
 if(option)return option;
 return root.querySelector?.('[data-action="ra-collection-payment"][aria-pressed="true"]')?.closest('.card')||null;
}
function raShowPayment(el){
 const top=document.querySelector('header'),fixed=top&&['sticky','fixed'].includes(getComputedStyle(top).position)?top.offsetHeight:0;
 el.style.scrollMarginTop=(fixed+12)+'px';
 el.scrollIntoView({behavior:matchMedia('(prefers-reduced-motion: reduce)').matches?'auto':'smooth',block:'start'});
}
async function raInlineElementsMount(p,type,total){
 const retail=type==='buy',expected=retail?Math.round(cartTotal()*100):raCollectionActive()?raCollectionDue(S.collectionPaymentChoice):raCollectionTotalPence();
 const mode=SHOP.repairWays?.paymentMode;
 if(!p||!['test','live'].includes(mode)||p.mode!==mode||
   (mode==='live'&&(!/^testweb\.[a-z0-9.-]+$/.test(p.host)||location.origin!=='https://'+p.host))||
   !new RegExp('^pk_'+mode+'_[A-Za-z0-9_]+$').test(p.publishableKey)||!new RegExp('^cs_'+mode+'_[A-Za-z0-9]+$').test(p.sessionId)||
   typeof p.clientSecret!=='string'||!p.clientSecret.startsWith(p.sessionId+'_secret_')||!(retail?/^ORD-[A-F0-9]{12}$/:/^REP-[A-F0-9]{12}$/).test(p.ref)||
   !Number.isSafeInteger(p.duePence)||p.duePence!==expected||!raUsesElements(type)||Number(total)!==(retail?expected:raCollectionTotalPence()))
  throw Error('Secure card details could not be opened. Retry with exactly the same details.');
 const submit=document.querySelector(retail?'[data-action="submitbuy"]':'[data-action="submitrepair"]');
 if(!submit||!submit.parentNode)throw Error('Secure payment is unavailable here. Retry with the same details.');
 if(document.querySelector('#ra-inline-payment'))return;
 const panel=document.createElement('section');panel.id='ra-inline-payment';panel.className='card stack';
 panel.setAttribute('aria-label','Secure Stripe payment');
 const title=document.createElement('h3');title.textContent='Enter your payment details';
 const note=document.createElement('p');note.textContent='Your payment is not confirmed yet.';
 const amount=document.createElement('b');amount.textContent='Checking payment amount…';
 const payment=document.createElement('div');payment.id='ra-stripe-payment-element';
 const status=document.createElement('p');status.setAttribute('role','alert');status.textContent='';
 const button=document.createElement('button');button.type='button';button.className='btn full';button.disabled=true;button.textContent='Pay securely';
 const retry=document.createElement('button');retry.type='button';retry.className='btn outline full';raHide(retry,true);retry.textContent='Retry secure payment';
 const change=document.createElement('button');change.type='button';change.className='btn outline full';change.textContent='Change payment option';
 panel.append(title,note,amount,payment,button,status,retry,change);
 const spot=raPaymentSpot(submit);
 if(spot)spot.after(panel);else submit.parentNode.insertBefore(panel,submit);
 raHide(submit,true);
 let paymentElement=null,confirming=false,observer=null;
 // Once the server has reserved stock or a time, keep the amount and tender fixed.
 const choices=(submit.closest('main')||submit.parentNode).querySelectorAll?.('[data-action^="ra-collection-payment"],[data-action="ra-online"],[data-action="ra-klarna"],[data-action="ra-retail-store"],[data-action="ra-repair-deferred-payment"],[data-check="terms"]')||[];
 const locked=[...choices].filter(el=>!el.disabled);
 locked.forEach(el=>el.disabled=true);
 const back='/shop-paid.php?ref='+encodeURIComponent(p.ref)+'&session_id='+encodeURIComponent(p.sessionId);
 function retrySame(){
  observer?.disconnect();try{paymentElement?.destroy();}catch{}
  panel.remove();raHide(submit,false);submit.disabled=false; // same idempotency key on next click
 }
 retry.addEventListener('click',retrySame);
 // The next submit closes this unpaid session at Stripe before another one is opened.
 change.addEventListener('click',()=>{if(confirming)return;retrySame();locked.forEach(el=>el.disabled=false)});
 try{
  const stripe=window.Stripe(p.publishableKey,{locale:'en-GB'});
  if(typeof stripe.initCheckoutElementsSdk!=='function')throw Error();
  const checkout=stripe.initCheckoutElementsSdk({clientSecret:p.clientSecret,elementsOptions:{appearance:{theme:'stripe',variables:{borderRadius:'8px'}}}});
  // Keep secrets only in the SDK's in-memory instance; no console, history or local/session storage.
  const loaded=await checkout.loadActions();if(loaded.type!=='success')throw Error();
  const actions=loaded.actions;
  function valid(session){
   const total=session?.total?.total;
   const same=session?.id===p.sessionId&&session.livemode===(mode==='live')&&session.status?.type==='open'&&String(session?.currency||'').toLowerCase()==='gbp'&&total?.minorUnitsAmount===p.duePence;
   if(!same){amount.textContent='Payment total could not be verified.';button.disabled=true;return false;}
   // Stripe requires us to display the SDK-provided current total for Checkout confirmation.
   amount.textContent='Pay today: '+String(total.amount);
   button.disabled=confirming||!retry.hidden||!session.canConfirm;
   return true;
  }
  if(!panel.isConnected||!valid(actions.getSession()))throw Error();
  checkout.on('change',valid);
  paymentElement=checkout.createPaymentElement({
   layout:{type:'accordion',defaultCollapsed:true,radios:'always',spacedAccordionItems:true,visibleAccordionItemsCount:0},
   paymentMethodOrder:mode==='live'&&p.host!=='testweb.phonelabs.co.uk'?['card','apple_pay','google_pay']:['card','apple_pay','google_pay','klarna'],
   wallets:{applePay:p.wallets?.applePay===true?'auto':'never',googlePay:p.wallets?.googlePay===true?'auto':'never',link:'never'}
  });
  paymentElement.on('loaderror',()=>{button.disabled=true;raHide(retry,false);status.textContent='Payment form unavailable. Retry the same payment.'});
  paymentElement.mount(payment);
  async function confirm(){
   if(confirming||!retry.hidden||!panel.isConnected||!valid(actions.getSession()))return;
   if(!actions.getSession().canConfirm)return;
   confirming=true;button.disabled=true;change.disabled=true;status.textContent='Confirming securely with Stripe…';
   try{
    const result=await actions.confirm();
    if(result?.type==='success'){location.assign(back);return;}
    // Stripe may handle a redirect or error. Never confirm a booking locally.
    status.textContent='Payment has not been confirmed. Check your details and try again.';
   }catch{status.textContent='Payment status is not confirmed. Retry this same payment, or contact the shop.';}
   finally{confirming=false;change.disabled=false;valid(actions.getSession());}
  }
  button.addEventListener('click',()=>void confirm());
  // Re-render/edit/back must tear down the old iframe, never make a new provider session for the same request.
  observer=new MutationObserver(()=>{if(!panel.isConnected){observer.disconnect();try{paymentElement?.destroy();}catch{}}});
  observer.observe(document.body,{childList:true,subtree:true});
  raShowPayment(spot||panel);
 }catch{
  try{paymentElement?.destroy();}catch{}
  button.disabled=true;raHide(retry,false);
  status.textContent='The secure payment form could not load. No payment is confirmed. Retry the same payment; do not make a new booking.';
 }
}
