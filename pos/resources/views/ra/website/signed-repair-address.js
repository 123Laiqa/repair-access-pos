// Only injected on exact, signed and enrolled testwebs after the local-address and
// collection overlays. Postal/callout use the chosen canonical provider line,
// and their own existing server quote/checkout. Collection keeps its own popup.
function repairUnavailableNotice(){
 return ['postal','collect','home'].map(k=>repairFulfilmentFor(k)?.unavailableReason).filter(Boolean)
  .map(m=>'<p class="notice" role="status">'+esc(m)+'</p>').join('');
}
const raServiceMethodPage=methodPage;
methodPage=function(){return (S.flow==='repair'?repairUnavailableNotice():'')+raServiceMethodPage()};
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
