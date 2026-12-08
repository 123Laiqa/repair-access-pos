@extends('ra.layout')
@section('title','Goods received')
@section('topbar','Goods received')
@section('content')
<style>
.retail-receiving{min-width:0}.retail-receiving .card,.retail-receiving .table-wrap{min-width:0;max-width:100%}.retail-receiving .table-wrap:focus-visible{outline:3px solid #85b9fb;outline-offset:3px}.retail-receiving td{overflow-wrap:anywhere}.retail-receiving form{min-width:185px}.retail-receiving form label{margin-bottom:10px}.retail-receiving input[type=number]{max-width:100px;display:block}.retail-receiving .btn{white-space:normal}.retail-receiving h1,.retail-receiving p{overflow-wrap:anywhere}
</style>
<div class="retail-receiving">
<div class="pagehead"><div><div class="eyebrow">Stock purchasing</div><h1>Goods received</h1><p class="sub">{{ $o->reference }} · {{ ucfirst($o->status) }} · Branch #{{ $o->ra_branch_id }} · Expected delivery: {{ !empty($o->expected_delivery_on) ? \Illuminate\Support\Carbon::parse($o->expected_delivery_on)->format('j M Y') : 'not set' }}</p></div><a class="btn soft" href="{{ route('ra.po.show',$o->id) }}">Purchase order</a></div>
@if(session('message'))<div class="notice" role="status">{{ session('message') }}</div>@endif
@if($errors->any())<div class="notice error" role="alert">{{ $errors->first() }}</div>@endif
<section class="card" aria-labelledby="receive-goods-heading"><h2 id="receive-goods-heading">Receive delivered items</h2><p>Check the delivered items, then confirm the quantity received. This adds them to branch stock and leaves payments unchanged.</p>
@if($o->status==='draft')<p class="notice">Submit this purchase order before recording a delivery.</p>@endif
<div class="table-wrap" role="region" aria-label="Ordered items and delivery quantities" tabindex="0"><table><thead><tr><th>Product / SKU</th><th>Ordered</th><th>Received</th><th>Remaining</th><th>Receive now</th></tr></thead><tbody>
@foreach($lines as $line)
@php $done=(int)($received[$line->id]??0);$left=max(0,(int)$line->quantity-$done); @endphp
<tr><td>{{ $line->product_name }}<div class="table-sub">{{ $line->sku }}</div></td><td>{{ $line->quantity }}</td><td>{{ $done }}</td><td>{{ $left }}</td><td>
@if($o->status==='submitted' && $left>0)
<form method="post" action="{{ route('ra.grn.receive',$o->id) }}">@csrf<input type="hidden" name="line_id" value="{{ $line->id }}"><input type="hidden" name="idempotency_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
<label>Quantity to receive<input type="number" name="quantity" min="1" max="{{ $line->serialized ? 1 : min(10000,$left) }}" value="1" required></label>
@if($line->serialized)<label>IMEI / serial<input name="serial" maxlength="120" required placeholder="Unique IMEI or serial"></label><p class="tiny">Record each tracked device separately.</p>@endif
<button class="btn small" type="submit" onclick="return confirm('Confirm physical receipt and add stock?')">Confirm receipt</button></form>
@else<span class="muted">{{ $left === 0 ? 'Fully received' : 'No receipt action' }}</span>@endif</td></tr>
@endforeach
</tbody></table></div></section>
<section class="card" id="receipt-history" aria-labelledby="receipt-history-heading"><h2 id="receipt-history-heading">Delivery history</h2><p class="tiny">{{ $receipts->total() }} receipts · Page {{ $receipts->currentPage() }} of {{ $receipts->lastPage() }}</p>
<div class="table-wrap" role="region" aria-label="Recorded delivery history" tabindex="0"><table><thead><tr><th>Receipt</th><th>Order line</th><th>Quantity</th><th>IMEI / serial</th><th>Received at</th></tr></thead><tbody>
@forelse($receipts as $receipt)<tr><td>#{{ $receipt->id }}</td><td>{{ $receipt->ra_purchase_order_line_id }}</td><td>{{ $receipt->quantity }}</td><td>{{ $receipt->serial ?: '—' }}</td><td>{{ $receipt->created_at }}</td></tr>
@empty<tr><td colspan="5">{{ $receipts->total() ? 'No deliveries on this page.' : 'No deliveries recorded for this order.' }}</td></tr>@endforelse
</tbody></table></div><nav class="quick" aria-label="Delivery history pages">@if($receipts->currentPage()>1)<a class="btn soft" href="{{ route('ra.grn.show',$o->id) }}#receipt-history">First page</a>@endif @if($receipts->previousPageUrl())<a class="btn soft" href="{{ $receipts->previousPageUrl() }}#receipt-history">Previous page</a>@endif @if($receipts->nextPageUrl())<a class="btn soft" href="{{ $receipts->nextPageUrl() }}#receipt-history">Next page</a>@endif</nav></section>
</div>
@endsection
