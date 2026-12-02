@extends('ra.layout')
@section('title','Trade Job Oversight')
@section('topbar','Trade repairs · Admin oversight')
@section('content')
<div class="pagehead"><div><div class="eyebrow">T18 / SUPERADMIN / READ ONLY</div><h1>Trade job oversight</h1><p class="sub">Inspect all trade jobs without taking provider or sending-shop actions.</p></div><a class="btn light" href="{{ route('ra.trade.ops.report') }}">Operations report</a></div>
<div class="card"><div class="table-wrap"><table><thead><tr><th>Job</th><th>Sending shop</th><th>Provider</th><th>Repair</th><th>Status</th><th>Action</th></tr></thead><tbody>
@forelse($jobs as $job)
<tr><td>#{{ $job->id }}</td><td>{{ $job->sender_name ?? '—' }}</td><td>{{ $job->provider_name }}</td><td>{{ $job->device_type }} — {{ $job->repair_name }}</td><td>{{ str_replace('_',' ',$job->status) }}</td><td><a href="{{ route('ra.trade.admin.jobs.show',$job->id) }}">Inspect</a></td></tr>
@empty<tr><td colspan="6">No trade jobs.</td></tr>@endforelse
</tbody></table></div>{{ $jobs->links() }}</div>
@endsection
