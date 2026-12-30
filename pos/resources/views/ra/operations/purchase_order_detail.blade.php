@extends('ra.layout')
@section('title','Purchase order '.$o->reference)
@section('topbar','Purchase order')
@section('content')
@php($money = fn($pence) => number_format(intdiv((int)$pence,100),0).'.'.str_pad((string)((int)$pence%100),2,'0',STR_PAD_LEFT))
<div class="pagehead"><div><div class="eyebrow">Purchasing</div><h1>{{ $o->reference }}</h1><p class="sub">{{ $supplier->name }} · {{ $branch->name }}</p></div><div class="actions">@if(\App\Services\Phones\PhoneTrade::for(auth()->user()) && \App\Services\Phones\PhoneRules::on())<a class="btn soft" href="{{ route('ra.phones.order.pdf', $o->id) }}" target="_blank" rel="noopener">PDF for the supplier</a> @if(\App\Services\Phones\PhoneNames::on())<a class="btn soft" href="{{ route('ra.phones.order.paper', $o->id) }}">Date, VAT and discount</a> @endif @endif<a class="btn soft" href="{{ route('ra.po.index') }}">All purchase orders</a></div></div>
@if(session('message'))<div class="notice">{{ session('message') }}</div>@endif
@if($errors->any())<div class="notice error">{{ $errors->first() }}</div>@endif
<div class="card" style="margin-bottom:18px"><div class="quick"><strong>Order: {{ ucfirst($o->status) }}</strong><span>Deliveries: {{ $fulfilment['label'] }}</span></div>
<p>This purchase order records quantities and net costs. Use Goods Receiving to confirm deliveries and update branch stock.</p>
<p>{{ $fulfilment['received'] }} received · {{ $fulfilment['returned'] }} returned to supplier · <strong>{{ $fulfilment['net_received'] }} net received</strong> · {{ $fulfilment['pending_returns'] }} awaiting supplier-return dispatch</p>
@if($fulfilment['needs_review'])<div class="notice error">Receipt or return quantities do not reconcile. Review the recorded goods receipts and supplier returns before relying on these totals.</div>@endif
@if($fulfilment['returned']>0)<p class="tiny">Net received subtracts physically dispatched supplier returns. These returns do not reopen the original receiving allowance. Arrange any replacement shipment separately with the supplier.</p>@endif
@if($o->notes)<p style="white-space:pre-line">{{ $o->notes }}</p>@endif
<div class="quick"><a class="btn soft" href="{{ route('ra.grn.show',$o->id) }}">Goods Receiving</a><a class="btn soft" href="{{ route('ra.rma.index',$o->id) }}">Supplier Returns / RMA</a><a class="btn soft" href="{{ route('ra.po.print',$o->id) }}" target="_blank" rel="noopener">Print purchase order</a><a class="btn" href="{{ route('ra.po.dispatch.preview',$o->id) }}">Prepare supplier email</a></div>
<p style="margin-top:14px"><strong>Expected delivery:</strong> {{ !empty($o->expected_delivery_on) ? \Illuminate\Support\Carbon::parse($o->expected_delivery_on)->format('j M Y') : 'Not set' }}</p>
@if(in_array($o->status,['draft','submitted'],true))<form method="POST" action="{{ route('ra.po.expected-delivery',$o->id) }}" class="quick">@csrf <input type="date" name="expected_delivery_on" value="{{ !empty($o->expected_delivery_on) ? substr((string)$o->expected_delivery_on,0,10) : '' }}" aria-label="Expected delivery date"> <button class="btn soft">Save date</button></form>@endif
@if($o->status==='draft')<form method="POST" action="{{ route('ra.po.status',$o->id) }}" style="margin-top:18px">@csrf <button class="btn" name="action" value="submit">Submit purchase order</button> <button class="btn danger" name="action" value="cancel" onclick="return confirm('Cancel this draft?')">Cancel draft</button></form>@endif
</div>
<div class="card"><h2>Order lines</h2><div class="table-wrap"><table><thead><tr><th>Product / SKU</th><th>Ordered</th><th>Received</th><th>Returned</th><th>Net received</th><th>Still receivable</th><th>Fulfilment</th><th>Unit net cost</th><th>Net total</th></tr></thead><tbody>
@php($total=0)
@foreach($lines as $line)
@php($state=$fulfilment['lines'][$line->id])
@php($lineTotal=(int)$line->quantity*(int)$line->unit_cost_pence)
@php($total+=$lineTotal)
<tr><td>{{ $line->product_name }}<br><small>{{ $line->sku }}</small></td><td>{{ $state['ordered'] }}</td><td>{{ $state['received'] }}</td><td>{{ $state['returned'] }}</td><td>{{ $state['net_received'] }}</td><td>{{ $state['receipt_remaining'] }}</td><td>{{ $state['label'] }}@if($state['net_outstanding']>0)<br><small>{{ $state['net_outstanding'] }} not covered by net receipts</small>@endif</td><td>£{{ $money($line->unit_cost_pence) }}</td><td>£{{ $money($lineTotal) }}</td></tr>
@endforeach
</tbody></table></div><p style="text-align:right"><strong>Net total excluding VAT: £{{ $money($total) }}</strong></p></div>
@if(\App\Services\RaBuying::enabled((int) $o->ra_shop_id))@include('ra.buying._details')@endif
<div class="card" style="margin-top:18px"><h2>Supplier email history</h2><p class="tiny">Prepared means nothing was sent. Accepted means the mail transport accepted the message; supplier delivery and order acceptance are not confirmed.</p><div class="table-wrap"><table><thead><tr><th>Attempt</th><th>Recipient</th><th>State</th><th>Prepared at</th></tr></thead><tbody>
@forelse($dispatches as $dispatch)<tr><td><a href="{{ route('ra.po.dispatch.show',[$o->id,$dispatch->id]) }}">#{{ $dispatch->id }}</a></td><td>{{ $dispatch->recipient_email }}</td><td>{{ ucfirst(str_replace('_',' ',$dispatch->status)) }}</td><td>{{ $dispatch->created_at }}</td></tr>
@empty<tr><td colspan="4">No supplier email prepared for this purchase order.</td></tr>@endforelse
</tbody></table></div></div>
@endsection
