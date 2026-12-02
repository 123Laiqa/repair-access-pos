@extends('ra.layout')
@section('title','Repair Jobs Board')
@section('content')
<div class="pagehead"><div><h1>Repair Jobs Board</h1><p>Active repairs and assigned technician workloads, scoped to your permitted branches. Up to 250 active tickets shown.</p></div></div>
<div class="card"><form method="get" action="{{ route('ra.repair_board') }}"><label>Branch</label><select name="branch"><option value="">All permitted branches</option>
@foreach($allBranches as $b)<option value="{{ $b->id }}" @selected($chosen===$b->id)>{{ $b->name }}</option>
@endforeach
</select> <button class="btn" type="submit">Filter</button></form></div>
<div class="card" style="margin-top:18px"><h2>Open workload</h2><p>Unassigned and assigned ticket counts reflect the filtered board, not technician capacity limits.</p><div style="display:flex;gap:12px;flex-wrap:wrap">
@foreach($counts as $key=>$count)<span style="padding:8px 12px;background:#eaf4ff;border-radius:8px">{{ $key==='unassigned'?'Unassigned':'Technician #'.substr($key,5) }}: <strong>{{ $count }}</strong></span>
@endforeach
</div></div>
<div class="card" style="margin-top:18px;overflow-x:auto"><table style="width:100%"><thead><tr><th>Repair</th><th>Branch</th><th>Device</th><th>Status</th><th>Technician</th><th>Due</th><th>Diagnostics</th></tr></thead><tbody>
@forelse($tickets as $t)<tr><td><a href="{{ route('ra.repairs.show', \App\Support\RaRepairSlug::key($t->id)) }}">RA-R{{ $t->id }}</a></td><td>{{ $t->branch_name }}</td><td>{{ $t->device_brand }} {{ $t->device_model }}</td><td>{{ $t->status }}</td><td>{{ $t->technician??'Unassigned' }}</td><td>{{ $t->due_date??'—' }}</td><td><a href="{{ route('ra.repair_diag.show', \App\Support\RaRepairSlug::key($t->id)) }}">Open</a></td></tr>
@empty
<tr><td colspan="7">No active repairs in this scope.</td></tr>
@endforelse
</tbody></table></div>
@endsection
