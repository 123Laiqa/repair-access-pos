@extends('ra.layout')
@section('title',$document['source']==='issued_snapshot' ? $document['title'] : 'Historical refund copy')
@section('topbar','Refund document')
@section('content')
@php
 $displayTitle = $document['source']==='issued_snapshot' ? $document['title'] : 'Historical refund copy';
@endphp
@include('ra.operations.partials.retail_document_print')
<div class="pagehead print-hide"><div><div class="eyebrow">Recorded refund</div><h1>{{ $displayTitle }} #{{ $document['document_number'] }}</h1></div><div class="actions"><a href="{{ route('ra.invoices.show',$document['sale_id']) }}" class="btn soft">Back to sale details</a><a href="{{ route('ra.returns.index',['receipt'=>\App\Support\RaReturnsNavigation::receipt($document['sale_id'])]) }}" class="btn soft">Returns &amp; Refunds</a><a href="{{ route('ra.sales.show',$document['sale_id']) }}" class="btn soft">Original receipt</a><button type="button" class="btn" onclick="raPrintReceipt('a4')">Print A4</button><button type="button" class="btn soft" onclick="raPrintReceipt('80')">Print 80mm</button></div></div>
@if($document['status']==='requires_review')
<div class="card print-hide" style="border-color:#eab308"><h2>Invoice details need review</h2><p>The refund is recorded. This document is a refund confirmation; review the following before issuing a complete VAT credit document.</p><ul>@foreach($document['review_reasons'] as $reason)<li>{{ $reason }}</li>@endforeach</ul></div>
@endif
<div class="card ra-sale-receipt" style="max-width:760px;margin:auto">
<h1>{{ $document['seller']['name'] }}</h1>
<h2>{{ $displayTitle }} #{{ $document['document_number'] }}</h2>
<p>Issued: {{ $document['issued_at'] }}<br>Original receipt / invoice: #{{ $document['original_sale_number'] }} · {{ $document['original_sale_date'] }}<br>Return #{{ $document['return_id'] }} · Refund #{{ $document['refund_id'] }}</p>
@if($document['source']!=='issued_snapshot')
<p class="tiny" data-historical-credit-notice>No original credit document snapshot was saved. This historical refund copy uses available transaction records. @if($document['original_sale_source']==='issued_snapshot')Supplier and customer details come from the saved original sale document.@else Original supplier and customer identity details were not preserved; contact details come from available records.@endif</p>
@elseif($document['original_sale_source']!=='issued_snapshot')
<p class="tiny">The original sale did not preserve supplier and customer identity details. The details below were captured from available records when this refund document was issued.</p>
@endif
<div class="ra-document-identity"><div><strong>Supplier</strong><p>{{ $document['seller']['name'] }}
{{ $document['seller']['branch_name'] }}
{{ $document['seller']['address'] }}@if($document['seller']['phone'])<br>{{ $document['seller']['phone'] }}@endif</p>@if($document['seller']['vat_number'])<p>VAT registration: {{ $document['seller']['vat_number'] }}</p>@endif</div>
<div><strong>Customer</strong><p>{{ $document['buyer']['name'] ?: 'Walk-in' }}@if($document['buyer']['address'])<br>{{ $document['buyer']['address'] }}@endif</p></div></div>
<p><strong>Reason for refund:</strong> {{ $document['reason'] }}</p>
@php
 $itemAllocated = isset($document['item_allocation_version']);
@endphp
<h3>{{ $itemAllocated ? 'Items credited in this refund' : ($document['whole_return'] ? 'Returned items' : 'Returned items — reference') }}</h3>
@if($itemAllocated && !$document['whole_return'])<p class="tiny">Returned quantities identify the original return. Each credited amount below belongs to this refund only; a partial value credit does not record another physical return.</p>
@elseif(!$document['whole_return'])<p class="tiny">These items identify the return. This document records only the refund amount shown below; it does not allocate that refund between individual items.</p>@endif
<div class="table-wrap"><table><thead><tr><th>Description</th><th>Returned qty</th>@if($itemAllocated || $document['whole_return'])<th>Credited total</th>@endif</tr></thead><tbody>
@foreach($document['returned_items'] as $line)
<tr><td>{{ $line['description'] }}<div class="tiny">SKU {{ $line['sku'] }}@if($line['margin']) · Margin scheme - second hand goods @endif @if($line['serial']) · IMEI/Serial {{ $line['serial'] }} @endif @if($line['margin'] && $line['stockbook_number']) · Stockbook #{{ $line['stockbook_number'] }} @endif</div>
@if($itemAllocated && !$line['margin'])<div class="tiny">Credit excluding VAT £{{ number_format($line['credited_customer_net_pence']/100,2) }}<br>VAT {{ $line['vat_bps']/100 }}%: £{{ number_format($line['credited_customer_vat_pence']/100,2) }}</div>@endif
</td><td data-label="Returned qty">{{ $line['return_quantity'] }}</td>@if($itemAllocated || $document['whole_return'])<td data-label="Credited total">£{{ number_format(($itemAllocated ? $line['credited_gross_pence'] : $line['return_gross_pence'])/100,2) }}</td>@endif</tr>
@endforeach
</tbody></table></div>
<div class="ra-document-totals">
@if($document['totals']['customer_vat_pence']!==null)
<p>{{ $document['has_margin'] ? 'Credit before separately shown VAT' : 'Credit excluding VAT' }}: <b>£{{ number_format($document['totals']['customer_net_pence']/100,2) }}</b></p>
@foreach($document['totals']['vat_rates'] as $rate)
@if($itemAllocated)<p class="tiny">{{ $rate['rate_bps']/100 }}% items excluding VAT: £{{ number_format($rate['net_pence']/100,2) }}</p>@endif
<p>{{ $document['has_margin'] ? 'VAT on non-margin items' : 'VAT credited' }} ({{ $rate['rate_bps']/100 }}%): <b>£{{ number_format($rate['vat_pence']/100,2) }}</b></p>@endforeach
@endif
<p><strong>Total credited:</strong> <b>£{{ number_format($document['totals']['gross_pence']/100,2) }}</b></p>
<p>Recorded refund method: <b>{{ ucwords(str_replace('_',' ',$document['method'])) }}</b></p>
</div>
@if($document['has_margin'])<p class="tiny">Margin scheme - second hand goods. VAT on margin items is not shown separately.</p>@endif
@if($document['presentation']==='requires_allocation_review')<p class="tiny">VAT credit details are not included in this refund confirmation. Contact the shop if you need a VAT credit document.</p>@endif
</div>
@endsection
