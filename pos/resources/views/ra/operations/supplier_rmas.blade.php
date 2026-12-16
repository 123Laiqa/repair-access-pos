@extends('ra.layout')
@section('content')
<div style="max-width:1100px;margin:auto;padding:24px">
<h1>Supplier Returns / RMA — {{ $o->reference }}</h1>
<p>Branch #{{ $o->ra_branch_id }} | Purchase order: {{ ucfirst($o->status) }}</p>
@if(session('message'))<div style="padding:12px;background:#dff5e8;color:#14532d">{{session('message')}}</div>@endif
@if($errors->any())<div style="padding:12px;background:#fee2e2;color:#991b1b">{{ $errors->first() }}</div>@endif
<p>RMA requests and approvals do not change stock. Only confirmed physical dispatch deducts stock. No supplier payments or credits are created.</p>
<h3>Request supplier return</h3>
@if($o->status==='submitted')
<form method="post" action="{{ route('ra.rma.request',$o->id) }}">@csrf
<input type="hidden" name="request_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
<label>Received PO line <select name="line_id" required style="width:100%;padding:9px"><option value="">Choose received product</option>
@foreach($lines as $line)
@php $done=$receipts->where('ra_purchase_order_line_id',$line->id)->sum('quantity');$reserved=$rmas->where('ra_purchase_order_line_id',$line->id)->whereIn('status',['requested','approved','dispatched'])->sum('quantity'); @endphp
@if($done>$reserved)<option value="{{ $line->id }}">{{ $line->product_name }} / {{ $line->sku }} — received {{ $done }}, available to return {{ $done-$reserved }}{{ $line->serialized?' (serialized)':'' }}</option>@endif
@endforeach</select></label>
<p><label>Quantity <input type="number" name="quantity" min="1" max="10000" value="1" required style="width:90px;padding:8px"></label> <label>IMEI / serial (only for serialized products) <input data-camera-scan name="serial" maxlength="120" placeholder="Exact received serial" style="padding:8px"></label></p>
<p><label>Reason <input name="reason" required minlength="5" maxlength="1000" placeholder="Damaged on arrival, wrong item..." style="width:100%;padding:9px"></label></p>
<button type="submit">Request RMA (no stock change)</button>
</form>
@else <p>Only submitted purchase orders can have RMA requests.</p> @endif
<h3>Supplier RMA history</h3>
<div style="overflow-x:auto"><table style="width:100%;border-collapse:collapse"><thead><tr><th>RMA</th><th>Product / serial</th><th>Qty</th><th>Reason</th><th>Status</th><th>Action</th></tr></thead><tbody>
@forelse($rmas as $item)
@php $line=$lines->firstWhere('id',$item->ra_purchase_order_line_id); @endphp
<tr style="border-top:1px solid #ddd"><td style="padding:12px">#{{ $item->id }}</td><td>{{ $line?$line->product_name:'Product' }}<div>{{ $item->serial?:'—' }}</div></td><td>{{ $item->quantity }}</td><td>{{ $item->reason }}</td><td>{{ ucfirst($item->status) }}</td><td style="padding:12px">
@if($item->status==='requested')
<form method="post" action="{{ route('ra.rma.decision',[$o->id,$item->id]) }}">@csrf
<input name="supplier_reference" maxlength="120" placeholder="Supplier RMA reference" style="max-width:180px">
<button name="action" value="approve" onclick="return confirm('Approve this supplier return request?')">Approve</button>
<button name="action" value="reject" onclick="return confirm('Reject this supplier return request?')">Reject</button></form>
@elseif($item->status==='approved')
<form method="post" action="{{ route('ra.rma.dispatch',[$o->id,$item->id]) }}">@csrf
<input type="hidden" name="dispatch_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
<input name="dispatch_reference" required minlength="3" maxlength="120" placeholder="Courier / dispatch reference" style="max-width:190px">
<button onclick="return confirm('Goods physically dispatched? This will DEDUCT branch stock. Continue?')">Confirm physical dispatch</button></form>
@elseif($item->status==='dispatched')<small>Dispatched: {{ $item->dispatch_reference }}</small>
@else — @endif
</td></tr>
@empty<tr><td colspan="6">No supplier RMAs yet.</td></tr>@endforelse
</tbody></table></div>
<p><a href="{{ route('ra.grn.show',$o->id) }}">Goods Receiving</a> | <a href="{{ route('ra.po.show',$o->id) }}">Purchase Order</a> | <a href="{{ route('ra.po.index') }}">All Purchase Orders</a></p>
</div>
@endsection
