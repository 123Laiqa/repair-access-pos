@extends('ra.layout')
@section('title',$document['title'].' '.$document['document_number'])
@section('topbar','Retail account credit')
@section('content')
@include('ra.operations.partials.retail_document_print')
<div class="pagehead print-hide"><div><div class="eyebrow">Returned goods</div><h1>{{ $document['title'] }} {{ $document['document_number'] }}</h1></div><div class="actions"><a class="btn soft" href="{{ route('ra.payment-accounts.show',$sale->id) }}">Payments &amp; balance</a><a class="btn soft" href="{{ route('ra.sales.show',$sale->id) }}">Original invoice / receipt</a><button type="button" class="btn" onclick="raPrintReceipt('a4')">Print A4</button><button type="button" class="btn soft" onclick="raPrintReceipt('80')">Print 80mm</button></div></div>
<div class="card ra-sale-receipt" style="max-width:760px;margin:auto">
<h1>{{ $document['seller']['name'] }}</h1><h2>{{ $document['title'] }} {{ $document['document_number'] }}</h2><p>Issued: {{ $document['issued_at'] }}<br>Original invoice / receipt: {{ $document['original_sale_number'] }} · {{ $document['original_sale_date'] }}<br>Return #{{ $document['return_id'] }}</p>
@if($document['review_reasons'] ?? [])<div class="notice"><strong>Original document details need review</strong><ul>@foreach($document['review_reasons'] as $reason)<li>{{ $reason }}</li>@endforeach</ul><p>The recorded goods credit is retained. These details have not been certified as a complete VAT credit document.</p></div>@endif
<div class="ra-document-identity"><div><strong>Supplier</strong><p>{{ $document['seller']['name'] }}<br>{{ $document['seller']['branch_name'] }}<br>{{ $document['seller']['address'] }}@if($document['seller']['phone'])<br>{{ $document['seller']['phone'] }}@endif</p>@if($document['seller']['vat_number'])<p>VAT registration: {{ $document['seller']['vat_number'] }}</p>@endif</div><div><strong>Customer</strong><p>{{ $document['buyer']['name'] ?: 'Walk-in' }}@if($document['buyer']['address'])<br>{{ $document['buyer']['address'] }}@endif</p></div></div>
<p><strong>Reason:</strong> {{ $document['reason'] }}</p><h3>Returned items credited</h3>
<div class="table-wrap"><table><thead><tr><th>Description</th><th>Returned qty</th><th>Goods credited</th></tr></thead><tbody>
@foreach($document['returned_items'] as $line)<tr><td>{{ $line['description'] }}<div class="tiny">SKU {{ $line['sku'] }}@if($line['serial']) · IMEI/Serial {{ $line['serial'] }}@endif @if($line['margin']) · Margin scheme - second hand goods @if($line['stockbook_number']) · Stockbook #{{ $line['stockbook_number'] }}@endif @endif</div>@unless($line['margin'])<div class="tiny">Excluding VAT £{{ number_format($line['credited_customer_net_pence']/100,2) }}<br>VAT {{ $line['vat_bps']/100 }}%: £{{ number_format($line['credited_customer_vat_pence']/100,2) }}</div>@endunless</td><td data-label="Returned qty">{{ $line['return_quantity'] }}</td><td data-label="Goods credited">£{{ number_format($line['credited_gross_pence']/100,2) }}</td></tr>@endforeach
</tbody></table></div><div class="ra-document-totals">
@if($document['totals']['customer_vat_pence']!==null)<p>{{ $document['has_margin'] ? 'Credit before separately shown VAT' : 'Credit excluding VAT' }}: <b>£{{ number_format($document['totals']['customer_net_pence']/100,2) }}</b></p>@foreach($document['totals']['vat_rates'] as $rate)<p>{{ $document['has_margin'] ? 'VAT on non-margin items' : 'VAT credited' }} ({{ $rate['rate_bps']/100 }}%): <b>£{{ number_format($rate['vat_pence']/100,2) }}</b></p>@endforeach @endif
<p><strong>Total goods credited:</strong> <b>£{{ number_format($document['totals']['gross_pence']/100,2) }}</b></p></div>
<p>This credit reduces the invoice value. It does not record a money refund. Any refund paid to the customer is recorded separately against the account.</p>
@if($document['has_margin'])<p class="tiny">Margin scheme - second hand goods. VAT on margin items is not shown separately.</p>@endif
<p class="tiny">Supplier, customer and item details retain the original issued invoice details.</p>
</div>
@endsection
