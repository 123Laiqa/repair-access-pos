@extends('ra.layout')
@section('title','Corporate Repairs')
@section('topbar','Corporate repair accounts')
@section('content')
<div class="pagehead"><div><div class="eyebrow">C01–C08 / INTERNAL PILOT</div><h1>Corporate Repairs</h1><p class="sub">Business accounts, sites, bulk devices and internal tracking. No external client access or billing enabled.</p></div></div>
@if(session('message'))<div class="notice">{{ session('message') }}</div>@endif
@if($errors->any())<div class="notice error">{{ $errors->first() }}</div>@endif
<div class="card"><a class="btn light" href="{{ route('ra.corporate.workload') }}">View device workload &amp; export CSV</a></div>
<div class="card"><a class="btn light" href="{{ route('ra.corporate.ageing') }}">Corporate ageing watchlist (C10)</a></div>
<div class="card"><a class="btn light" href="{{ route('ra.corporate.followups') }}">Corporate follow-ups (C11)</a></div>
<div class="card"><a class="btn light" href="{{ route('ra.corporate.reminders') }}">Corporate reminders (C12)</a></div>
<div class="card"><a class="btn light" href="{{ route('ra.corporate.operations.report') }}">Corporate operations report (C13)</a></div>
<div class="card"><h2>Add corporate account</h2><form method="POST" action="{{ route('ra.corporate.account.store') }}">@csrf<div class="form-grid"><div><label>Legal/customer company name</label><input name="name" maxlength="160" required></div><div><label>Contact name</label><input name="contact_name" maxlength="120"></div><div><label>Contact email</label><input type="email" name="contact_email"></div><div><label>Contact phone</label><input name="contact_phone"></div></div><p></p><button class="btn">Save corporate account</button></form></div>
<div class="card"><h2>My shop's corporate accounts</h2><div class="table-wrap"><table><thead><tr><th>Account</th><th>Status</th><th>Open</th></tr></thead><tbody>@forelse($accounts as $a)<tr><td>{{ $a->name }}</td><td>{{ $a->status }}</td><td><a class="btn light small" href="{{ route('ra.corporate.account',$a->id) }}">Manage</a></td></tr>@empty<tr><td colspan="3">No corporate accounts yet.</td></tr>@endforelse</tbody></table></div></div>
<div class="card"><h2>Recent corporate device batches</h2><div class="table-wrap"><table><thead><tr><th>Batch</th><th>Company</th><th>PO</th><th>Open</th></tr></thead><tbody>@forelse($batches as $b)<tr><td>#{{ $b->id }}</td><td>{{ $b->account_name }}</td><td>{{ $b->po_reference ?: '—' }}</td><td><a href="{{ route('ra.corporate.batch',$b->id) }}">Track</a></td></tr>@empty<tr><td colspan="4">No batches yet.</td></tr>@endforelse</tbody></table></div></div>
@endsection
