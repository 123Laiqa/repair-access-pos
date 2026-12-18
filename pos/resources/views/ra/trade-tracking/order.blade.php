@extends('ra.layout')
@section('title','Trade order #'.$order->id)
@section('topbar','Trade tracking')
@section('content')
@include('ra.trade-tracking._style')
<div class="pagehead"><div><div class="eyebrow">TRADE ORDER #{{ $order->id }}</div><h1>{{ $order->is_buyer ? 'From '.$order->trader_name : 'For '.$order->buyer_name }}</h1>
<p class="sub">£{{ number_format($order->total_pence/100,2) }} · {{ $order->lines_count }} line{{ $order->lines_count==1 ? '' : 's' }}@if($order->price_list_name) · {{ $order->price_list_name }}@endif</p></div>
<a class="btn light" href="{{ route('ra.trade.tracking', ['side'=>$order->is_buyer ? 'buying' : 'selling']) }}">Back to tracker</a></div>
@if(session('message'))<div class="notice success">{{ session('message') }}</div>@endif
@if($errors->any())<div class="notice error">{{ $errors->first() }}</div>@endif
<div class="card"><h2>Progress</h2>
@if($order->stage===null)<p><strong>{{ \App\Services\RaTradeBuying::STATUSES[$order->status] ?? ucfirst($order->status) }}</strong></p>@endif
@include('ra.trade-tracking._stages', ['stages'=>\App\Services\RaTradeTracking::ORDER_STAGES,'stage'=>$order->stage])
@if($order->tracking_number)<p><strong>Tracking:</strong> {{ trim(($order->courier ? $order->courier.' ' : '').$order->tracking_number) }}</p>@endif
@php $next = $order->status==='accepted' ? (\App\Services\RaTradeTracking::NEXT_ORDER_STAGE[$order->fulfilment_status] ?? null) : null; @endphp
@if($next && ($order->is_trader || $next==='delivered'))
<form method="POST" action="{{ route('ra.trade.tracking.order.stage',$order->id) }}">@csrf<input type="hidden" name="stage" value="{{ $next }}">
@if($next==='dispatched')<div class="grid two"><div><label>Courier (optional)</label><input name="courier" maxlength="40" placeholder="Royal Mail, DPD…"></div><div><label>Tracking number (optional)</label><input name="tracking_number" maxlength="60"></div></div>@endif
<label>Note for the other shop (optional)</label><textarea name="note" maxlength="1000"></textarea>
<button class="btn">{{ $next==='delivered' ? ($order->is_buyer ? 'Mark as received' : 'Mark as delivered') : 'Mark as '.$next }}</button></form>
@elseif($order->status==='requested')<p class="muted">Waiting for {{ $order->trader_name }} to accept the order. {{ $order->is_trader ? 'Answer it from Trade orders.' : '' }}</p>@endif
</div>
<div class="card"><h2>Items</h2><div style="overflow:auto"><table><thead><tr><th>Type</th><th>SKU</th><th>Item</th><th>Qty</th><th>Unit</th><th>Total</th></tr></thead><tbody>
@foreach($order->lines as $l)<tr><td>{{ \App\Services\RaTradeTracking::TYPES[$l->line] ?? $l->line }}</td><td>{{ $l->sku }}</td><td>{{ $l->name }}</td><td>{{ $l->quantity }}</td><td>£{{ number_format($l->unit_price_pence/100,2) }}</td><td>£{{ number_format($l->line_total_pence/100,2) }}</td></tr>@endforeach
</tbody></table></div></div>
<div class="card"><h2>Updates</h2><div style="overflow:auto"><table><thead><tr><th>When</th><th>What</th><th>Note</th></tr></thead><tbody>
@foreach($order->timeline as $t)<tr><td>{{ $t['at'] }}</td><td>{{ $t['what'] }}</td><td>{{ $t['note'] ?: '—' }}</td></tr>@endforeach
</tbody></table></div></div>
@endsection
