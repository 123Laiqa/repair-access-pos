@extends('ra.layout')
@section('title','Corporate Workload')
@section('topbar','Corporate device workload')
@section('content')
<div class="pagehead"><div><div class="eyebrow">C09 / INTERNAL REPORTING</div><h1>Corporate workload</h1><p class="sub">Current shop only. Device age is measured from intake and is not a contractual SLA measurement.</p></div></div>
<div class="card"><p><a href="{{ route('ra.corporate.index') }}">Back to corporate accounts</a></p>
<h2>Devices by status</h2><div class="table-wrap"><table><thead><tr><th>Status</th><th>Count</th></tr></thead><tbody>
@forelse($summary as $name => $count)<tr><td>{{ str_replace('_', ' ', ucfirst($name)) }}</td><td>{{ $count }}</td></tr>@empty<tr><td colspan="2">No devices recorded.</td></tr>@endforelse
</tbody></table></div></div>
<div class="card"><h2>Device register</h2>
<form method="GET" action="{{ route('ra.corporate.workload') }}"><label for="status">Filter status</label><select id="status" name="status"><option value="">All statuses</option>@foreach(['awaiting_approval','approved','rejected','received','diagnosing','in_progress','ready_to_return','returned'] as $s)<option value="{{ $s }}" @selected($status === $s)>{{ str_replace('_',' ',ucfirst($s)) }}</option>@endforeach</select> <button class="btn">Filter</button> <a class="btn light" href="{{ route('ra.corporate.workload.export', $status ? ['status' => $status] : []) }}">Export filtered CSV</a></form>
<div class="table-wrap"><table><thead><tr><th>Device</th><th>Company</th><th>Status</th><th>Age (days)</th><th>Batch</th></tr></thead><tbody>
@forelse($devices as $d)<tr><td>{{ $d->device_label }}</td><td>{{ $d->company_name }}</td><td>{{ str_replace('_',' ',$d->status) }}</td><td>{{ max(0,(int) \Carbon\Carbon::parse($d->created_at)->diffInDays(now())) }}</td><td><a href="{{ route('ra.corporate.batch',$d->batch_id) }}">#{{ $d->batch_id }}</a></td></tr>@empty<tr><td colspan="5">No matching devices.</td></tr>@endforelse
</tbody></table></div>{{ $devices->links() }}</div>
@endsection
