{{-- Shared by both checkout layouts (checkout and checkout_simple), so there is one copy of these rules. --}}
@php $restOptions = ['' => 'Nothing left to pay', 'cash' => 'Cash', 'card_recorded' => 'Card — recorded', 'bank_transfer_recorded' => 'Bank transfer — recorded']; @endphp
@if($tenderOptions['gift_card'] ?? false)
<fieldset id="ra-gift-box" class="panel" style="padding:16px;margin:12px 0" hidden disabled><legend>Gift card</legend>
<div class="form-grid"><div class="field"><label for="ra-gift-code">Gift card code *</label><input name="gift_card_code" id="ra-gift-code" data-camera-scan maxlength="40" autocomplete="off" value="{{ old('gift_card_code') }}" placeholder="Scan or type the card code"></div>
<div class="field"><label>&nbsp;</label><button type="button" class="btn soft small" id="ra-gift-check">Check balance</button></div></div>
<p class="tiny" id="ra-gift-status" role="status" aria-live="polite">The card pays as much of the total as its balance allows.</p>
<div class="field"><label for="ra-gift-rest">Pay any remainder by</label><select name="gift_card_rest_method" id="ra-gift-rest">@foreach($restOptions as $v => $l)<option value="{{ $v }}" @selected((string)old('gift_card_rest_method') === (string)$v)>{{ $l }}</option>@endforeach</select><small class="field-help">If the card balance is lower than the total, choose how the rest is paid.</small></div>
</fieldset>
@endif
@if($tenderOptions['loyalty_points'] ?? false)
<fieldset id="ra-loyalty-box" class="panel" style="padding:16px;margin:12px 0" hidden disabled><legend>Loyalty points</legend>
<p class="tiny" id="ra-loyalty-status" role="status" aria-live="polite">Choose the customer first to see their points.</p>
<div class="field"><label for="ra-loyalty-points">Points to redeem *</label><input name="redeem_points" id="ra-loyalty-points" type="number" min="1" step="1" value="{{ old('redeem_points') }}"></div>
<div class="field"><label for="ra-loyalty-rest">Pay any remainder by</label><select name="rest_method" id="ra-loyalty-rest">@foreach($restOptions as $v => $l)<option value="{{ $v }}" @selected((string)old('rest_method') === (string)$v)>{{ $l }}</option>@endforeach</select></div>
</fieldset>
@endif
@if($tenderOptions['store_credit'] ?? false)
<fieldset id="ra-credit-box" class="panel" style="padding:16px;margin:12px 0" data-url="{{ route('ra.store-credit.balance') }}" hidden disabled><legend>Store credit</legend>
<p class="tiny" id="ra-credit-status" role="status" aria-live="polite">Choose the customer first to see their credit.</p>
<div class="field"><label for="ra-credit-rest">Pay any remainder by</label><select name="rest_method" id="ra-credit-rest">@foreach($restOptions as $v => $l)<option value="{{ $v }}" @selected((string)old('rest_method') === (string)$v)>{{ $l }}</option>@endforeach</select></div>
</fieldset>
@endif
@php $raTerminals = \Illuminate\Support\Facades\Schema::hasTable('ra_card_terminals') ? app(\App\Services\RaCardTerminals::class)->terminals((int) auth()->user()->ra_shop_id, true) : collect(); @endphp
@if($raTerminals->isNotEmpty())
<fieldset id="ra-terminal-box" class="panel" style="padding:16px;margin:12px 0" hidden><legend>Card terminal</legend>
<div class="field"><label for="ra-terminal">Terminal</label><select id="ra-terminal">@foreach($raTerminals as $t)<option value="{{ $t->id }}" data-provider="{{ $t->provider }}" data-branch="{{ $t->ra_branch_id }}">{{ $t->name }}</option>@endforeach</select></div>
<input type="hidden" name="terminal_payment_id" id="ra-terminal-payment" value="">
<button type="button" class="btn soft" id="ra-terminal-send">Send amount to terminal</button> <button type="button" class="btn" id="ra-terminal-cancel" hidden>Cancel</button>
<span id="ra-terminal-sig" hidden><button type="button" class="btn soft" data-sig="1">Signature matches</button> <button type="button" class="btn" data-sig="0">Signature does not match</button></span>
<p class="field-help" id="ra-terminal-status" aria-live="polite">Choose the terminal, then send the sale total to it. When the card is approved, complete the sale.</p>
</fieldset>
<script>
(()=>{const box=document.getElementById('ra-terminal-box'),method=document.getElementById('ra-method'),send=document.getElementById('ra-terminal-send'),cancel=document.getElementById('ra-terminal-cancel'),status=document.getElementById('ra-terminal-status'),hidden=document.getElementById('ra-terminal-payment'),sel=document.getElementById('ra-terminal');
const csrf=document.querySelector('input[name=_token]')?.value||'';let current=null,timer=null;
const show=()=>{box.hidden=method.value!=='card_recorded'};method.addEventListener('change',show);show();
const pence=()=>{const t=(document.getElementById('ra-cart-total')?.textContent||'').replace(/[^0-9.]/g,'');return Math.round(parseFloat(t||'0')*100)};
const say=t=>{status.textContent=t};
const post=async(url,body)=>{const r=await fetch(url,{method:'POST',headers:{'Content-Type':'application/json','Accept':'application/json','X-CSRF-TOKEN':csrf},body:JSON.stringify(body||{})});const j=await r.json().catch(()=>({}));if(!r.ok)throw Error(j.message||Object.values(j.errors||{})[0]?.[0]||'The terminal request failed.');return j};
const done=(st,reason)=>{clearInterval(timer);cancel.hidden=true;send.disabled=false;if(st==='successful'){hidden.value=current;say('Card approved. Complete the sale now.')}else{hidden.value='';say(st==='cancelled'?'Cancelled.':'Not approved: '+(reason||'try again.'))}};
const sig=document.getElementById('ra-terminal-sig');
const poll=()=>{timer=setInterval(async()=>{try{const r=await fetch('{{ url('/pos/terminal-payments') }}/'+current,{headers:{Accept:'application/json'}});const j=await r.json();if(j.status!=='pending'){sig.hidden=true;done(j.status,j.reason)}else if(j.action==='signature'&&sig.hidden){sig.hidden=false;say('Check the customer\'s signature against the card, then choose below.')}}catch(e){}},2500)};
sig.querySelectorAll('[data-sig]').forEach(b=>b.addEventListener('click',async()=>{if(!current)return;sig.hidden=true;try{const j=await post('{{ url('/pos/terminal-payments') }}/'+current+'/signature',{accepted:b.dataset.sig==='1'});if(j.status!=='pending')done(j.status,j.reason);else say('Waiting for the terminal…')}catch(e){say(e.message)}}));
const worldpay=(cfg,ref)=>new Promise((resolve,reject)=>{if(!cfg.licenseKey)return reject(Error('Register this Worldpay terminal in Card terminals settings first.'));
 const uuid=()=>crypto.randomUUID(),corr=uuid(),ws=new WebSocket(cfg.url+'stomp');const frame=(cmd,h,b='')=>cmd+'\n'+Object.entries(h).map(([k,v])=>k+':'+v).join('\n')+'\n\n'+b+'\0';
 const hdr=()=>({'x-wp-correlation-id':corr,'x-wp-message-id':uuid(),'x-wp-publisher-id':cfg.publisherId});let result=null;
 ws.onopen=()=>{ws.send(frame('CONNECT',{'accept-version':'1.0','x-wp-authorization':cfg.licenseKey}));};
 ws.onmessage=e=>{const parts=String(e.data).split('\n\n');const head=parts[0];const body=(parts.slice(1).join('\n\n')||'').replace(/\0$/,'');
  if(head.startsWith('CONNECTED')){['/client/v1/payment/notification','/client/v1/payment/result','/client/v1/payment/complete'].forEach((d,i)=>ws.send(frame('SUBSCRIBE',{destination:d,id:'s'+i})));
   ws.send(frame('SEND',Object.assign({destination:'/v1/payment','content-type':'application/json'},hdr()),JSON.stringify({paymentType:'sale',merchantTransactionReference:ref,instruction:{value:{amount:cfg.amount},paymentInstrument:{type:'card/present'}}})));}
  else if(head.includes('destination:/client/v1/payment/notification')){try{say(JSON.parse(body).notificationText||'Waiting for card…')}catch(_){}}
  else if(head.includes('destination:/client/v1/payment/result')){try{result=JSON.parse(body)}catch(_){}}
  else if(head.includes('destination:/client/v1/payment/complete')){ws.close();resolve(result||{})}
  else if(head.startsWith('ERROR')){ws.close();reject(Error('Worldpay refused the request.'))}};
 ws.onerror=()=>reject(Error('Could not reach Worldpay.'));});
send.addEventListener('click',async()=>{if(document.getElementById('ra-cart-total')?.dataset.checking)return say('Checking offers and discounts. Try again in a moment.');const amount=pence(),branch=document.getElementById('ra-checkout-branch')?.value;if(!amount)return say('Add items first.');if(!branch)return say('Choose a branch first.');
 send.disabled=true;hidden.value='';say('Sending £'+(amount/100).toFixed(2)+' to the terminal…');
 try{const j=await post('{{ route('ra.terminals.start') }}',{terminal_id:+sel.value,branch_id:+branch,amount});current=j.id;cancel.hidden=false;
  if(j.provider==='worldpay'){say('Present the card on the Worldpay terminal…');const res=await worldpay(j.worldpay,j.reference);const r=await post('{{ url('/pos/terminal-payments') }}/'+current+'/worldpay-result',{result:res});done(r.status)}
  else{say('Waiting for the customer to tap, insert or swipe…');poll()}}catch(e){send.disabled=false;cancel.hidden=true;say(e.message)}});
cancel.addEventListener('click',async()=>{if(!current)return;try{const j=await post('{{ url('/pos/terminal-payments') }}/'+current+'/cancel');done(j.status,j.reason)}catch(e){say(e.message)}});
})();
</script>
@endif
<div class="field" id="ra-cash-box"><label for="ra-tendered">Cash tendered (£) *</label><input name="tendered" id="ra-tendered" inputmode="decimal" value="{{ old('tendered') }}" placeholder="E.g. 50.00"><small class="field-help">For cash sales, enter money received. Change is calculated on the server.</small></div>
<fieldset id="ra-tender-section" class="panel" style="padding:16px;margin:16px 0" hidden disabled>
<legend>Payments received</legend>
<p class="tiny">Enter each amount already received. Card and bank entries record an external payment; they do not charge a card or confirm bank settlement. Any overpayment must be cash, which is returned as change.</p>
<div id="ra-tender-items"></div>
<button type="button" class="btn soft small" id="ra-add-tender">＋ Add payment</button>
@if(in_array(auth()->user()->ra_role,['owner','manager'],true) && !($exchangeContext ?? null))
<div style="margin-top:16px"><label class="check-row"><input type="checkbox" name="allow_balance_due" value="1" id="ra-allow-balance" @checked(old('allow_balance_due'))> Complete this sale with a balance due</label><p class="tiny">Choose a customer first. This records the sale and deducts its stock now. Record later payments from its Payments &amp; balance page. Leave payment amounts blank to record an entirely unpaid sale.</p></div>
@else
<p class="tiny">The recorded payments must cover this sale. An owner or manager can authorize a balance due for a named customer on a new sale.</p>
@endif
<div class="form-grid" aria-live="polite" style="margin-top:16px"><div><span class="tiny">Recorded toward sale</span><div id="ra-tender-applied">£0.00</div></div><div><span class="tiny">Balance due</span><div id="ra-tender-due">£0.00</div></div><div><span class="tiny">Cash change</span><div id="ra-tender-change">£0.00</div></div></div>
<p class="tiny" id="ra-tender-warning" role="status"></p>
</fieldset>
