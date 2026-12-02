@extends('ra.layout')
@section('title','Wholesale Volume Pricing')
@section('content')
<div style="max-width:1100px;margin:auto"><div class="eyebrow">W31 / WHOLESALE MARKETPLACE</div><h1>Wholesale Volume Pricing</h1><p style="color:#64748b">Manually approved supplier-reported bulk prices from other shops. Indicative only: not automatically applied to W28 enquiries, checkout, VAT invoices or payments.</p>
@forelse($tiers as $t)<section class="card" style="margin:14px 0"><h2>{{$t->product_name}} · {{$t->sku}}</h2><p>Supplier: {{$t->supplier_shop}} · Base £{{number_format($t->base_price,2)}} · Minimum order {{$t->base_moq}}</p><p><b>{{$t->min_quantity}}+ units — £{{number_format($t->unit_price,2)}} each</b></p><a class="btn" href="{{route('ra.wholesale.orders.buyer')}}">Send a separate price enquiry</a></section>@empty<section class="card">No approved volume pricing tiers available from other suppliers.</section>@endforelse {{$tiers->links()}}</div>
@endsection
