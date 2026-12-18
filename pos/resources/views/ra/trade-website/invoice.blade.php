<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex">
<title>Invoice {{ $number }}</title>
<style>
body{font:14px/1.45 system-ui,-apple-system,Segoe UI,Roboto,sans-serif;color:#111827;margin:0;background:#f3f4f6}
.sheet{max-width:820px;margin:24px auto;background:#fff;padding:32px;border-radius:10px;box-shadow:0 1px 3px rgba(0,0,0,.08)}
h1{font-size:22px;margin:0 0 4px}.muted{color:#6b7280}.row{display:flex;justify-content:space-between;gap:24px;flex-wrap:wrap;margin:20px 0}
table{width:100%;border-collapse:collapse;margin-top:16px}th,td{text-align:left;padding:8px 6px;border-bottom:1px solid #e5e7eb}th{font-size:12px;text-transform:uppercase;color:#6b7280}
td.n,th.n{text-align:right;white-space:nowrap}.tot td{border:0;padding:4px 6px}.tot .big td{font-weight:700;font-size:16px;border-top:2px solid #111827}
.actions{margin-top:24px}button{padding:8px 14px;border:1px solid #d1d5db;background:#fff;border-radius:6px;cursor:pointer}
@media print{body{background:#fff}.sheet{box-shadow:none;margin:0;padding:0}.actions{display:none}}
</style>
</head>
<body>
<div class="sheet">
  <div class="row">
    <div>
      <h1>{{ $shop->name ?? 'Invoice' }}</h1>
      @if($branch)<div class="muted">{{ $branch->name }}@if(!empty($branch->address))<br>{{ $branch->address }}@endif</div>@endif
      @if(!empty($shop->vat_number))<div class="muted">VAT no. {{ $shop->vat_number }}</div>@endif
    </div>
    <div style="text-align:right">
      <h1>Invoice</h1>
      <div><strong>{{ $number }}</strong></div>
      <div class="muted">Date {{ $date->format('j M Y') }}</div>
      <div class="muted">Order {{ $order->reference }}@if($order->po_reference) · PO {{ $order->po_reference }}@endif</div>
    </div>
  </div>
  <div>
    <div class="muted">Bill to</div>
    <strong>{{ $order->company_name ?: ($buyer->company_name ?? '') }}</strong>
    @if($buyer->contact_name)<div>{{ $buyer->contact_name }}</div>@endif
    @if($buyer->address)<div>{{ $buyer->address }}</div>@endif
    @if($order->vat_number)<div class="muted">VAT no. {{ $order->vat_number }}</div>@endif
  </div>
  <table>
    <thead><tr><th>Item</th><th class="n">Qty</th><th class="n">Unit ex VAT</th><th class="n">VAT</th><th class="n">Line ex VAT</th></tr></thead>
    <tbody>
    @foreach($lines as $l)
      <tr><td>{{ $l->name }}</td><td class="n">{{ $l->quantity }}</td><td class="n">£{{ number_format($l->unit_ex_vat_pence / 100, 2) }}</td>
      <td class="n">{{ rtrim(rtrim(number_format($l->vat_bps / 100, 2), '0'), '.') }}%</td><td class="n">£{{ number_format($l->line_ex_vat_pence / 100, 2) }}</td></tr>
    @endforeach
    </tbody>
  </table>
  <table class="tot" style="max-width:320px;margin-left:auto">
    <tr><td>Subtotal ex VAT</td><td class="n">£{{ number_format($order->subtotal_ex_vat_pence / 100, 2) }}</td></tr>
    <tr><td>VAT</td><td class="n">£{{ number_format($order->vat_pence / 100, 2) }}</td></tr>
    <tr class="big"><td>Total</td><td class="n">£{{ number_format($order->total_pence / 100, 2) }}</td></tr>
  </table>
  <p class="muted">Payment: on account. Pay by your agreed terms with {{ $shop->name ?? 'the shop' }}.</p>
  <div class="actions"><button type="button" onclick="window.print()">Print or save as PDF</button></div>
</div>
</body>
</html>
