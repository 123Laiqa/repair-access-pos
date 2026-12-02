@extends('ra.layout')
@section('title','Payment record '.$document['document_number'])
@section('topbar','Recorded Retail payment')
@section('content')
@include('ra.operations.partials.retail_document_print')
@php($methods=['cash'=>'Cash','card_recorded'=>'Card — recorded','bank_transfer_recorded'=>'Bank transfer — recorded'])
<div class="pagehead print-hide"><div><div class="eyebrow">Payment record</div><h1>{{ $document['document_number'] }}</h1></div><div class="actions"><a class="btn soft" href="{{ route('ra.payment-accounts.show',$sale->id) }}">Payments &amp; balance</a><a class="btn soft" href="{{ route('ra.sales.show',$sale->id) }}">Original invoice / receipt</a><button type="button" class="btn" onclick="raPrintReceipt('a4')">Print A4</button><button type="button" class="btn soft" onclick="raPrintReceipt('80')">Print 80mm</button></div></div>
<div class="card ra-sale-receipt" style="max-width:760px;margin:auto">
<h1>Payment record</h1><h2>{{ $document['document_number'] }}</h2><p>Original invoice / receipt: {{ $document['original_sale_number'] }}<br>Recorded at: {{ $document['received_at'] }}<br>{{ $document['event_kind']==='checkout' ? 'Recorded at checkout' : 'Recorded after checkout' }}</p>
@if(!$document['tenders'])<p>No money was recorded at checkout. This sale had an outstanding balance.</p>@else
<div class="table-wrap"><table><thead><tr><th>Method / reference</th><th>Received</th><th>Applied</th><th>Cash change</th></tr></thead><tbody>
@foreach($document['tenders'] as $tender)<tr><td>{{ $methods[$tender['method']] }}@if($tender['reference'])<div class="tiny" style="overflow-wrap:anywhere">{{ $tender['reference'] }}</div>@endif</td><td data-label="Received">£{{ number_format($tender['received_pence']/100,2) }}</td><td data-label="Applied">£{{ number_format($tender['amount_pence']/100,2) }}</td><td data-label="Cash change">£{{ number_format($tender['change_pence']/100,2) }}</td></tr>@endforeach
</tbody></table></div>@endif
<div class="ra-document-totals"><p>Money received: <b>£{{ number_format($document['totals']['received_pence']/100,2) }}</b></p><p>Cash change returned: <b>£{{ number_format($document['totals']['change_pence']/100,2) }}</b></p><p><strong>Applied to this invoice:</strong> <b>£{{ number_format($document['totals']['applied_pence']/100,2) }}</b></p></div>
<p class="tiny">This record retains the amounts recorded at the time shown. Later payments, credits and refunds appear on the Payments &amp; balance page. It does not replace the original invoice or confirm card-processor or bank settlement.</p>
</div>
@endsection
