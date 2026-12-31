{{-- Find or add a customer without leaving the sale. It only ever changes the customer field, the same way a person would,
     so prices, balances, points and checks follow from that field as before. --}}
@if(app(\App\Services\RaCustomerRecords::class)->tillButtons(request(), $exchangeContext ?? null))
<style>
.ra-cust-field{display:flex;flex-wrap:wrap;gap:6px 8px;align-items:center}.ra-cust-field>label{flex:1 0 100%}.ra-cust-field>select{flex:1 1 190px;width:auto;min-width:0}
.ra-cust-acts{display:flex;gap:8px;flex:0 1 auto}.ra-cust-acts .btn{min-height:44px;justify-content:center;white-space:nowrap;margin:0}
.ck2 .ck-cust select{color:var(--dark);border:1px solid var(--l-line);background:#fff}.ck2 .ck-cust select:has(option:not([value=""]):checked){color:var(--l-link);background:var(--l-soft)}
@media(max-width:480px){.ra-cust-acts{flex:1 1 100%}.ra-cust-acts [data-cust=new]{flex:1}}
#ra-cust{border:0;border-radius:16px;padding:0;width:min(480px,calc(100vw - 24px));max-height:calc(100dvh - 24px);overflow-y:auto;box-shadow:0 24px 70px rgba(15,35,60,.3);color:#122c49;background:#fff}#ra-cust::backdrop{background:rgba(15,30,50,.45)}
#ra-cust form{padding:20px}#ra-cust [hidden]{display:none!important}#ra-cust h2{margin:0;font-size:19px}#ra-cust :is(input,textarea,select){width:100%;font-size:16px;min-height:46px}#ra-cust textarea{resize:vertical}#rc-more-btn{margin:0 0 12px}#ra-cust .btn{min-height:46px;justify-content:center}
.rc-top{display:flex;justify-content:space-between;align-items:center;gap:10px;margin-bottom:12px}.rc-top button{border:0;background:none;font-size:26px;line-height:1;min-width:44px;min-height:44px;color:#33475b;cursor:pointer}
.rc-list{list-style:none;margin:10px 0;padding:0;max-height:min(320px,40dvh);overflow-y:auto}.rc-list button{display:block;width:100%;text-align:left;border:1px solid #d6e2ee;border-radius:10px;background:#fff;padding:10px 12px;margin:0 0 6px;min-height:48px;font:inherit;color:#122c49;cursor:pointer;overflow-wrap:anywhere}
.rc-list button:hover{border-color:#2583eb;background:#f6faff}#ra-cust :is(button,input,textarea,select):focus-visible{outline:3px solid #1668c0;outline-offset:-1px}.rc-list b,.rc-list span{display:block}.rc-list span{font-size:13.5px;color:#4c6075}
.rc-err{color:#a4251c;font-weight:700;margin:4px 0 10px}.rc-err:empty{display:none}.rc-foot{display:flex;flex-wrap:wrap;gap:8px}.rc-foot .btn[type=submit]{flex:1}
#ra-cust-say{position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0,0,0,0)}
</style>
<p id="ra-cust-say" role="status"></p>
<dialog id="ra-cust" aria-labelledby="rc-find-title" data-url="{{ route('ra.checkout.customers') }}" data-save-url="{{ route('ra.checkout.customers.create') }}">
<form id="rc-find" novalidate><div class="rc-top"><h2 id="rc-find-title">Find a customer</h2><button type="button" data-rc-close aria-label="Close">×</button></div>
<div class="field"><label for="rc-q">Name or phone number</label><input id="rc-q" type="search" maxlength="100" autocomplete="off"></div>
<p class="tiny" id="rc-found" role="status"></p><ul class="rc-list" id="rc-results"></ul>
<div class="rc-foot"><button type="button" class="btn soft" id="rc-to-new">+ New customer</button></div></form>
<form id="rc-new" novalidate hidden><div class="rc-top"><h2 id="rc-new-title">New customer</h2><button type="button" data-rc-close aria-label="Close">×</button></div>
<div class="field"><label for="rc-name">Name *</label><input id="rc-name" maxlength="160" autocomplete="off" required aria-describedby="rc-err"></div>
<div class="field"><label for="rc-phone">Phone (optional)</label><input id="rc-phone" type="tel" maxlength="40" autocomplete="off"></div>
<div class="field"><label for="rc-email">Email (optional)</label><input id="rc-email" type="email" maxlength="255" autocomplete="off"></div>
<button type="button" class="btn light" id="rc-more-btn" aria-expanded="false" aria-controls="rc-more">More</button>
<div id="rc-more" hidden>
<div class="field"><label for="rc-notes">Notes (optional)</label><textarea id="rc-notes" rows="2" maxlength="2000"></textarea></div>
<div class="field"><label for="rc-address">Address (optional)</label><textarea id="rc-address" rows="3" maxlength="2000" autocomplete="off"></textarea></div>
@if(\App\Services\RaCustomerRecords::sourcesAvailable())<div class="field"><label for="rc-source">How did they hear about you? (optional)</label><select id="rc-source"><option value="">Not known</option>@foreach(\App\Services\Customers\RaCustomerSources::choices() as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach</select></div>@endif
</div>
<p class="rc-err" id="rc-err" role="alert"></p>
<div id="rc-matches" hidden><ul class="rc-list" id="rc-match-list"></ul><p class="tiny">Choose the customer above, or change the phone or email to save someone else.</p><p class="tiny" id="rc-lost" hidden>What you typed under More is not added to a customer you choose here.</p></div>
<div class="rc-foot"><button type="submit" class="btn" id="rc-save">Save and add to sale</button><button type="button" class="btn light" id="rc-to-find">Find a saved customer</button></div></form>
</dialog>
<script>
(()=>{
 const $=id=>document.getElementById(id),box=$('ra-cust'),field=$('ra-checkout-customer'),find=$('rc-find'),add=$('rc-new'),q=$('rc-q'),results=$('rc-results'),found=$('rc-found'),err=$('rc-err'),save=$('rc-save');
 const inputs={name:$('rc-name'),phone:$('rc-phone'),email:$('rc-email')},extra={notes:$('rc-notes'),address:$('rc-address'),customer_source:$('rc-source')};
 if(!extra.customer_source)delete extra.customer_source;
 const all={...inputs,...extra},more=on=>{$('rc-more').hidden=!on;$('rc-more-btn').setAttribute('aria-expanded',on);$('rc-more-btn').textContent=on?'Less':'More';};
 const hold=on=>Object.values(all).forEach(i=>{i[i.tagName==='SELECT'?'disabled':'readOnly']=on;});
 let key='',busy=false,gen=0,timer=null,shown=null;
 // One key for each set of details, so pressing Save again after a lost connection cannot save the customer twice.
 const uuid=()=>{const b=crypto.getRandomValues(new Uint8Array(16));b[6]=b[6]&15|64;b[8]=b[8]&63|128;return [...b].map((x,i)=>([4,6,8,10].includes(i)?'-':'')+x.toString(16).padStart(2,'0')).join('');};
 const signedOut=r=>r.status===401||r.status===419?'You have been signed out. Sign in again to use customers.':'';
 function pane(name){const isNew=name==='new';find.hidden=isNew;add.hidden=!isNew;box.setAttribute('aria-labelledby',isNew?'rc-new-title':'rc-find-title');if(!box.open)box.showModal();
  if(isNew){inputs.name.focus();}else{q.focus();q.select();look();}}
 function choose(c){
  const id=String(c.id);let o=[...field.options].find(x=>x.value===id);
  if(!o){o=new Option('',id);field.add(o);}
  o.textContent=c.name+' — '+(c.phone||'');
  field.value=id;field.dispatchEvent(new Event('change',{bubbles:true}));
  add.reset();more(false);q.value='';problem('');key='';box.close();$('ra-cust-say').textContent=c.name+' is on this sale.';
 }
 function row(c,note){const li=document.createElement('li'),b=document.createElement('button'),n=document.createElement('b'),s=document.createElement('span');b.type='button';n.textContent=c.name;s.textContent=[c.phone,c.email].filter(Boolean).join(' · ')||'No phone or email saved';b.append(n,s);
  if(note){const t=document.createElement('span');t.textContent=note;b.append(t);}b.addEventListener('click',()=>choose(c));li.append(b);return li;}
 function problem(text,matches=[]){err.textContent=text;$('rc-matches').hidden=!matches.length;$('rc-lost').hidden=!Object.values(extra).some(i=>i.value.trim());$('rc-match-list').replaceChildren(...matches.map(c=>row(c,'Same '+c.matched.join(' and ')+'. Use this customer.')));}
 async function look(){
  clearTimeout(timer);const g=++gen,term=q.value.trim();shown=null;found.textContent='Looking…';
  try{const u=new URL(box.dataset.url,location.href);if(term)u.searchParams.set('q',term);const r=await fetch(u,{headers:{Accept:'application/json'}}),j=await r.json().catch(()=>({}));if(g!==gen)return;
   if(!r.ok){results.replaceChildren();found.textContent=signedOut(r)||j.message||'Customers could not be loaded. Try again.';return;}
   shown={term,list:j.customers};results.replaceChildren(...j.customers.map(c=>row(c)));
   found.textContent=!j.customers.length?(term?'No customer found.':'No saved customers yet.'):j.more?'Showing the first '+j.customers.length+'. Type more to narrow it down.':j.customers.length===1?'1 customer.':j.customers.length+' customers.';
  }catch(_){if(g===gen){results.replaceChildren();found.textContent='No connection. Try again.';}}
 }
 q.addEventListener('input',()=>{shown=null;gen++;clearTimeout(timer);timer=setTimeout(look,250);});
 find.addEventListener('submit',e=>{e.preventDefault();if(shown&&shown.term&&shown.term===q.value.trim()&&shown.list.length===1)choose(shown.list[0]);else look();});
 add.addEventListener('input',()=>{key='';problem('');});
 add.addEventListener('submit',async e=>{
  e.preventDefault();if(busy)return;problem('');
  if(!inputs.name.value.trim()){problem('Enter the customer’s name.');inputs.name.focus();return;}
  if(!inputs.email.checkValidity()){problem('Check the email address.');inputs.email.focus();return;}
  busy=save.disabled=true;hold(true);key=key||uuid();
  try{
   const r=await fetch(box.dataset.saveUrl,{method:'POST',headers:{'Content-Type':'application/json',Accept:'application/json','X-CSRF-TOKEN':document.querySelector('#ra-sale-form input[name=_token]').value},
    body:JSON.stringify({customer_request_key:key,...Object.fromEntries(Object.entries(all).map(([k,i])=>[k,i.value.trim()]))})}),j=await r.json().catch(()=>({}));
   if(r.ok&&j.customer)choose(j.customer);
   else problem(signedOut(r)||Object.values(j.errors||{}).flat()[0]||j.message||'The customer was not saved. Try again.',j.matches||[]);
  }catch(_){problem('No connection. Try again.');}
  finally{busy=save.disabled=false;hold(false);}
 });
 $('rc-to-new').addEventListener('click',()=>{const t=q.value.trim();if(t&&shown&&!shown.list.length){const to=t.includes('@')?'email':/^[\d\s().+-]+$/.test(t)?'phone':'name';if(!inputs[to].value){inputs[to].value=t;key='';}}pane('new');});
 $('rc-more-btn').addEventListener('click',()=>{const on=$('rc-more').hidden;more(on);if(on)extra.notes.focus();});
 $('rc-to-find').addEventListener('click',()=>pane('find'));
 document.querySelectorAll('[data-cust]').forEach(b=>b.addEventListener('click',()=>pane(b.dataset.cust)));
 box.addEventListener('click',e=>{if(e.target===box||e.target.closest('[data-rc-close]'))box.close();});
})();
</script>
@endif
