@extends('ra.layout')
@section('title','Trade Operations Report')
@section('topbar','Trade repairs · Operations report')
@section('content')
<div class="pagehead"><div><div class="eyebrow">T18 / OPERATIONS</div><h1>Trade repairs report</h1><p class="sub">{{ $admin ? 'All trade jobs' : 'Only your shop’s sent/received jobs' }} · Read-only data, not contractual SLA compliance.</p></div><a class="btn light" href="{{ auth()->user()->ra_role==='super_admin' ? route('ra.trade.admin.jobs') : route('ra.trade.jobs') }}">Trade jobs</a></div>
<div class="grid two"><div class="card"><h2>Total visible jobs</h2><strong>{{ $total }}</strong></div><div class="card"><h2>Completed turnaround</h2><strong>{{ $completed->count ? number_format($completed->average_hours,1).' hours average' : 'No completed jobs' }}</strong><p class="muted">From job creation to closed timestamp; not SLA business hours.</p></div></div>
<div class="card"><h2>Jobs by status</h2><div class="table-wrap"><table><thead><tr><th>Status</th><th>Jobs</th></tr></thead><tbody>@forelse($statusCounts as $s)<tr><td>{{ str_replace('_',' ',$s->status) }}</td><td>{{ $s->total }}</td></tr>@empty<tr><td colspan="2">No jobs.</td></tr>@endforelse</tbody></table></div></div>
<div class="card"><h2>Warranty, dispute and quality cases</h2><div class="table-wrap"><table><thead><tr><th>Type</th><th>Status</th><th>Count</th></tr></thead><tbody>@forelse($caseCounts as $c)<tr><td>{{ ucfirst($c->type) }}</td><td>{{ str_replace('_',' ',$c->status) }}</td><td>{{ $c->total }}</td></tr>@empty<tr><td colspan="3">No cases recorded.</td></tr>@endforelse</tbody></table></div></div>
<p class="muted">No provider contractual SLA, automatic breach notifications, warranty eligibility ruling, refunds or financial adjustments in this release.</p>
@endsection
