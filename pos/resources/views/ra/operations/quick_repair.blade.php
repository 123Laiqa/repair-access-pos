@extends('ra.layout')
@section('title','Fast Repair Booking')
@section('topbar','Counter repair booking')
@section('content')
<div class="pagehead"><div><div class="eyebrow">Fast counter workflow</div><h1>New repair booking</h1><p class="sub">Find the device and repair, choose the customer, and book — all on one screen.</p></div><div class="actions">@include('ra.partials.manage_prices', ['context' => 'repair'])<a href="{{ route('ra.repairs') }}" class="btn soft">All repair tickets →</a></div></div>
@if($branches->isEmpty())<div class="notice error">Add an active branch before booking. <a href="{{ route('ra.branches') }}">Manage branches</a></div>@else
<div class="card"><div class="form-grid"><div class="field full"><label for="search">Device model or repair issue</label><input id="search" type="search" placeholder="e.g. iPhone 17 Pro Max battery" autocomplete="off" autofocus aria-controls="results"><small class="field-help">Search your shop's repair price list. For a missing repair, use + Add New Repair below.</small></div></div>
<div id="picked" class="notice" hidden></div><div id="results" aria-live="polite" style="min-height:45px"><p class="tiny">Start typing a device or fault.</p></div>
<div style="margin-top:13px"><button type="button" class="btn soft small" id="open-add">＋ Add New Repair</button></div>
<div class="panel" id="add-panel" style="margin-top:15px;display:none"><h3>Add missing repair instantly</h3><p class="tiny">Choose a device and a reusable repair type, then enter an editable shop service price. You can edit the price again for an individual ticket below.</p>
<div class="form-grid">
<div class="field"><label for="add-type">Device Type *</label><select id="add-type"><option value="">Choose device type</option></select></div>
<div class="field"><label for="add-brand-select">Brand *</label><select id="add-brand-select"><option value="">Choose brand</option></select></div>
<div class="field"><label for="add-model-select">Model *</label><select id="add-model-select"><option value="">Choose model</option></select></div>
<div class="field"><label for="add-repair-type">Repair Type *</label><select id="add-repair-type"><option value="">Choose repair type</option></select></div>
<div class="field"><label for="add-price">Shop service price (£) *</label><input id="add-price" inputmode="decimal" placeholder="45.00" maxlength="11"></div></div>
<div class="actions"><button type="button" id="save-add" class="btn">Save & choose repair</button><button type="button" class="btn soft" id="cancel-add">Cancel</button></div><p id="add-error" role="alert" class="tiny" style="color:#b43737"></p>
</div></div>
<div class="card"><h2>Confirm the job</h2><form method="POST" action="{{ route('ra.fast_repair.create') }}" id="booking">@csrf
<input type="hidden" name="counter_booking_key" value="{{ old('counter_booking_key', (string) \Illuminate\Support\Str::uuid()) }}"><input type="hidden" name="service_id" id="service-id" value="{{ old('service_id') }}">
<div class="form-grid">
<div class="field"><label for="branch-select">Branch *</label><select name="branch_id" id="branch-select" required>@foreach($branches as $b)<option value="{{ $b->id }}" @selected((string)old('branch_id',(string)($branches->contains('id',(int)request('branch')) ? (int)request('branch') : (($preferences['default_branch_id'] && $branches->contains('id',(int)$preferences['default_branch_id'])) ? $preferences['default_branch_id'] : $branches->first()->id)))===(string)$b->id)>{{ $b->name }}</option>@endforeach</select></div>
<div class="field"><label for="customer">Existing customer (or add name below)</label><select id="customer" name="customer_id"><option value="">New customer</option>@foreach($customers as $c)<option value="{{ $c->id }}" data-email="{{ $c->email }}" data-contact="{{ route('ra.customer-records.show',$c->id) }}#customer-email" @selected((string)old('customer_id')===(string)$c->id)>{{ $c->name }}{{ $c->phone?' — '.$c->phone:'' }}</option>@endforeach</select></div>
<div class="field"><label for="customer-name">New customer name</label><input id="customer-name" name="customer_name" maxlength="160" value="{{ old('customer_name') }}" placeholder="Required if no existing customer"></div>
<div class="field"><label for="customer-phone">Phone (optional)</label><input id="customer-phone" name="customer_phone" maxlength="40" value="{{ old('customer_phone') }}" placeholder="Customer contact"></div>
<div class="field"><label for="customer-email">Customer email for this booking (optional)</label><input type="email" id="customer-email" name="customer_email" maxlength="254" autocomplete="email" value="{{ old('customer_email') }}" placeholder="name@example.com"><small class="field-help">Confirm the address with the customer. <a id="booking-contact" hidden>Review customer email</a></small></div>
<div class="field full">
<input type="hidden" name="booking_email_receipt" value="0">
<label><input type="checkbox" name="booking_email_receipt" value="1" @checked((bool)old('booking_email_receipt',$receiptDefault)) style="width:auto"> Email one booking confirmation to the address above</label>
<label><input id="booking-status-email" type="checkbox" name="repair_status_consent" value="1" style="width:auto"> The customer agrees to email updates about this repair</label>
</div>
@if($preferences['show_technician'])
<div class="field"><label for="technician">Technician (optional)</label><select id="technician" name="assigned_to"><option value="">Unassigned queue</option>@foreach($technicians as $t)<option value="{{ $t->id }}" @selected((string)old('assigned_to')===(string)$t->id)>{{ $t->name }}</option>@endforeach</select><small class="field-help">Only technicians assigned to this branch are accepted.</small></div>
@endif
<div class="field"><label for="mode">How will the device be repaired? *</label><select id="mode" name="fulfilment_mode" required></select><small class="field-help">Controlled by the branch's Repair Methods settings.</small></div>
@if($preferences['show_imei'])
<div class="field"><label for="imei">IMEI / serial (optional)</label><input id="imei" name="imei_serial" maxlength="120" value="{{ old('imei_serial') }}"></div>
@endif
@if($preferences['show_notes'])
<div class="field"><label for="notes">Quick notes (optional)</label><input id="notes" name="notes" maxlength="3000" value="{{ old('notes') }}"></div>
@endif
</div>
<div class="field" style="max-width:270px;margin-top:16px"><label for="ticket-price">Price for this repair ticket (£) *</label><input id="ticket-price" name="repair_price" inputmode="decimal" maxlength="11" placeholder="Select a service" required disabled><small class="field-help">Starts at the selected service price; change it for this booking only. Method charges are added separately.</small></div>
<div class="feature" style="margin-top:15px;padding:15px"><div class="actions" style="justify-content:space-between"><div><b id="chosen-title">No repair chosen</b><span class="tiny" id="chosen-model">Search above to select a repair</span></div><div style="text-align:right"><div class="tiny">Repair £<span id="base">0.00</span> + method £<span id="extra">0.00</span></div><strong style="font-size:24px;color:#113c6b">Total £<span id="total">0.00</span></strong></div></div><p class="tiny" style="margin:8px 0 0">Pilot quote only; no online card payment is captured here. VAT treatment and full invoices are a later workflow.</p></div>
<button class="btn" id="book-btn" disabled>Confirm repair booking →</button><a class="btn soft" href="{{ route('ra.repair.settings') }}">Repair method settings</a> @if(auth()->user()->ra_role === 'owner')<a class="btn soft" href="{{ route('ra.counter.settings') }}">Counter preferences</a>@endif
</form></div>
@endif
@if(!$branches->isEmpty())
<script>
(()=>{'use strict';
const $=(x)=>document.getElementById(x), csrf=@json(csrf_token()), searchUrl=@json(route('ra.repair_services.search')),
 saveUrl=@json(route('ra.repair_services.create')), allModes=@json($modes), names=@json($names), deviceTypes=@json($deviceTypes), deviceBrands=@json($deviceBrands), deviceModels=@json($deviceModels), repairTypes=@json($repairTypes);
let selected=null,matchedModel=null,requestNumber=0,debounce;
const money=p=>(Number(p)/100).toFixed(2), el=(name,text)=>{const node=document.createElement(name);node.textContent=text;return node};
function message(container,text){container.replaceChildren(el('p',text));}
function showModel(item){const model=item.device_model||'',brand=item.device_brand||'';const title=brand&&!model.toLowerCase().startsWith(brand.toLowerCase()+' ')?brand+' '+model:model;return title+(item.device_type?' ('+item.device_type+')':'');}
function select(item){matchedModel={id:item.device_id,brand:item.device_brand,name:item.device_model};selected=item;$('service-id').value=String(item.id);$('picked').hidden=false;
 $('picked').textContent='Selected: '+showModel(item)+' — '+item.repair_name+' (£'+money(item.price_pence)+')';
 $('chosen-title').textContent=item.repair_name;$('chosen-model').textContent=showModel(item);
 $('ticket-price').disabled=false;$('ticket-price').value=money(item.price_pence);total();$('book-btn').disabled=!(item.id&&$('mode').value);}
function total(){let opt=$('mode').selectedOptions[0],fee=Number(opt?.dataset?.charge||0);
 const entered=$('ticket-price').value.trim();const valid=/^\d{1,8}(?:\.\d{1,2})?$/.test(entered);
 const pence=valid?Math.round(Number(entered)*100):0;
 $('base').textContent=valid?money(pence):'—';
 $('extra').textContent=money(fee);$('total').textContent=valid?money(pence+fee):'—';
 $('book-btn').disabled=!(selected?.id && $('mode').value && valid);
}
function renderModes(){const b=Number($('branch-select').value);const available=allModes.filter(x=>Number(x.ra_branch_id)===b);const prior=$('mode').value;
 $('mode').replaceChildren();for(const m of available){const opt=el('option',names[m.mode]+' +£'+money(m.charge_pence));opt.value=m.mode;opt.dataset.charge=m.charge_pence;$('mode').append(opt)}
 if(available.some(x=>x.mode===prior))$('mode').value=prior;
 if(!available.length){const opt=el('option','No methods active — ask owner to enable one');opt.value='';$('mode').append(opt)}total();}
async function lookup(){let val=$('search').value.trim(),num=++requestNumber,box=$('results');if(val.length<2){message(box,'Enter at least two characters.');return}
 message(box,'Searching your shop repair list…');try{const u=new URL(searchUrl);u.searchParams.set('q',val);
 const r=await fetch(u,{credentials:'same-origin',headers:{'Accept':'application/json'}});if(!r.ok)throw Error('Search could not be completed.');let data=await r.json();if(num!==requestNumber)return;
 matchedModel=data.model||null;box.replaceChildren();if(!data.services.length){message(box,'No matching repair in your price list. Use + Add New Repair.');$('open-add').focus();return}
 for(const item of data.services){let btn=el('button','');btn.type='button';btn.className='btn soft';btn.style.cssText='display:flex;justify-content:space-between;width:100%;margin:5px 0;text-align:left;white-space:normal';
 btn.append(el('span',showModel(item)+' — '+item.repair_name),el('strong','£'+money(item.price_pence)));
 btn.addEventListener('click',()=>select(item));box.append(btn)}
 }catch(e){if(num===requestNumber)message(box,e.message)}}
function fillSelect(id,rows,placeholder){const node=$(id);node.replaceChildren();const opt=el('option',placeholder);opt.value='';node.append(opt);for(const r of rows){const x=el('option',r.name ?? r.model);x.value=String(r.id);node.append(x)}}
function fillBrands(){const id=Number($('add-type').value);fillSelect('add-brand-select',deviceBrands.filter(b=>Number(b.device_type_id)===id),'Choose brand');fillModels()}
function fillModels(){const id=Number($('add-brand-select').value);fillSelect('add-model-select',deviceModels.filter(m=>Number(m.device_brand_id)===id),'Choose model')}
function prepareAdd(){
 fillSelect('add-type',deviceTypes,'Choose device type');fillSelect('add-repair-type',repairTypes,'Choose repair type');
 const hint=matchedModel;const match=hint?deviceModels.find(m=>hint.id?Number(m.id)===Number(hint.id):m.model.toLowerCase()===hint.name.toLowerCase()&&m.brand.toLowerCase()===hint.brand.toLowerCase()):null;
 if(match){$('add-type').value=String(match.device_type_id);fillBrands();$('add-brand-select').value=String(match.device_brand_id);fillModels();$('add-model-select').value=String(match.id)}else{fillBrands()}
 $('add-panel').style.display='block';$('add-type').focus();}
$('add-type').addEventListener('change',fillBrands);
$('add-brand-select').addEventListener('change',fillModels);
$('open-add').addEventListener('click',prepareAdd);$('cancel-add').addEventListener('click',()=>$('add-panel').style.display='none');
$('search').addEventListener('input',()=>{clearTimeout(debounce);debounce=setTimeout(lookup,220)});
$('mode').addEventListener('change',total);$('ticket-price').addEventListener('input',total);$('branch-select').addEventListener('change',()=>{$('mode').value='';renderModes()});
$('save-add').addEventListener('click',async()=>{let button=$('save-add'),err=$('add-error');err.textContent='';button.disabled=true;
 try{const res=await fetch(saveUrl,{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json','Accept':'application/json','X-CSRF-TOKEN':csrf},body:JSON.stringify({device_id:$('add-model-select').value,repair_type_id:$('add-repair-type').value,price:$('add-price').value})});
 const data=await res.json();if(!res.ok)throw Error(Object.values(data.errors||{}).flat().join(' ')||data.message||'Could not add repair.');
 $('add-panel').style.display='none';select(data);$('search').value=data.device_model+' '+data.repair_name;await lookup();
 }catch(e){err.textContent=e.message}finally{button.disabled=false}});
const customerSelect=$('customer'), contact=$('booking-contact'), email=$('customer-email'), statusChoice=$('booking-status-email');
function showContactLink(){
 const option=customerSelect.selectedOptions[0]; contact.hidden=!option?.dataset.contact;
 if(!contact.hidden) contact.href=option.dataset.contact;
}
showContactLink();
customerSelect.addEventListener('change',()=>{
 email.value=customerSelect.selectedOptions[0]?.dataset.email||''; statusChoice.checked=false; showContactLink();
});
email.addEventListener('input',()=>{statusChoice.checked=false});
$('booking').addEventListener('submit',e=>{if(!selected||!$('mode').value){e.preventDefault();alert('Select a repair and an active repair method.');return}
 if(!$('customer').value&&!$('customer-name').value.trim()){e.preventDefault();$('customer-name').focus();alert('Enter a customer name or select an existing customer.')}});
renderModes();if($('search').value.trim())lookup();
})();
</script>
@endif
@endsection
