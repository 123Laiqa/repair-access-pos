@extends('ra.layout')
@section('title', 'Sample receipt print preview')
@section('content')
@include('ra.operations.partials.retail_document_print')
<style>
.ra-hw-sample{box-sizing:border-box;max-width:760px;margin:20px auto;overflow-wrap:anywhere}.ra-hw-sample table{width:100%;min-width:0;table-layout:fixed}.ra-hw-sample th,.ra-hw-sample td{overflow-wrap:anywhere;padding:8px}.ra-hw-sample th:first-child{width:48%}.ra-hw-sample-banner{border:2px solid currentColor;padding:10px;text-align:center;font-weight:800}.ra-hw-sample[data-paper="80"]{width:72mm;max-width:100%;font-size:11px;padding:10px}.ra-hw-sample[data-paper="80"] h1{font-size:18px}.ra-hw-sample[data-paper="80"] h2{font-size:14px}.ra-hw-sample[data-paper="80"] .ra-document-totals{margin:12px 0 0;max-width:none}.ra-hw-sample[data-paper="80"] th,.ra-hw-sample[data-paper="80"] td{padding:5px 2px}.ra-hw-sample[data-paper="80"] .ra-document-totals b{margin-left:6px}
@media(max-width:420px){.ra-hw-sample{padding:12px}.ra-hw-sample th,.ra-hw-sample td{padding:6px 3px}}
</style>
<div class="pagehead print-hide"><div><div class="eyebrow">Hardware setup</div><h1>{{ $paper === '80' ? '80mm' : 'A4' }} sample receipt</h1><p class="sub">{{ $branch->name }} · Select the installed printer and matching paper size in your browser print dialog.</p></div><a class="btn soft" href="{{ route('ra.hardware',['branch'=>$branch->id]) }}">Back to hardware</a></div>
<div class="quick print-hide"><a class="btn soft" href="{{ route('ra.hardware.sample',['branch'=>$branch->id,'paper'=>'a4']) }}">Preview A4</a><a class="btn soft" href="{{ route('ra.hardware.sample',['branch'=>$branch->id,'paper'=>'80']) }}">Preview 80mm</a><button class="btn" type="button" onclick="raPrintReceipt('{{ $paper }}')">Print {{ $paper === '80' ? '80mm' : 'A4' }} sample</button></div>
<p class="notice print-hide">Check the printed text, totals and margins on your actual device. A preview or print-dialog action does not record a successful physical test. The POS does not control or verify cash-drawer opening. Your installed printer driver may open a connected drawer when printing this sample.</p>
<div class="card ra-sale-receipt ra-hw-sample" data-paper="{{ $paper }}">
<p class="ra-hw-sample-banner">SAMPLE · NOT A SALE</p>
<h1>{{ $shop->name }}</h1><h2>{{ $branch->name }}</h2>
<p>Printer layout check · {{ $paper === '80' ? '80mm' : 'A4' }}</p>
<p>This sample is not a receipt, invoice or VAT document. It contains example amounts only.</p>
<table><thead><tr><th>Description</th><th>Qty</th><th>Line total</th></tr></thead><tbody><tr><td>Sample accessory<br><span class="tiny">SAMPLE-001</span></td><td data-label="Qty">1</td><td data-label="Line total">£12.00</td></tr><tr><td>Sample cable<br><span class="tiny">SAMPLE-002</span></td><td data-label="Qty">2</td><td data-label="Line total">£5.00</td></tr></tbody></table>
<div class="ra-document-totals"><p>Example total <b>£17.00</b></p><p>Example cash <b>£20.00</b></p><p>Example change <b>£3.00</b></p></div>
<p>Text check: ABCDEFGHIJKLMNOPQRSTUVWXYZ<br>0123456789 · £0.01 · £1,234.56</p>
<p class="ra-hw-sample-banner">No sale or payment recorded</p>
</div>
@endsection
