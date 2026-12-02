@extends('ra.layout')
@section('title','Repair Operations')
@section('topbar','Repair operations')
@section('content')
<div class="page-head"><div><div class="eyebrow">RETAIL REPAIRS · READ ONLY</div><h1>Repair Operations — 10 Worklists</h1><p class="muted">Owner / assigned Manager only. All results are limited to your shop and permitted active branches. No payments or repair records are changed.</p></div></div>
<div class="card"><h2>Worklists</h2><div style="display:flex;gap:8px;flex-wrap:wrap">
<a class="btn light" href="{{ route('ra.w98.operations.index') }}">Overview</a>
<?php foreach($tools as $key => $info): ?>
<a class="btn light" href="{{ route('ra.w98.operations.show',['tool'=>$key]) }}">{{ $info[0] }}</a>
<?php endforeach; ?>
</div></div>
<?php if($tool === null): ?>
<div class="card"><h2>Repair workload overview</h2><p class="muted">Live counts, not proof of business completion or settlement.</p><div style="overflow-x:auto"><table class="table"><thead><tr><th>Queue</th><th>Repairs</th><th>Open</th></tr></thead><tbody>
<?php foreach($tools as $key => $info): ?>
<tr><td>{{ $info[0] }}</td><td>{{ $counts[$key] ?? 0 }}</td><td><a href="{{ route('ra.w98.operations.show',['tool'=>$key]) }}">View records</a></td></tr>
<?php endforeach; ?>
</tbody></table></div></div>
<?php else: ?>
<div class="card"><h2>{{ $tools[$tool][0] }}</h2><p class="muted">{{ $tools[$tool][1] }}. Most recent 100 permitted records; no mutations.</p>
<?php if($unavailable): ?><p class="muted">This worklist's source table is not available. No records are inferred.</p><?php endif; ?>
<div style="overflow-x:auto"><table class="table"><thead><tr><th>Repair</th><th>Branch</th><th>Device</th><th>Status</th><th>Quote</th><th>Assigned</th><th>Due</th><th>Open</th></tr></thead><tbody>
<?php foreach($rows as $row): ?>
<tr><td>#{{ $row->id }}</td><td>#{{ $row->ra_branch_id }}</td><td>{{ $row->device_brand }} {{ $row->device_model }}</td><td>{{ $row->status }}</td><td>£{{ number_format(((int)$row->quote_pence)/100,2) }}</td><td>{{ $row->assigned_to ? 'Assigned' : 'Unassigned' }}</td><td>{{ $row->due_date ?: '—' }}</td><td><a href="{{ route('ra.repairs.show',$row->id) }}">Ticket</a> · <a href="{{ route('ra.w91.repair_review.index',['repair_id'=>$row->id]) }}">Reviews</a></td></tr>
<?php endforeach; ?>
<?php if($rows->isEmpty()): ?><tr><td colspan="8">No matching repairs in your permitted branches.</td></tr><?php endif; ?>
</tbody></table></div></div>
<?php endif; ?>
<div class="card"><p class="muted">W84 handover policy remains LOCKED. Completed status, a quote, or any payment evidence does not certify cleared settlement or authorize customer handover.</p></div>
@endsection
