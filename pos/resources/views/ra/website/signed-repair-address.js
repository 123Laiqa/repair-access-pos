// Only injected on exact, signed and enrolled testwebs after the local-address and
// collection overlays. Postal/callout use the chosen canonical provider line,
// and their own existing server quote/checkout. Collection keeps its own popup.
function repairUnavailableNotice(){
 return ['postal','collect','home'].map(k=>repairFulfilmentFor(k)?.unavailableReason).filter(Boolean)
  .map(m=>'<p class="notice" role="status">'+esc(m)+'</p>').join('');
}
const raServiceMethodPage=methodPage;
methodPage=function(){return (S.flow==='repair'?repairUnavailableNotice():'')+raServiceMethodPage()};
// With every method switched off, keep the honest repair estimate; there is no
// service to price, branch/appointment to select or booking to promise.
const raServiceFlowSummary=flowSummary;
flowSummary=function(){
 if(S.flow!=='repair'||S.step<3||repairMethodList().length||!find(S.model)||!repairServicesForModel(S.model).length)return raServiceFlowSummary();
 const p=find(S.model),offers=selectedRepairOffers(),total=Math.max(0,S.repairPrice+offers.reduce((sum,o)=>sum+o.price,0)-S.discount);
 return `<aside class="summary stack" data-ra-unavailable-summary><div class="card stack"><div class="eyebrow">Your repair summary</div>
 <div class="row">${img(p.art,p.hex,'thumb')}<div><h3>${esc(p.name)}</h3><small class="details">${esc(S.service+' · '+S.quality)}</small></div></div><div class="divider"></div>
 <div class="listline"><span>Repair service</span><b>${money(S.repairPrice)}</b></div>${offers.map(o=>`<div class="listline"><small>${esc(o.name)}</small><b>${money(o.price)}</b></div>`).join('')}
 ${S.discount?`<div class="listline"><span>Demo voucher</span><b>−${money(S.discount)}</b></div>`:''}<div class="divider"></div>
 <div class="listline"><b>Estimated total</b><div class="price">${money(total)}</div></div><small>Online booking is not available. Contact the shop about this estimate.</small></div></aside>`;
};
const raRemoteAddressOld={addressFields,pickAddress,lookupPostcode,validAddress};
const raRemoteAddressActive=()=>S.flow==='repair'&&['postal','home'].includes(S.method);
function raSignedListedRepairAddress(){
 const found=S.addressLookup;
 if(!raRemoteAddressActive()||!found||found.postcode!==compactPostcode(S.form.postcode)||found.manual||found.selected===null)return null;
 const a=found.rows[found.selected];return a&&String(S.form.street||'').trim()===a.line1.trim()&&String(S.form.town||'').trim()===a.town.trim()&&!String(S.form.house||'').trim()?a:null;
}
validAddress=function(){
 if(!raRemoteAddressActive())return raRemoteAddressOld.validAddress();
 const found=S.addressLookup;
 return !!(raSignedListedRepairAddress()||(found?.manual===true&&found.postcode===compactPostcode(S.form.postcode)&&raRemoteAddressOld.validAddress()));
};
pickAddress=function(value){
 if(!raRemoteAddressActive())return raRemoteAddressOld.pickAddress(value);
 const found=S.addressLookup;if(!found||found.postcode!==compactPostcode(S.form.postcode)||value==='')return;
 const manual=value==='manual',idx=/^\d+$/.test(String(value))?Number(value):-1,a=manual?null:found.rows[idx];if(!manual&&!a)return;
 if(a){Object.assign(S.form,{house:'',street:a.line1.trim(),town:a.town.trim(),address2:'',county:'',addressPicked:true});found.selected=idx;found.manual=false;}
 else{Object.assign(S.form,{house:'',street:'',address2:'',county:'',addressPicked:false});found.selected=null;found.manual=true;}
 S.wayQuote=null;rerender();
};
lookupPostcode=async function(){
 if(!raRemoteAddressActive())return raRemoteAddressOld.lookupPostcode();
 const pc=compactPostcode(S.form.postcode);
 if(!raCollectionPc(pc))return raRemoteAddressOld.lookupPostcode();
 S.wayQuote=null;
 await raRemoteAddressOld.lookupPostcode();
 if(!raRemoteAddressActive()||compactPostcode(S.form.postcode)!==pc)return;
 if(!S.addressLookup)S.addressLookup={postcode:pc,rows:[],selected:null,manual:false};
 rerender();
};
addressFields=function(){
 if(!raRemoteAddressActive())return raRemoteAddressOld.addressFields();
 const pc=compactPostcode(S.form.postcode),found=S.addressLookup?.postcode===pc?S.addressLookup:null;
 return `<div class="stack"><div class="field"><label for="repair-postcode">UK postcode *</label><div class="row"><input id="repair-postcode" data-field="postcode" autocomplete="postal-code" value="${esc(S.form.postcode||'')}" placeholder="UK postcode">${btn('Find address','addresslookup','outline')}</div></div>`+
 (found?'<div class="field" id="address-choices"><label for="address-pick">Address</label><select id="address-pick" class="fieldinput" data-address-pick><option value="" disabled '+(!found.manual&&found.selected===null?'selected':'')+'>Select your address</option>'+
 found.rows.map((a,i)=>'<option value="'+i+'" '+(found.selected===i?'selected':'')+'>'+esc(a.label)+'</option>').join('')+'<option value="manual" '+(found.manual?'selected':'')+'>My address is not listed</option></select></div>':'')+
 (found?.manual===true?'<div class="stack" data-ra-manual-address>'+field('House number or building name *','house','House or flat number')+field('Street address *','street','Street name')+field('Address line 2 (optional)','address2','Apartment or area')+field('Town / city *','town','Town or city')+'</div>':'')+'</div>';
};
