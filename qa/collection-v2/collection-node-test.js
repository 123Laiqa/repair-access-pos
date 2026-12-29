const {readFileSync}=require('node:fs'),vm=require('node:vm'),assert=require('node:assert/strict');
const code=readFileSync(__dirname+'/../../pos/resources/views/ra/website/phonelabs-collection.js','utf8');
const raw=readFileSync(__dirname+'/pilot-injected.html','utf8');
class El{
 constructor(){this.listeners={};this.style={};this.hidden=true;this.disabled=false;this.value='';this.textContent='';this.innerHTML='';this.dataset={}}
 addEventListener(name,handler){(this.listeners[name]||=[]).push(handler)}
 async fire(name){for(const f of this.listeners[name]||[])await f({preventDefault(){},stopPropagation(){},target:this})}
 focus(){}
 remove(){this.removed=true}
}
class Dialog extends El{
 constructor(){super();this.open=false;this.els={};this.alts=['store','postal'].map(x=>Object.assign(new El(),{dataset:{raAlt:x}}))}
 querySelector(s){return this.els[s]??=new El()}
 querySelectorAll(){return this.alts}
 set innerHTML(s){this.html=s}
 setAttribute(){}
 showModal(){this.open=true}
 close(){this.open=false}
}
function scenario(f={}) {
 const S={flow:'repair',method:'store',step:3,view:'wizard',service:'Screen',model:'repair-1',branch:0,repairPrice:80,form:{},terms:false,dateStart:0,dateIndex:0,visitTime:'',visitPicked:false,visitError:false,addressLookup:null,wayQuote:null};
 const calls={quotes:[],slots:[],addresses:[],routes:[],base:[],toasts:[],renders:0};
 const methods=[['store','Visit our store','','store'],['postal','Postal repair','','package'],['collect','Collect & return','','truck']];
 const payment={paymentRequired:f.paymentRequired??true,onlinePaymentAvailable:f.onlinePaymentAvailable??true,...(f.paymentMethods!==undefined?{paymentMethods:f.paymentMethods}:{})};
 const vis=new Map(),hours=new Map(),dates=[{iso:'2026-12-30',full:'Wednesday 30 December'},{iso:'2026-12-31',full:'Thursday 31 December'},{iso:'2027-01-01',full:'Friday 1 January'}];
 const doc={listeners:{},body:{append(d){doc.dialog=d}},createElement(){return new Dialog()},addEventListener(k,f){(doc.listeners[k]||=[]).push(f)}};
 const ctx={S,SHOP:{repairWays:f.paymentOptions!==undefined?{paymentOptions:f.paymentOptions}:{}},document:doc,console,AbortController,setTimeout,clearTimeout,Number,Date,Map,Set,URL,Array,Math,String,
 storeList:[{id:4,name:'Synthetic branch'}],defaultBranchIndex:()=>0,repairPriceAt:()=>80,repairFulfilmentFor:m=>m==='collect'?payment:{enabled:true},repairMethodList:()=>methods,
 compactPostcode:v=>String(v||'').trim().toUpperCase().replace(/\s/g,''),money:n=>'£'+Number(n).toFixed(2),
 esc:v=>String(v??'').replace(/</g,'&lt;'),toast:m=>calls.toasts.push(m),rerender:()=>calls.renders++,
 repairWayKey:()=>String(S.method),repairWayFee:()=>0,repairTotal:()=>80+(ctx.repairWayFee()||0)/100,
 validAddress:()=>['postcode','house','street','town'].every(k=>S.form[k]?.trim()),validateContact:()=>['first','last','email','phone'].every(k=>S.form[k]?.trim()),
 go:p=>{calls.routes.push(p);S.step=Number(p.split('/').at(-1))||S.step},wizardPath:step=>'#/repair/booking/'+step,
 action:(...a)=>calls.base.push(a),wizard:()=>'<shared wizard>',chooseMethod:v=>{S.method=v;S.wayQuote=null;S.branch=0;S.visitTime=''},
 nextStep:()=>{S.step++},prevStep:()=>{S.step--},quoteRepairWay:async()=>true,lookupPostcode:async()=>{},pickAddress:()=>{},
 repairWayPanel:()=>'',repairCheckout:()=>'<shared checkout>',flowSummary:()=>'<b>Estimated total</b> No payment is taken online.',
 initializeBooking:()=>{S.form={}},resetVisit:()=>{vis.clear();S.dateIndex=0;S.dateStart=0;S.visitTime='';S.visitPicked=false;S.visitError=false},loadVisitTimes:async()=>{},
 dates:()=>dates,visitTime:()=>vis.get('4|'+dates[S.dateIndex].iso)?.includes(S.visitTime)?S.visitTime:'',
 visitTimes:vis,visitHours:hours,dayTimes:i=>vis.get('4|'+dates[i].iso),
 addressChoices:()=>'<address choices>',btn:(t,a)=>'<button data-action="'+a+'">'+t+'</button>',field:(l,k)=>'<input data-field="'+k+'">',
 choice:(t,d,i,sel,a,v,p)=>'<button data-action="'+a+'" data-value="'+v+'">'+t+' '+d+' '+p+'</button>',
 link:(l,a)=>'<button data-action="'+a+'">'+l+'</button>',progress:()=>'',pageHead:(t,d)=>'<h1>'+t+'</h1><p>'+d+'</p>',act:a=>'data-action="'+a+'"',ic:()=>'',contactSummary:()=>'',voucherPanel:()=>'',termsBox:()=>'',appointment:()=>'',appointmentLabel:()=>dates[S.dateIndex].iso+' '+S.visitTime,repairWayNext:()=> 'The shop will contact you.',
 postShop:async p=>{
   calls.quotes.push(p);const q={BB111NH:[0,2.5],BB112AA:[1000,3.1],BB113AA:[1500,5.1],BB114AA:[2000,7.1]}[p.address.postcode.replace(/\s/g,'')];
   if(f.outage)throw Error('We could not check your postcode just now.');if(!q)throw Error('Sorry, this address is outside our service area.');
   return{available:true,method:'collect',feePence:q[0],miles:q[1]};
 },
 fetch:async url=>{
   if(url.startsWith('/shop-postcode')){
     calls.addresses.push(url);if(f.lookupOutage)return {ok:false,json:async()=>({})};const pc=new URL(url,'https://synthetic.invalid').searchParams.get('postcode');
     return{ok:true,json:async()=>({data:{postcode:pc,town:'Burnley',addresses:f.noAddress?[]:[{line1:'4 Sample Street',town:'Burnley',postcode:pc,label:'4 Sample Street, Burnley'}, {line1:'Wrong Street',town:'Elsewhere',postcode:'M1 1AA',label:'Wrong'}]}})}
   }
   calls.slots.push(url);
   const days={'2026-12-30':[],'2026-12-31':f.noSlots?[]:['10:00','11:00'],'2027-01-01':[]};const windowDays={'2026-12-30':[],'2026-12-31':[{id:'early-pickup',label:'Early pickup',start:'10:00',end:'11:59',available:!f.noSlots},{id:'late-pickup',label:'Late pickup',start:'13:00',end:'16:59',available:false}],'2027-01-01':[]};return {ok:true,json:async()=>({hours:true,days,...(!f.legacy?{collection_windows:{version:'a'.repeat(64),days:windowDays}}:{})})}
 }
 };
 vm.createContext(ctx);vm.runInContext(code,ctx);return{ctx,calls,S,doc,payment};
}
async function popup(q,pc){
 const {ctx,doc}=q;ctx.action('method','collect',new El());assert.ok(doc.dialog.open,'popup opened immediately');
 const d=doc.dialog,i=d.querySelector('[data-ra-pc]');i.value=pc;await d.querySelector('form').fire('submit');return d;
}
async function addressFlow(q,d,manual=false){
 const {ctx,S,calls}=q;await d.querySelector('[data-ra-continue]').fire('click');await new Promise(setImmediate);
 assert.equal(S.step,4);assert.equal(ctx.raCollectionQuoteReady(),true);assert.equal(calls.slots.length,0);
 assert.match(ctx.wizard(),/Collection address/);assert.doesNotMatch(ctx.wizard(),/data-field="first"/);
 assert.ok(ctx.wizard().indexOf('Select your address')<ctx.wizard().indexOf('My address is not listed'));assert.doesNotMatch(ctx.wizard(),/data-field="house"/);ctx.action('ra-collection-address-next','',new El());assert.equal(S.step,4);assert.equal(calls.slots.length,0);
 if(manual){ctx.pickAddress('manual');assert.match(ctx.wizard(),/data-field="house"/);Object.assign(S.form,{house:'9',street:'Manual Road',town:'Burnley'})}
 else{assert.equal(S.addressLookup.rows.length,1,'cross-postcode row filtered');ctx.pickAddress('0');assert.equal(S.form.house,'4');assert.equal(S.form.street,'Sample Street');assert.doesNotMatch(ctx.wizard(),/data-field="house"/);assert.match(ctx.wizard(),/4 Sample Street, Burnley/)}
 ctx.action('ra-collection-address-next','',new El());assert.equal(S.step,5);assert.ok(ctx.raCollectionAddressReady());
 await ctx.loadVisitTimes();assert.equal(calls.slots.length,1);assert.match(calls.slots[0],/branch=4/);
 if(q.noSlots)return;
 S.dateIndex=1;assert.match(ctx.appointment(),/10:00 – 11:59/);assert.match(ctx.appointment(),/Early pickup/);assert.match(ctx.appointment(),/late-pickup" aria-pressed="false" disabled/);ctx.action('ra-collection-window','early-pickup',new El());assert.equal(S.collectionWindowVersion,'a'.repeat(64));assert.ok(ctx.raCollectionSlotReady());S.collectionWindowVersion='b'.repeat(64);assert.equal(ctx.raCollectionSlotReady(),false);S.collectionWindowVersion='a'.repeat(64);
 ctx.action('next','',new El());assert.equal(S.step,6);assert.ok(ctx.raCollectionAppointmentReady());
 assert.match(ctx.wizard(),/Your contact details/);assert.doesNotMatch(ctx.wizard(),/data-field="house"/);
 Object.assign(S.form,{first:'Synthetic',last:'Tester',email:'synthetic@example.test',phone:'07700900012'});
 ctx.action('details-next','',new El());assert.equal(S.step,7);
}
(async()=>{
 const a=scenario();a.ctx.action('method','collect',new El());const d=a.doc.dialog;
 let input=d.querySelector('[data-ra-pc]'),form=d.querySelector('form'),result=d.querySelector('[data-ra-result]');
 input.value='bad';await form.fire('submit');assert.match(result.textContent,/valid full UK postcode/);assert.equal(a.calls.quotes.length,0);
 input.value='M1 1AA';await input.fire('input');await form.fire('submit');assert.match(result.textContent,/Outside our collection area/);assert.equal(d.querySelector('[data-ra-continue]').hidden,true);assert.equal(d.querySelector('[data-ra-alts]').hidden,false);
 input.value='BB11 3AA';await input.fire('input');await form.fire('submit');assert.match(result.innerHTML,/£15\.00/);assert.match(result.innerHTML,/5.1 miles/);assert.equal(d.querySelector('[data-ra-continue]').hidden,false);assert.equal(d.querySelector('[data-ra-check]').hidden,true);assert.equal(d.querySelector('[data-ra-check]').disabled,true);await form.fire('submit');assert.equal(a.calls.quotes.length,2);input.value='BB11 4AA';await input.fire('input');assert.equal(d.querySelector('[data-ra-check]').hidden,false);assert.equal(d.querySelector('[data-ra-continue]').hidden,true);input.value='BB11 3AA';await input.fire('input');await form.fire('submit');
 await addressFlow(a,d);
 assert.equal(a.ctx.raCollectionTotalPence(),9500);assert.equal(a.ctx.raCollectionDue('deposit'),950);assert.equal(a.ctx.raCollectionPaymentReady(),false);
 assert.match(a.ctx.repairCheckout(),/data-action="submitrepair" disabled/);a.ctx.action('ra-collection-payment','deposit',new El());
 assert.ok(a.ctx.raCollectionPaymentReady());assert.match(a.ctx.repairCheckout(),/£9\.50/);assert.match(a.ctx.repairCheckout(),/£85\.50/);
 a.ctx.action('ra-collection-payment','full',new El());assert.equal(a.ctx.raCollectionDue('full'),9500);assert.match(a.ctx.repairCheckout(),/£95\.00/);
 // Address edit invalidates downstream selection and time; new postcode invalidates address/quote/slot/payment.
 a.ctx.action('ra-collection-edit-address','',new El());const event={target:{dataset:{field:'street'},value:'Changed Road'}};
 for(const f of a.doc.listeners.input||[])f(event);a.S.form.street='Changed Road';assert.equal(a.ctx.raCollectionAddressReady(),false);assert.equal(a.S.collectionPaymentChoice,'');assert.equal(a.S.visitTime,'');
 a.ctx.action('ra-collection-change-postcode','',new El());const d2=a.doc.dialog;d2.querySelector('[data-ra-pc]').value='BB11 4AA';await d2.querySelector('form').fire('submit');await d2.querySelector('[data-ra-continue]').fire('click');await new Promise(setImmediate);assert.equal(a.S.form.postcode,'BB11 4AA');assert.equal(a.S.form.house,undefined);assert.equal(a.ctx.raCollectionTotalPence(),10000);
 console.log('PASS deterministic UI: immediate popup, invalid/outside, quote, cross-postcode filtering, address/time/contact sequence, deposit/full, address/quote dependencies');
 const b=scenario({paymentRequired:false,noAddress:true});const bPopup=await popup(b,'BB11 1NH');await addressFlow(b,bPopup,true);
 assert.equal(b.ctx.raCollectionTotalPence(),8000);assert.equal(b.ctx.raCollectionPaymentReady(),false);assert.match(b.ctx.repairCheckout(),/Online payment setup is not ready/);assert.match(b.ctx.repairCheckout(),/data-action="submitrepair" disabled/);
 console.log('PASS zero fee, manual address, payment flag absent blocks submit');
 const c=scenario({onlinePaymentAvailable:false});const cPopup=await popup(c,'BB11 2AA');await addressFlow(c,cPopup);assert.equal(c.ctx.raCollectionTotalPence(),9000);assert.match(c.ctx.repairCheckout(),/data-action="submitrepair" disabled/);
 console.log('PASS disabled online payment blocks submit, confirmed server £10 quote used');
 const n=scenario({noSlots:true});n.noSlots=true;const nd=await popup(n,'BB11 1NH');await addressFlow(n,nd);n.S.dateIndex=1;n.ctx.action('ra-collection-window','early-pickup',new El());n.ctx.action('next','',new El());assert.equal(n.S.step,5);assert.match(n.calls.toasts.at(-1),/available collection date and time/);
 console.log('PASS no available capacity means no progress');
 const p=scenario();p.ctx.action('method','postal',new El());assert.equal(p.doc.dialog,undefined);assert.equal(p.calls.base.length,1);
 assert.equal(p.ctx.wizard(),'<shared wizard>');p.ctx.action('method','store',new El());assert.equal(p.calls.base.length,2);
 assert.match(raw,/d\.collection_payment=S\.collectionPaymentChoice/);assert.match(raw,/d\.repair_payment=S\.repairPaymentChoice/);assert.match(raw,/d\.repair_payment_method=S\.repairPaymentMethod/);assert.match(raw,/d\.collection_window_version=raCollectionWindowVersion\(\)/);
 const paymentGuard=raw.indexOf('if(requiresHostedRepairPayment){if(r.paid===true');assert.ok(paymentGuard>0&&paymentGuard<raw.indexOf('S.records.push(r);S.flow=type;'));
 assert.match(raw,/pay\.hostname!=='checkout\.stripe\.com'/);assert.match(raw,/shop-paid\.php\?ref=/);
 console.log('PASS shared store/postal delegation and exact injection payment redirect guard before receipt');
 const low=scenario();low.ctx.action('method','collect',new El());low.ctx.repairTotal=()=>2.9;low.S.collectionPaymentChoice='deposit';assert.equal(low.ctx.raCollectionDue('deposit'),29);assert.equal(low.ctx.raCollectionPaymentReady(),false);assert.doesNotMatch(low.ctx.raCollectionPaymentPanel(),/10% deposit/);
 low.S.collectionPaymentChoice='full';assert.equal(low.ctx.raCollectionPaymentReady(),true);low.ctx.repairTotal=()=>0.29;assert.equal(low.ctx.raCollectionPaymentReady(),false);
 console.log('PASS minimum payment £0.30, deposit/full gating');
 const outage=scenario({outage:true});const od=await popup(outage,'BB11 1NH');assert.match(od.querySelector('[data-ra-result]').textContent,/cannot be checked right now/);assert.doesNotMatch(od.querySelector('[data-ra-result]').textContent,/Outside/);assert.equal(od.querySelector('[data-ra-alts]').hidden,false);
 const failed=scenario({lookupOutage:true});const fd=await popup(failed,'BB11 1NH');await fd.querySelector('[data-ra-continue]').fire('click');await new Promise(setImmediate);assert.match(failed.ctx.wizard(),/Could not load addresses/);assert.doesNotMatch(failed.ctx.wizard(),/data-field="house"/);failed.ctx.pickAddress('manual');assert.match(failed.ctx.wizard(),/data-field="house"/);Object.assign(failed.S.form,{house:'1',street:'Manual Road',town:'Burnley'});failed.ctx.action('ra-collection-address-next','',new El());assert.equal(failed.S.step,5);await failed.ctx.loadVisitTimes();assert.ok(failed.calls.slots.length);
 const legacy=scenario({legacy:true});const ld=await popup(legacy,'BB11 1NH');await ld.querySelector('[data-ra-continue]').fire('click');await new Promise(setImmediate);legacy.ctx.pickAddress('0');legacy.ctx.action('ra-collection-address-next','',new El());await legacy.ctx.loadVisitTimes();legacy.S.dateIndex=1;assert.match(legacy.ctx.appointment(),/10:00 – 11:00/);assert.match(legacy.ctx.appointment(),/Available start times/);legacy.ctx.action('ra-collection-window','morning',new El());assert.equal(legacy.ctx.raCollectionWindowVersion(),'');assert.ok(legacy.ctx.raCollectionSlotReady());
 console.log('PASS no address submission before choice, unavailable list/manual fallback, outage separate from outside, configured and fallback windows');
 const m=scenario({paymentMethods:['card','klarna','apple_pay','google_pay','paypal','bad']});const md=await popup(m,'BB11 1NH');await addressFlow(m,md);m.ctx.action('ra-collection-payment','deposit',new El());assert.equal(m.ctx.raCollectionPaymentReady(),false,'amount alone cannot select preferred payment method');
 let html=m.ctx.repairCheckout();for(const title of ['Credit / debit card','Klarna','Apple Pay','Google Pay'])assert.ok(html.includes(title));assert.doesNotMatch(html,/PayPal|card-number|Cardholder name/);assert.match(html,/Stripe confirms availability/);assert.match(html,/data-action="submitrepair" disabled/);
 m.ctx.action('ra-repair-payment-method','paypal',new El());assert.equal(m.ctx.raCollectionPaymentReady(),false);m.ctx.action('ra-repair-payment-method','card',new El());assert.equal(m.ctx.raCollectionPaymentReady(),true);assert.match(m.ctx.repairCheckout(),/Enter card details securely on Stripe checkout/);assert.match(m.ctx.repairCheckout(),/aria-pressed="true" data-action="ra-repair-payment-method" data-value="card"/);
 m.ctx.action('ra-repair-payment-method','google_pay',new El());assert.equal(m.S.repairPaymentMethod,'google_pay');
 const empty=scenario({paymentMethods:[]});const ed=await popup(empty,'BB11 1NH');await addressFlow(empty,ed);empty.ctx.action('ra-collection-payment','full',new El());assert.equal(empty.ctx.raCollectionPaymentReady(),false);assert.match(empty.ctx.repairCheckout(),/No online payment method/);
 const nrm=scenario({paymentOptions:{store:{payAtStore:true,online:true,methods:['card','apple_pay']},postal:{online:true,payLater:false,methods:['klarna']}}});nrm.S.step=7;nrm.S.method='store';assert.equal(nrm.ctx.raNormalPaymentReady(),false);html=nrm.ctx.repairCheckout();assert.match(html,/Pay at Store/);assert.match(html,/Credit \/ debit card/);assert.match(html,/Apple Pay/);assert.doesNotMatch(html,/Google Pay|PayPal|Klarna/);
 nrm.ctx.action('ra-repair-payment-method','card',new El());assert.equal(nrm.ctx.raNormalPaymentReady(),true);assert.equal(nrm.S.repairPaymentChoice,'online');
 nrm.ctx.action('ra-repair-deferred-payment','pay_at_store',new El());assert.equal(nrm.ctx.raNormalPaymentReady(),true);assert.equal(nrm.S.repairPaymentMethod,'');assert.equal(nrm.S.repairPaymentChoice,'pay_at_store');
 nrm.ctx.chooseMethod('postal');assert.equal(nrm.ctx.raNormalPaymentReady(),false);html=nrm.ctx.repairCheckout();assert.match(html,/Klarna/);assert.doesNotMatch(html,/Pay at Store|Arrange payment with the shop/);nrm.ctx.action('ra-repair-payment-method','card',new El());assert.equal(nrm.ctx.raNormalPaymentReady(),false);nrm.ctx.action('ra-repair-payment-method','klarna',new El());assert.equal(nrm.ctx.raNormalPaymentReady(),true);
 const deferred=scenario({paymentOptions:{store:{payAtStore:true,online:false,methods:['card']}}});deferred.S.step=7;assert.doesNotMatch(deferred.ctx.repairCheckout(),/Credit \/ debit card/);deferred.ctx.action('ra-repair-deferred-payment','pay_at_store',new El());assert.ok(deferred.ctx.raNormalPaymentReady());
 const old=scenario();old.S.step=7;assert.equal(old.ctx.repairCheckout(),'<shared checkout>');
 console.log('PASS distinct eligible method cards, amount+method gate, unsupported rejection, conditional wallets, store/postal/deferred and legacy paths, safe hosted explanation');
})().catch(e=>{console.error(e);process.exitCode=1});
