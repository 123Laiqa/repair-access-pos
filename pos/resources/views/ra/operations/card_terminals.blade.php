@extends('ra.layout')
@section('title','Card terminals')
@section('topbar','Card terminals')
@section('content')
<style>.form-grid>.btn,.form-grid>button{grid-column:1/-1;justify-self:start;width:auto}.ra-check{display:flex!important;align-items:center;gap:10px;font-weight:600;margin:4px 0}.ra-check input{width:18px!important;height:18px!important;margin:0;flex:none}</style>
<div class="pagehead"><div><div class="eyebrow">Payments</div><h1>Card terminals</h1><p class="sub">Connect your card machine so the till sends the sale total straight to it. When the customer's card is approved, the sale is completed with that payment attached.</p></div></div>
@if(session('message'))<div class="notice">{{ session('message') }}</div>@endif
@if($errors->any())<div class="notice">{{ $errors->first() }}</div>@endif
@foreach($terminals as $item)
@php $t=$item->row; $s=$item->settings; @endphp
<div class="card"><h2>{{ $t->name }} · {{ $labels[$t->provider] ?? $t->provider }} @if(!$t->active)<span class="badge">Off</span>@endif</h2>
<form method="POST" action="{{ route('ra.terminals.update',$t->id) }}" class="form-grid">@csrf
<input type="hidden" name="provider" value="{{ $t->provider }}">
<div class="field"><label>Name</label><input name="name" value="{{ $t->name }}" maxlength="80"></div>
<div class="field"><label>Branch</label><select name="ra_branch_id"><option value="">Any branch</option>@foreach($branches as $b)<option value="{{ $b->id }}" @selected((int)$t->ra_branch_id===(int)$b->id)>{{ $b->name }}</option>@endforeach</select></div>
@if($t->provider==='sumup')
<div class="field"><label>Merchant code</label><input name="merchant_code" value="{{ $s['merchant_code'] }}"></div>
<div class="field"><label>API key (leave blank to keep {{ $s['api_key'] }})</label><input name="api_key" type="password" autocomplete="off"></div>
<div class="field"><label>Affiliate key (leave blank to keep {{ $s['affiliate_key'] ?? 'none' }})</label><input name="affiliate_key" type="password" autocomplete="off"></div>
<div class="field"><label>App ID</label><input name="app_id" value="{{ $s['app_id'] }}"></div>
<p class="tiny">Paired reader: {{ $s['reader_id'] ?: 'none yet' }}</p>
@elseif($t->provider==='stripe')
<div class="field"><label>Stripe reader ID (tmr_…)</label><input name="terminal_id" value="{{ $s['terminal_id'] }}" maxlength="64"></div>
@if(config('ra_mobile_staff.card_payments'))<div class="field"><label>Stripe location ID for phones (tml_…, optional)</label><input name="location_id" value="{{ $s['location_id'] ?? '' }}" maxlength="64"></div>@endif
<div class="field"><label>Stripe secret or restricted key (leave blank to keep {{ $s['api_key'] }})</label><input name="api_key" type="password" autocomplete="off"></div>
<p class="tiny">{{ ($s['sandbox'] ?? false) ? 'Test key: no real cards are charged.' : 'Live key: real cards are charged to your own Stripe account.' }}</p>
@elseif($t->provider==='square')
<div class="field"><label>Square Terminal device ID</label><input name="terminal_id" value="{{ $s['terminal_id'] }}" maxlength="64"></div>
<div class="field"><label>Square access token (leave blank to keep {{ $s['api_key'] }})</label><input name="api_key" type="password" autocomplete="off"></div>
@elseif($t->provider==='dojo')
<div class="field"><label>Dojo terminal ID</label><input name="terminal_id" value="{{ $s['terminal_id'] }}" maxlength="64"></div>
<div class="field"><label>Dojo API key (leave blank to keep {{ $s['api_key'] }})</label><input name="api_key" type="password" autocomplete="off"></div>
<p class="tiny">Webhook address for the Dojo developer portal (payment_intent.status_updated): {{ \App\Support\RaPortalHosts::serviceUrl('payments/terminals/dojo/'.$t->webhook_token, route('ra.terminals.dojo.webhook', $t->webhook_token)) }}</p>
@else
<div class="field"><label>Paypoint reference</label><input name="paypoint_ref" value="{{ $s['paypoint_ref'] }}"></div>
<div class="field"><label>Till ID (6 letters/numbers)</label><input name="pos_id" value="{{ $s['pos_id'] }}" maxlength="6"></div>
<div class="field"><label>Till reference</label><input name="pos_reference" value="{{ $s['pos_reference'] }}" maxlength="15"></div>
<p class="tiny">Registered: {{ !empty($s['license_key']) ? 'yes' : 'not yet' }}</p>
@endif
<label class="ra-check"><input type="checkbox" name="sandbox" value="1" @checked($s['sandbox'] ?? false)> Test (sandbox) mode</label>
<label class="ra-check"><input type="checkbox" name="active" value="1" @checked($t->active)> Switched on</label>
<button class="btn">Save</button></form>
@if($t->provider==='sumup')
<div style="display:flex;gap:12px;flex-wrap:wrap;margin-top:12px">
<form method="POST" action="{{ route('ra.terminals.readers',$t->id) }}">@csrf<button class="btn soft">Test connection</button></form>
<form method="POST" action="{{ route('ra.terminals.pair',$t->id) }}" style="display:flex;gap:8px;flex-wrap:wrap">@csrf<input name="pairing_code" placeholder="Code shown on the Solo" maxlength="12" required><input name="reader_name" placeholder="Reader name, e.g. Till 1" maxlength="64"><button class="btn soft">Pair reader</button></form>
</div>
@if(isset($readers[$t->id]))<ul>@foreach($readers[$t->id] as $r)<li>{{ $r['name'] ?: $r['id'] }} · {{ $r['model'] }} · {{ $r['status'] }}</li>@endforeach</ul>@endif
@elseif($t->provider==='stripe')
<form method="POST" action="{{ route('ra.terminals.readers',$t->id) }}" style="margin-top:12px">@csrf<button class="btn soft">Test connection and list readers</button></form>
@if(isset($readers[$t->id]))<ul>@foreach($readers[$t->id] as $r)<li>{{ $r['name'] ?: 'Reader' }} · ID {{ $r['id'] }} · {{ $r['model'] }} · {{ $r['status'] }}</li>@endforeach</ul>@endif
@elseif($t->provider==='square')
<form method="POST" action="{{ route('ra.terminals.readers',$t->id) }}" style="margin-top:12px">@csrf<button class="btn soft">Test connection and list Terminals</button></form>
@if(isset($readers[$t->id]))<ul>@foreach($readers[$t->id] as $r)<li>{{ $r['name'] ?: 'Square Terminal' }} · ID {{ $r['id'] }} · {{ $r['status'] }}</li>@endforeach</ul>@endif
@elseif($t->provider==='dojo')
<form method="POST" action="{{ route('ra.terminals.readers',$t->id) }}" style="margin-top:12px">@csrf<button class="btn soft">Test connection and list terminals</button></form>
@if(isset($readers[$t->id]))<ul>@foreach($readers[$t->id] as $r)<li>{{ $r['name'] ?: 'Terminal' }} · ID {{ $r['id'] }} · {{ $r['status'] }}</li>@endforeach</ul>@endif
@else
<div style="margin-top:12px"><input id="wp-code-{{ $t->id }}" placeholder="8-character activation code" maxlength="8"> <button class="btn soft" type="button" data-wp-register="{{ $t->id }}" data-url="{{ ($s['sandbox'] ?? false) ? 'wss://ws.muat.worldpaypp.com:443' : 'wss://ipscloud.worldpay.com:443' }}/ipc-app/payment/{{ rawurlencode($s['paypoint_ref']) }}stomp" data-pos-id="{{ $s['pos_id'] }}" data-pos-ref="{{ $s['pos_reference'] }}" data-publisher="{{ $s['publisher_id'] }}" data-save="{{ route('ra.terminals.worldpay.licence',$t->id) }}">Register this till with Worldpay</button> <span id="wp-msg-{{ $t->id }}" class="tiny"></span></div>
@endif
</div>
@endforeach
<div class="card"><h2>Add a terminal</h2>
<form method="POST" action="{{ route('ra.terminals.store') }}" class="form-grid">@csrf
<div class="field"><label>Provider</label><select name="provider" id="new-provider">@foreach($providers as $k=>$v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select></div>
<div class="field"><label>Name</label><input name="name" placeholder="e.g. Front counter" maxlength="80"></div>
<div class="field"><label>Branch</label><select name="ra_branch_id"><option value="">Any branch</option>@foreach($branches as $b)<option value="{{ $b->id }}">{{ $b->name }}</option>@endforeach</select></div>
<div class="field" data-for="sumup"><label>SumUp merchant code</label><input name="merchant_code"></div>
<div class="field" data-for="sumup"><label>SumUp API key</label><input name="api_key" type="password" autocomplete="off"></div>
<div class="field" data-for="sumup"><label>SumUp affiliate key</label><input name="affiliate_key" type="password" autocomplete="off"></div>
<div class="field" data-for="sumup"><label>SumUp app ID</label><input name="app_id"></div>
<div class="field" data-for="dojo" hidden><label>Dojo API key</label><input name="api_key" type="password" autocomplete="off" disabled></div>
<div class="field" data-for="dojo" hidden><label>Dojo terminal ID</label><input name="terminal_id" maxlength="64" placeholder="Save, then use Test connection to list terminals" disabled></div>
<div class="field" data-for="stripe" hidden><label>Stripe secret or restricted key</label><input name="api_key" type="password" autocomplete="off" disabled></div>
<div class="field" data-for="stripe" hidden><label>Stripe reader ID (tmr_…)</label><input name="terminal_id" maxlength="64" placeholder="Save, then use Test connection to list readers" disabled></div>
@if(config('ra_mobile_staff.card_payments'))<div class="field" data-for="stripe" hidden><label>Stripe location ID for phones (tml_…, optional)</label><input name="location_id" maxlength="64" placeholder="Needed for card readers and Tap to Pay in the phone app" disabled></div>@endif
@if(isset($providers['square']))<div class="field" data-for="square" hidden><label>Square access token</label><input name="api_key" type="password" autocomplete="off" disabled></div>
<div class="field" data-for="square" hidden><label>Square Terminal device ID</label><input name="terminal_id" maxlength="64" placeholder="Save, then use Test connection to list Terminals" disabled></div>@endif
<div class="field" data-for="worldpay" hidden><label>Worldpay paypoint reference</label><input name="paypoint_ref" maxlength="20"></div>
<div class="field" data-for="worldpay" hidden><label>Till ID (6 letters/numbers)</label><input name="pos_id" maxlength="6"></div>
<div class="field" data-for="worldpay" hidden><label>Till reference</label><input name="pos_reference" maxlength="15"></div>
<label class="ra-check"><input type="checkbox" name="sandbox" value="1"> Test (sandbox) mode</label>
<button class="btn primary">Add terminal</button></form>
<p class="tiny">SumUp: create an API key and affiliate key in your SumUp developer settings, then pair the Solo reader using the code it shows. Worldpay: Worldpay gives you the paypoint reference and a till activation code.@if(isset($providers['dojo'])) Dojo: create an API key in the Dojo developer portal; the terminal ID is shown on the terminal list.@endif @if(isset($providers['stripe'])) Stripe Terminal: register the reader in your Stripe dashboard, create a restricted key with Terminal and PaymentIntents write access, then pick the reader. Payments go to your own Stripe account.@endif @if(isset($providers['square'])) Square Terminal: pair the Terminal with a Terminal API device code in your Square dashboard and create an access token with payments and devices access. Payments go to your own Square account.@endif</p></div>
<script>
(()=>{const p=document.getElementById('new-provider');const sw=()=>document.querySelectorAll('[data-for]').forEach(e=>{e.hidden=e.dataset.for!==p.value;e.querySelectorAll('input').forEach(i=>i.disabled=e.hidden)});p.addEventListener('change',sw);sw();
const csrf=document.querySelector('input[name=_token]')?.value||'';
document.querySelectorAll('[data-wp-register]').forEach(btn=>btn.addEventListener('click',()=>{const id=btn.dataset.wpRegister,code=document.getElementById('wp-code-'+id).value.trim(),msg=document.getElementById('wp-msg-'+id);
 if(!/^[A-Za-z0-9]{8}$/.test(code))return msg.textContent='Enter the 8-character activation code.';
 const uuid=()=>crypto.randomUUID(),corr=uuid(),ws=new WebSocket(btn.dataset.url);const frame=(c,h,b='')=>c+'\n'+Object.entries(h).map(([k,v])=>k+':'+v).join('\n')+'\n\n'+b+'\0';msg.textContent='Contacting Worldpay…';
 ws.onopen=()=>ws.send(frame('CONNECT',{'accept-version':'1.0'}));
 ws.onmessage=async e=>{const s=String(e.data),head=s.split('\n\n')[0],body=s.split('\n\n').slice(1).join('\n\n').replace(/\0$/,'');
  if(head.startsWith('CONNECTED')){ws.send(frame('SUBSCRIBE',{destination:'/client/v1/pos/registration',id:'r'}));ws.send(frame('SEND',{destination:'/v1/pos/registration','content-type':'application/json','x-wp-correlation-id':corr,'x-wp-message-id':uuid(),'x-wp-publisher-id':btn.dataset.publisher},JSON.stringify({pointOfSaleId:btn.dataset.posId,pointOfSaleReference:btn.dataset.posRef,pointOfSaleActivationCode:code})))}
  else if(head.includes('/client/v1/pos/registration')){ws.close();let key='';try{key=JSON.parse(body).pointOfSaleLicenseKey||''}catch(_){}if(!key)return msg.textContent='Worldpay did not return a licence key.';
   const r=await fetch(btn.dataset.save,{method:'POST',headers:{'Content-Type':'application/json','Accept':'application/json','X-CSRF-TOKEN':csrf},body:JSON.stringify({license_key:key})});msg.textContent=r.ok?'Registered. You can take payments.':'Could not save the licence key.'}
  else if(head.startsWith('ERROR')){ws.close();msg.textContent='Worldpay refused the registration.'}};
 ws.onerror=()=>msg.textContent='Could not reach Worldpay.';}));})();
</script>
@endsection
