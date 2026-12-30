// PhoneLabs signed testweb only. Loaded after the shared local-booking extension.
// The postcode/fee/slot/payment decisions remain on the server. No live request is sent by the postcode popup.
const raCollectOld = {action, wizard, chooseMethod, nextStep, prevStep, repairWayKey, repairWayFee, repairMethodList,
 quoteRepairWay, lookupPostcode, pickAddress, repairWayPanel, repairCheckout, flowSummary, initializeBooking, resetVisit, loadVisitTimes, appointment, appointmentLabel, validAddress, validateContact};
let raCollectDialog=null,raCollectQuoteEpoch=0,raCollectAddressEpoch=0,raCollectVisitEpoch=0,raCollectVisitPending=null;
const raCollectFetchedDays=new Set(),raCollectWindows=new Map();
let raCollectWindowVersionSeen=null;
function raCollectionActive(){return S.flow==='repair'&&S.method==='collect'}
function raCollectionBranch(){return defaultBranchIndex()}
function raCollectionContext(){return [S.model,S.service,storeList[raCollectionBranch()]?.id||''].join('|')}
function raCollectionPc(v){const p=compactPostcode(v);return /^(?:GIR0AA|[A-PR-UWYZ][A-HK-Y]?[0-9][0-9A-Z]?[0-9][ABD-HJLNP-UW-Z]{2})$/.test(p)?p.slice(0,-3)+' '+p.slice(-3):''}
function raCollectionQuoteReady(){
 const q=S.collectionQuote;
 return !!(raCollectionActive()&&q&&q.context===raCollectionContext()&&q.postcode===compactPostcode(S.form.postcode)&&
  q.postcode&&Number.isSafeInteger(q.pence)&&q.pence>=0&&S.branch===raCollectionBranch()&&repairPriceAt(S.branch)!==null&&
  S.wayQuote?.key===repairWayKey()&&S.wayQuote.pence===q.pence);
}
function raCollectionAddressKey(){return ['postcode','house','street','address2','town','county'].map(k=>k==='postcode'?compactPostcode(S.form[k]):String(S.form[k]||'').trim()).join('|')}
function raCollectionListedAddress(){const f=S.addressLookup;return f?.postcode===compactPostcode(S.form.postcode)&&!f.manual&&f.selected!==null?f.rows[f.selected]||null:null}
function raCollectionAddressChosen(){return !!(raCollectionListedAddress()||(S.addressLookup?.postcode===compactPostcode(S.form.postcode)&&S.addressLookup.manual===true))}
validAddress=function(){if(!raCollectionActive())return raCollectOld.validAddress();const a=raCollectionListedAddress();return a?String(S.form.street||'').trim()===a.line1.trim()&&String(S.form.town||'').trim()===a.town.trim():raCollectOld.validAddress()}
validateContact=function(){if(!raCollectionActive())return raCollectOld.validateContact();return !!(S.form.first?.trim()&&/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(S.form.email||'')&&S.form.phone?.trim())};
function raCollectionAddressReady(){return raCollectionQuoteReady()&&raCollectionAddressChosen()&&validAddress()&&S.collectionAddressKey===raCollectionAddressKey()}
function raLegacyWindow(t){const h=Number(t.slice(0,2));return h<12?'morning':h<17?'afternoon':'evening'}
function raLegacyWindowLabel(w){return ({morning:'Morning',afternoon:'Afternoon',evening:'Evening'})[w]||''}
function raValidWindowTime(t){return typeof t==='string'&&/^(?:[01]\d|2[0-3]):[0-5]\d$/.test(t)}
function raCollectionWindowsFor(index=S.dateIndex){return raCollectWindows.get(dates()[index]?.iso)||null}
function raCollectionWindowSelection(){return raCollectionWindowsFor()?.windows.find(w=>w.id===S.collectionWindow&&w.available)||null}
function raCollectionWindowRange(w){return w.start===w.end?w.start:w.start+' – '+w.end}
function raCollectionWindowVersion(){return raCollectionWindowsFor()?.version||''}
function raCollectionSlotKey(){return raCollectionSlotReady()?dates()[S.dateIndex].iso+' '+S.collectionWindow+' '+(raCollectionWindowVersion()||'legacy'):''}
function raCollectionSlotReady(){return !!(raCollectionAddressReady()&&!S.visitError&&raCollectFetchedDays.has(dates()[S.dateIndex].iso)&&S.collectionWindow&&raCollectionWindowSelection()&&S.collectionWindowVersion===raCollectionWindowVersion())}
function raCollectionAppointmentReady(){return raCollectionSlotReady()&&S.collectionAppointmentKey===raCollectionSlotKey()}
function raCollectionClearWindow(){S.collectionWindow='';S.collectionWindowVersion='';S.collectionAppointmentKey='';S.visitTime=''}
function raCollectionPaymentRequired(){return raCollectionActive()}
function raCollectionOnlineAvailable(){const f=repairFulfilmentFor('collect');return f?.paymentRequired===true&&f.onlinePaymentAvailable===true}
function raCollectionTotalPence(){return Math.round(repairTotal()*100)}
function raCollectionDue(choice,total=raCollectionTotalPence()){return choice==='deposit'?Math.round(total/10):choice==='full'?total:0}
const raOnlinePaymentLabels={card:['Credit / debit card','Visa or Mastercard','card'],klarna:['Klarna','Subject to eligibility and approval','calendar'],apple_pay:['Apple Pay','Compatible Apple device and wallet','card'],google_pay:['Google Pay','Compatible device and wallet','card']};
function raEligibleMethodList(value){
 return Array.isArray(value)?Object.keys(raOnlinePaymentLabels).filter(id=>value.includes(id)):[];
}
// Null = legacy contract; explicit empty list = no available online method.
function raCollectionPaymentMethods(){
 const f=repairFulfilmentFor('collect');
 if(f?.inlineElements===true)return null;
 return f&&Object.prototype.hasOwnProperty.call(f,'paymentMethods')?raEligibleMethodList(f.paymentMethods):null;
}
function raNormalPaymentContract(){
 if(S.flow!=='repair'||!['store','postal','home'].includes(S.method)||typeof SHOP==='undefined')return null;
 const options=SHOP.repairWays?.paymentOptions;if(!options||!Object.prototype.hasOwnProperty.call(options,S.method))return null;
 const f=options[S.method];
 return {deferred:S.method==='store'?f?.payAtStore===true:f?.payLater===true,deferredChoice:S.method==='store'?'pay_at_store':'pay_later',online:f?.online===true,methods:raEligibleMethodList(f?.methods)};
}
function raCurrentRepairPaymentMethods(){return raCollectionActive()?raCollectionPaymentMethods():raNormalPaymentContract()?.methods||null}
function raCollectionPaymentReady(){
 const methods=raCollectionPaymentMethods();
 return !raCollectionPaymentRequired()||(raCollectionOnlineAvailable()&&(!SHOP.repairWays?.paymentOptions?.signedPolicy||raTenderReady('repair'))&&['deposit','full'].includes(S.collectionPaymentChoice)&&raCollectionDue(S.collectionPaymentChoice)>=30&&(methods===null||methods.includes(S.repairPaymentMethod)));
}
function raNormalPaymentReady(){
 const f=raNormalPaymentContract();if(!f)return true;
 return f.deferred&&S.repairPaymentChoice===f.deferredChoice||f.online&&S.repairPaymentChoice==='online'&&(!SHOP.repairWays?.paymentOptions?.signedPolicy||raTenderReady('repair'))&&raCollectionTotalPence()>=30&&(SHOP.repairWays?.inlineRepair===true||f.methods.includes(S.repairPaymentMethod));
}
function raNormalClearPayment(){S.hostedKlarna='';S.repairPaymentChoice='';S.repairPaymentMethod='';S.terms=false}

