@extends('ra.layout')
@section('title','Corporate Operations Report')
@section('topbar','Corporate operations report')
@section('content')
<div class="pagehead"><div><div class="eyebrow">C13 / INTERNAL REPORTING</div><h1>Corporate operations report</h1><p class="sub">Current shop only. Activity log and workload overview, not an SLA compliance or financial statement.</p></div></div>
<div class="card"><p><a href="{{ route('ra.corporate.index') }}">Corporate accounts</a> · <a href="{{ route('ra.corporate.followups') }}">Follow-ups</a> · <a href="{{ route('ra.corporate.reminders') }}">Reminders</a></p>
<form method="GET" action="{{ route('ra.corporate.operations.report') }}">
<label for="account_id">Company</label><select id="account_id" name="account_id"><option value="">All companies</option>@foreach($accounts as $a)<option value="{{ $a->id }}" @selected($accountId===$a->id)>{{ $a->name }}</option>@endforeach</select>
<label for="from">Activity from</label><input id="from" type="date" name="from" value="{{ $from }}">
<label for="to">Activity to</label><input id="to" type="date" name="to" value="{{ $to }}">
<p><button class="btn">Apply</button> <a class="btn light" href="{{ route('ra.corporate.operations.export',array_filter(['account_id'=>$accountId,'from'=>$from,'to'=>$to])) }}">Export activity CSV</a></p>
</form></div>
<div class="card"><h2>Overview (all-time, filtered by company)</h2><p><strong>Companies:</strong> {{ $accountCount }} &nbsp; <strong>Batches:</strong> {{ $batchCount }} &nbsp; <strong>Open follow-ups:</strong> {{ (int)($followups->open_count ?? 0) }} &nbsp; <strong>Overdue:</strong> {{ (int)($followups->overdue_count ?? 0) }}</p><div class="table-wrap"><table><thead><tr><th>Device status</th><th>Devices</th></tr></thead><tbody>@forelse($deviceCounts as $item)<tr><td>{{ str_replace('_',' ',ucfirst($item->status)) }}</td><td>{{ $item->total }}</td></tr>@empty<tr><td colspan="2">No devices.</td></tr>@endforelse</tbody></table></div></div>
<div class="card"><h2>Activity history</h2><p>Dates above filter this history only; overview counts remain all-time.</p><div class="table-wrap"><table><thead><tr><th>Date</th><th>Company</th><th>Batch</th><th>Device</th><th>Activity</th><th>Status change</th><th>Note</th></tr></thead><tbody>@forelse($events as $e)<tr><td>{{ $e->created_at }}</td><td>{{ $e->company_name }}</td><td><a href="{{ route('ra.corporate.batch',$e->batch_id) }}">{{ $e->batch_reference ?: '#'.$e->batch_id }}</a></td><td>{{ $e->device_id ?: '—' }}</td><td>{{ str_replace('_',' ',$e->kind) }}</td><td>{{ $e->old_status ?: '—' }} → {{ $e->new_status ?: '—' }}</td><td>{{ $e->note }}</td></tr>@empty<tr><td colspan="7">No events match the filters.</td></tr>@endforelse</tbody></table></div>{{ $events->links() }}</div>
@endsection
