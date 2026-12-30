@extends('ra.layout')
@section('title','Services & charges')
@section('topbar','Website settings')
@section('content')
<div class="ws">
<div class="pagehead"><div><div class="eyebrow">Website management</div><h1>Services & charges</h1><p class="sub">Choose how customers can use each service, what it costs, and where you collect or visit.</p></div>@if(in_array(auth()->user()->ra_role, ['owner','manager'], true) && \Illuminate\Support\Facades\Route::has('ra.dispatch-cutoffs.index'))<div class="actions"><a class="btn soft" href="{{ route('ra.dispatch-cutoffs.index') }}">Dispatch cut-off times</a></div>@endif</div>
@include('ra.website_settings._style')
<form class="card" method="post" action="{{ route('ra.website.settings.services.save') }}">@csrf
<h2>Service options</h2>
<p class="muted">Your website shows customers the Repair options ticked here, with the charges below. Keep In store ticked if they can also bring the device to you.</p>
<div class="table-wrap"><table><thead><tr><th>Service</th>@foreach(\App\Services\RaServiceQuote::METHODS as $m=>$ml)<th>{{ $ml }}</th>@endforeach</tr></thead><tbody>
@foreach(\App\Services\RaServiceQuote::WORKFLOWS as $w=>$wl)
<tr><td>{{ $wl }}</td>@foreach(\App\Services\RaServiceQuote::METHODS as $m=>$ml)<td>
@if(isset($methods[$w][$m]))<label><input type="checkbox" aria-label="{{ $wl }} {{ $ml }}" name="methods[{{ $w }}][{{ $m }}][enabled]" value="1" @checked($methods[$w][$m]['enabled'])> On</label>
<input type="hidden" name="methods[{{ $w }}][{{ $m }}][charge_enabled]" value="0"><label class="muted"><input type="checkbox" aria-label="Charge for {{ $wl }} {{ $ml }}" name="methods[{{ $w }}][{{ $m }}][charge_enabled]" value="1" @checked($methods[$w][$m]['charge_enabled'])> Charge</label>@else<span class="muted">—</span>@endif
</td>@endforeach</tr>
@endforeach
</tbody></table></div>
@if(isset($collectionWindows))
<h2>Collection time windows</h2>
<p class="muted">Choose the time preferences customers can request for collection. All times are UK local. Windows must not overlap and are limited to real branch opening hours and booking capacity. Leave all three fields empty to remove a row. An exact pickup time is not promised.</p>
@error('collection_windows')<p role="alert">{{ $message }}</p>@enderror
<div class="table-wrap"><table><thead><tr><th>Window name</th><th>Start</th><th>End</th></tr></thead><tbody>
@foreach(array_pad($collectionWindows,12,[]) as $i=>$w)
<tr><td><input type="hidden" name="collection_windows[{{ $i }}][id]" value="{{ $w['id'] ?? '' }}"><input type="text" maxlength="60" aria-label="Window {{ $i+1 }} name" name="collection_windows[{{ $i }}][label]" value="{{ $w['label'] ?? '' }}"></td>
<td><input type="time" aria-label="Window {{ $i+1 }} start" name="collection_windows[{{ $i }}][start]" value="{{ $w['start'] ?? '' }}"></td>
<td><input type="time" aria-label="Window {{ $i+1 }} end" name="collection_windows[{{ $i }}][end]" value="{{ $w['end'] ?? '' }}"></td></tr>
@endforeach
</tbody></table></div>
@endif
<h2>Named charges</h2>
<div class="table-wrap"><table><thead><tr><th>Charge</th><th>Label shown to customers</th><th>Price (£)</th><th>Active</th></tr></thead><tbody>
@foreach($charges as $c)
<tr><td>{{ \App\Services\RaServiceQuote::CHARGES[$c['key']] }}</td><td><input type="text" maxlength="120" aria-label="{{ $c['key'] }} label" name="charges[{{ $c['key'] }}][label]" value="{{ $c['label'] }}"></td>
<td><input type="text" inputmode="decimal" aria-label="{{ $c['key'] }} price" name="charges[{{ $c['key'] }}][price]" value="{{ number_format($c['price_pence']/100,2,'.','') }}"></td>
<td><input type="checkbox" aria-label="{{ $c['key'] }} active" name="charges[{{ $c['key'] }}][active]" value="1" @checked($c['active'])></td></tr>
@endforeach
</tbody></table></div>
<p class="muted">Sell-to-us charges are deducted from the offer; the customer is never charged.</p>
<h2 id="return-postage">Return postage</h2>
<div class="row"><label><input type="radio" name="postal_return_payer" value="customer" @checked(($returnPayer ?? 'customer')==='customer')> Customer pays return postage</label>
<label><input type="radio" name="postal_return_payer" value="shop" @checked(($returnPayer ?? 'customer')==='shop')> Shop pays return postage</label></div>
<p class="muted">Postal repair quotes show return postage as its own line before the customer confirms. When the shop pays, the line shows as included at £0. Royal Mail repair pickup is set up separately.</p>
@if(isset($branchList) && $branchList->count())
<h2 id="branch-fees">Branch prices</h2>
<p class="muted">Leave a box empty to use the shop price above. Enter 0.00 for free at that branch. A charge must be active above to be used.</p>
<div class="table-wrap"><table class="branch-fees"><thead><tr><th>Branch</th>@foreach(\App\Services\RaServiceQuote::BRANCH_CHARGES as $k)<th>{{ collect($charges)->firstWhere('key',$k)['label'] ?? \App\Services\RaServiceQuote::CHARGES[$k] }} (£)</th>@endforeach</tr></thead><tbody>
@foreach($branchList as $b)<tr><td>{{ $b->name }}</td>@foreach(\App\Services\RaServiceQuote::BRANCH_CHARGES as $k)@php $bp = $branchCharges[$b->id][$k] ?? null; $sp = collect($charges)->firstWhere('key',$k)['price_pence'] ?? 0; @endphp<td><input type="text" inputmode="decimal" aria-label="{{ $b->name }} {{ $k }} price" name="branch_charges[{{ $b->id }}][{{ $k }}]" value="{{ $bp===null ? '' : number_format($bp/100,2,'.','') }}" placeholder="{{ number_format($sp/100,2,'.','') }}"></td>@endforeach</tr>@endforeach
</tbody></table></div>
@endif
<h2>Distance and area charges</h2>
<div class="row"><label><input type="radio" name="distance_fee_mode" value="replace" @checked($feeMode==='replace')> Area/distance charge replaces the named charge</label>
<label><input type="radio" name="distance_fee_mode" value="add" @checked($feeMode==='add')> Add it on top of the named charge</label></div>
<p class="muted">Order used: postcode charges first, then your town names, then distance from the shop pin.
@if($pin) Shop pin: {{ $mainName }} ({{ number_format($pin[0],5) }}, {{ number_format($pin[1],5) }}).@else <strong>No shop pin yet</strong> — add a postcode or coordinates to your main branch so distances can be worked out.@endif</p>
@foreach(\App\Services\RaServiceQuote::BOOKING_TYPES as $t=>$tl)
<h3>{{ $tl }}</h3>
<div class="grid"><div>
<strong>Distance from the shop</strong><p class="muted">Price levels, e.g. up to 3 miles £0, up to 5 miles £10, up to 10 miles £15. Further than the last level is not covered.</p>
<table><thead><tr><th>Up to (miles)</th><th>£</th></tr></thead><tbody>
@foreach(array_pad($bands[$t], count($bands[$t])+3, null) as $i=>$b)
<tr><td><input type="number" step="0.01" min="0" aria-label="Level {{ $i+1 }} up to miles" name="bands[{{ $t }}][{{ $i }}][up_to]" value="{{ isset($b) ? rtrim(rtrim(number_format($b['max'],2,'.',''),'0'),'.') : '' }}"></td>
<td><input type="text" inputmode="decimal" aria-label="Level {{ $i+1 }} price" name="bands[{{ $t }}][{{ $i }}][price]" value="{{ isset($b) ? number_format($b['price_pence']/100,2,'.','') : '' }}"></td></tr>
@endforeach
</tbody></table></div><div>
<strong>Town names</strong><p class="muted">Type the towns you cover and the price for each. Matched against the customer’s town and the area their postcode is in.</p>
<table><thead><tr><th>Town</th><th>£</th></tr></thead><tbody>
@foreach(array_pad($towns[$t], count($towns[$t])+3, null) as $i=>$r)
<tr><td><input type="text" maxlength="80" aria-label="Town {{ $i+1 }}" name="towns[{{ $t }}][{{ $i }}][town]" value="{{ $r['town'] ?? '' }}"></td>
<td><input type="text" inputmode="decimal" aria-label="Town {{ $i+1 }} price" name="towns[{{ $t }}][{{ $i }}][price]" value="{{ isset($r) ? number_format($r['price_pence']/100,2,'.','') : '' }}"></td></tr>
@endforeach
</tbody></table></div><div>
<strong>Postcode charges</strong><p class="muted">Area (BB), district (BB11) or sector (BB11 1). The most specific match wins.</p>
<table><thead><tr><th>Postcode</th><th>£</th></tr></thead><tbody>
@foreach(array_pad($tariffs[$t], count($tariffs[$t])+3, null) as $i=>$r)
<tr><td><input type="text" aria-label="Postcode {{ $i+1 }}" name="tariffs[{{ $t }}][{{ $i }}][prefix]" value="{{ $r['prefix'] ?? '' }}"></td>
<td><input type="text" inputmode="decimal" aria-label="Postcode {{ $i+1 }} price" name="tariffs[{{ $t }}][{{ $i }}][price]" value="{{ isset($r) ? number_format($r['price_pence']/100,2,'.','') : '' }}"></td></tr>
@endforeach
</tbody></table></div></div>
@endforeach
<button class="btn" type="submit">Save services</button>
</form>
<div class="card"><h2>Check a price</h2>
<form id="qp" class="row"><select name="workflow" aria-label="Service">@foreach(\App\Services\RaServiceQuote::WORKFLOWS as $w=>$wl)<option value="{{ $w }}">{{ $wl }}</option>@endforeach</select>
<select name="method" aria-label="Option">@foreach(\App\Services\RaServiceQuote::METHODS as $m=>$ml)<option value="{{ $m }}">{{ $ml }}</option>@endforeach</select>
@if(isset($branchList) && $branchList->count() > 1)<select name="branch_id" aria-label="Branch"><option value="">Shop prices</option>@foreach($branchList as $b)<option value="{{ $b->id }}">{{ $b->name }}</option>@endforeach</select>@endif<input type="text" name="postcode" placeholder="Postcode" aria-label="Postcode"><input type="text" name="town" placeholder="Town" aria-label="Town"><input type="number" step="0.1" name="miles" placeholder="Miles" aria-label="Miles"><button class="btn light" type="submit">Check</button></form>
<p id="qr" role="status"></p></div>
<script>
document.getElementById('qp').addEventListener('submit',async e=>{e.preventDefault();const p=new URLSearchParams(new FormData(e.target));for(const[k,v]of[...p])if(!v)p.delete(k);
const r=await fetch('{{ route('ra.website.settings.services.quote') }}?'+p,{headers:{Accept:'application/json'}});const j=await r.json();const o=document.getElementById('qr');
const gbp=v=>'£'+(v/100).toFixed(2);o.replaceChildren();
if(!r.ok||!j.available){o.textContent=r.ok?j.reason:(j.message||'Check the details.');return;}
const ul=document.createElement('ul');ul.className='quote-lines';for(const x of j.snapshot.parts){const li=document.createElement('li');li.textContent=x.label+': '+(x.type==='postal_return'&&x.payer==='shop'?'included (shop pays)':gbp(x.price_pence))+(x.source==='branch'?' · branch price':'');ul.append(li);}
const t=document.createElement('strong');t.textContent='Total '+gbp(j.fee_pence)+(j.snapshot.parts.length?'':' (no charge)');o.append(ul,t);});
</script>
</div>
@endsection
