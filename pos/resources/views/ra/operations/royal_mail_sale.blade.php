@extends('ra.layout')
@section('title','Royal Mail postage')
@section('topbar','Retail sales')
@section('content')
<div class="pagehead"><div><h1>Royal Mail postage</h1><p class="sub">Sale #{{ $sale->id }} · £{{ number_format($sale->total_pence/100,2) }}</p></div><a class="btn light" href="{{ route('ra.sales.show',$sale->id) }}">Sale receipt</a></div>
@if($shipment)
<section class="card"><h2>{{ ['sending'=>'Checking submission','exported'=>'Order in Click & Drop','check_required'=>'Check the existing submission','rejected'=>'Submission declined'][$shipment->status] }}</h2>
<p>Order reference <strong>{{ $shipment->reference }}</strong> · {{ $shipment->account }} · {{ $shipment->service_code }}</p>
@if($shipment->last_issue)<p role="status">{{ $shipment->last_issue }}</p>@endif
@if($shipment->tracking_number)<p>Tracking number <strong>{{ $shipment->tracking_number }}</strong></p>@endif
@if($shipment->provider_shipped_at)<p>Marked despatched by Royal Mail on {{ $shipment->provider_shipped_at }}.</p>@endif
@if($shipment->status!=='rejected')<form method="post" action="{{ route('ra.royal-mail.tracking',$sale->id) }}">@csrf<button class="btn">Check order and tracking</button></form>@endif
@if($shipment->status==='exported')<p><a class="btn light" href="{{ route('ra.royal-mail.label',$sale->id) }}">Download generated postage label (OBA)</a></p>@endif
</section>
@endif
@if(!$shipment || $shipment->status==='rejected')
@if($services)
<section class="card"><h2>Send this purchase to Click &amp; Drop</h2><p>Use this for one parcel to England, Scotland or Wales when the shop covers postage. Finish and print the label in Click &amp; Drop.</p>
<form method="post" action="{{ route('ra.royal-mail.submit',$sale->id) }}">@csrf
@foreach(['recipient'=>'Recipient name','address_line1'=>'Address line 1','address_line2'=>'Address line 2 (optional)','city'=>'Town or city','postcode'=>'Postcode'] as $field=>$label)
<div class="field"><label for="rm-{{ $field }}">{{ $label }}</label><input id="rm-{{ $field }}" name="{{ $field }}" value="{{ old($field) }}" @required($field!=='address_line2')></div>@endforeach
<div class="field"><label for="rm-service">Shipping service</label><select id="rm-service" name="service" required><option value="">Select a service</option>@foreach($services as $key=>$s)<option value="{{ $key }}" @selected(old('service')===$key)>{{ $s['account'] }} · {{ $s['name'] }} ({{ $s['code'] }})</option>@endforeach</select></div>
<div class="field"><label for="rm-format">Package format</label><select id="rm-format" name="format" required><option value="">Select the format</option>@foreach(['largeLetter'=>'Large letter','smallParcel'=>'Small parcel','mediumParcel'=>'Medium parcel','parcel'=>'Parcel'] as $key=>$label)<option value="{{ $key }}" @selected(old('format')===$key)>{{ $label }}</option>@endforeach</select></div>
<div class="field"><label for="rm-weight">Packed weight in grams</label><input type="number" min="1" max="30000" id="rm-weight" name="weight" value="{{ old('weight') }}" required></div>
<label><input type="checkbox" name="confirmed" required value="1"> The customer requested delivery to this address. This parcel contains the goods on this receipt and the shop covers postage.</label>
<p>Your Click &amp; Drop account settings and postage rates apply.</p><button class="btn">Send order to Royal Mail</button></form></section>
@else<p>Ask your shop owner to connect Royal Mail and refresh the available services in Manage Features.</p>@endif
@endif
@endsection
