<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Hardware print sample — {{ $paper }}</title>
<style>
@page { size: {{ $paper==='A4' ? 'A4' : ($paper==='58mm' ? '58mm 160mm' : '80mm 160mm') }}; margin: {{ $paper==='A4' ? '12mm' : '2mm' }}; }
body{font:{{ $paper==='A4' ? '14px' : '11px' }} Arial,sans-serif;margin:0;color:#111}.sheet{max-width:{{ $paper==='A4' ? '185mm' : ($paper==='58mm' ? '54mm' : '76mm') }};margin:auto;overflow-wrap:anywhere}.rule{border-top:1px dashed #333;margin:10px 0}.center{text-align:center}.actions{padding:12px;background:#eff5fb;margin-bottom:15px}@media print{.actions{display:none}} </style></head><body>
<div class="actions"><button onclick="window.print()">Print sample</button> <a href="javascript:window.close()">Close</a></div>
<div class="sheet"><h2 class="center">SAMPLE RECEIPT</h2><p class="center">Universal hardware profile test</p><p>Branch ID: {{ $branchId }}<br>Paper size: {{ $paper }}<br>NO SALE • NO PAYMENT</p><div class="rule"></div><p>Sample item &nbsp; 1 × £0.00</p><div class="rule"></div><strong>Total: £0.00</strong><div class="rule"></div><p class="center">Printer alignment and paper-feed test<br>Not a VAT invoice or transaction document.</p></div>
</body></html>
