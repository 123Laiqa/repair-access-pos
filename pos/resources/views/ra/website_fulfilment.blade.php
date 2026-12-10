@extends('ra.layout')
@section('title','Website collection and UK delivery')
@section('topbar','Website fulfilment')
@section('content')
<div class="pagehead"><div><h1>Website collection and UK delivery</h1><p>Customers can collect where their whole basket is in stock. Delivery orders go to the dispatch branch for payment and despatch.</p></div></div>
@if(session('message'))<p class="notice">{{ session('message') }}</p>@endif
@if($errors->any())<ul role="alert">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>@endif
<form method="post" action="{{ route('ra.website.fulfilment.save') }}">@csrf
<input type="hidden" name="editing" value="1"><input type="hidden" name="channels" value="1">
<div class="card"><h2>How customers get their order</h2>
<p>Choose for each website section. A basket with items from both sections only offers a method that both allow. Collection needs the whole basket in stock at one branch.</p>
<table class="table"><thead><tr><th>Section</th><th>Collect in store</th><th>Royal Mail delivery</th><th>Who pays delivery</th></tr></thead><tbody>
@foreach(['buy'=>'Buy (devices)','accessories'=>'Accessories'] as $ch=>$label)
<tr><td>{{ $label }}</td>
<td><label><input type="checkbox" name="{{ $ch }}_collection" value="1" @checked(old('editing')?old($ch.'_collection'):$channels[$ch]['collection'])> Offer</label></td>
<td><label><input type="checkbox" name="{{ $ch }}_standard" value="1" @checked(old('editing')?old($ch.'_standard'):$channels[$ch]['standard'])> Offer</label></td>
<td><select name="{{ $ch }}_payer" aria-label="Who pays delivery for {{ $label }}">
<option value="customer" @selected(old($ch.'_payer',$channels[$ch]['payer'])==='customer')>Customer pays the delivery charge</option>
<option value="shop" @selected(old($ch.'_payer',$channels[$ch]['payer'])==='shop')>Shop pays (free delivery for the customer)</option></select></td></tr>
@endforeach
</tbody></table>
<p><small>When the shop pays, no delivery charge is added to the customer's total and the Royal Mail price is recorded as a shop cost. One parcel is charged once; a mixed basket is free only when both sections are shop-paid.</small></p></div>
<div class="card"><h2>Royal Mail delivery</h2>
<p><label>Dispatch branch <select name="dispatch"><option value="">Choose branch</option>@foreach($branches as $id=>$name)<option value="{{ $id }}" @selected(old('dispatch',$row?->dispatch_branch_id)==$id)>{{ $name }}</option>@endforeach</select></label></p>
<p><label>Royal Mail online tariff <select name="tariff"><option value="">Choose service and packed parcel</option>
@foreach(\App\Services\WebsiteFulfilment::tariffs() as $key=>$rate)<option value="{{ $key }}" @selected(old('tariff',$row?->tariff)===$key)>{{ $rate['name'] }} · {{ $rate['format'] }} · £{{ number_format($rate['fee']/100,2) }}</option>@endforeach
</select></label></p>
<p><label>Maximum items that fit this parcel together <input type="number" min="1" max="150" name="parcel_limit" value="{{ old('parcel_limit',$row?->parcel_limit??1) }}"></label><br><small>Choose eligible products below. Every combination up to this quantity must fit the weight and dimensions of the selected band. Medium parcels must fit 61 × 46 × 46 cm.</small></p>
<p>Published online prices checked 3 December 2026. <a href="https://www.royalmail.com/current-postage-prices" target="_blank" rel="noopener">Royal Mail prices</a></p>
<p><label>Excluded postcode areas or districts <input name="excluded" placeholder="e.g. BT, IV27" value="{{ old('excluded',$row?implode(', ',\App\Services\WebsiteFulfilment::stringList($row->excluded_areas)):'') }}"></label></p>
<p><label>Postage SKU for customer-paid delivery <input name="postage" value="{{ old('postage',$postage) }}"></label><br><small>Use a non-serialised postage charge SKU with website publishing off. Its POS tax settings apply to the delivery line on the receipt. Postage does not require inventory.</small></p>
<p><label><input type="checkbox" name="all" value="1" @checked(old('editing')?old('all'):$row?->all_products)> All published stock at the dispatch branch can be sent</label></p>
<p><label>Or list dispatchable product SKUs, one per line<br><textarea name="skus" rows="4">{{ old('skus',$skus) }}</textarea></label></p></div>
<div class="card"><h2>Sell to Us by post</h2>
<p>Customers can post their device instead of visiting a branch. When this is off, the Sell to Us page stays as it is (branch visit only).</p>
<label><input type="checkbox" name="sell_post" value="1" @checked(old('editing')?old('sell_post'):$sellPostal['enabled'])> Offer Sell to Us by post (Royal Mail)</label>
<p><label>Branch that receives posted devices <select name="sell_branch"><option value="">Same as dispatch branch</option>@foreach($branches as $id=>$name)<option value="{{ $id }}" @selected((int)old('sell_branch',$sellPostal['branch'])===(int)$id)>{{ $name }}</option>@endforeach</select></label></p>
<p><label>Postage <select name="sell_payer">
<option value="shop" @selected(old('sell_payer',$sellPostal['payer'])==='shop')>Shop pays: no postage price is shown to the customer</option>
<option value="customer" @selected(old('sell_payer',$sellPostal['payer'])==='customer')>Customer pays: show this postage price</option></select></label></p>
<p><label>Postage price (£) <input type="number" step="0.01" min="0" max="100" name="sell_fee" value="{{ old('sell_fee',$sellPostal['fee_pence']?number_format($sellPostal['fee_pence']/100,2,'.',''):'') }}"></label><br>
<small>Customer pays: shown as a separate charge before they send the request. It is never taken from their payout. Taking payment for it online is not switched on yet; the shop arranges payment. Shop pays: kept as your internal postage cost and never shown on the website.</small></p>
<p><label>Expected arrival text shown to customers <input name="sell_eta" maxlength="120" placeholder="e.g. 1 to 2 working days" value="{{ old('sell_eta',$sellPostal['eta']) }}"></label></p></div>
<div class="card"><h2>Sell to Us in branch</h2><p>Select branches that do not accept website trade-ins.</p>
@foreach($branches as $id=>$name)<label style="display:block"><input type="checkbox" name="trade_disabled[]" value="{{ $id }}" @checked(in_array($id,old('editing')?old('trade_disabled',[]):($row?\App\Services\WebsiteFulfilment::idList($row->trade_disabled):[])))> {{ $name }}</label>@endforeach</div>
<button type="submit" class="btn">Save website settings</button></form>
@endsection
