@extends('ra.layout')
@section('title','Website collection and UK delivery')
@section('topbar','Website fulfilment')
@section('content')
<div class="pagehead"><div><h1>Website collection and UK delivery</h1><p>Customers can collect where their whole basket is in stock. Delivery orders go to the dispatch branch for payment and despatch.</p></div></div>
@if(session('message'))<p class="notice">{{ session('message') }}</p>@endif
@if($errors->any())<ul role="alert">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>@endif
<form method="post" action="{{ route('ra.website.fulfilment.save') }}">@csrf
<input type="hidden" name="editing" value="1">
<div class="card"><h2>UK delivery</h2>
<label><input type="checkbox" name="enabled" value="1" @checked(old('editing')?old('enabled'):$row?->enabled)> Offer UK delivery</label>
<p><label>Dispatch branch <select name="dispatch"><option value="">Choose branch</option>@foreach($branches as $id=>$name)<option value="{{ $id }}" @selected(old('dispatch',$row?->dispatch_branch_id)==$id)>{{ $name }}</option>@endforeach</select></label></p>
<p><label>Royal Mail online tariff <select name="tariff"><option value="">Choose service and packed parcel</option>
@foreach(\App\Services\WebsiteFulfilment::tariffs() as $key=>$rate)<option value="{{ $key }}" @selected(old('tariff',$row?->tariff)===$key)>{{ $rate['name'] }} · {{ $rate['format'] }} · £{{ number_format($rate['fee']/100,2) }}</option>@endforeach
</select></label></p>
<p><label>Maximum items that fit this parcel together <input type="number" min="1" max="150" name="parcel_limit" value="{{ old('parcel_limit',$row?->parcel_limit??1) }}"></label><br><small>Choose eligible products below. Every combination up to this quantity must fit the weight and dimensions of the selected band. Medium parcels must fit 61 × 46 × 46 cm.</small></p>
<p>Published online prices checked 3 December 2026. <a href="https://www.royalmail.com/current-postage-prices" target="_blank" rel="noopener">Royal Mail prices</a></p>
<p><label>Excluded postcode areas or districts <input name="excluded" placeholder="e.g. BT, IV27" value="{{ old('excluded',$row?implode(', ',json_decode($row->excluded_areas,true)):'') }}"></label></p>
<p><label><input type="checkbox" name="free" value="1" @checked(old('editing')?old('free'):$row?->free_delivery)> Free delivery</label></p>
<p><label>Postage SKU for paid delivery <input name="postage" value="{{ old('postage',$postage) }}"></label><br><small>Use a non-serialised postage charge SKU with website publishing off. Its POS tax settings apply to the delivery line on the receipt. Postage does not require inventory.</small></p>
<p><label><input type="checkbox" name="all" value="1" @checked(old('editing')?old('all'):$row?->all_products)> All published stock at the dispatch branch can be sent</label></p>
<p><label>Or list dispatchable product SKUs, one per line<br><textarea name="skus" rows="4">{{ old('skus',$skus) }}</textarea></label></p></div>
<div class="card"><h2>Sell to Us</h2><p>Select branches that do not accept website trade-ins.</p>
@foreach($branches as $id=>$name)<label style="display:block"><input type="checkbox" name="trade_disabled[]" value="{{ $id }}" @checked(in_array($id,old('editing')?old('trade_disabled',[]):($row?json_decode($row->trade_disabled,true):[])))> {{ $name }}</label>@endforeach</div>
<button type="submit" class="btn">Save website settings</button></form>
@endsection