function raCollectionClearPayment(){S.collectionPaymentChoice='';raNormalClearPayment()}
function raCollectionResetVisit(){S.collectionAppointmentKey='';resetVisit();raCollectionClearPayment()}
function raCollectionClearAddress(keepPostcode=false){
 for(const k of ['house','street','address2','town','county','lat','lng'])delete S.form[k];
 if(!keepPostcode)delete S.form.postcode;
 S.addressLookup=null;S.form.addressPicked=false;S.collectionAddressKey='';raCollectAddressEpoch++;raCollectionResetVisit();
}
function raCollectionClear(keepPostcode=false){
 S.collectionQuote=null;S.wayQuote=null;raCollectQuoteEpoch++;raCollectionClearAddress(keepPostcode);
}
resetVisit=function(){
 raCollectOld.resetVisit();raCollectVisitEpoch++;raCollectVisitPending=null;raCollectFetchedDays.clear();raCollectWindows.clear();raCollectWindowVersionSeen=null;raCollectionClearWindow();
};
initializeBooking=function(...args){raCollectOld.initializeBooking(...args);S.collectionQuote=null;S.addressLookup=null;S.collectionAddressKey='';raCollectionClearPayment();raCollectQuoteEpoch++;raCollectAddressEpoch++};
chooseMethod=function(v){
 if(S.flow==='repair'&&S.method!==v){raNormalClearPayment();if(S.method==='collect'||v==='collect')raCollectionClear()}
 return raCollectOld.chooseMethod(v);
};
repairMethodList=function(){return raCollectOld.repairMethodList().map(m=>m[0]==='collect'?[m[0],'Collect My Device',m[2],m[3]]:m)};
repairWayKey=function(){return raCollectionActive()?['collect',compactPostcode(S.form.postcode),raCollectionContext()].join('|'):raCollectOld.repairWayKey()};
repairWayFee=function(m=S.method){return m==='collect'&&S.flow==='repair'?(m===S.method&&raCollectionQuoteReady()?S.collectionQuote.pence:null):raCollectOld.repairWayFee(m)};
function raCollectionAlternatives(){
 const methods=repairMethodList();
 return ['store','postal'].filter(m=>methods.some(x=>x[0]===m));
}
function raCollectionUnavailableMessage(error,code){
 const reason=String(error||'');
 if(code==='outside_service_area')return {kind:'outside',text:'Outside our collection area'};
 if(code==='postcode_unverified')return {kind:'unknown',text:'Postcode not verified. Check it or contact the shop.'};
 if(code==='coverage_unavailable')return {kind:'unknown',text:'Collection cannot be checked right now. Try again or contact the shop.'};
 if(/outside (?:our |the )?(?:collection|service) area|out of (?:our |the )?(?:range|area)|not covered/i.test(reason))return {kind:'outside',text:'Outside our collection area'};
 if(/could not verify|postcode not found|invalid postcode/i.test(reason))return {kind:'unknown',text:'Postcode not verified. Check it or contact the shop.'};
 return {kind:'unknown',text:'Collection cannot be checked right now. Try again or contact the shop.'};
}
function raCollectionVisible(el,visible){el.hidden=!visible;el.style.display=visible?'':'none'}
function raCollectionResult(result,kind,text){
 const c=kind==='available'?['#ecfdf3','#166534','#bbf7d0']:kind==='outside'?['#fef2f2','#991b1b','#fecaca']:['#fefce8','#854d0e','#fde68a'];
 result.style.cssText='padding:10px 12px;border-radius:10px;background:'+c[0]+';color:'+c[1]+';border:1px solid '+c[2]+';font-size:14px;line-height:1.4';
 result.textContent=text;
}
function raCollectionSuccess(result,q){
 raCollectionResult(result,'available','');
 const fee=q.pence===0?'Free (£0.00)':money(q.pence/100),distance=q.miles===null?'Not available':String(q.miles)+' miles';
 result.innerHTML='<div style="display:flex;align-items:center;gap:6px;font-weight:800;margin-bottom:5px"><span aria-hidden="true">✓</span> Collection available</div>'+
 '<table style="width:100%;border-collapse:collapse;font-size:13px;line-height:1.3"><tbody><tr><th scope="row" style="padding:5px 5px 5px 0;text-align:left;font-weight:500">Collection fee</th><td style="text-align:right;font-weight:800">'+esc(fee)+'</td></tr>'+
 '<tr style="border-top:1px solid #bbf7d0"><th scope="row" style="padding:5px 5px 5px 0;text-align:left;font-weight:500">Distance <small style="color:inherit">(straight-line)</small></th><td style="text-align:right;font-weight:800">'+esc(distance)+'</td></tr></tbody></table>';
}
function raCollectionCloseDialog(){
 if(!raCollectDialog)return;
 const d=raCollectDialog;raCollectDialog=null;raCollectQuoteEpoch++;
 d._raAbort?.abort();if(d.open&&typeof d.close==='function')d.close();d.remove();
}
function raCollectionPopup(){
 if(!raCollectionActive())return;
 if(raCollectDialog){raCollectDialog.querySelector('[data-ra-pc]')?.focus();return}
 const main=raCollectionBranch();
 if(main<0||repairPriceAt(main)===null){toast('Collection is not available for this repair at the main branch. Please choose another method.');return}
 S.branch=main;S.repairPrice=repairPriceAt(main);
 const d=document.createElement('dialog');d.id='ra-collection-postcode';d.setAttribute('aria-labelledby','ra-collection-title');
 d.style.cssText='border:0;border-radius:14px;padding:0;width:min(calc(100% - 24px),400px);max-width:calc(100% - 24px);max-height:90vh;max-height:90dvh;overflow:auto;box-shadow:0 16px 70px #0006;color:inherit;background:white;margin:auto';
 d.innerHTML='<form class="card stack" data-ra-collection-form style="margin:0;border:0;padding:16px;gap:10px"><div class="row" style="gap:10px"><span style="display:grid;place-items:center;background:var(--soft);border-radius:10px;width:38px;height:38px;flex:none" aria-hidden="true">'+ic('truck')+'</span><h2 id="ra-collection-title" style="font-size:22px;line-height:1.2;flex:1">Collection postcode</h2><button type="button" class="iconbtn" data-ra-cancel aria-label="Close postcode check" style="width:44px;height:44px;padding:0;font-size:26px">×</button></div>'+
 '<div class="field"><label for="ra-collection-pc">Your postcode</label><input id="ra-collection-pc" class="fieldinput" data-ra-pc autocomplete="postal-code" autocapitalize="characters" maxlength="10" placeholder="e.g. BB11 1NH" value="'+esc(S.form.postcode||'')+'"></div>'+
 '<div role="status" aria-live="polite" data-ra-result hidden style="display:none"></div><button class="btn full" type="submit" data-ra-check>Check availability</button><button class="btn full" type="button" data-ra-continue hidden style="display:none">Continue to address</button><div class="stack" data-ra-alts hidden style="display:none;gap:6px">'+raCollectionAlternatives().map(m=>'<button class="btn outline full" type="button" data-ra-alt="'+m+'">'+(m==='store'?'Visit our store':'Postal repair')+'</button>').join('')+'</div></form>';
 document.body.append(d);raCollectDialog=d;
 const form=d.querySelector('form'),input=d.querySelector('[data-ra-pc]'),result=d.querySelector('[data-ra-result]'),check=d.querySelector('[data-ra-check]'),next=d.querySelector('[data-ra-continue]'),alts=d.querySelector('[data-ra-alts]');
 let accepted=null,pendingPostcode='';
 const invalidate=()=>{raCollectQuoteEpoch++;d._raAbort?.abort();accepted=null;pendingPostcode='';raCollectionVisible(next,false);raCollectionVisible(alts,false);raCollectionVisible(check,true);check.disabled=false;raCollectionVisible(result,false);result.textContent=''};
 input.addEventListener('input',()=>{const pc=compactPostcode(input.value);if((accepted&&compactPostcode(accepted.pc)===pc)||(pendingPostcode&&pendingPostcode===pc))return;invalidate()});
 form.addEventListener('submit',async e=>{
  e.preventDefault();e.stopPropagation();
  if(accepted&&accepted.context===raCollectionContext()&&compactPostcode(accepted.pc)===compactPostcode(input.value))return;
  if(pendingPostcode&&pendingPostcode===compactPostcode(input.value))return;
  invalidate();const pc=raCollectionPc(input.value);if(!pc){raCollectionVisible(result,true);raCollectionResult(result,'unknown','Enter a valid full UK postcode.');input.focus();return}
  input.value=pc;const context=raCollectionContext(),ticket=++raCollectQuoteEpoch,controller=new AbortController();d._raAbort=controller;pendingPostcode=compactPostcode(pc);
  check.disabled=true;raCollectionVisible(result,true);raCollectionResult(result,'unknown','Checking collection availability…');
  const timer=setTimeout(()=>controller.abort(),15000);
  try{
   const q=await postShop({action:'repair_quote',method:'collect',address:{postcode:pc,town:''}},controller.signal);
   if(raCollectDialog!==d||ticket!==raCollectQuoteEpoch||!raCollectionActive()||raCollectionContext()!==context||compactPostcode(input.value)!==compactPostcode(pc))return;
   if(q?.available!==true||q.method!=='collect'||!Number.isSafeInteger(q.feePence)||q.feePence<0){
    const failure=Error(q?.reason||q?.error||'Collection unavailable');
    failure.raQuoteCode=q?.reason_code;throw failure;
   }
   accepted={pc,context,pence:q.feePence,miles:typeof q.miles==='number'&&Number.isFinite(q.miles)&&q.miles>=0?q.miles:null};
   raCollectionSuccess(result,accepted);raCollectionVisible(check,false);check.disabled=true;raCollectionVisible(next,true);next.focus();
  }catch(e){
   if(raCollectDialog!==d||ticket!==raCollectQuoteEpoch)return;
   const notice=raCollectionUnavailableMessage(e?.message,e?.raQuoteCode);raCollectionVisible(result,true);raCollectionResult(result,notice.kind,notice.text);raCollectionVisible(alts,true);
  }finally{clearTimeout(timer);if(raCollectDialog===d&&ticket===raCollectQuoteEpoch){pendingPostcode='';check.disabled=!!accepted}}
 });
 next.addEventListener('click',()=>{
  if(!accepted||!raCollectionActive()||accepted.context!==raCollectionContext()||compactPostcode(input.value)!==compactPostcode(accepted.pc))return;
  // A changed postcode always discards previous address, time, quote and payment. Never copy a stale list.
  const same=compactPostcode(S.form.postcode)===compactPostcode(accepted.pc),sameFee=same&&S.collectionQuote?.pence===accepted.pence;
  if(!same)raCollectionClearAddress();else if(!sameFee)raCollectionClearPayment();
  S.form.postcode=accepted.pc;S.collectionQuote={postcode:compactPostcode(accepted.pc),context:accepted.context,pence:accepted.pence,miles:accepted.miles};
  S.wayQuote={key:repairWayKey(),pence:accepted.pence,miles:accepted.miles};
  raCollectionCloseDialog();go(wizardPath(4));void lookupPostcode();
 });
 for(const b of d.querySelectorAll('[data-ra-alt]'))b.addEventListener('click',()=>{const m=b.dataset.raAlt;raCollectionCloseDialog();chooseMethod(m);go(wizardPath(3))});
 d.querySelector('[data-ra-cancel]').addEventListener('click',raCollectionCloseDialog);
 d.addEventListener('cancel',e=>{e.preventDefault();raCollectionCloseDialog()});
 if(typeof d.showModal==='function')d.showModal();else{d.setAttribute('open','');d.style.position='fixed';d.style.inset='0';d.style.margin='auto';d.style.zIndex='10000'}
 input.focus();
}
function raCollectionRouteAllowed(step){
 if(step<4||!raCollectionActive())return true;
 if(!raCollectionQuoteReady()){go(wizardPath(3));return false}
 if(step>4&&!raCollectionAddressReady()){go(wizardPath(4));return false}
 if(step>5&&!raCollectionAppointmentReady()){go(wizardPath(5));return false}
 if(step>6&&!validateContact()){go(wizardPath(6));return false}
 return true;
}
nextStep=function(){if(raCollectionActive()&&S.step===3){if(!raCollectionQuoteReady())return raCollectionPopup();return go(wizardPath(4))}return raCollectOld.nextStep()};
prevStep=function(){if(raCollectionActive()&&S.step>=4&&S.step<=7)return go(wizardPath(S.step-1));return raCollectOld.prevStep()};
quoteRepairWay=async function(){if(!raCollectionActive())return raCollectOld.quoteRepairWay();if(raCollectionQuoteReady())return true;toast('Please check your collection postcode again.');go(wizardPath(3));return false};
lookupPostcode=async function(){
 if(!raCollectionActive())return raCollectOld.lookupPostcode();
 if(!raCollectionQuoteReady())return raCollectionPopup();
 const typed=S.form.postcode,asked=compactPostcode(typed),ticket=++raCollectAddressEpoch;
 const state=S.addressLookup?.postcode===asked?S.addressLookup:{postcode:asked,rows:[],selected:null,manual:false,town:''};
 state.status='loading';S.addressLookup=state;if(S.view==='wizard'&&S.step===4)rerender();
 try{
  const r=await fetch('/shop-postcode.php?postcode='+encodeURIComponent(typed),{headers:{Accept:'application/json'},cache:'no-store'}),j=await r.json().catch(()=>({}));
  if(ticket!==raCollectAddressEpoch||!raCollectionActive()||compactPostcode(S.form.postcode)!==asked||!raCollectionQuoteReady())return;
  if(!r.ok||compactPostcode(j.data?.postcode)!==asked)throw Error();
  const rows=(Array.isArray(j.data.addresses)?j.data.addresses:[]).filter(a=>a&&typeof a.line1==='string'&&a.line1.trim()&&typeof a.town==='string'&&typeof a.label==='string'&&compactPostcode(a.postcode)===asked).slice(0,250);
  const oldRow=state.selected!==null?state.rows[state.selected]:null,selected=oldRow?rows.findIndex(a=>a.line1===oldRow.line1&&a.town===oldRow.town):-1;
  S.addressLookup={postcode:asked,rows,selected:selected>=0?selected:null,manual:state.manual,town:typeof j.data.town==='string'?j.data.town:'',status:'ready'};
  if(S.view==='wizard'&&S.step===4)rerender();
 }catch{if(ticket===raCollectAddressEpoch&&raCollectionActive()&&compactPostcode(S.form.postcode)===asked){state.status='unavailable';if(S.view==='wizard'&&S.step===4)rerender()}}
};
pickAddress=function(value){
 if(!raCollectionActive())return raCollectOld.pickAddress(value);
 const f=S.addressLookup;if(!f||f.postcode!==compactPostcode(S.form.postcode)||!raCollectionQuoteReady()||value==='')return;
 const manual=value==='manual',index=/^\d+$/.test(String(value))?Number(value):-1,a=manual?null:f.rows[index];if(!manual&&!a)return;
 if(a){
  S.form.house='';S.form.street=a.line1.trim();S.form.address2='';S.form.town=a.town.trim();S.form.county='';f.selected=index;f.manual=false;S.form.addressPicked=true;
 }else{if(f.selected!==null||!f.manual)Object.assign(S.form,{house:'',street:'',address2:'',town:f.town||'',county:''});f.selected=null;f.manual=true;S.form.addressPicked=false}
 S.collectionAddressKey='';raCollectionResetVisit();rerender();
};
function raCollectionAddressLine(){return [[S.form.house,S.form.street].map(v=>String(v||'').trim()).filter(Boolean).join(' '),S.form.address2,S.form.town,S.form.postcode].map(v=>String(v||'').trim()).filter(Boolean).join(', ')}
function raCollectionAddressOptions(){
 const f=S.addressLookup||{postcode:compactPostcode(S.form.postcode),rows:[],selected:null,manual:false,status:'loading'},selected=f.selected!==null?f.rows[f.selected]:null,showFields=f.manual===true;
 return '<div class="field" id="address-choices"><label for="address-pick">Address</label><select id="address-pick" class="fieldinput" data-address-pick><option value="" disabled '+(!f.manual&&!selected?'selected':'')+'>Select your address</option>'+f.rows.map((a,i)=>'<option value="'+i+'" '+(f.selected===i?'selected':'')+'>'+esc(a.label)+'</option>').join('')+'<option value="manual" '+(f.manual?'selected':'')+'>My address is not listed</option></select></div>'+
 (f.status==='loading'?'<small role="status">Loading addresses…</small>':f.status==='unavailable'?'<div class="row between"><small role="status">Could not load addresses.</small>'+link('Try again','addresslookup')+'</div>':!f.rows.length?'<small role="status">No addresses listed for this postcode.</small>':'')+
 (showFields?'<div class="stack" data-ra-manual-address style="gap:10px">'+field('House number or building name *','house','House or flat number')+field('Street address *','street','Street name')+field('Address line 2 (optional)','address2','Apartment or area')+'<div class="formgrid">'+field('Town / city *','town','Town or city')+field('County (optional)','county','County')+'</div></div>':'');
}
function raCollectionAddressPage(){
 const q=S.collectionQuote;
 return '<div class="card stack" style="gap:12px"><div class="row between"><span><label for="ra-address-postcode"><small>Postcode</small></label><br><input id="ra-address-postcode" readonly aria-readonly="true" style="border:0;background:transparent;font:inherit;font-weight:750;width:9ch;padding:0" value="'+esc(S.form.postcode||'')+'"></span>'+link('Change postcode','ra-collection-change-postcode')+'</div><div class="listline"><span>Collection fee</span><b>'+esc(q?.pence===0?'Free':money(q.pence/100))+'</b></div>'+raCollectionAddressOptions()+btn('Continue to collection time','ra-collection-address-next','full')+'</div>';
}
function raCollectionContactPage(){
 if(S.form.last?.trim()){S.form.first=[S.form.first,S.form.last].filter(Boolean).join(' ');S.form.last=''}
 return '<div class="card stack" style="gap:10px">'+field('Full name *','first','Full name')+field('Email *','email','you@example.co.uk','email')+field('Mobile number *','phone','07XXX XXXXXX','tel')+'<div class="field"><label for="ra-collection-notes">Notes (optional)</label><textarea id="ra-collection-notes" data-field="notes" placeholder="Notes for the shop">'+esc(S.form.notes||'')+'</textarea></div></div>'+btn('Continue to payment','details-next','full');
}
wizard=function(){
 if(!raCollectionActive()||![4,5,6,7].includes(S.step))return raCollectOld.wizard();
 const step=S.step,names=['Device','Repair service','Repair method','Collection address','Collection time','Contact details','Review & payment'],title={4:'Collection address',5:'Choose a collection time',6:'Your contact details',7:'Review & payment'}[step],icon={4:'pin',5:'calendar',6:'user',7:'shield'}[step],body={4:raCollectionAddressPage,5:appointment,6:raCollectionContactPage,7:repairCheckout}[step]();
 return '<div class="pagebg"><div class="wrap wizard"><button class="link" '+act('prev')+'>'+ic('left')+' Go Back</button><div style="margin:12px 0">'+progress(step,7,names)+'</div><div class="row" style="gap:10px;align-items:center;padding:4px 0 8px"><span aria-hidden="true" style="background:var(--soft);border-radius:10px;width:40px;height:40px;display:grid;place-items:center;flex:none">'+ic(icon)+'</span><h1 style="font-size:clamp(22px,5vw,30px)">'+title+'</h1></div><div class="wizgrid" style="margin-top:12px"><div class="stack" style="gap:12px">'+body+'</div>'+flowSummary()+'</div></div></div>';
};
// Server-configured collection windows; legacy fallback uses actual slot starts only.
function raCollectionReadWindows(found,from){
 const data=found.collection_windows;
 if(data!==undefined){
  if(!data||!(/^[0-9a-f]{64}$/.test(data.version||''))||!data.days||!Array.isArray(data.days[from]))throw Error('Invalid collection windows');
  const days=new Map();
  for(const [day,list] of Object.entries(found.days))if(/^\d{4}-\d{2}-\d{2}$/.test(day)&&Array.isArray(list)&&!Array.isArray(data.days[day]))throw Error('Missing collection day');
  for(const [day,rows] of Object.entries(data.days)){
   if(!/^\d{4}-\d{2}-\d{2}$/.test(day)||!Array.isArray(rows)||!Array.isArray(found.days[day]))throw Error('Invalid collection day');
   const seen=new Set(),windows=[];for(const w of rows){
    if(!w||typeof w.id!=='string'||!(/^[a-z0-9_-]{1,64}$/.test(w.id))||seen.has(w.id)||typeof w.label!=='string'||!w.label.trim()||w.label.length>80||!raValidWindowTime(w.start)||!raValidWindowTime(w.end)||w.end<w.start||typeof w.available!=='boolean')throw Error('Invalid collection range');
    seen.add(w.id);windows.push({id:w.id,label:w.label,start:w.start,end:w.end,available:w.available});
   }days.set(day,{version:data.version,windows});
  }return {version:data.version,days};
 }
 if(raCollectWindowVersionSeen)throw Error('Collection windows are missing');
 const days=new Map();for(const [day,list] of Object.entries(found.days))if(/^\d{4}-\d{2}-\d{2}$/.test(day)&&Array.isArray(list)){
  const windows=[];for(const id of ['morning','afternoon','evening']){const times=list.filter(t=>raValidWindowTime(t)&&raLegacyWindow(t)===id).sort();if(times.length)windows.push({id,label:raLegacyWindowLabel(id),start:times[0],end:times.at(-1),available:true,legacy:true})}
  days.set(day,{version:'',windows});
 }return {version:'',days};
}
loadVisitTimes=async function(){
 if(!raCollectionActive())return raCollectOld.loadVisitTimes();if(!raCollectionAddressReady())return;
 const missing=[0,1,2].map(i=>S.dateStart+i).find(i=>i<60&&dates()[i]&&!raCollectFetchedDays.has(dates()[i].iso)),branch=storeList[S.branch]?.id;
 if(missing===undefined||!branch||S.visitError)return;
 const from=dates()[missing].iso,epoch=raCollectVisitEpoch,tag=branch+'|'+from;if(raCollectVisitPending?.tag===tag&&raCollectVisitPending.epoch===epoch)return;
 const pending={tag,epoch};raCollectVisitPending=pending;
 try{
  const response=await fetch('/shop-catalogue.php?times=1&branch='+encodeURIComponent(branch)+'&from='+encodeURIComponent(from),{cache:'no-store'});if(!response.ok)throw Error();
  const found=await response.json();if(!found.days||!Array.isArray(found.days[from]))throw Error();
  if(epoch!==raCollectVisitEpoch||!raCollectionActive()||storeList[S.branch]?.id!==branch||!raCollectionAddressReady())return;
  const metadata=raCollectionReadWindows(found,from);
  if(raCollectWindowVersionSeen!==null&&raCollectWindowVersionSeen!==metadata.version){raCollectFetchedDays.clear();raCollectWindows.clear();visitTimes.clear();raCollectionClearWindow();raCollectionClearPayment()}
  raCollectWindowVersionSeen=metadata.version;visitHours.set(branch,found.hours===true);
  for(const [day,windows] of metadata.days){visitTimes.set(branch+'|'+day,found.days[day].filter(raValidWindowTime));raCollectWindows.set(day,windows);raCollectFetchedDays.add(day)}
  if(!S.visitPicked){const first=dates().findIndex((d,i)=>raCollectionWindowsFor(i)?.windows.some(w=>w.available));if(first>=0){S.dateIndex=first;S.dateStart=Math.min(57,first)}}
 }catch{if(epoch===raCollectVisitEpoch&&raCollectionActive())S.visitError=true}
 finally{if(raCollectVisitPending===pending)raCollectVisitPending=null;if(epoch===raCollectVisitEpoch&&raCollectionActive()&&S.view==='wizard'&&S.step===5)rerender()}
};
appointmentLabel=function(){if(!raCollectionActive())return raCollectOld.appointmentLabel();const w=raCollectionWindowSelection();return raCollectionSlotReady()?dates()[S.dateIndex].full+' · '+w.label+' ('+raCollectionWindowRange(w)+')':'No collection window chosen'};
appointment=function(){
 if(!raCollectionActive())return raCollectOld.appointment();
 loadVisitTimes();const d=dates(),data=S.visitError?null:raCollectionWindowsFor();
 const choices=(data?.windows||[]).map(w=>{const selected=S.collectionWindow===w.id&&S.collectionWindowVersion===data.version;return '<button type="button" class="choice '+(selected?'active':'')+'" data-action="ra-collection-window" data-value="'+esc(w.id)+'" aria-pressed="'+selected+'" '+(w.available?'':'disabled')+' style="display:grid;grid-template-columns:1fr auto;gap:6px;text-align:left"><b>'+esc(w.label)+'</b><b>'+esc(raCollectionWindowRange(w))+'</b><small>'+esc(w.available?(w.legacy?'Available start times':'Available'):'Unavailable')+'</small></button>'}).join('');
 const note=S.visitError?'Could not load collection times.':!data?'Checking availability…':!data.windows.some(w=>w.available)?'No collection times available on this date.':'';
 return '<div class="card stack" style="gap:12px"><div class="row between"><button class="arrow" aria-label="Previous dates" data-action="date-arrow" data-value="-1" '+(S.dateStart===0?'disabled':'')+'>‹</button>'+d.slice(S.dateStart,S.dateStart+3).map((x,i)=>'<button class="datebtn '+(S.dateIndex===S.dateStart+i?'active':'')+'" data-action="date-select" data-value="'+(S.dateStart+i)+'"><span>'+esc(x.day)+'</span><b>'+esc(x.num)+'</b></button>').join('')+'<button class="arrow" aria-label="Next dates" data-action="date-arrow" data-value="1" '+(S.dateStart>=57?'disabled':'')+'>›</button></div><b>'+esc(d[S.dateIndex].full)+'</b>'+choices+(note?'<p role="status">'+note+'</p>':'')+'<small>Your preferred window is subject to shop confirmation.</small>'+(S.visitError?btn('Try again','visit-retry','outline'):'')+(raCollectionSlotReady()?btn('Continue to contact details','next','full'):'')+'</div>';
};
function raPaymentChoice(title,desc,icon,selected,action,value,price='',badge=''){
 return choice(title,desc,icon,selected,action,value,price,badge).replace(/^<button /,'<button aria-pressed="'+(selected?'true':'false')+'" ');
}
function raPaymentBadge(id){
 const labels={card:'VISA · MC',klarna:'Klarna',apple_pay:'Apple Pay',google_pay:'G Pay'},colour=id==='klarna'?'#ffc3d8':'#f6f8f4';
 return '<span aria-hidden="true" style="display:grid;place-items:center;flex:none;min-width:60px;height:44px;padding:4px 6px;background:'+colour+';border:1px solid #dce3d8;border-radius:9px;color:#161b17;font-size:12px;font-weight:850;line-height:1.15;text-align:center">'+labels[id]+'</span>';
}
function raOnlineMethodCards(methods){
 return methods.map(id=>{const [title,desc,icon]=raOnlinePaymentLabels[id],selected=S.repairPaymentMethod===id&&(raCollectionActive()||S.repairPaymentChoice==='online');
  const help=id==='card'?'Enter card details securely on Stripe checkout.':id==='klarna'?'Review Klarna terms and eligibility on secure checkout.':'Use this wallet if Stripe confirms it is available on your device.';
  return raPaymentChoice(title,desc,icon,selected,'ra-repair-payment-method',id,'',raPaymentBadge(id))+(selected?'<div role="status" data-ra-payment-method-info style="padding:4px 12px;color:var(--muted);font-size:13px">'+esc(help)+'</div>':'');
 }).join('');
}
function raNormalPaymentPanel(){
 const f=raNormalPaymentContract(),pence=raCollectionTotalPence(),online=f.online&&pence>=30&&f.methods.length>0;
 const deferredSelected=f.deferred&&S.repairPaymentChoice===f.deferredChoice,onlineSelected=online&&S.repairPaymentChoice==='online'&&(SHOP.repairWays?.inlineRepair===true||f.methods.includes(S.repairPaymentMethod));
 const title=S.method==='store'?'Pay at Store':'Arrange payment with the shop',desc=S.method==='store'?'Pay when you visit the selected branch.':'The shop will confirm how to pay.';
 if(!f.deferred&&!online)return '<div class="card stack" role="alert"><h2>Payment unavailable</h2><p>Contact the shop or choose another repair method.</p></div>';
 return '<div class="card stack" style="gap:10px"><h2>Payment method</h2>'+
 (f.deferred?raPaymentChoice(title,desc,'store',deferredSelected,'ra-repair-deferred-payment',f.deferredChoice):'')+
 (online?(SHOP.repairWays.inlineRepair?raOnlineChoice(S.repairPaymentChoice):raOnlineMethodCards(f.methods)+'<small>Choose a preferred method. Stripe confirms availability on secure checkout.</small>'):'')+
 (deferredSelected?'<div class="listline"><b>Pay today</b><b>£0.00</b></div><div class="listline"><span>Estimated balance</span><b>'+money(pence/100)+'</b></div>':onlineSelected?'<div class="listline"><b>Estimated payment total</b><b>'+money(pence/100)+'</b></div>':'')+'</div>';
}
function raCollectionPaymentPanel(){
 const total=raCollectionTotalPence();
 if(!raCollectionPaymentRequired())return '<div class="card stack"><h2>Payment</h2><p>Nothing is taken online. The shop will tell you how to pay.</p><div class="listline"><b>Pay today</b><b>£0.00</b></div><div class="listline"><span>Estimated total to pay the shop</span><b>'+money(total/100)+'</b></div></div>';
 if(!raCollectionOnlineAvailable()||total<30)return '<div class="card stack" role="alert"><h2>Online payment setup is not ready</h2><p>Collection requires payment. Choose another repair method or contact the shop.</p><div class="listline"><span>10% deposit when available</span><b>'+money(raCollectionDue('deposit',total)/100)+'</b></div><div class="listline"><span>Full payment when available</span><b>'+money(total/100)+'</b></div></div>';
 if(repairFulfilmentFor('collect')?.inlineElements===true)return raAmountTabs(total);
 const deposit=raCollectionDue('deposit',total),selected=S.collectionPaymentChoice,due=raCollectionDue(selected,total),methods=raCollectionPaymentMethods();
 return '<div class="card stack" style="gap:10px"><h2>Payment amount</h2>'+
  (deposit>=30?raPaymentChoice('10% deposit','Remaining balance '+money((total-deposit)/100)+' later.','card',selected==='deposit','ra-collection-payment','deposit',money(deposit/100)):'')+
  raPaymentChoice('Pay in full','Full estimated repair and collection total.','card',selected==='full','ra-collection-payment','full',money(total/100))+
  (due>=30?'<div class="listline"><b>Pay today</b><b>'+money(due/100)+'</b></div><div class="listline"><span>Remaining balance</span><b>'+money((total-due)/100)+'</b></div>':'<small role="status">Select an amount (minimum £0.30).</small>')+'</div>'+(methods===null?'<div class="card"><small>Eligible payment methods are confirmed on the secure Stripe checkout page.</small></div>':methods.length?'<div class="card stack" style="gap:10px"><h2>Payment method</h2>'+raOnlineMethodCards(methods)+'<small>Choose a preferred method. Stripe confirms availability on secure checkout.</small></div>':'<div class="card" role="alert"><b>No online payment method is available.</b><p>Contact the shop or choose another repair method.</p></div>');
}
repairWayPanel=function(total){
 if(!raCollectionActive())return raCollectOld.repairWayPanel(total);
 return '<div class="card stack" style="gap:10px"><div class="row between"><h2>Collection details</h2>'+link('Edit method','edit-method')+'</div><div class="row between"><b>Address</b>'+link('Edit address','ra-collection-edit-address')+'</div><p style="overflow-wrap:anywhere">'+esc(raCollectionAddressLine())+'</p><div class="row between" data-requested-time><b>Preferred collection time</b>'+link('Edit time','edit-appointment')+'</div><p>'+esc(appointmentLabel())+'</p><small>The shop will contact you to confirm the time.</small></div>'+raCollectionPaymentPanel();
};
repairCheckout=function(){
 if(!raCollectionActive()){
  const f=raNormalPaymentContract();if(!f)return raCollectOld.repairCheckout();
  const online=S.repairPaymentChoice==='online',ready=validateContact()&&raNormalPaymentReady();
  const address=S.method!=='store'?'<div class="card stack"><div class="row between"><h2>'+(S.method==='home'?'At-home repair':'Postal repair')+'</h2>'+link('Edit address','editdetails')+'</div><p>'+esc(raCollectionAddressLine())+'</p><small>'+esc(repairWayNext())+'</small></div>':'';
  return contactSummary()+voucherPanel()+address+raNormalPaymentPanel()+termsBox()+'<button type="button" class="btn full" data-action="submitrepair" '+(ready?'':'disabled')+'>'+(online?'Continue to secure payment':'Send repair request')+'</button>';
 }
 const ready=raCollectionQuoteReady()&&raCollectionAddressReady()&&raCollectionAppointmentReady()&&validateContact()&&raCollectionPaymentReady();
 return contactSummary()+voucherPanel()+repairWayPanel(repairTotal())+termsBox()+
  '<button type="button" class="btn full" data-action="submitrepair" '+(ready?'':'disabled')+'>'+(raCollectionPaymentRequired()?'Continue to secure payment':'Send repair request')+'</button>';
};
flowSummary=function(){
 let html=raCollectOld.flowSummary();
 if(!raCollectionActive())return raNormalPaymentContract()?html.replace(' No payment is taken online.',' Choose how to pay at checkout.'):html;
 if(!raCollectionQuoteReady())html=html.replace('Estimated total','Repair estimate (collection charge not checked)');
 if(raCollectionPaymentRequired())html=html.replace(' No payment is taken online.',' Pay a deposit or the full amount online to request collection.');
 return html;
};
action=function(a,v,el){
 if(S.flow==='repair'&&S.step===7){
  if(a==='ra-online'&&raNormalPaymentContract()?.online){S.repairPaymentChoice='online';S.repairPaymentMethod='';S.terms=false;return rerender()}
  if(a==='ra-repair-payment-method'){
   const methods=raCurrentRepairPaymentMethods();if(!methods?.includes(v)||(!raCollectionActive()&&(!raNormalPaymentContract()?.online||raCollectionTotalPence()<30)))return;
   if(raCollectionActive()&&!raCollectionOnlineAvailable())return;
   S.repairPaymentMethod=v;S.repairPaymentChoice='online';S.terms=false;return rerender();
  }
  if(a==='ra-repair-deferred-payment'){const f=raNormalPaymentContract();if(!f?.deferred||v!==f.deferredChoice)return;S.repairPaymentChoice=v;S.repairPaymentMethod='';S.terms=false;return rerender()}
  if(a==='submitrepair'&&!raCollectionActive()&&raNormalPaymentContract()&&!raNormalPaymentReady())return toast('Choose an available payment method.');
 }
 if(S.flow==='repair'&&a==='method'&&v==='collect'&&S.step===3){
  if(S.method!=='collect')chooseMethod('collect');rerender();return raCollectionPopup();
 }
 if(raCollectionActive()){
  if(a==='ra-collection-change-postcode')return raCollectionPopup();
  if(a==='ra-collection-address-next'){
   if(!raCollectionQuoteReady())return raCollectionPopup();
   if(!raCollectionAddressChosen())return toast('Select your address or choose My address is not listed.');
   if(!validAddress())return toast('Enter a complete collection address.');
   const key=raCollectionAddressKey();if(key!==S.collectionAddressKey)raCollectionResetVisit();S.collectionAddressKey=key;return go(wizardPath(5));
  }
  if(a==='next'&&S.step===3)return nextStep();
  if(a==='ra-collection-window'&&S.step===5){const data=raCollectionWindowsFor(),w=data?.windows.find(w=>w.id===v&&w.available);if(!w||S.visitError)return;S.collectionWindow=w.id;S.collectionWindowVersion=data.version;S.visitTime=(dayTimes(S.dateIndex)||[]).find(t=>t>=w.start&&t<=w.end)||w.start;S.visitPicked=true;S.collectionAppointmentKey='';raCollectionClearPayment();return rerender()}
  if(a==='next'&&S.step===5){
   if(!raCollectionSlotReady())return toast('Choose an available collection date and time.');
   const key=raCollectionSlotKey();if(S.collectionAppointmentKey!==key)raCollectionClearPayment();S.collectionAppointmentKey=key;return go(wizardPath(6));
  }
  if(a==='details-next'&&S.step===6){
   if(!raCollectionAppointmentReady())return go(wizardPath(5));
   if(!validateContact())return toast('Enter your name, a valid email and mobile number, to continue.');
   return go(wizardPath(7));
  }
  if(a==='ra-collection-edit-address')return go(wizardPath(4));
  if(a==='ra-collection-payment'){
   if(!raCollectionPaymentRequired()||!raCollectionOnlineAvailable()||!['deposit','full'].includes(v)||raCollectionDue(v)<30)return;
   S.collectionPaymentChoice=v;S.terms=false;return rerender();
  }
  if(a==='submitrepair'){
   if(!raCollectionQuoteReady())return raCollectionPopup();
   if(!raCollectionAddressReady())return go(wizardPath(4));
   if(!raCollectionAppointmentReady())return go(wizardPath(5));
   if(!raCollectionPaymentReady())return toast('Choose an available secure payment option before continuing.');
  }
  if(['date-arrow','date-select','time-arrow','visit-retry'].includes(a)&&S.step===5){raCollectionClearWindow();raCollectionClearPayment()}
  if(['repair-service','quality','select-model'].includes(a)&&S.step<=2)raCollectionClear(true);
 }
 return raCollectOld.action(a,v,el);
};
document.addEventListener('input',e=>{
 if(!raCollectionActive())return;
 const key=e.target.dataset?.field;if(!key||String(S.form[key]||'')===e.target.value)return;
 if(['house','street','address2','town','county'].includes(key)&&S.step===4){S.collectionAddressKey='';raCollectionResetVisit()}
 if(['first','last','email','phone','notes'].includes(key)&&S.step===6)S.terms=false;
},true);
document.addEventListener('change',e=>{if(raCollectionActive()&&e.target.dataset?.offer)raCollectionClearPayment()},true);
