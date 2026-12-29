/* Staging-only Stripe Elements: provider iframe, no raw card fields, no client secret storage.
   Loaded into the approved native collection runtime only. */
function raInlineElementsRequested(){
 return raCollectionActive()&&repairFulfilmentFor('collect')?.inlineElements===true&&typeof window.Stripe==='function';
}

async function raInlineElementsMount(p){
 if(!p||!/^pk_test_[A-Za-z0-9_]+$/.test(p.publishableKey)||!/^cs_test_[A-Za-z0-9]+$/.test(p.sessionId)||
   typeof p.clientSecret!=='string'||!p.clientSecret.startsWith(p.sessionId+'_secret_')||!/^REP-[A-F0-9]{12}$/.test(p.ref)||
   !Number.isSafeInteger(p.duePence)||p.duePence!==raCollectionDue(S.collectionPaymentChoice)||!raInlineElementsRequested())
  throw Error('Secure card details could not be opened. Retry with exactly the same details.');
 const submit=document.querySelector('[data-action="submitrepair"]');
 if(!submit||!submit.parentNode)throw Error('Secure payment is unavailable here. Retry with the same details.');
 if(document.querySelector('#ra-inline-payment'))return;
 const panel=document.createElement('section');panel.id='ra-inline-payment';panel.className='card stack';
 panel.setAttribute('aria-label','Secure Stripe payment');
 const title=document.createElement('h2');title.textContent='Choose your payment method';
 const note=document.createElement('p');note.textContent='Enter card details securely below or use an available payment method. Your collection request is not confirmed yet.';
 const amount=document.createElement('b');amount.textContent='Checking payment amount…';
 const payment=document.createElement('div');payment.id='ra-stripe-payment-element';
 const express=document.createElement('div');express.id='ra-stripe-express-element';express.hidden=true;
 const status=document.createElement('p');status.setAttribute('role','alert');status.textContent='';
 const button=document.createElement('button');button.type='button';button.className='btn full';button.disabled=true;button.textContent='Pay securely';
 const retry=document.createElement('button');retry.type='button';retry.className='btn outline full';retry.hidden=true;retry.textContent='Retry secure payment';
 panel.append(title,note,amount,payment,express,button,status,retry);
 submit.parentNode.insertBefore(panel,submit);submit.hidden=true;
 let paymentElement=null,expressElement=null,confirming=false,observer=null;
 const back='/shop-paid.php?ref='+encodeURIComponent(p.ref)+'&session_id='+encodeURIComponent(p.sessionId);
 function retrySame(){
  observer?.disconnect();try{paymentElement?.destroy();expressElement?.destroy()}catch{}
  panel.remove();submit.hidden=false;submit.disabled=false; // same idempotency key on next click
 }
 retry.addEventListener('click',retrySame);
 try{
  const stripe=window.Stripe(p.publishableKey);
  if(typeof stripe.initCheckoutElementsSdk!=='function')throw Error();
  const checkout=stripe.initCheckoutElementsSdk({clientSecret:p.clientSecret,elementsOptions:{appearance:{theme:'stripe',variables:{borderRadius:'8px'}}}});
  // Keep secrets only in the SDK's in-memory instance; no console, history or local/session storage.
  const loaded=await checkout.loadActions();if(loaded.type!=='success')throw Error();
  const actions=loaded.actions;
  function valid(session){
   const total=session?.total?.total;
   const same=String(session?.currency||'').toLowerCase()==='gbp'&&total?.minorUnitsAmount===p.duePence;
   if(!same){amount.textContent='Payment total could not be verified.';button.disabled=true;return false;}
   // Stripe requires us to display the SDK-provided current total for Checkout confirmation.
   amount.textContent='Pay today: '+String(total.amount);
   button.disabled=confirming||!session.canConfirm;
   return true;
  }
  if(!valid(actions.getSession()))throw Error();
  checkout.on('change',valid);
  paymentElement=checkout.createPaymentElement({
   layout:{type:'accordion',defaultCollapsed:false,radios:'always',spacedAccordionItems:true,visibleAccordionItemsCount:0},
   paymentMethodOrder:['card','klarna'],
   wallets:{applePay:'never',googlePay:'never',link:'never'}
  });
  paymentElement.mount(payment);
  async function confirm(event){
   if(confirming||!valid(actions.getSession()))return;
   if(!event&&!actions.getSession().canConfirm)return;
   confirming=true;button.disabled=true;status.textContent='Confirming securely with Stripe…';
   try{
    const result=await actions.confirm(event?{expressCheckoutConfirmEvent:event}:{});
    if(result?.type==='success'){location.assign(back);return;}
    // Stripe may handle a redirect or error. Never confirm a booking locally.
    status.textContent='Payment has not been confirmed. Check your details and try again.';
   }catch{status.textContent='Payment status is not confirmed. Retry this same payment, or contact the shop.';}
   finally{confirming=false;valid(actions.getSession());}
  }
  button.addEventListener('click',()=>void confirm(null));
  if(p.wallets?.applePay===true||p.wallets?.googlePay===true){
   express.hidden=false;
   expressElement=checkout.createExpressCheckoutElement({
    paymentMethods:{applePay:p.wallets.applePay===true?'always':'never',googlePay:p.wallets.googlePay===true?'always':'never',
     link:'never',klarna:'never',paypal:'never',amazonPay:'never'},
    paymentMethodOrder:['applePay','googlePay'],layout:{maxColumns:1,overflow:'never'}
   });
   expressElement.on('confirm',event=>void confirm(event));
   expressElement.mount(express);
  }
  // Re-render/edit/back must tear down the old iframe, never make a new provider session for the same request.
  observer=new MutationObserver(()=>{if(!panel.isConnected){observer.disconnect();try{paymentElement?.destroy();expressElement?.destroy()}catch{}}});
  observer.observe(document.body,{childList:true,subtree:true});
  panel.scrollIntoView({behavior:'smooth',block:'nearest'});
 }catch{
  try{paymentElement?.destroy();expressElement?.destroy()}catch{}
  button.disabled=true;retry.hidden=false;
  status.textContent='The secure payment form could not load. No payment is confirmed. Retry the same payment; do not make a new booking.';
 }
}
