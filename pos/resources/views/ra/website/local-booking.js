// Address list and collection time for shops on the local postcode service (config/ra_postcode.php).
// RaLocalBookingPage adds this inside the storefront's own script, for those shops only: a function named here replaces the page's.
function compactPostcode(v){return String(v||'').trim().toUpperCase().replace(/\s+/g,'')}
function addressChoices(){
 const found=S.addressLookup;
 if(!found||found.postcode!==compactPostcode(S.form.postcode))return '';
 if(!found.rows.length)return '<p class="notice" id="address-choices" role="status">We have no address list for this postcode. Please type your address below.</p>';
 return '<div class="field" id="address-choices"><label for="address-pick">Choose your address</label><select id="address-pick" class="fieldinput" data-address-pick><option value="">My address is not listed</option>'+
  found.rows.map((a,i)=>'<option value="'+i+'" '+(found.selected===i?'selected':'')+'>'+esc(a.label)+'</option>').join('')+'</select><small>The list may not have every address. You can type or change yours below.</small></div>';
}
function pickAddress(value){
 const found=S.addressLookup;
 if(!found||found.postcode!==compactPostcode(S.form.postcode))return;
 const a=value===''?null:found.rows[Number(value)];
 if(value===''){if(S.form.addressPicked)Object.assign(S.form,{house:'',street:'',address2:''});S.form.addressPicked=false;found.selected=null;return rerender()}
 if(!a)return;
 found.selected=Number(value);S.form.addressPicked=true;
 const line=a.line1.trim(),split=line.match(/^(\d+[A-Za-z]?(?:[-–]\d+[A-Za-z]?)?),?\s+(.+)$/);
 S.form.house=split?split[1]:line;S.form.street=split?split[2]:'';S.form.address2='';
 if(a.town)S.form.town=a.town;
 S.wayQuote=null;rerender();toast(split?'Address filled in. Please check it.':'Please check the building and add the street.');
}
function addressFields(){return `<div class="stack"><div class="field"><label for="repair-postcode">UK postcode *</label><div class="row"><input id="repair-postcode" data-field="postcode" autocomplete="postal-code" value="${esc(S.form.postcode||'')}" placeholder="UK postcode">${btn('Find address','addresslookup','outline')}</div></div><small>Find your address from your postcode, or type it below.</small>${addressChoices()}${field('House number or building name *','house','House or flat number')}${field('Street address *','street','Street name')}${field('Address line 2 (optional)','address2','Apartment or area')}<div class="formgrid">${field('Town / city *','town','Town or city')}${field('County (optional)','county','County')}</div></div>`}
async function lookupPostcode(){
 const typed=(S.form.postcode||'').trim(),asked=compactPostcode(typed);
 if(!asked)return toast('Enter your postcode first.');
 S.addressLookup=null;document.getElementById('address-choices')?.remove();
 const manual='We could not check that postcode. Please type your address.';
 try{
  const r=await fetch('/shop-postcode.php?postcode='+encodeURIComponent(typed),{headers:{Accept:'application/json'},cache:'no-store'}),j=await r.json().catch(()=>({}));
  if(compactPostcode(S.form.postcode)!==asked)return; // the customer has typed another postcode since
  if(!r.ok||compactPostcode(j.data?.postcode)!==asked)return toast(j.error||manual);
  S.form.postcode=j.data.postcode;if(j.data.town)S.form.town=j.data.town;S.wayQuote=null;
  const rows=(Array.isArray(j.data.addresses)?j.data.addresses:[]).filter(a=>a&&typeof a.line1==='string'&&a.line1.trim()&&typeof a.town==='string'&&typeof a.label==='string'&&compactPostcode(a.postcode)===asked).slice(0,250);
  S.addressLookup={postcode:asked,rows,selected:null};
  rerender();toast(rows.length?'Choose your address from the list.':'Please type your address.');
 }catch{if(compactPostcode(S.form.postcode)===asked)toast(manual)}
}
// Runs before the page's own handler, so S.form still holds the postcode the list belongs to.
document.addEventListener('input',e=>{
 if(e.target.dataset?.field!=='postcode'||compactPostcode(e.target.value)===compactPostcode(S.form.postcode))return;
 if(S.form.addressPicked)for(const k of ['house','street','address2','town','county']){S.form[k]='';const box=document.querySelector('[data-field="'+k+'"]');if(box)box.value=''}
 S.form.addressPicked=false;S.addressLookup=null;S.wayQuote=null;document.getElementById('address-choices')?.remove();
},true);
document.addEventListener('change',e=>{if(e.target.hasAttribute?.('data-address-pick'))pickAddress(e.target.value)});

// Collect: the customer asks for a day and time from the branch's own free times, before giving their address.
const collecting=()=>S.flow==='repair'&&S.method==='collect';
function nextStep(){
 let n=S.step+1;
 if(S.step===3&&collecting())return go(wizardPath(5));
 if(S.step===3&&(S.flow==='sell'?S.method==='postal':S.method!=='store'))return go(wizardPath(6));
 if(S.step===3&&S.branchCount===1&&storeList[S.branch]&&S.method==='store')n=S.flow==='sell'&&S.walkin?6:5;
 if(S.step===4&&(S.method==='postal'||(S.flow==='sell'&&S.walkin)))n=6;
 go(wizardPath(n));
}
function prevStep(){
 let n=S.step-1;
 if(collecting()&&S.step===6)return go(wizardPath(5));
 if(S.flow==='repair'&&S.method!=='store'&&S.step>3&&S.step<7)return go(wizardPath(3));
 if(S.step===5&&S.branchCount===1&&S.method==='store')n=3;
 if(S.step===6&&(S.method==='postal'||(S.flow==='sell'&&S.walkin)))n=(S.branchCount===1&&S.method==='store')||(S.flow==='sell'&&S.method==='postal')?3:4;
 go(wizardPath(Math.max(1,n)));
}
function repairWayPanel(total){
 const m=repairMethodList().find(x=>x[0]===S.method),a=['house','street','address2','town','postcode'].map(k=>String(S.form[k]||'').trim()).filter(Boolean).join(', '),miles=S.wayQuote?.miles;
 return `<div class="card stack"><div class="row between"><h2>${esc(m?.[1]||'Your repair')}</h2>${link('Edit','edit-method')}</div><p>${esc(a)}</p>${collecting()?`<div class="listline" data-requested-time><span>Collection time you asked for</span><b>${esc(appointmentLabel())}</b></div><small>This is a request. The shop will contact you to confirm it.</small>`:''}${typeof miles==='number'?`<small>About ${miles} miles from the shop in a straight line.</small>`:''}<p>${esc(repairWayNext())}</p></div><div class="card stack"><h2>Payment</h2><p>Nothing is taken online. The shop will tell you how to pay.</p><div class="listline"><b>Pay today</b><b>£0.00</b></div><div class="listline"><span>Estimated total to pay the shop</span><b>${money(total)}</b></div></div>`;
}
// The page's own time step and receipt, worded for a collection the shop still has to agree.
appointment=(page=>()=>collecting()?page().replace('Choose a convenient time','Ask for a collection time').replace('The shop will contact you to confirm availability.','This is a request. The shop will contact you to confirm it.')
 .replace(/(visit times|your visit)/g,w=>w.replace('visit','collection')).replace('Visit times','Collection times'):page())(appointment);
confirmation=(page=>()=>{const r=confirmationReceipt();return r?.type==='repair'&&r.method==='collect'?page().replace('The shop will contact you to agree the collection.','Your collection time is requested, not confirmed. The shop will contact you to agree it.'):page()})(confirmation);
