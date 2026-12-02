@extends('ra.layout')
@section('title','Stock transfer detail')
@section('topbar','Inventory transfer handover')
@section('content')
<div class="pagehead"><div><div class="eyebrow">W79 / Stock controls / Read only</div><h1>Transfer #{{ $transfer->id }}</h1><p class="sub">Dispatch and receipt handover evidence. This page does not adjust stock.</p></div><div><a class="btn soft" href="{{ route('ra.stock.index') }}">Back to Stock Controls</a> <button type="button" class="btn soft" onclick="window.print()">Print handover</button></div></div>
<div class="card"><h2>Transfer summary</h2><div class="table-wrap"><table><tbody>
<tr><th>Status</th><td><strong>{{ strtoupper(str_replace('_',' ', $transfer->status)) }}</strong></td></tr>
<tr><th>Product</th><td>{{ $product->name }} ({{ $product->sku ?? 'SKU unavailable' }})</td></tr>
<tr><th>Quantity</th><td>{{ $transfer->quantity }}</td></tr>
<tr><th>Source branch</th><td>{{ optional($branches->get($transfer->source_branch_id))->name ?? 'Branch unavailable' }} (#{{ $transfer->source_branch_id }})</td></tr>
<tr><th>Destination branch</th><td>{{ optional($branches->get($transfer->destination_branch_id))->name ?? 'Branch unavailable' }} (#{{ $transfer->destination_branch_id }})</td></tr>
<tr><th>Created</th><td>{{ $transfer->created_at }}</td></tr>
<tr><th>Dispatched</th><td>{{ $transfer->dispatched_at ?: 'Not dispatched' }}</td></tr>
<tr><th>Received</th><td>{{ $transfer->received_at ?: 'Not received' }}</td></tr>
</tbody></table></div></div>
<div class="card"><h2>Item handover checklist</h2>
@if($product->serialized)
<p>Serialized inventory: match every unit physically against the dispatch record before destination confirmation.</p>
<div class="table-wrap"><table><thead><tr><th>Unit</th><th>Recorded serial / IMEI</th><th>Physical check</th></tr></thead><tbody>
@forelse($serials as $serial)<tr><td>{{ $loop->iteration }}</td><td>{{ $serial }}</td><td>__________</td></tr>@empty<tr><td colspan="3">No serials recorded; do not receive without investigation.</td></tr>@endforelse
</tbody></table></div>
@else<p>Non-serialized product — verify the dispatched quantity against the delivered count before receipt.</p>@endif
<p>Physical quantity received: __________ &nbsp; Checked by: __________ &nbsp; Date: __________</p></div>
<div class="card"><h2>Current stock snapshot (not historical)</h2><div class="table-wrap"><table><thead><tr><th>Branch</th><th>Quantity now</th></tr></thead><tbody>
@foreach([$transfer->source_branch_id,$transfer->destination_branch_id] as $branchId)<tr><td>{{ optional($branches->get($branchId))->name ?? 'Branch unavailable' }}</td><td>{{ $stocks->get($branchId)->quantity ?? 0 }}</td></tr>@endforeach
</tbody></table></div><p class="sub">These quantities can change after transfer creation. They are not proof of transfer ledger reconciliation or settlement.</p></div>
<div class="card"><div class="notice">For dispatch or confirmation, use the existing Stock Controls workflow. This handover sheet is read-only and does not authorize stock movement.</div></div>
@endsection
