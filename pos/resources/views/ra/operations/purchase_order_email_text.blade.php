@php($money = fn($pence) => number_format(intdiv((int)$pence,100),0).'.'.str_pad((string)((int)$pence%100),2,'0',STR_PAD_LEFT))
@if(($snapshot['cover_note'] ?? '') !== '')
{!! $snapshot['cover_note'] !!}

@endif
Purchase order {!! $snapshot['reference'] !!}
From: {!! $snapshot['shop_name'] !!} / {!! $snapshot['branch_name'] !!}
{!! $snapshot['branch_address'] !!}

Supplier: {!! $snapshot['supplier']['name'] !!}
Order date: {!! $snapshot['order_date'] !!}
@if(!empty($snapshot['expected_delivery_on']))
Expected delivery: {!! $snapshot['expected_delivery_on'] !!}
@endif
Order status: {!! $snapshot['submission_status'] !!}

@foreach($snapshot['lines'] as $line)
{!! $line['name'] !!} ({!! $line['sku'] !!})
Quantity: {!! $line['quantity'] !!}; unit net cost: £{!! $money($line['unit_cost_pence']) !!}; line net total: £{!! $money($line['net_pence']) !!}

@endforeach
Net total excluding VAT: £{!! $money($snapshot['net_total_pence']) !!}

Order notes:
{!! $snapshot['notes'] !!}

Please quote {!! $snapshot['reference'] !!} when responding about this order.
