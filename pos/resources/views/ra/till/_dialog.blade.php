@php($txOwner = in_array(auth()->user()->ra_role, ['owner', 'manager'], true))
@php($txQuick = \App\Services\Till\RaTillExtras::quickItems((int) auth()->user()->ra_shop_id))
<style>.tx-bar{display:flex;flex-wrap:wrap;gap:8px;margin:12px 0}.tx-bar button,.tx-bar a{border:1px solid #c9d6e3;background:#f8fbff;border-radius:10px;padding:10px 14px;min-height:44px;font:inherit;font-weight:700;font-size:13.5px;color:#102641;cursor:pointer;text-decoration:none;display:inline-flex;align-items:center}.tx-bar a{background:none;border-color:transparent;color:#1668c0}.tx-bar :focus-visible,#tx :focus-visible{outline:3px solid #1668c0;outline-offset:2px}
#tx{border:0;border-radius:16px;padding:0;width:min(520px,calc(100vw - 24px));max-height:calc(100vh - 32px);box-shadow:0 24px 70px rgba(15,35,60,.3);color:#122c49}#tx::backdrop{background:rgba(15,30,50,.45)}#tx form{padding:20px;display:none}#tx form.on{display:block}#tx h2{margin:0;font-size:19px}.tx-top{display:flex;justify-content:space-between;align-items:center;gap:10px;margin-bottom:12px}.tx-top button{border:0;background:none;font-size:24px;line-height:1;cursor:pointer;color:#56697e;min-width:44px;min-height:44px}
.tx-two{display:grid;grid-template-columns:1fr 1fr;gap:0 12px}@media(max-width:480px){.tx-two{grid-template-columns:1fr}}.tx-quick{display:grid;grid-template-columns:repeat(auto-fill,minmax(130px,1fr));gap:8px;margin-bottom:14px}.tx-quick button{border:1px solid #d6e2ee;border-radius:12px;background:#fff;padding:12px;min-height:64px;text-align:left;font:inherit;font-weight:700;font-size:13.5px;color:#122c49;cursor:pointer}.tx-quick button span{display:block;font-weight:500;color:#4c6075;margin-top:4px}
.tx-err{color:#a4251c;font-weight:700;font-size:13.5px;margin:4px 0 10px}.tx-err:empty{display:none}.tx-found{background:#f3f8ff;border:1px solid #cfe0f5;border-radius:12px;padding:12px;margin:0 0 12px;font-size:14px;line-height:1.5}</style>
<dialog id="tx" aria-label="Add to basket" data-url="{{ route('ra.till.add') }}" data-repair-url="{{ route('ra.till.repair') }}" data-take="{{ request('take') === 'deposit' ? 'deposit' : '' }}" data-open="{{ request()->filled('repair') ? (int) request('repair') : '' }}">
<form data-kind="quick" novalidate><div class="tx-top"><h2>Quick item</h2><button type="button" data-x aria-label="Close">×</button></div>
@if($txQuick->isNotEmpty())<div class="tx-quick">@foreach($txQuick as $q)<button type="button" data-preset="{{ $q->id }}" data-ask="{{ $q->price_pence === null ? 1 : 0 }}" data-name="{{ $q->name }}">{{ $q->name }}<span>{{ $q->price_pence === null ? 'You enter the price' : '£'.number_format($q->price_pence / 100, 2) }}</span></button>@endforeach</div>@endif
<p class="tx-err" role="alert"></p><input type="hidden" name="preset">
<div class="field"><label for="tx-qn">{{ $txQuick->isNotEmpty() ? 'Or type something else' : 'What is it?' }}</label><input id="tx-qn" name="name" maxlength="80" placeholder="Such as: Data transfer"></div>
<div class="tx-two"><div class="field"><label for="tx-qp">Price (£)</label><input id="tx-qp" name="price" inputmode="decimal" autocomplete="off"></div>
<div class="field"><label for="tx-qv">VAT</label><select id="tx-qv" name="vat"><option value="2000">20% included</option><option value="0">No VAT</option></select></div></div>
<button class="btn">Add to basket</button>@if($txOwner) <a class="btn light" href="{{ route('ra.till.quick') }}">Set up quick items</a>@endif</form>
<form data-kind="bill" novalidate><div class="tx-top"><h2>Pay a bill</h2><button type="button" data-x aria-label="Close">×</button></div><p class="tx-err" role="alert"></p>
<div class="tx-two"><div class="field"><label for="tx-bp">Who is the bill for?</label><input id="tx-bp" name="provider" maxlength="60" placeholder="Such as: Sample Energy"></div><div class="field"><label for="tx-ba">Account or reference number</label><input id="tx-ba" name="account" maxlength="60" autocomplete="off"></div>
<div class="field"><label for="tx-bx">Bill amount (£)</label><input id="tx-bx" name="price" inputmode="decimal" autocomplete="off"></div><div class="field"><label for="tx-bf">Your fee (£, optional)</label><input id="tx-bf" name="fee" inputmode="decimal" autocomplete="off"></div></div>
<p class="tiny">This takes the money and adds the bill to Till jobs. You still pay the provider yourself.</p><button class="btn">Add to basket</button></form>
<form data-kind="unlock" novalidate><div class="tx-top"><h2>Unlock a phone</h2><button type="button" data-x aria-label="Close">×</button></div><p class="tx-err" role="alert"></p>
<div class="tx-two"><div class="field"><label for="tx-ud">Phone model</label><input id="tx-ud" name="device" maxlength="60"></div><div class="field"><label for="tx-ui">IMEI</label><input id="tx-ui" name="imei" maxlength="20" inputmode="numeric" autocomplete="off"></div>
<div class="field"><label for="tx-un">Network it is locked to</label><input id="tx-un" name="network" maxlength="40"></div><div class="field"><label for="tx-us">Supplier (optional)</label><input id="tx-us" name="supplier" maxlength="80"></div>
<div class="field"><label for="tx-up">Price (£)</label><input id="tx-up" name="price" inputmode="decimal" autocomplete="off"></div>@if($txOwner)<div class="field"><label for="tx-uc">What it costs you (£)</label><input id="tx-uc" name="cost" inputmode="decimal" autocomplete="off"></div>@endif</div>
<p class="tiny">This adds the unlock to Till jobs. You still send it to your supplier yourself.</p><button class="btn">Add to basket</button></form>
<form data-kind="order" novalidate><div class="tx-top"><h2>Special order</h2><button type="button" data-x aria-label="Close">×</button></div><p class="tx-err" role="alert"></p>
<div class="field"><label for="tx-on">What does the customer want?</label><input id="tx-on" name="name" maxlength="80"></div>
<div class="tx-two"><div class="field"><label for="tx-op">Price (£)</label><input id="tx-op" name="price" inputmode="decimal" autocomplete="off"></div><div class="field"><label for="tx-ov">VAT</label><select id="tx-ov" name="vat"><option value="2000">20% included</option><option value="0">No VAT</option></select></div>
<div class="field"><label for="tx-os">Supplier (optional)</label><input id="tx-os" name="supplier" maxlength="80"></div><div class="field"><label for="tx-oe">Expected on (optional)</label><input id="tx-oe" type="date" name="expected" min="{{ now('Europe/London')->toDateString() }}"></div>
@if($txOwner)<div class="field"><label for="tx-oc">What it costs you (£)</label><input id="tx-oc" name="cost" inputmode="decimal" autocomplete="off"></div>@endif</div>
<p class="tiny">Choose the customer in the basket so you know who to call when it arrives.</p><button class="btn">Add to basket</button></form>
<form data-kind="repair" novalidate><div class="tx-top"><h2>Repair ticket</h2><button type="button" data-x aria-label="Close">×</button></div><p class="tx-err" role="alert"></p>
<div class="field"><label for="tx-rq">Scan or type the ticket number</label><input id="tx-rq" name="repair" maxlength="120" autocomplete="off" placeholder="Such as: RA-R16"></div>
<div id="tx-found" hidden><p class="tx-found"></p><div class="field"><label for="tx-rp">Amount to take now (£)</label><input id="tx-rp" name="price" inputmode="decimal" autocomplete="off"></div></div>
<button class="btn" id="tx-rb">Find ticket</button></form>
</dialog>
<script>
(()=>{
 const box=document.getElementById('tx'),branch=document.getElementById('ra-checkout-branch'),customer=document.getElementById('ra-checkout-customer'),token=document.querySelector('#ra-sale-form input[name=_token]').value;
 const forms=[...box.querySelectorAll('form')],found=document.getElementById('tx-found'),rb=document.getElementById('tx-rb'),q=document.getElementById('tx-rq');let ticket=null,busy=false;
 const err=(f,t)=>{f.querySelector('.tx-err').textContent=t||'';},first=j=>Object.values(j.errors||{}).flat()[0]||j.message||'That did not work. Try again.';
 function forget(){ticket=null;found.hidden=true;rb.textContent='Find ticket';}
 function open(kind){const f=forms.find(x=>x.dataset.kind===kind);forms.forEach(x=>{x.classList.toggle('on',x===f);x.reset();err(x);});box.querySelector('[name=preset]').value='';forget();if(!box.open)box.showModal();if(!branch.value)err(f,'Choose your branch first.');f.querySelector('input:not([type=hidden])').focus();}
 document.querySelectorAll('[data-tx]').forEach(b=>b.addEventListener('click',()=>open(b.dataset.tx)));
 box.addEventListener('click',e=>{if(e.target===box||e.target.closest('[data-x]'))box.close();});
 async function find(f){const u=new URL(box.dataset.repairUrl,location.href);u.searchParams.set('q',q.value.trim());u.searchParams.set('branch_id',branch.value);const r=await fetch(u,{headers:{Accept:'application/json'}}),j=await r.json().catch(()=>({}));if(!r.ok)return err(f,first(j));
  ticket=j;const p=found.querySelector('.tx-found');p.replaceChildren();const b=document.createElement('b');b.textContent=j.title;p.append(b,document.createElement('br'),(j.customer||'No customer')+'. '+j.fault,document.createElement('br'),j.status+'. Price £'+j.price+', left to pay £'+j.due+'.'+(j.deposit?' Deposit £'+j.deposit+'.':''));
  found.hidden=false;document.getElementById('tx-rp').value=j.deposit&&box.dataset.take==='deposit'?j.deposit:j.due;rb.textContent='Add to basket';rb.focus();}
 async function send(f){
  err(f);if(!branch.value)return err(f,'Choose your branch first.');if(busy)return;busy=true;
  try{
   if(f.dataset.kind==='repair'&&!ticket){if(!q.value.trim())return err(f,'Scan or type a ticket number.');return await find(f);}
   const data=Object.fromEntries([...new FormData(f)].filter(([,v])=>String(v).trim()!==''));data.kind=f.dataset.kind;data.branch_id=Number(branch.value);if(ticket&&data.kind==='repair')data.repair=String(ticket.id);
   const at=branch.value,r=await fetch(box.dataset.url,{method:'POST',headers:{'Content-Type':'application/json',Accept:'application/json','X-CSRF-TOKEN':token},body:JSON.stringify(data)}),j=await r.json().catch(()=>({}));
   if(!r.ok)return err(f,first(j));
   if(j.items.some(i=>!window.raTillAdd(i,at)))return err(f,'The basket is full or the branch changed. Try again.');
   if(j.customer&&!customer.value){const id=String(j.customer.id);if(![...customer.options].some(o=>o.value===id))customer.add(new Option(j.customer.name+(j.customer.phone?' — '+j.customer.phone:''),id));customer.value=id;customer.dispatchEvent(new Event('change',{bubbles:true}));}
   box.close();
  }catch(e){err(f,'No connection. Try again.');}finally{busy=false;}
 }
 forms.forEach(f=>f.addEventListener('submit',e=>{e.preventDefault();send(f);}));
 q.addEventListener('input',forget);
 box.querySelectorAll('[data-preset]').forEach(b=>b.addEventListener('click',()=>{const f=b.closest('form');f.elements.preset.value=b.dataset.preset;f.elements.name.value=b.dataset.name;if(b.dataset.ask==='1'){err(f);f.elements.price.value='';f.elements.price.focus();}else send(f);}));
 document.getElementById('tx-qn').addEventListener('input',e=>{e.target.form.elements.preset.value='';});
 if(box.dataset.open&&!{{ $errors->any() ? 'true' : 'false' }}){open('repair');q.value=box.dataset.open;if(branch.value)send(q.form);}
})();
</script>
