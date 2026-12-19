@extends('ra.layout')
@section('title','Checkout')
@section('topbar','Sell')
@section('content')
@include('ra.operations.partials.retail_nav', ['active' => 'sell'])
<div class="pagehead"><div><div class="eyebrow">Shop counter</div><h1>{{ ['buy'=>'Sell a Device','accessories'=>'Sell Accessories'][(string)request()->string('channel')] ?? 'New sale' }}</h1><p class="sub">Choose a branch, add items, then record the payment.</p></div>@include('ra.partials.manage_prices', ['context' => ['buy' => 'sale', 'accessories' => 'accessories'][(string) request()->string('channel')] ?? 'products'])<details class="retail-tools"><summary>More tools</summary><div class="actions"><a href="{{ route('ra.storefront.inbox') }}" class="btn soft">Website collections</a><a href="{{ route('ra.stripe.payments.index') }}" class="btn soft">Online payments</a><a href="{{ route('ra.inventory') }}" class="btn soft">Stock levels</a>@if($tenderOptions['gift_card'] ?? false)<a href="{{ route('ra.gift-cards.index') }}" class="btn soft">Gift cards</a>@endif @if($tenderOptions['on_account'] ?? false)<a href="{{ route('ra.credit-accounts.index') }}" class="btn soft">Credit accounts</a>@endif @if(($tenderOptions['loyalty_points'] ?? false) && in_array(auth()->user()->ra_role, ['owner','manager'], true))<a href="{{ route('ra.loyalty.settings') }}" class="btn soft">Loyalty points</a>@endif @if(($tenderOptions['seller'] ?? false) && in_array(auth()->user()->ra_role, ['owner','manager'], true))<a href="{{ route('ra.staff-commissions.report') }}" class="btn soft">Staff commissions</a>@endif</div></details></div>
@if($branches->isEmpty())<div class="notice error">No active, assigned branch. Ask your shop owner to create and assign one.</div>@endif
@if(\App\Services\RaTradeInvites::posPaused((int) auth()->user()->ra_shop_id))<div class="notice error" role="alert" id="ra-till-paused">New counter sales are paused for this shop by the trader who invited it. You can still look up sales, refunds and reports.</div>@endif
@if($exchangeContext ?? null)
<div class="notice"><strong>Replacement for Return #{{ $exchangeContext['return_id'] }}</strong><br>
@if(!empty($exchangeContext['account_credit_proof']))The original account is credited and settled. Goods credit: £{{ number_format($exchangeContext['account_credit_proof']['goods_credit_pence']/100,2) }}; money refunded: £{{ number_format($exchangeContext['refunded_pence']/100,2) }}.
@else The original refund of £{{ number_format($exchangeContext['refunded_pence']/100,2) }} is recorded. @endif
Collect the full price of the replacement below. The original return and this new payment will stay linked as separate records.
<a href="{{ route('ra.exchanges.start',$exchangeContext['return_id']) }}">Review exchange</a></div>
@endif
<div class="retail-checkout-grid"><div class="card"><h2>{{ ($exchangeContext ?? null) ? 'Replacement sale' : '1. Choose branch and customer' }}</h2><form method="POST" action="{{ route('ra.checkout.complete') }}" id="ra-sale-form">@csrf<input type="hidden" name="checkout_token" value="{{ old('checkout_token', $checkoutToken) }}">
@if($exchangeContext ?? null)<input type="hidden" name="original_return_id" value="{{ $exchangeContext['return_id'] }}">@endif
@if($draft ?? null)<input type="hidden" name="draft_id" value="{{ $draft->id }}"><div class="notice">Saved cart reopened{{ $draft->label ? ': '.$draft->label : '' }}. Completing this sale closes the saved cart. Stock is checked again when you complete the sale.</div>@endif
<div class="field"><label for="ra-checkout-branch">Branch *</label><select name="branch_id" id="ra-checkout-branch" required>@unless($exchangeContext ?? null)<option value="">Select branch</option>@endunless @foreach($branches as $b)<option value="{{ $b->id }}" @selected((string)old('branch_id',$exchangeContext['branch_id']??($draft->ra_branch_id ?? null)??($branches->contains('id',(int)request('branch')) ? (int)request('branch') : ($branches->count() === 1 ? $branches->first()->id : ''))) === (string)$b->id)>{{ $b->name }}</option>@endforeach</select></div>
<div class="field"><label for="ra-checkout-customer">{{ ($exchangeContext['customer_id'] ?? null) ? 'Original customer' : 'Customer (optional for a fully paid sale)' }}</label><select name="customer_id" id="ra-checkout-customer">@unless($exchangeContext['customer_id'] ?? null)<option value="">Walk-in / no customer</option>@endunless @foreach($customers as $c)<option value="{{ $c->id }}" @selected((string)old('customer_id',$selectedCustomerId??'') === (string)$c->id)>{{ $c->name }} — {{ $c->phone }}</option>@endforeach</select></div>
@if(!($exchangeContext ?? null) && \App\Services\RaCustomerRecords::counterOptInEnabled())
<div class="field" id="ra-marketing-optin"><label><input type="checkbox" name="marketing_opt_in" value="1"> {{ config('ra_marketing_consent.wording') }}</label><p class="tiny">Only tick if the customer says yes. Leave unticked otherwise.</p></div>
@endif
@if(!($exchangeContext ?? null) && \App\Services\RaPriceLists::available())
<div class="panel" style="padding:12px 16px;margin:0 0 12px" id="ra-price-list" data-quote-url="{{ route('ra.price-lists.quote') }}">
<p style="margin:0"><strong>Prices:</strong> <span id="ra-price-list-name" aria-live="polite">Retail price</span></p>
@if(($canChooseList ?? false) && ($priceLists ?? collect())->isNotEmpty())
<div class="field" style="margin-top:8px"><label for="ra-price-list-choice">Price list for this sale (optional)</label><select id="ra-price-list-choice" name="price_list_id"><option value="">Use the customer’s list or the counter default</option>@foreach($priceLists as $pl)<option value="{{ $pl->id }}" @selected((string) old('price_list_id') === (string) $pl->id)>{{ $pl->name }}</option>@endforeach</select></div>
<label class="check-row" id="ra-price-list-save-row" hidden><input type="checkbox" name="save_price_list" value="1" id="ra-price-list-save" @checked(old('save_price_list'))> Save this list to the customer for future sales</label>
@endif
<p class="tiny" style="margin:6px 0 0">Cart prices and the total use this list. The invoice keeps the price charged.</p>
</div>
@endif
@if(($tenderOptions['seller'] ?? false) && $sellers->isNotEmpty())
<div class="field"><label for="ra-checkout-seller">Sold by (for staff commission)</label><select name="sold_by_user_id" id="ra-checkout-seller"><option value="">Not attributed</option>@foreach($sellers as $u)<option value="{{ $u->id }}" data-branches="{{ $u->branches }}" @selected((string)old('sold_by_user_id', auth()->id()) === (string)$u->id)>{{ $u->name }}</option>@endforeach</select><small class="field-help">Only staff who work at the chosen branch are listed. The commission rate in force today is saved with the sale.</small></div>
@endif
<hr class="separator"><h2>2. Add items</h2>
<div class="panel" style="padding:16px;margin:12px 0" aria-label="Find a product">
<div class="field"><label for="ra-cart-search">Search or scan a product</label><input type="search" id="ra-cart-search" data-camera-scan="enter" maxlength="180" autocomplete="off" placeholder="Name, SKU, barcode or full IMEI / serial" aria-describedby="ra-cart-search-help ra-cart-search-status" @disabled($branches->isEmpty())></div>
<div class="quick"><button class="btn soft small" type="button" id="ra-cart-search-button">Find product</button><label class="check-row"><input type="checkbox" id="ra-cart-scan"> Scanner mode</label><button class="btn light small" type="button" id="ra-cart-search-clear">Clear search</button></div>
<p class="field-help" id="ra-cart-search-help">Search the selected branch. Scanner mode adds one exact, available match on Enter. Wait for the item to be added before scanning the next code.</p>
<p class="tiny" id="ra-cart-search-status" role="status" aria-live="polite">Choose a branch to search its stock.</p>
<div id="ra-cart-search-results" style="max-height:420px;overflow-y:auto" aria-label="Product search results"></div>
</div>
@unless($exchangeContext ?? null)
<details class="panel" style="padding:16px;margin:12px 0" id="ra-bulk-imei"><summary><strong>Paste or scan several IMEIs</strong></summary>
<div class="field" style="margin-top:12px"><label for="ra-bulk-serials">IMEIs or serials (one per line, up to 50)</label><textarea id="ra-bulk-serials" data-camera-scan rows="5" maxlength="8000" autocomplete="off" spellcheck="false" placeholder="Scan each device, or paste a list" aria-describedby="ra-bulk-help ra-bulk-status"></textarea></div>
<p class="field-help" id="ra-bulk-help">Each IMEI is checked against the selected branch. Nothing is held until the sale is completed.</p>
<div class="quick"><button class="btn soft small" type="button" id="ra-bulk-check">Check IMEIs</button><button class="btn small" type="button" id="ra-bulk-add" hidden>Add ready devices</button><button class="btn light small" type="button" id="ra-bulk-clear">Clear list</button></div>
<p class="tiny" id="ra-bulk-status" role="status" aria-live="polite"></p>
<div class="table-wrap" id="ra-bulk-results-wrap" hidden><table style="width:100%;min-width:0;table-layout:fixed"><thead><tr><th style="width:32%">IMEI / serial</th><th style="width:30%">Product</th><th>Result</th></tr></thead><tbody id="ra-bulk-results"></tbody></table></div>
</details>
<details class="panel" style="padding:16px;margin:12px 0" id="ra-bulk-lines"><summary><strong>Paste a list: SKU and quantity, or IMEIs</strong></summary>
<div class="field" style="margin-top:12px"><label for="ra-bulk-lines-text">One row per line (up to 300)</label><textarea id="ra-bulk-lines-text" rows="6" maxlength="20000" autocomplete="off" spellcheck="false" placeholder="SCR-IP13, 10&#10;CASE-01, 25&#10;356000000000011" aria-describedby="ra-bulk-lines-help ra-bulk-lines-status"></textarea></div>
<p class="field-help" id="ra-bulk-lines-help">Parts and accessories: SKU and quantity. Devices: one row per device, with the IMEI (on its own, or after the SKU). You see the list, prices and quantities before anything is added. Stock is checked again when you complete the sale.</p>
<div class="quick"><button class="btn soft small" type="button" id="ra-bulk-lines-check">Check list</button><button class="btn small" type="button" id="ra-bulk-lines-add" hidden>Add ready rows</button><button class="btn light small" type="button" id="ra-bulk-lines-clear">Clear list</button></div>
<p class="tiny" id="ra-bulk-lines-status" role="status" aria-live="polite"></p>
<div class="table-wrap" id="ra-bulk-lines-wrap" hidden><table style="width:100%;min-width:0"><thead><tr><th>Row</th><th>Product</th><th>Qty</th><th>Price</th><th>Line</th><th>Result</th></tr></thead><tbody id="ra-bulk-lines-results"></tbody></table></div>
</details>
@endunless
<div id="ra-cart-items"></div><div class="quick"><button class="btn soft small" type="button" id="ra-add-item">＋ Add cart item</button><a class="btn light small" href="{{ route('ra.products') }}">Add product</a></div>
@php $raOffers = empty($exchangeContext) ? \App\Services\RaMultibuy::live((int) auth()->user()->ra_shop_id) : collect(); @endphp
@if($raOffers->isNotEmpty())<div class="alert"><strong>Offers running now</strong> (taken off automatically; the receipt shows the saving):<ul>@foreach($raOffers as $o)<li>{{ $o->name }}: {{ \App\Services\RaMultibuy::describe($o) }}</li>@endforeach</ul></div>@endif
@if(\App\Services\RaTillDiscounts::available() && empty($exchangeContext))<details class="retail-details" @if(old('promo_code') || old('discount_percent')) open @endif><summary><strong>Discount or promo code</strong></summary>
<div class="field"><label for="ra-promo-code">Promo code</label><input id="ra-promo-code" name="promo_code" maxlength="30" value="{{ old('promo_code') }}" autocomplete="off"></div>
<div class="field"><label for="ra-discount-pct">Or a discount on the whole sale (%)</label><input id="ra-discount-pct" name="discount_percent" type="number" min="1" max="{{ \App\Services\RaTillDiscounts::limit((int) auth()->user()->ra_shop_id, auth()->user()->ra_role) }}" value="{{ old('discount_percent') }}">
<small class="field-help">Your limit is {{ \App\Services\RaTillDiscounts::limit((int) auth()->user()->ra_shop_id, auth()->user()->ra_role) }}%. The sale total updates to include the discount once it has been checked.</small></div>
<div class="field"><label for="ra-discount-reason">Reason for the discount</label><input id="ra-discount-reason" name="discount_reason" maxlength="200" value="{{ old('discount_reason') }}"></div></details>@endif
<hr class="separator"><h2>3. Record payment</h2><div class="field"><label for="ra-method">Payment method *</label><select name="payment_method" id="ra-method"><option value="cash" @selected(old('payment_method','cash')==='cash')>Cash</option><option value="card_recorded" @selected(old('payment_method')==='card_recorded')>Card — manually recorded (no online charge)</option><option value="bank_transfer_recorded" @selected(old('payment_method')==='bank_transfer_recorded')>Bank transfer — manually recorded</option><option value="split_recorded" @selected(old('payment_method')==='split_recorded')>Split payments / balance due</option>@if($tenderOptions['gift_card'] ?? false)<option value="gift_card" @selected(old('payment_method')==='gift_card')>Gift card</option>@endif @if($tenderOptions['loyalty_points'] ?? false)<option value="loyalty_points" @selected(old('payment_method')==='loyalty_points')>Loyalty points</option>@endif @if($tenderOptions['on_account'] ?? false)<option value="on_account" @selected(old('payment_method')==='on_account')>On account (trade credit)</option>@endif</select>@if($tenderOptions['on_account'] ?? false)<small class="field-help" id="ra-on-account-help" @if(old('payment_method')!=='on_account') hidden @endif>Choose the customer. The sale is added to their credit account and is due by their payment terms. Sales are refused if they are over their credit limit or have an overdue balance.</small>@endif</div>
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
@unless($exchangeContext ?? null)<div class="panel" style="padding:12px 16px;margin:0 0 12px"><div class="field"><label for="ra-draft-label">Save this cart for later (optional name)</label><input id="ra-draft-label" name="label" maxlength="80" value="{{ old('label', $draft->label ?? '') }}" placeholder="For example: trade order for J. Sample"></div><button class="btn light small" type="submit" id="ra-save-draft" formaction="{{ route('ra.checkout.drafts.save') }}" formnovalidate>{{ ($draft ?? null) ? 'Update saved cart' : 'Save cart' }}</button> <span class="tiny">Saved carts hold no stock and are visible to you{{ auth()->user()->ra_role === 'owner' ? '' : ' and the shop owner' }}.</span></div>@endunless
<button class="btn" type="submit" id="ra-complete-sale" @disabled($branches->isEmpty() || $products->isEmpty())>Complete & record sale</button>
<p class="field-help">Card and bank payments must already have been received. This button records the sale and updates stock.</p>
<details class="retail-details"><summary>About recorded payments</summary><p class="tiny">Complete &amp; record sale records the sale and amounts entered as received. Any authorized balance remains due. Card and bank-transfer entries require an externally completed payment; confirm receipt before recording them.</p></details>
@if(($stripeCheckoutAvailable ?? false) && !($exchangeContext ?? null))
<hr class="separator"><h3>Secure online card payment</h3>
<p class="tiny">Secure online card checkout collects the full cart total. Use it only when no payment has already been taken for this cart. Stock is held while payment is pending; the receipt is recorded after payment is verified.</p>
<p class="tiny" id="ra-secure-card-warning" hidden>Secure online card checkout cannot be combined with split payments, a balance due, a gift card or loyalty points. Choose cash, card or bank transfer above to use this full-payment option.</p>
<button id="ra-secure-card" data-unavailable="{{ ($branches->isEmpty() || $products->isEmpty()) ? '1' : '0' }}" class="btn soft" type="submit" formaction="{{ route('ra.stripe.checkout.start') }}" @disabled($branches->isEmpty() || $products->isEmpty() || old('payment_method')==='split_recorded')>Continue to secure card payment</button>
@endif
</form></div>
<aside class="card retail-checkout-summary" aria-label="Sale summary">@if(($openDrafts ?? collect())->isNotEmpty())<details open class="retail-details" id="ra-drafts"><summary><strong>Saved carts ({{ $openDrafts->count() }})</strong></summary><ul class="plain-list" style="list-style:none;padding:0;margin:8px 0">@foreach($openDrafts as $d)<li style="padding:8px 0;border-bottom:1px solid #e5e7eb"><a href="{{ route('ra.checkout',['draft'=>$d->id]) }}">{{ $d->label ?: 'Cart #'.$d->id }}</a> <span class="tiny">{{ $d->line_count }} {{ $d->line_count === 1 ? 'row' : 'rows' }} · {{ $d->branch_name }}{{ auth()->user()->ra_role === 'owner' ? ' · '.$d->staff_name : '' }} · {{ \Illuminate\Support\Carbon::parse($d->updated_at)->format('j M H:i') }}</span><form method="POST" action="{{ route('ra.checkout.drafts.discard',$d->id) }}" style="display:inline" onsubmit="return confirm('Discard this saved cart?')">@csrf <button class="btn light small" type="submit">Discard</button></form></li>@endforeach</ul></details><hr class="separator">@endif<h2>Sale total</h2><div class="stat"><div class="label">Estimated total (VAT inclusive)</div><strong id="ra-cart-total">£0.00</strong><div class="hint">Includes the items selected in this sale.</div><div class="hint" id="ra-offer-line" role="status" aria-live="polite" hidden></div></div><details class="retail-details"><summary>Recent sales</summary>
<div class="table-wrap"><table class="ra-recent-sales"><thead><tr><th>Receipt</th><th>Branch</th><th>Amount</th></tr></thead><tbody>
@forelse($lastSales as $s)<tr><td><a href="{{ route('ra.sales.show',$s->id) }}">#RA-{{ str_pad($s->id,6,'0',STR_PAD_LEFT) }}</a></td><td>{{ $s->branch_name }}</td><td>£{{ number_format($s->total_pence/100,2) }}</td></tr>
@empty<tr><td colspan="3" class="empty">No completed sales yet.</td></tr>@endforelse</tbody></table></div></details></aside></div>
<template id="ra-cart-template"><div class="panel" style="padding:16px;margin:12px 0"><div class="ra-cart-row-grid">
<div class="field ra-cart-product"><label for="ra-product-__INDEX__">Product</label><select required id="ra-product-__INDEX__" name="items[__INDEX__][product_id]" class="ra-product" aria-describedby="ra-product-name-__INDEX__"><option value="">Choose product</option>
@foreach($products as $p)<option value="{{ $p->id }}" data-price="{{ $p->price_pence }}" data-serial="{{ $p->serialized ? '1' : '0' }}">{{ $p->name }} ({{ $p->sku }}) — £{{ number_format($p->price_pence/100,2) }}</option>@endforeach
</select><small id="ra-product-name-__INDEX__" class="ra-cart-item-name" aria-live="polite"></small></div><div class="field"><label for="ra-quantity-__INDEX__">Quantity</label><input required type="number" min="1" max="100" id="ra-quantity-__INDEX__" name="items[__INDEX__][quantity]" value="1" class="ra-qty"></div>
<div class="field"><label for="ra-serial-__INDEX__">IMEI</label><input maxlength="120" id="ra-serial-__INDEX__" name="items[__INDEX__][serial]" placeholder="For tracked devices only" aria-describedby="ra-imei-help-__INDEX__"><small id="ra-imei-help-__INDEX__" class="field-help">For a device without an IMEI, use its serial number.</small></div>
<div class="field ra-cart-remove"><button class="btn danger small ra-remove" type="button">Remove item</button></div></div></div></template>
<template id="ra-tender-template"><div class="ra-tender-row form-grid" style="margin:12px 0">
<div class="field"><label for="ra-tender-method-__INDEX__">Method</label><select name="tenders[__INDEX__][method]" id="ra-tender-method-__INDEX__" class="ra-tender-method"><option value="cash">Cash</option><option value="card_recorded">Card — recorded</option><option value="bank_transfer_recorded">Bank transfer — recorded</option></select></div>
<div class="field"><label for="ra-tender-amount-__INDEX__">Amount received (£)</label><input name="tenders[__INDEX__][amount]" id="ra-tender-amount-__INDEX__" class="ra-tender-amount" inputmode="decimal" pattern="[0-9]{1,8}(\.[0-9]{1,2})?" placeholder="0.00"></div>
<div class="field"><label for="ra-tender-reference-__INDEX__">Reference (optional)</label><input name="tenders[__INDEX__][reference]" id="ra-tender-reference-__INDEX__" class="ra-tender-reference" maxlength="160" placeholder="Payment reference"></div>
<div class="field"><label>&nbsp;</label><button class="btn soft small ra-remove-tender" type="button">Remove payment</button></div>
</div></template>
<script>
(function(){
 const target=document.getElementById('ra-cart-items');
 const tpl=document.getElementById('ra-cart-template').innerHTML;
 const branch=document.getElementById('ra-checkout-branch');
 const stock=@json($checkoutStock);
 const paymentMethod=document.getElementById('ra-method');
 const tenderSection=document.getElementById('ra-tender-section');
 const tenderItems=document.getElementById('ra-tender-items');
 const tenderTemplate=document.getElementById('ra-tender-template').innerHTML;
 const allowBalance=document.getElementById('ra-allow-balance');
 const customer=document.getElementById('ra-checkout-customer');
 const savedItems=@json(is_array(old('items')) ? array_values(old('items')) : (($draft ?? null) ? $draft->rows : []));
 const savedTenders=@json(is_array(old('tenders')) ? array_values(old('tenders')) : []);
 const lookupUrl=@json(route('ra.checkout.lookup'));
 @php($lookupChannel = in_array(request()->query('channel'), ['buy','accessories'], true) ? request()->query('channel') : null)
 const lookupChannel=@json($lookupChannel);
 const searchInput=document.getElementById('ra-cart-search');
 const searchButton=document.getElementById('ra-cart-search-button');
 const scanMode=document.getElementById('ra-cart-scan');
 const searchStatus=document.getElementById('ra-cart-search-status');
 const searchResults=document.getElementById('ra-cart-search-results');
 const lookupProducts=new Map();
 let lookupGeneration=0,lookupTimer=null,lookupAbort=null;
 let seq=0;
 const MAX_ROWS=50;
 function ensureOption(sel,id){
     if(Array.from(sel.options).some(option=>option.value===id))return;
     const item=lookupProducts.get(id);
     if(!item)return;
     const option=document.createElement('option');
     option.value=id;option.dataset.price=String(item.price_pence);option.dataset.serial=item.serialized?'1':'0';
     option.textContent=item.name+' ('+item.sku+') — '+money(item.price_pence);
     sel.appendChild(option);
 }
 let tenderSeq=0;
 let cartPence=0;
 const money=value=>'£'+(value/100).toFixed(2);
 function pence(value){
     const text=String(value).trim();
     if(!/^\d{1,8}(\.\d{1,2})?$/.test(text))return text===''?0:null;
     const parts=text.split('.');
     return Number(parts[0])*100+Number((parts[1]||'').padEnd(2,'0'));
 }
 function refreshTenderTotals(){
     let cash=0,noncash=0,invalid=false,rowWarning='';
     const cashEntries=[];
     tenderItems.querySelectorAll('.ra-tender-row').forEach(row=>{
         const input=row.querySelector('.ra-tender-amount');
         input.setCustomValidity('');
         const amount=pence(input.value);
         if(amount===null){invalid=true;return;}
         if(amount===0 && row.querySelector('.ra-tender-reference').value.trim()){
             rowWarning='A payment reference needs a positive received amount.';
             input.setCustomValidity(rowWarning);
         }
         if(row.querySelector('.ra-tender-method').value==='cash'){
             cash+=amount;
             if(amount>0)cashEntries.push({input,amount});
         }else noncash+=amount;
     });
     let remaining=Math.max(0,cartPence-noncash);
     for(const entry of cashEntries){
         if(remaining===0){
             rowWarning='Remove the cash entry that is not needed to pay this balance.';
             entry.input.setCustomValidity(rowWarning);
         }
         remaining=Math.max(0,remaining-entry.amount);
     }
     const received=cash+noncash;
     const change=Math.max(0,received-cartPence);
     const due=Math.max(0,cartPence-received);
     document.getElementById('ra-tender-applied').textContent=money(Math.min(cartPence,received));
     document.getElementById('ra-tender-due').textContent=money(due);
     document.getElementById('ra-tender-change').textContent=money(Math.min(cash,change));
     document.getElementById('ra-tender-warning').textContent=invalid?'Enter amounts in pounds with up to two decimal places.':noncash>cartPence?'Card and bank payments exceed the sale total. Correct these amounts before recording the sale.':rowWarning?rowWarning:due>0 && !allowBalance?.checked?'Add the remaining payment, or ask an owner or manager to authorize a balance due.':'Final payment amounts and change are checked on the server.';
     customer.required=(paymentMethod.value==='split_recorded' && due>0 && !!allowBalance?.checked) || paymentMethod.value==='on_account';
 }
 function refreshPaymentMode(){
     const split=paymentMethod.value==='split_recorded';
     tenderSection.hidden=!split;
     tenderSection.disabled=!split;
     const m=paymentMethod.value,giftBox=document.getElementById('ra-gift-box'),loyaltyBox=document.getElementById('ra-loyalty-box');
     if(giftBox){giftBox.hidden=m!=='gift_card';giftBox.disabled=m!=='gift_card';}
     if(loyaltyBox){loyaltyBox.hidden=m!=='loyalty_points';loyaltyBox.disabled=m!=='loyalty_points';}
     const restCash=(m==='gift_card'&&document.getElementById('ra-gift-rest')?.value==='cash')||(m==='loyalty_points'&&document.getElementById('ra-loyalty-rest')?.value==='cash');
     document.getElementById('ra-cash-box').hidden=!(m==='cash'||restCash);
     document.getElementById('ra-tendered').disabled=!(m==='cash'||restCash);
     const secureCard=document.getElementById('ra-secure-card');
     const onAccountHelp=document.getElementById('ra-on-account-help');if(onAccountHelp)onAccountHelp.hidden=m!=='on_account';
     const notSingle=split||m==='gift_card'||m==='loyalty_points'||m==='on_account';
     if(secureCard){secureCard.disabled=notSingle || secureCard.dataset.unavailable==='1';document.getElementById('ra-secure-card-warning').hidden=!notSingle;}
     refreshTenderTotals();
 }
 function addTender(saved={}){
     if(!saved || typeof saved!=='object')saved={};
     if(tenderItems.children.length>=10)return;
     const wrapper=document.createElement('div');
     wrapper.innerHTML=tenderTemplate.replaceAll('__INDEX__',tenderSeq++);
     const row=wrapper.firstElementChild;
     row.querySelector('.ra-tender-method').value=saved.method||'cash';
     row.querySelector('.ra-tender-amount').value=saved.amount||'';
     row.querySelector('.ra-tender-reference').value=saved.reference||'';
     row.querySelector('.ra-remove-tender').addEventListener('click',()=>{row.remove();refreshTenderTotals();});
     row.querySelectorAll('input,select').forEach(el=>{el.addEventListener('input',refreshTenderTotals);el.addEventListener('change',refreshTenderTotals);});
     tenderItems.appendChild(row);
     refreshTenderTotals();
 }

 function available(productId){
     return Number(stock[branch.value]?.[productId] || 0);
 }

 function cancelLookup(){
     lookupGeneration++;
     clearTimeout(lookupTimer);
     lookupAbort?.abort();
     lookupAbort=null;
     searchResults.replaceChildren();
     searchResults.removeAttribute('aria-busy');
 }

 function resetLookup(message){
     cancelLookup();
     searchInput.value='';
     searchStatus.textContent=message || (branch.value?'Type a product name or scan a code.':'Choose a branch to search its stock.');
 }

 function syncSerial(row,clear=false){
     const sel=row.querySelector('.ra-product');
     const serial=row.querySelector('input[name$="[serial]"]');
     const tracked=!!sel.value && sel.selectedOptions[0]?.dataset.serial==='1';
     if(clear || !tracked)serial.value='';
     serial.required=tracked;
     serial.disabled=!tracked;
     serial.placeholder=tracked?'Enter IMEI or device serial':'For tracked devices only';
     row.querySelector('.ra-qty').max=tracked?'1':'100';
 }

 function addLookupItem(item,generation,branchId){
     if(generation!==lookupGeneration || branch.value!==branchId)return;
     if(!item.can_add)return;
     const rows=Array.from(target.querySelectorAll('.panel'));
     const matching=rows.filter(row=>row.querySelector('.ra-product').value===String(item.product_id));
     const serialKey=value=>String(value).trim().toUpperCase();
     if(item.serial && rows.some(row=>serialKey(row.querySelector('input[name$="[serial]"]').value)===serialKey(item.serial))){
         searchStatus.textContent='This device identifier is already in the cart.';
         searchInput.select();
         return;
     }
     // A scan can complete a device row whose product was chosen by name first.
     let row=item.serial?matching.find(entry=>!entry.querySelector('input[name$="[serial]"]').value.trim() && Number(entry.querySelector('.ra-qty').value)===1):null;
     const fillingSerial=!!row;
     if(matching.length>1 && !item.serialized){searchStatus.textContent='This product appears in more than one cart row. Remove the duplicate rows first.';return;}
     // Tracked devices: each IMEI/serial gets its own row of quantity 1.
     const combined=matching.reduce((sum,entry)=>sum+Number(entry.querySelector('.ra-qty').value||0),0);
     if(!Number.isInteger(combined) || combined<0 || combined+(fillingSerial?0:1)>item.available_quantity){
         searchStatus.textContent='Only '+item.available_quantity+' available at this branch. Check the quantities already in the cart.';
         return;
     }
     if(!row && !item.serialized)row=matching.find(entry=>Number(entry.querySelector('.ra-qty').value)>=1 && Number(entry.querySelector('.ra-qty').value)<100);
     if(!row && !item.serialized && matching.length){searchStatus.textContent='This product is already in the cart. Use a quantity from 1 to 100 in its existing row.';return;}
     const increment=!!row && !fillingSerial;
     if(!row)row=rows.find(entry=>!entry.querySelector('.ra-product').value);
     if(!row)row=add();
     if(!row){searchStatus.textContent='The cart has '+MAX_ROWS+' item rows. Remove a row before adding another item.';return;}
     row.querySelector('.ra-product').value=String(item.product_id);
     row.querySelector('.ra-qty').value=increment?String(Number(row.querySelector('.ra-qty').value)+1):'1';
     syncSerial(row,!fillingSerial);
     row.querySelector('input[name$="[serial]"]').value=item.serial||'';
     validateAllRows();
     calculate();
     document.getElementById('ra-complete-sale').disabled=false;
     resetLookup(item.name+' added.'+(item.serialized && !item.serial?' Enter its IMEI in the item row, or its serial if it has no IMEI.':''));
     if(item.serialized && !item.serial)row.querySelector('input[name$="[serial]"]').focus();else searchInput.focus();
 }

 async function lookup(mode='search',addExact=false){
     cancelLookup();
     const generation=lookupGeneration,branchId=branch.value,query=searchInput.value.trim();
     if(!branchId){searchStatus.textContent='Choose a branch before searching.';branch.focus();return;}
     if(!query){searchStatus.textContent='Enter a product name, SKU, barcode or full IMEI / serial.';return;}
     if(query.length>180){searchStatus.textContent='Use a name or code of up to 180 characters.';return;}
     const controller=new AbortController();
     lookupAbort=controller;
     const url=new URL(lookupUrl,window.location.href);
     url.searchParams.set('branch_id',branchId);url.searchParams.set('q',query);url.searchParams.set('mode',mode);
     if(lookupChannel)url.searchParams.set('channel',lookupChannel);
     searchStatus.textContent='Finding products…';searchResults.setAttribute('aria-busy','true');
     const current=()=>generation===lookupGeneration && branch.value===branchId && searchInput.value.trim()===query;
     try{
         const response=await fetch(url.toString(),{headers:{Accept:'application/json'},credentials:'same-origin',cache:'no-store',signal:controller.signal});
         if(!current())return;
         if(!response.ok){
             searchStatus.textContent=response.status===403?'You no longer have access to this branch. Choose an assigned branch.':response.status===401?'Your session has expired. Reload this page to sign in.':response.status===429?'Too many searches. Wait a moment, then try again.':response.status===422?'Check the branch and enter a name or code of up to 180 characters.':'Search is unavailable. Try again or choose a product from the item row.';
             return;
         }
         const data=await response.json();
         if(!current())return;
         if(String(data.branch_id)!==branchId || data.query!==query || data.channel!==lookupChannel || data.mode!==mode || !['exact','ambiguous','results','none'].includes(data.result) || !Array.isArray(data.items) || data.items.length>20 || typeof data.has_more!=='boolean')throw new Error('Invalid lookup response');
         for(const item of data.items){
             if(!Number.isSafeInteger(item.product_id) || item.product_id<1 || typeof item.name!=='string' || typeof item.sku!=='string' || !Number.isSafeInteger(item.price_pence) || item.price_pence<0 || !Number.isSafeInteger(item.available_quantity) || item.available_quantity<0 || typeof item.serialized!=='boolean' || typeof item.can_add!=='boolean' || !(item.serial===null || typeof item.serial==='string' && item.serial.length<=120))throw new Error('Invalid lookup item');
         }
         stock[branchId] ||= {};
         for(const item of data.items){
             stock[branchId][item.product_id]=item.available_quantity;
             lookupProducts.set(String(item.product_id),item);
         }
         refreshProducts();
         if(addExact && data.result==='exact' && data.items.length===1 && data.items[0].can_add){addLookupItem(data.items[0],generation,branchId);return;}
         searchStatus.textContent=data.result==='none'?(mode==='scan'?'No exact code found at this branch. Check the code, or turn off Scanner mode to search by name.':'No matching products. Try another name or code.'):data.result==='ambiguous'?'This code matches more than one product. Choose the correct item below.':data.has_more?'Showing 20 matches. Narrow your search to find the right item.':'Choose an item to add it to the cart.';
         data.items.forEach(item=>{
             const button=document.createElement('button');button.type='button';button.className='btn light';
             button.style.cssText='display:block;width:100%;text-align:left;white-space:normal;overflow-wrap:anywhere;margin:6px 0';
             button.disabled=!item.can_add;
             const title=document.createElement('strong');title.textContent=item.name+' ('+item.sku+')';button.appendChild(title);
             const detail=document.createElement('span');detail.style.cssText='display:block;font-weight:normal';
             const reason=item.unavailable_reason==='reserved'?'Reserved for another sale':item.unavailable_reason==='serial_unavailable'?'This device is not available to sell':item.unavailable_reason==='no_stock'?'Out of stock':null;
             detail.textContent=money(item.price_pence)+' · '+item.available_quantity+' available'+(item.serial?' · IMEI / device serial: '+item.serial:'')+(reason?' · '+reason:'');button.appendChild(detail);
             button.addEventListener('click',()=>addLookupItem(item,generation,branchId));searchResults.appendChild(button);
         });
     }catch(error){
         if(current() && error.name!=='AbortError')searchStatus.textContent='Search is unavailable. Try again or choose a product from the item row.';
     }finally{
         if(current()){searchResults.removeAttribute('aria-busy');lookupAbort=null;}
     }
 }

 function refreshProducts(){
     target.querySelectorAll('.panel').forEach(row=>{
         const sel=row.querySelector('.ra-product');
         const previous=sel.value;
         lookupProducts.forEach((item,id)=>{
             let option=Array.from(sel.options).find(entry=>entry.value===id);
             if(!option){option=document.createElement('option');option.value=id;sel.appendChild(option);}
             option.dataset.price=String(item.price_pence);option.dataset.serial=item.serialized?'1':'0';
             option.dataset.label=item.name+' ('+item.sku+') — '+money(item.price_pence);
         });
         Array.from(sel.options).forEach(option=>{
             if(!option.value)return;
             const qty=available(option.value);
             option.disabled=qty<1 && option.value!==previous;
             option.textContent=option.dataset.label+(branch.value ? ' — Available: '+qty : '');
         });
         if(!previous)sel.value='';
         syncSerial(row);
         validateRow(row);
     });
     calculate();
 }

 function validateRow(row){
     const sel=row.querySelector('.ra-product');
     const qtyInput=row.querySelector('.ra-qty');
     const qty=Number(qtyInput.value||0);
     const availableQty=sel.value?available(sel.value):0;
     let warning=row.querySelector('.ra-stock-warning');
     if(!warning){
         warning=document.createElement('small');
         warning.className='ra-stock-warning';
         warning.style.color='#b42318';
         qtyInput.parentElement.appendChild(warning);
     }
     let matchingRows=0;
     let combinedQty=0;
     if(sel.value){
         target.querySelectorAll('.panel').forEach(other=>{
             if(other.querySelector('.ra-product').value===sel.value){
                 matchingRows++;
                 combinedQty+=Number(other.querySelector('.ra-qty').value||0);
             }
         });
     }
     let message='';
     const trackedRow=sel.selectedOptions[0]?.dataset.serial==='1';
     if(matchingRows>1 && !trackedRow)message='Each product can appear only once. Remove the duplicate row and set the quantity on the remaining row.';
     else if(sel.value && (qty<1 || combinedQty>availableQty))message='Only '+availableQty+' available at this branch (cart quantity: '+combinedQty+').';
     warning.textContent=message;
     qtyInput.setCustomValidity(message);
 }

 function validateAllRows(){
     target.querySelectorAll('.panel').forEach(validateRow);
 }

 function calculate(){
     let total=0;
     target.querySelectorAll('.panel').forEach(row=>{
         const sel=row.querySelector('.ra-product');
         const option=sel.selectedOptions[0];
         row.querySelector('.ra-cart-item-name').textContent=sel.value?(option?.dataset.label||''):'';
         const listPrices=window.raListPrices;
         const price=(sel.value && listPrices && listPrices.has(sel.value))?listPrices.get(sel.value):Number(option?.dataset.price||0);
         if(sel.value && listPrices && listPrices.active && !listPrices.has(sel.value))document.dispatchEvent(new CustomEvent('ra-price-missing'));
         const qty=Number(row.querySelector('.ra-qty').value||0);
         if(sel.value && qty>0)total+=price*qty;
     });
     cartPence=total;
     window.raRecalculate=calculate;
     document.getElementById('ra-cart-total').textContent=money(total);
     refreshTenderTotals();
     quoteAmountDue();
 }

 // 16 Dec 2026: the amount due includes multibuy offers and any promo or manual discount, worked out on the server
 // the same way the sale is recorded, so the card terminal and the payment checks use what the customer really pays.
 const amountDueUrl=@json(route('ra.checkout.amount_due'));
 const amountDueOn=@json(empty($exchangeContext) && (\App\Services\RaMultibuy::available() || \App\Services\RaTillDiscounts::available()));
 let dueGen=0,dueTimer=null;
 function quoteAmountDue(){
     const line=document.getElementById('ra-offer-line'),totalEl=document.getElementById('ra-cart-total');
     if(!amountDueOn||!line)return;
     const items=[];
     target.querySelectorAll('.panel').forEach(row=>{const s=row.querySelector('.ra-product'),q=Number(row.querySelector('.ra-qty').value||0);if(s.value&&q>0)items.push({product_id:Number(s.value),quantity:q});});
     const g=++dueGen;clearTimeout(dueTimer);
     if(!items.length){line.hidden=true;line.textContent='';delete totalEl.dataset.checking;return;}
     totalEl.dataset.checking='1';
     dueTimer=setTimeout(async()=>{
         const val=id=>document.getElementById(id)?.value||'';
         try{
             const r=await fetch(amountDueUrl,{method:'POST',headers:{'Content-Type':'application/json',Accept:'application/json','X-CSRF-TOKEN':document.querySelector('#ra-sale-form input[name=_token]')?.value||''},
                 body:JSON.stringify({items,customer_id:customer?.value?Number(customer.value):null,price_list_id:val('ra-price-list-choice')?Number(val('ra-price-list-choice')):null,
                     promo_code:val('ra-promo-code'),discount_percent:val('ra-discount-pct')?Number(val('ra-discount-pct')):null,discount_reason:val('ra-discount-reason')})});
             const j=await r.json().catch(()=>({}));if(g!==dueGen)return;
             if(!r.ok){line.hidden=false;line.textContent=(j.message||'Offers and discounts could not be checked.')+' The sale is priced when you complete it.';return;}
             const parts=(j.offers||[]).map(o=>o.name+' −'+money(o.saving_pence));
             if(j.discount_pence>0)parts.push('Discount −'+money(j.discount_pence));
             line.textContent=(parts.length?'Amount due includes: '+parts.join(', ')+'.':'')+(j.discount_error?' '+j.discount_error:'');
             line.hidden=line.textContent==='';
             cartPence=Number(j.total_pence);
             totalEl.textContent=money(cartPence);
             refreshTenderTotals();
         }catch(e){if(g===dueGen){line.hidden=false;line.textContent='Offers and discounts could not be checked. The sale is priced when you complete it.';}}
         finally{if(g===dueGen)delete totalEl.dataset.checking;}
     },200);
 }
 ['ra-promo-code','ra-discount-pct','ra-discount-reason'].forEach(id=>document.getElementById(id)?.addEventListener('change',()=>calculate()));

 function add(saved={}){
     if(!saved || typeof saved!=='object')saved={};
     if(target.children.length>=MAX_ROWS)return;
     const wrapper=document.createElement('div');
     wrapper.innerHTML=tpl.replaceAll('__INDEX__',seq++);
     const row=wrapper.firstElementChild;
     target.appendChild(row);
     const sel=row.querySelector('.ra-product');
     Array.from(sel.options).forEach(option=>{
         if(option.value)option.dataset.label=option.textContent;
     });
     if(saved.product_id){ensureOption(sel,String(saved.product_id));sel.value=String(saved.product_id);}
     if(saved.quantity)row.querySelector('.ra-qty').value=String(saved.quantity);
     if(saved.serial)row.querySelector('input[name$="[serial]"]').value=saved.serial;
     row.querySelector('.ra-remove').addEventListener('click',()=>{
         row.remove();
         validateAllRows();
         calculate();
     });
     sel.addEventListener('change',()=>{
         syncSerial(row,true);
         if(sel.selectedOptions[0]?.dataset.serial==='1')row.querySelector('.ra-qty').value='1';
     });
     row.querySelectorAll('input,select').forEach(el=>{
         el.addEventListener('input',()=>{
             validateAllRows();
             calculate();
         });
         el.addEventListener('change',()=>{
             validateAllRows();
             calculate();
         });
     });
     refreshProducts();
     return row;
 }

 branch.addEventListener('change',()=>{
     target.querySelectorAll('.ra-product').forEach(sel=>sel.value='');
     target.querySelectorAll('input[name$="[serial]"]').forEach(input=>input.value='');
     resetLookup();
     refreshProducts();
 });
 searchInput.addEventListener('input',()=>{
     cancelLookup();
     searchStatus.textContent=!branch.value?'Choose a branch before searching.':scanMode.checked?'Scan an exact barcode, SKU or IMEI, then press Enter.':searchInput.value.trim().length<2?'Type at least two characters, or enter an exact code.':'Finding products…';
     if(branch.value && !scanMode.checked && searchInput.value.trim().length>=2)lookupTimer=setTimeout(()=>lookup(),350);
 });
 searchInput.addEventListener('keydown',event=>{
     if(event.key==='Enter'){event.preventDefault();lookup(scanMode.checked?'scan':'search',scanMode.checked);}
     if(event.key==='Escape')resetLookup();
 });
 searchButton.addEventListener('click',()=>lookup(scanMode.checked?'scan':'search',scanMode.checked));
 document.getElementById('ra-cart-search-clear').addEventListener('click',()=>{resetLookup();searchInput.focus();});
 scanMode.addEventListener('change',()=>{
     cancelLookup();searchButton.textContent=scanMode.checked?'Add scanned item':'Find product';
     searchStatus.textContent=scanMode.checked?'Scan an exact barcode, SKU or IMEI, then press Enter.':'Type a product name or code, then choose a result.';searchInput.focus();
 });
 document.getElementById('ra-add-item').addEventListener('click',()=>add());
 document.getElementById('ra-add-tender').addEventListener('click',()=>addTender());
 paymentMethod.addEventListener('change',refreshPaymentMode);
 allowBalance?.addEventListener('change',refreshTenderTotals);
 if(savedTenders.length)savedTenders.forEach(addTender); else addTender();
 if(savedItems.length)savedItems.forEach(add); else add();
 refreshPaymentMode();

 // 0104 bulk sales: check a pasted list, then add every ready device as its own row.
 const bulkBox=document.getElementById('ra-bulk-serials');
 if(bulkBox){
     const bulkStatus=document.getElementById('ra-bulk-status'),bulkBody=document.getElementById('ra-bulk-results');
     const bulkWrap=document.getElementById('ra-bulk-results-wrap'),bulkAdd=document.getElementById('ra-bulk-add');
     const csrf=document.querySelector('#ra-sale-form input[name="_token"]').value;
     let ready=[],checkedBranch='';
     const cartSerials=()=>Array.from(target.querySelectorAll('input[name$="[serial]"]')).map(input=>input.value.trim()).filter(Boolean);
     const resetBulk=()=>{ready=[];bulkAdd.hidden=true;bulkBody.replaceChildren();bulkWrap.hidden=true;};
     document.getElementById('ra-bulk-check').addEventListener('click',async()=>{
         resetBulk();
         if(!branch.value){bulkStatus.textContent='Choose a branch before checking IMEIs.';branch.focus();return;}
         if(!bulkBox.value.trim()){bulkStatus.textContent='Paste or scan at least one IMEI or serial.';bulkBox.focus();return;}
         bulkStatus.textContent='Checking…';
         checkedBranch=branch.value;
         try{
             const response=await fetch(@json(route('ra.checkout.imei_check')),{method:'POST',headers:{'Content-Type':'application/json',Accept:'application/json','X-CSRF-TOKEN':csrf},
                 body:JSON.stringify({branch_id:Number(branch.value),serials:bulkBox.value,in_cart:cartSerials()})});
             const json=await response.json().catch(()=>({}));
             if(!response.ok){bulkStatus.textContent=json.message||'The IMEIs could not be checked. Try again.';return;}
             json.rows.forEach(row=>{
                 const tr=document.createElement('tr');
                 [row.serial,row.name?row.name+' ('+row.sku+')':'—',row.message].forEach((text,index)=>{
                     const td=document.createElement('td');td.textContent=text;
                     if(index===2)td.style.color=row.status==='ok'?'#067647':'#b42318';
                     tr.appendChild(td);
                 });
                 tr.dataset.status=row.status;
                 bulkBody.appendChild(tr);
                 if(row.status==='ok')ready.push(row);
             });
             bulkWrap.hidden=false;
             bulkAdd.hidden=!ready.length;
             bulkAdd.textContent='Add '+ready.length+' ready '+(ready.length===1?'device':'devices');
             bulkStatus.textContent=json.ready+' ready, '+json.problems+' need attention.';
         }catch(error){bulkStatus.textContent='The IMEIs could not be checked. Try again.';}
     });
     bulkAdd.addEventListener('click',()=>{
         if(branch.value!==checkedBranch){resetBulk();bulkStatus.textContent='The branch changed. Check the IMEIs again.';return;}
         const inCart=new Set(cartSerials().map(value=>value.toUpperCase()));
         let added=0;
         for(const row of ready){
             if(inCart.has(row.serial.toUpperCase()))continue;
             lookupProducts.set(String(row.product_id),{price_pence:row.price_pence,serialized:true,name:row.name,sku:row.sku});
             let entry=Array.from(target.querySelectorAll('.panel')).find(panel=>!panel.querySelector('.ra-product').value);
             if(entry){ensureOption(entry.querySelector('.ra-product'),String(row.product_id));entry.querySelector('.ra-product').value=String(row.product_id);syncSerial(entry,true);entry.querySelector('input[name$="[serial]"]').value=row.serial;entry.querySelector('.ra-qty').value='1';}
             else entry=add({product_id:row.product_id,quantity:1,serial:row.serial});
             if(!entry){bulkStatus.textContent='The cart is full ('+MAX_ROWS+' rows). Added '+added+'.';break;}
             inCart.add(row.serial.toUpperCase());added++;
         }
         refreshProducts();
         validateAllRows();calculate();
         if(added)document.getElementById('ra-complete-sale').disabled=false;
         resetBulk();
         if(!bulkStatus.textContent.startsWith('The cart is full'))bulkStatus.textContent=added+' '+(added===1?'device':'devices')+' added to the cart.';
         bulkBox.value='';
     });
     document.getElementById('ra-bulk-clear').addEventListener('click',()=>{bulkBox.value='';resetBulk();bulkStatus.textContent='';bulkBox.focus();});
     branch.addEventListener('change',resetBulk);
 }
 // Trade POS: a pasted list of SKU/quantity rows and IMEIs, previewed with the price list before it is added.
 const linesBox=document.getElementById('ra-bulk-lines-text');
 if(linesBox){
     const st=document.getElementById('ra-bulk-lines-status'),body=document.getElementById('ra-bulk-lines-results'),wrap=document.getElementById('ra-bulk-lines-wrap'),addBtn=document.getElementById('ra-bulk-lines-add');
     const csrf=document.querySelector('#ra-sale-form input[name="_token"]').value;
     let ready=[],checkedKey='';
     const keyNow=()=>[branch.value,customer?.value||'',document.getElementById('ra-price-list-choice')?.value||''].join('|');
     const cartSerials=()=>Array.from(target.querySelectorAll('input[name$="[serial]"]')).map(input=>input.value.trim()).filter(Boolean);
     const reset=()=>{ready=[];addBtn.hidden=true;addBtn.style.display='none';body.replaceChildren();wrap.hidden=true;};
     document.getElementById('ra-bulk-lines-check').addEventListener('click',async()=>{
         reset();
         if(!branch.value){st.textContent='Choose a branch before checking the list.';branch.focus();return;}
         if(!linesBox.value.trim()){st.textContent='Paste at least one row.';linesBox.focus();return;}
         st.textContent='Checking…';checkedKey=keyNow();
         try{
             const response=await fetch(@json(route('ra.checkout.bulk_lines')),{method:'POST',headers:{'Content-Type':'application/json',Accept:'application/json','X-CSRF-TOKEN':csrf},
                 body:JSON.stringify({branch_id:Number(branch.value),lines:linesBox.value,customer_id:customer?.value?Number(customer.value):null,
                   price_list_id:document.getElementById('ra-price-list-choice')?.value?Number(document.getElementById('ra-price-list-choice').value):null,in_cart:cartSerials()})});
             const json=await response.json().catch(()=>({}));
             if(!response.ok){st.textContent=json.message||'The list could not be checked. Try again.';return;}
             json.rows.forEach(row=>{
                 const tr=document.createElement('tr');
                 [row.input,row.name?row.name+' ('+row.sku+')'+(row.serial&&row.status==='ok'?' · '+row.serial:''):'—',row.quantity||'',row.product_id?money(row.unit_pence):'',row.status==='ok'?money(row.line_pence):'',row.message].forEach((text,index)=>{
                     const td=document.createElement('td');td.textContent=String(text);
                     if(index===5)td.style.color=row.status==='ok'?'#067647':'#b42318';
                     tr.appendChild(td);
                 });
                 body.appendChild(tr);
                 if(row.status==='ok')ready.push(row);
             });
             wrap.hidden=false;addBtn.hidden=!ready.length;addBtn.style.display=ready.length?'':'none';
             addBtn.textContent='Add '+ready.length+' ready '+(ready.length===1?'row':'rows');
             st.textContent=json.ready+' ready ('+money(json.total_pence)+(json.price_list?', '+json.price_list.name:', retail prices')+'), '+json.problems+' need attention.';
         }catch(error){st.textContent='The list could not be checked. Try again.';}
     });
     addBtn.addEventListener('click',()=>{
         if(keyNow()!==checkedKey){reset();st.textContent='The branch, customer or price list changed. Check the list again.';return;}
         let added=0;
         for(const row of ready){
             lookupProducts.set(String(row.product_id),{price_pence:row.unit_pence,serialized:row.serialized,name:row.name,sku:row.sku});
             let entry=null;
             if(!row.serialized){
                 entry=Array.from(target.querySelectorAll('.panel')).find(panel=>panel.querySelector('.ra-product').value===String(row.product_id));
                 if(entry){const q=entry.querySelector('.ra-qty');q.value=String(Math.min(100,Number(q.value||0)+row.quantity));added++;continue;}
             }
             entry=Array.from(target.querySelectorAll('.panel')).find(panel=>!panel.querySelector('.ra-product').value);
             if(entry){const sel=entry.querySelector('.ra-product');ensureOption(sel,String(row.product_id));sel.value=String(row.product_id);syncSerial(entry,true);
                 if(row.serialized)entry.querySelector('input[name$="[serial]"]').value=row.serial;entry.querySelector('.ra-qty').value=String(row.quantity);}
             else entry=add({product_id:row.product_id,quantity:row.quantity,serial:row.serial||''});
             if(!entry){st.textContent='The cart is full ('+MAX_ROWS+' rows). Added '+added+'.';break;}
             added++;
         }
         refreshProducts();validateAllRows();calculate();
         if(added)document.getElementById('ra-complete-sale').disabled=false;
         reset();
         if(!st.textContent.startsWith('The cart is full'))st.textContent=added+' '+(added===1?'row':'rows')+' added to the cart. Check the total, then complete the sale.';
         linesBox.value='';
     });
     document.getElementById('ra-bulk-lines-clear').addEventListener('click',()=>{linesBox.value='';reset();st.textContent='';linesBox.focus();});
     branch.addEventListener('change',reset);
 }
})();
</script>
<script>
(()=>{
 const method=document.getElementById('ra-method'),branch=document.getElementById('ra-checkout-branch'),customer=document.getElementById('ra-checkout-customer');
 const kick=()=>method.dispatchEvent(new Event('change'));
 ['ra-gift-rest','ra-loyalty-rest'].forEach(id=>document.getElementById(id)?.addEventListener('change',kick));
 const money=p=>'£'+(p/100).toFixed(2);
 const giftBtn=document.getElementById('ra-gift-check');
 if(giftBtn){const code=document.getElementById('ra-gift-code'),status=document.getElementById('ra-gift-status');
  giftBtn.addEventListener('click',async()=>{const c=code.value.trim();if(!c){status.textContent='Enter the card code first.';return;}
   status.textContent='Checking…';
   try{const r=await fetch(@json(route('ra.gift-cards.lookup'))+'?code='+encodeURIComponent(c),{headers:{Accept:'application/json'}});
    const j=await r.json().catch(()=>({}));
    if(r.status===404){status.textContent='No gift card found with that code.';return;}
    if(!r.ok){status.textContent=j.message||'The card could not be checked.';return;}
    status.textContent=j.usable?('Card ending '+j.code_last4+': balance '+money(j.balance_pence)+(j.expires_on?', expires '+j.expires_on:'')+'.'):('Card ending '+j.code_last4+' cannot be used ('+j.status+(j.expires_on?', expiry '+j.expires_on:'')+').');
   }catch(e){status.textContent='The card could not be checked. Try again.';}});}
 const lstatus=document.getElementById('ra-loyalty-status');
 if(lstatus){const pts=document.getElementById('ra-loyalty-points');const base=@json(url('/pos/loyalty/customers'));let gen=0;
  const load=async()=>{if(method.value!=='loyalty_points')return;const id=customer.value;const g=++gen;
   if(!id){lstatus.textContent='Choose the customer first to see their points.';pts.removeAttribute('max');return;}
   lstatus.textContent='Loading points…';
   try{const r=await fetch(base+'/'+encodeURIComponent(id),{headers:{Accept:'application/json'}});const j=await r.json().catch(()=>({}));if(g!==gen)return;
    if(!r.ok){lstatus.textContent=j.message||'Points could not be loaded.';return;}
    pts.max=Math.max(0,j.points);
    lstatus.textContent=j.points+' points available (worth '+money(j.value_pence)+').'+(j.can_redeem?'':' Not enough points to redeem yet.');
   }catch(e){if(g===gen)lstatus.textContent='Points could not be loaded. Try again.';}};
  method.addEventListener('change',load);customer.addEventListener('change',load);load();}
 const seller=document.getElementById('ra-checkout-seller');
 if(seller){const filter=()=>{const b=branch.value;let keep=false;
   [...seller.options].forEach(o=>{if(!o.value)return;const ok=!b||o.dataset.branches==='all'||o.dataset.branches.split(',').includes(b);o.hidden=!ok;o.disabled=!ok;if(ok&&o.selected)keep=true;});
   if(!keep&&seller.value)seller.value='';};
  branch.addEventListener('change',filter);filter();}
})();
</script>
@if(!($exchangeContext ?? null) && \App\Services\RaPriceLists::available())
<script>
(()=>{
 const box=document.getElementById('ra-price-list');if(!box)return;
 const customer=document.getElementById('ra-checkout-customer'),choice=document.getElementById('ra-price-list-choice'),
   saveRow=document.getElementById('ra-price-list-save-row'),save=document.getElementById('ra-price-list-save'),
   nameEl=document.getElementById('ra-price-list-name'),secure=document.getElementById('ra-secure-card');
 const token=document.querySelector('#ra-sale-form input[name=_token]')?.value||'';
 const prices=new Map();prices.active=false;window.raListPrices=prices;
 const labels={customer:'customer’s list',override:'chosen for this sale',counter_default:'counter default'};
 let gen=0,pending=null;const asked=new Set();
 const ids=()=>{const s=new Set();document.querySelectorAll('#ra-cart-items .ra-product').forEach(sel=>{if(sel.value)s.add(sel.value);});
   document.querySelectorAll('#ra-cart-items .ra-product option').forEach(o=>{if(o.value&&s.size<3000)s.add(o.value);});return [...s];};
 async function load(){
  const g=++gen;const list=ids();list.forEach(i=>asked.add(i));
  if(saveRow){saveRow.hidden=!(choice&&choice.value&&customer.value);if(saveRow.hidden&&save)save.checked=false;}
  if(secure){const block=!!(choice&&choice.value);secure.dataset.listBlock=block?'1':'0';if(block)secure.disabled=true;else if(secure.dataset.unavailable!=='1')secure.disabled=false;}
  if(!list.length){nameEl.textContent='Retail price';prices.clear();prices.active=false;return;}
  nameEl.textContent='Checking…';
  try{
   const r=await fetch(box.dataset.quoteUrl,{method:'POST',headers:{'Content-Type':'application/json',Accept:'application/json','X-CSRF-TOKEN':token},
     body:JSON.stringify({customer_id:customer.value||null,price_list_id:(choice&&choice.value)||null,product_ids:list.map(Number)})});
   const j=await r.json().catch(()=>({}));if(g!==gen)return;
   if(!r.ok){nameEl.textContent=j.message||'Prices could not be checked. The sale is priced when you complete it.';return;}
   prices.clear();
   if(j.list){prices.active=true;for(const [k,v] of Object.entries(j.prices||{}))prices.set(String(k),Number(v));nameEl.textContent=j.list.name+' ('+(labels[j.source]||'price list')+')';}
   else{prices.active=false;nameEl.textContent='Retail price';}
   window.raRecalculate&&window.raRecalculate();
  }catch(e){if(g===gen)nameEl.textContent='Prices could not be checked. The sale is priced when you complete it.';}
 }
 const soon=()=>{clearTimeout(pending);pending=setTimeout(load,150);};
 customer.addEventListener('change',soon);choice&&choice.addEventListener('change',soon);
 document.addEventListener('ra-price-missing',()=>{if(ids().some(i=>!asked.has(i)))soon();});
 document.getElementById('ra-cart-items')?.addEventListener('change',e=>{if(e.target.classList.contains('ra-product'))soon();});
 load();
})();
</script>
@endif
@endsection
