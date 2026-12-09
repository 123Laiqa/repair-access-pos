@php($money = fn($pence) => number_format(intdiv((int)$pence,100),0).'.'.str_pad((string)((int)$pence%100),2,'0',STR_PAD_LEFT))
<div style="max-width:900px;min-width:0;margin:auto;font-family:Arial,sans-serif;color:#172033;line-height:1.5;overflow-wrap:anywhere;word-wrap:break-word">
<h1 style="margin-bottom:4px">Purchase order {{ $snapshot['reference'] }}</h1>
@if(($snapshot['cover_note'] ?? '') !== '')<p style="white-space:pre-line;border-left:3px solid #c9d4e2;padding-left:10px">{{ $snapshot['cover_note'] }}</p>@endif
<p>{{ $snapshot['shop_name'] }} · {{ $snapshot['branch_name'] }}<br>{{ $snapshot['branch_address'] }}</p>
<p><strong>Supplier:</strong> {{ $snapshot['supplier']['name'] }}<br>
<strong>Email:</strong> {{ $snapshot['supplier']['email'] ?: 'Not recorded' }}<br>
<strong>Order date:</strong> {{ $snapshot['order_date'] }}<br>
@if(!empty($snapshot['expected_delivery_on']))<strong>Expected delivery:</strong> {{ \Illuminate\Support\Carbon::parse($snapshot['expected_delivery_on'])->format('j M Y') }}<br>@endif
<strong>Order status:</strong> {{ ucfirst($snapshot['submission_status']) }}</p>
<table style="width:100%;table-layout:fixed;border-collapse:collapse;overflow-wrap:anywhere"><colgroup><col style="width:46%"><col style="width:12%"><col style="width:18%"><col style="width:24%"></colgroup><thead><tr style="background:#eef3f8"><th style="text-align:left;padding:8px">Product / SKU</th><th style="text-align:right;padding:8px;white-space:nowrap">Qty</th><th style="text-align:right;padding:8px">Unit net cost</th><th style="text-align:right;padding:8px">Line net total</th></tr></thead><tbody>
@foreach($snapshot['lines'] as $line)
<tr><td style="padding:8px;border-bottom:1px solid #dce3ec">{{ $line['name'] }}<br><small>{{ $line['sku'] }}</small></td><td style="padding:8px;text-align:right;white-space:nowrap;font-size:13px;border-bottom:1px solid #dce3ec">{{ $line['quantity'] }}</td><td style="padding:8px;text-align:right;font-size:13px;border-bottom:1px solid #dce3ec">£{{ $money($line['unit_cost_pence']) }}</td><td style="padding:8px;text-align:right;font-size:13px;border-bottom:1px solid #dce3ec">£{{ $money($line['net_pence']) }}</td></tr>
@endforeach
</tbody></table>
<p style="text-align:right;font-size:18px"><strong>Net total: £{{ $money($snapshot['net_total_pence']) }}</strong><br><small>Excluding VAT</small></p>
@if($snapshot['notes'] !== '')<h2 style="font-size:17px">Order notes</h2><p style="white-space:pre-line">{{ $snapshot['notes'] }}</p>@endif
<p>Please quote {{ $snapshot['reference'] }} when responding about this order.</p>
</div>
