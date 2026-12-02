@extends('ra.layout')
@section('title','Corporate Ageing Watchlist')
@section('topbar','Corporate ageing watchlist')
@section('content')
<div class="pagehead"><div><div class="eyebrow">C10 / INTERNAL OPERATIONS</div><h1>Corporate ageing watchlist</h1><p class="sub">Internal follow-up only. Age is measured from device intake, not an agreed SLA start time. Draft contract terms are not enforced.</p></div></div>
<div class="card"><p><a href="{{ route('ra.corporate.index') }}">Corporate accounts</a> &nbsp;·&nbsp; <a href="{{ route('ra.corporate.workload') }}">C09 workload</a></p>
<h2>Open devices needing attention: {{ $total }}</h2>
<form method="GET" action="{{ route('ra.corporate.ageing') }}">
<label for="days">Intake age threshold</label><select id="days" name="days">@foreach([3,5,7,10,14,21,30] as $option)<option value="{{ $option }}" @selected($days === $option)>{{ $option }} days</option>@endforeach</select>
<label for="account_id">Company</label><select name="account_id" id="account_id"><option value="">All companies</option>@foreach($accounts as $account)<option value="{{ $account->id }}" @selected($accountId === (int)$account->id)>{{ $account->name }}</option>@endforeach</select>
<button class="btn" type="submit">Apply</button>
<a class="btn light" href="{{ route('ra.corporate.ageing.export', array_filter(['days'=>$days,'account_id'=>$accountId], fn($v) => $v !== null)) }}">Export CSV</a>
</form></div>
<div class="card"><h2>Attention register</h2><div class="table-wrap"><table><thead><tr><th>Device</th><th>Company</th><th>Status</th><th>Age</th><th>Batch</th></tr></thead><tbody>
@forelse($devices as $device)<tr><td>{{ $device->device_label }}</td><td>{{ $device->company_name }}</td><td>{{ str_replace('_',' ',ucfirst($device->status)) }}</td><td>{{ max(0,(int) \Carbon\Carbon::parse($device->created_at)->diffInDays(now())) }} days</td><td><a href="{{ route('ra.corporate.batch',$device->batch_id) }}">View #{{ $device->batch_id }}</a></td></tr>
@empty<tr><td colspan="5">No open devices at or above this intake-age threshold.</td></tr>@endforelse
</tbody></table></div>{{ $devices->links() }}</div>
@endsection
