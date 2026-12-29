// PhoneLabs signed testweb only. Loaded after the shared local-booking extension.
// The postcode/fee/slot/payment decisions remain on the server. No live request is sent by the postcode popup.
const raCollectOld = {action, wizard, chooseMethod, nextStep, prevStep, repairWayKey, repairWayFee, repairMethodList,
 quoteRepairWay, lookupPostcode, pickAddress, repairWayPanel, repairCheckout, flowSummary, initializeBooking, resetVisit, loadVisitTimes, appointment, appointmentLabel};
let raCollectDialog=null,raCollectQuoteEpoch=0,raCollectAddressEpoch=0,raCollectVisitEpoch=0,raCollectVisitPending=null;
const raCollectFetchedDays=new Set();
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
function raCollectionAddressReady(){return raCollectionQuoteReady()&&validAddress()&&S.collectionAddressKey===raCollectionAddressKey()}
function raWindow(t){const h=Number(t.slice(0,2));return h<12?'morning':h<17?'afternoon':'evening'}
function raWindowLabel(w){return ({morning:'Morning',afternoon:'Afternoon',evening:'Evening'})[w]||''}
function raCollectionSlotKey(){return raCollectionSlotReady()?dates()[S.dateIndex].iso+' '+S.collectionWindow:''}
function raCollectionSlotReady(){return !!(raCollectionAddressReady()&&raCollectFetchedDays.has(dates()[S.dateIndex].iso)&&S.collectionWindow&&dayTimes(S.dateIndex)?.some(t=>raWindow(t)===S.collectionWindow))}
function raCollectionAppointmentReady(){return raCollectionSlotReady()&&S.collectionAppointmentKey===raCollectionSlotKey()}
function raCollectionPaymentRequired(){return raCollectionActive()}
function raCollectionOnlineAvailable(){const f=repairFulfilmentFor('collect');return f?.paymentRequired===true&&f.onlinePaymentAvailable===true}
function raCollectionTotalPence(){return Math.round(repairTotal()*100)}
function raCollectionDue(choice,total=raCollectionTotalPence()){return choice==='deposit'?Math.round(total/10):choice==='full'?total:0}
function raCollectionPaymentReady(){return !raCollectionPaymentRequired()||(raCollectionOnlineAvailable()&&['deposit','full'].includes(S.collectionPaymentChoice)&&raCollectionDue(S.collectionPaymentChoice)>=30)}
function raCollectionClearPayment(){S.collectionPaymentChoice='';S.terms=false}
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
 raCollectOld.resetVisit();raCollectVisitEpoch++;raCollectVisitPending=null;raCollectFetchedDays.clear();S.collectionAppointmentKey='';S.collectionWindow='';
};
initializeBooking=function(...args){raCollectOld.initializeBooking(...args);S.collectionQuote=null;S.addressLookup=null;S.collectionAddressKey='';raCollectionClearPayment();raCollectQuoteEpoch++;raCollectAddressEpoch++};
chooseMethod=function(v){
 if(S.flow==='repair'&&S.method!==v&&(S.method==='collect'||v==='collect'))raCollectionClear();
 return raCollectOld.chooseMethod(v);
};
repairMethodList=function(){return raCollectOld.repairMethodList().map(m=>m[0]==='collect'?[m[0],'Collect My Device',m[2],m[3]]:m)};
repairWayKey=function(){return raCollectionActive()?['collect',compactPostcode(S.form.postcode),raCollectionContext()].join('|'):raCollectOld.repairWayKey()};
repairWayFee=function(m=S.method){return m==='collect'&&S.flow==='repair'?(m===S.method&&raCollectionQuoteReady()?S.collectionQuote.pence:null):raCollectOld.repairWayFee(m)};
function raCollectionAlternatives(){
 const methods=repairMethodList();
 return ['store','postal'].filter(m=>methods.some(x=>x[0]===m));
}
function raCollectionUnavailableMessage(error){
 const alternate=raCollectionAlternatives().map(m=>m==='store'?'Visit our store':'Postal repair');
 const extra=alternate.length?' Please choose '+alternate.join(' or ')+'.':' Please contact the shop.';
 return /outside|out of (?:our )?(?:range|area)|not covered|service area/i.test(String(error||''))?
  'Unfortunately, this postcode is outside our collection area.'+extra:
  'We could not confirm collection for this postcode. Check the postcode or try again.'+extra;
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
 d.style.cssText='border:0;border-radius:16px;padding:0;width:min(92vw,440px);max-height:85vh;overflow:auto;box-shadow:0 16px 70px #0006;color:inherit;background:white';
 d.innerHTML='<form class="card stack" data-ra-collection-form style="margin:0;border:0"><h2 id="ra-collection-title">Check your collection postcode</h2><p>Enter your UK postcode to check our collection area and charge.</p>'+
  '<div class="field"><label for="ra-collection-pc">Collection postcode</label><input id="ra-collection-pc" class="fieldinput" data-ra-pc autocomplete="postal-code" maxlength="10" placeholder="e.g. BB11 1NH" value="'+esc(S.form.postcode||'')+'"></div>'+
  '<button class="btn full" type="submit" data-ra-check>Check collection</button><div role="status" aria-live="polite" data-ra-result></div>'+
  '<button class="btn full" type="button" data-ra-continue hidden style="display:none">Continue to address</button><div class="stack" data-ra-alts hidden style="display:none">'+
  raCollectionAlternatives().map(m=>'<button class="btn outline full" type="button" data-ra-alt="'+m+'">'+(m==='store'?'Visit our store':'Postal repair')+'</button>').join('')+
  '</div><button class="btn outline full" type="button" data-ra-cancel>Cancel</button></form>';
 document.body.append(d);raCollectDialog=d;
 const form=d.querySelector('form'),input=d.querySelector('[data-ra-pc]'),result=d.querySelector('[data-ra-result]'),check=d.querySelector('[data-ra-check]'),next=d.querySelector('[data-ra-continue]'),alts=d.querySelector('[data-ra-alts]');
 let accepted=null;
 const invalidate=()=>{raCollectQuoteEpoch++;d._raAbort?.abort();accepted=null;next.hidden=true;next.style.display='none';alts.hidden=true;alts.style.display='none';check.disabled=false;result.textContent=''};
 input.addEventListener('input',invalidate);
 form.addEventListener('submit',async e=>{
  e.preventDefault();e.stopPropagation();invalidate();
  const pc=raCollectionPc(input.value);if(!pc){result.textContent='Enter a valid full UK postcode.';input.focus();return}
  const context=raCollectionContext(),ticket=++raCollectQuoteEpoch,controller=new AbortController();d._raAbort=controller;
  check.disabled=true;result.textContent='Checking collection availability…';
  const timer=setTimeout(()=>controller.abort(),15000);
  try{
   const q=await postShop({action:'repair_quote',method:'collect',address:{postcode:pc,town:''}},controller.signal);
   if(raCollectDialog!==d||ticket!==raCollectQuoteEpoch||!raCollectionActive()||raCollectionContext()!==context||compactPostcode(input.value)!==compactPostcode(pc))return;
   if(q?.available!==true||q.method!=='collect'||!Number.isSafeInteger(q.feePence)||q.feePence<0)throw Error(q?.reason||'Collection unavailable');
   accepted={pc,context,pence:q.feePence,miles:typeof q.miles==='number'&&Number.isFinite(q.miles)&&q.miles>=0?q.miles:null};
   result.textContent='Collection available. '+(q.feePence===0?'Collection charge: Free.':'Collection charge: '+money(q.feePence/100)+'.')+
    (accepted.miles!==null?' About '+accepted.miles+' miles from the shop in a straight line.':'');
   next.hidden=false;next.style.display='';next.focus();
  }catch(e){
   if(raCollectDialog!==d||ticket!==raCollectQuoteEpoch)return;
   result.textContent=raCollectionUnavailableMessage(e?.message);alts.hidden=false;alts.style.display='';
  }finally{clearTimeout(timer);if(raCollectDialog===d&&ticket===raCollectQuoteEpoch)check.disabled=false}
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
 const previous=S.addressLookup;
 // Preserve choices and manually entered address for a repeated lookup of the same postcode.
 try{
  const r=await fetch('/shop-postcode.php?postcode='+encodeURIComponent(typed),{headers:{Accept:'application/json'},cache:'no-store'}),j=await r.json().catch(()=>({}));
  if(ticket!==raCollectAddressEpoch||!raCollectionActive()||compactPostcode(S.form.postcode)!==asked||!raCollectionQuoteReady())return;
  if(!r.ok||compactPostcode(j.data?.postcode)!==asked)throw Error();
  const rows=(Array.isArray(j.data.addresses)?j.data.addresses:[]).filter(a=>a&&typeof a.line1==='string'&&a.line1.trim()&&typeof a.town==='string'&&typeof a.label==='string'&&compactPostcode(a.postcode)===asked).slice(0,250);
  if(j.data.town&&!S.form.town)S.form.town=j.data.town;
  const prior=previous?.postcode===asked&&previous.selected!==null?previous.rows[previous.selected]:null;
  const selected=prior?rows.findIndex(a=>a.line1===prior.line1&&a.town===prior.town): -1;
  S.addressLookup={postcode:asked,rows,selected:selected>=0?selected:null};
  if(S.view==='wizard'&&S.step===4)rerender();
 }catch{if(ticket===raCollectAddressEpoch&&raCollectionActive()&&compactPostcode(S.form.postcode)===asked){S.addressLookup={postcode:asked,rows:[],selected:null};if(S.view==='wizard'&&S.step===4)rerender();toast('We could not load the address list. Please type your address below.')}}
};
pickAddress=function(value){
 if(!raCollectionActive())return raCollectOld.pickAddress(value);
 const f=S.addressLookup;if(!f||f.postcode!==compactPostcode(S.form.postcode)||!raCollectionQuoteReady())return;
 const a=value===''?null:f.rows[Number(value)];
 if(value!==''&&!a)return;
 if(a){
  const line=a.line1.trim(),split=line.match(/^(\d+[A-Za-z]?(?:[-–]\d+[A-Za-z]?)?),?\s+(.+)$/);
  S.form.house=split?split[1]:line;S.form.street=split?split[2]:'';S.form.address2='';S.form.town=a.town||'';S.form.county='';
  f.selected=Number(value);S.form.addressPicked=true;
 }else{if(S.form.addressPicked)Object.assign(S.form,{house:'',street:'',address2:'',town:'',county:''});f.selected=null;S.form.addressPicked=false}
 S.collectionAddressKey='';raCollectionResetVisit();rerender();
 if(a&&!S.form.street)toast('Please check the building and add the street.');
};
function raCollectionAddressPage(){
 const q=S.collectionQuote;
 return '<div class="card stack"><h2>Collection address</h2><p>Choose your address or enter it manually below. The collection charge is based on this checked postcode.</p>'+
  '<div class="field"><label for="ra-address-postcode">Checked postcode</label><div class="row"><input id="ra-address-postcode" class="fieldinput" readonly value="'+esc(S.form.postcode||'')+'">'+btn('Change postcode','ra-collection-change-postcode','outline')+'</div></div>'+
  '<div class="listline"><span>Collection charge</span><b>'+esc(q?.pence===0?'Free':money(q.pence/100))+'</b></div>'+
  addressChoices()+btn('Find address','addresslookup','outline')+field('House number or building name *','house','House or flat number')+
  field('Street address *','street','Street name')+field('Address line 2 (optional)','address2','Apartment or area')+
  '<div class="formgrid">'+field('Town / city *','town','Town or city')+field('County (optional)','county','County')+'</div>'+
  btn('Continue to collection time','ra-collection-address-next','full')+'</div>'
}
function raCollectionContactPage(){
 return '<div class="card stack"><h2>Your contact details</h2><small>Fields marked with * are required.</small><div class="formgrid twocol">'+
  field('First name *','first','First name')+field('Last name *','last','Last name')+'</div>'+
  field('Email address *','email','you@example.co.uk','email')+field('Mobile number *','phone','07XXX XXXXXX','tel')+
  '<div class="field"><label>Additional information (optional)</label><textarea data-field="notes" placeholder="Anything else we should know?">'+esc(S.form.notes||'')+'</textarea></div></div>'+
  btn('Continue to review and payment','details-next','full')
}
wizard=function(){
 if(!raCollectionActive()||![4,6].includes(S.step))return raCollectOld.wizard();
 const step=S.step,isAddress=step===4,names=['Device','Repair service','Repair method','Collection address','Collection time','Contact details','Review & payment'];
 return '<div class="pagebg"><div class="wrap wizard"><button class="link" '+act('prev')+'>'+ic('left')+' Go Back</button><div style="margin:16px 0">'+progress(step,7,names)+'</div>'+
  pageHead(isAddress?'Where should we collect your device?':'Tell us about yourself.',isAddress?'Check the address below, then choose your preferred collection time.':'Enter your contact details so the shop can confirm your request.',isAddress?'pin':'user')+
  '<div class="wizgrid" style="margin-top:22px"><div class="stack">'+(isAddress?raCollectionAddressPage():raCollectionContactPage())+'</div>'+flowSummary()+'</div></div></div>'
};
// Same real branch-capacity endpoint as visits. Track only responses for this current collection address/branch.
loadVisitTimes=async function(){
 if(!raCollectionActive())return raCollectOld.loadVisitTimes();
 if(!raCollectionAddressReady())return;
 const missing=[0,1,2].map(i=>S.dateStart+i).find(i=>i<60&&!raCollectFetchedDays.has(dates()[i].iso)),branch=storeList[S.branch]?.id;
 if(missing===undefined||!branch||S.visitError)return;
 const from=dates()[missing].iso,epoch=raCollectVisitEpoch,tag=branch+'|'+from;
 if(raCollectVisitPending?.tag===tag&&raCollectVisitPending.epoch===epoch)return;
 const pending={tag,epoch};raCollectVisitPending=pending;
 try{
  const response=await fetch('/shop-catalogue.php?times=1&branch='+encodeURIComponent(branch)+'&from='+encodeURIComponent(from),{cache:'no-store'});
  if(!response.ok)throw Error();
  const found=await response.json();if(!found.days||!Array.isArray(found.days[from]))throw Error();
  if(epoch!==raCollectVisitEpoch||!raCollectionActive()||storeList[S.branch]?.id!==branch||!raCollectionAddressReady())return;
  visitHours.set(branch,found.hours===true);
  for(const [day,list] of Object.entries(found.days))if(/^\d{4}-\d{2}-\d{2}$/.test(day)&&Array.isArray(list)){
   visitTimes.set(branch+'|'+day,list.filter(t=>/^\d\d:\d\d$/.test(t)));raCollectFetchedDays.add(day)
  }
  if(!S.visitPicked){const first=dates().findIndex((d,i)=>raCollectFetchedDays.has(d.iso)&&dayTimes(i)?.length);if(first>=0){S.dateIndex=first;S.dateStart=Math.min(57,first)}}
 }catch{if(epoch===raCollectVisitEpoch&&raCollectionActive())S.visitError=true}
 finally{if(raCollectVisitPending===pending)raCollectVisitPending=null;if(epoch===raCollectVisitEpoch&&raCollectionActive()&&S.view==='wizard'&&S.step===5)rerender()}
};
appointmentLabel=function(){if(!raCollectionActive())return raCollectOld.appointmentLabel();return raCollectionSlotReady()?dates()[S.dateIndex].full+' · '+raWindowLabel(S.collectionWindow):'No collection window chosen'};
appointment=function(){
 if(!raCollectionActive())return raCollectOld.appointment();
 loadVisitTimes();const d=dates(),list=S.visitError?undefined:dayTimes(S.dateIndex);
 const choices=['morning','afternoon','evening'].map(w=>{
  const available=Array.isArray(list)&&list.some(t=>raWindow(t)===w);
  return '<button type="button" class="choice '+(S.collectionWindow===w?'active':'')+'" data-action="ra-collection-window" data-value="'+w+'" '+(available?'':'disabled')+'><b>'+raWindowLabel(w)+'</b><small>'+(!Array.isArray(list)?'Checking availability':available?'Available':'Unavailable')+'</small></button>';
 }).join('');
 return '<div class="card stack"><h2>Choose your preferred collection window</h2><p>Your requested window is subject to confirmation by the shop.</p><div class="row between"><button class="arrow" data-action="date-arrow" data-value="-1" '+(S.dateStart===0?'disabled':'')+'>‹</button>'+d.slice(S.dateStart,S.dateStart+3).map((x,i)=>'<button class="datebtn '+(S.dateIndex===S.dateStart+i?'active':'')+'" data-action="date-select" data-value="'+(S.dateStart+i)+'"><span>'+esc(x.day)+'</span><b>'+esc(x.num)+'</b></button>').join('')+'<button class="arrow" data-action="date-arrow" data-value="1" '+(S.dateStart>=57?'disabled':'')+'>›</button></div><b>'+esc(d[S.dateIndex].full)+'</b>'+choices+(S.visitError?btn('Try again','visit-retry','outline'):'')+(raCollectionSlotReady()?btn('Continue to contact details','next','full'):'')+'</div>';
};
function raCollectionPaymentPanel(){
 const total=raCollectionTotalPence();
 if(!raCollectionPaymentRequired())return '<div class="card stack"><h2>Payment</h2><p>Nothing is taken online. The shop will tell you how to pay.</p><div class="listline"><b>Pay today</b><b>£0.00</b></div><div class="listline"><span>Estimated total to pay the shop</span><b>'+money(total/100)+'</b></div></div>';
 if(!raCollectionOnlineAvailable()||total<30)return '<div class="card stack" role="alert"><h2>Online payment setup is not ready</h2><p>A deposit or full payment is required to request collection. Please choose Visit our store or Postal repair, or contact the shop.</p><div class="listline"><span>10% deposit when available</span><b>'+money(raCollectionDue('deposit',total)/100)+'</b></div><div class="listline"><span>Full payment when available</span><b>'+money(total/100)+'</b></div></div>';
 const deposit=raCollectionDue('deposit',total),selected=S.collectionPaymentChoice,due=raCollectionDue(selected,total);
 return '<div class="card stack"><h2>Choose how to pay</h2><p>Pay securely by card, Klarna, Apple Pay or Google Pay where eligible through Stripe. Your collection time is a request until the shop confirms it.</p>'+
  (deposit>=30?choice('Pay a 10% deposit','Pay '+money(deposit/100)+' now, remaining '+money((total-deposit)/100)+' later.','card',selected==='deposit','ra-collection-payment','deposit',money(deposit/100)):'')+
  choice('Pay in full','Pay the full estimated repair and collection total now.','card',selected==='full','ra-collection-payment','full',money(total/100))+
  (due>=30?'<div class="listline"><b>Pay today</b><b>'+money(due/100)+'</b></div><div class="listline"><span>Remaining balance</span><b>'+money((total-due)/100)+'</b></div>':'<p role="status">Choose an available payment option to continue (minimum £0.30).</p>')+'</div>';
}
repairWayPanel=function(total){
 if(!raCollectionActive())return raCollectOld.repairWayPanel(total);
 const a=['house','street','address2','town','postcode'].map(k=>String(S.form[k]||'').trim()).filter(Boolean).join(', '),miles=S.collectionQuote?.miles;
 return '<div class="card stack"><div class="row between"><h2>Collect My Device</h2>'+link('Edit method','edit-method')+'</div><div class="row between"><h3>Collection address</h3>'+link('Edit address','ra-collection-edit-address')+'</div><p>'+esc(a)+'</p>'+
  '<div class="row between" data-requested-time><span>Collection time you asked for</span>'+link('Edit time','edit-appointment')+'</div><b>'+esc(appointmentLabel())+'</b><small>This is a request. The shop will contact you to confirm it.</small>'+
  (typeof miles==='number'?'<small>About '+esc(String(miles))+' miles from the shop in a straight line.</small>':'')+'<p>'+esc(repairWayNext())+'</p></div>'+raCollectionPaymentPanel();
};
repairCheckout=function(){
 if(!raCollectionActive())return raCollectOld.repairCheckout();
 const ready=raCollectionQuoteReady()&&raCollectionAddressReady()&&raCollectionAppointmentReady()&&validateContact()&&raCollectionPaymentReady();
 return contactSummary()+voucherPanel()+repairWayPanel(repairTotal())+termsBox()+
  '<button type="button" class="btn full" data-action="submitrepair" '+(ready?'':'disabled')+'>'+(raCollectionPaymentRequired()?'Continue to secure payment':'Send repair request')+'</button>';
};
flowSummary=function(){
 let html=raCollectOld.flowSummary();
 if(!raCollectionActive())return html;
 if(!raCollectionQuoteReady())html=html.replace('Estimated total','Repair estimate (collection charge not checked)');
 if(raCollectionPaymentRequired())html=html.replace(' No payment is taken online.',' A secure deposit or full payment is required before the collection request can proceed.');
 return html;
};
action=function(a,v,el){
 if(S.flow==='repair'&&a==='method'&&v==='collect'&&S.step===3){
  if(S.method!=='collect')chooseMethod('collect');rerender();return raCollectionPopup();
 }
 if(raCollectionActive()){
  if(a==='ra-collection-change-postcode')return raCollectionPopup();
  if(a==='ra-collection-address-next'){
   if(!raCollectionQuoteReady())return raCollectionPopup();
   if(!validAddress())return toast('Enter a complete collection address.');
   const key=raCollectionAddressKey();if(key!==S.collectionAddressKey)raCollectionResetVisit();S.collectionAddressKey=key;return go(wizardPath(5));
  }
  if(a==='next'&&S.step===3)return nextStep();
  if(a==='ra-collection-window'&&S.step===5){const t=(dayTimes(S.dateIndex)||[]).find(t=>raWindow(t)===v);if(!t)return;S.collectionWindow=v;S.visitTime=t;S.visitPicked=true;S.collectionAppointmentKey='';raCollectionClearPayment();return rerender()}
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
  if(['date-arrow','date-select','time-arrow','visit-retry'].includes(a)&&S.step===5){S.collectionAppointmentKey='';S.collectionWindow='';raCollectionClearPayment()}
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
