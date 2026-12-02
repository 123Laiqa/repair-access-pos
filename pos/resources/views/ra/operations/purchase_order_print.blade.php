<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Purchase order {{ $snapshot['reference'] }}</title><style>body{margin:28px}button{padding:10px 18px;margin-bottom:18px}thead{display:table-header-group}tr{break-inside:avoid}@media print{.print-controls{display:none}body{margin:0}@page{size:A4;margin:16mm}}</style></head><body>
<div class="print-controls"><button type="button" onclick="window.print()">Print purchase order</button></div>
@include('ra.operations.purchase_order_document')
</body></html>
