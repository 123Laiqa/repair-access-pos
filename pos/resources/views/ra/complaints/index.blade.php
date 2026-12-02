@extends('ra.layout')
@section('title','Customer Complaints')
@section('topbar','Customer complaints')
@section('content')
<div class="pagehead"><div><div class="eyebrow">W111 · CUSTOMER SERVICE</div><h1>Customer complaints & escalation</h1><p class="sub">Separate customer complaint cases, staff responses and manual platform escalation.</p></div><a class="btn soft" href="{{ route('ra.support') }}">Platform support</a></div>
@if(session('message'))<div class="card">{{ session('message') }}</div>@endif
@if(!$ready)<div class="card"><h2>W111 migration pending</h2><p>Complaint records remain disabled until both additive MySQL tables are present.</p></div>
@else
@if(!$admin)
<div class="card"><h2>Register a real customer complaint</h2><p class="sub">Record only a genuine customer complaint. No automatic refunds, sanctions or account suspension.</p>
<form method="POST" action="{{ route('ra.w111.complaints.store') }}">@csrf
<div class="form-grid">
<div class="field"><label>Branch *</label><select name="ra_branch_id" required><option value="">Choose permitted branch</option>@foreach($branches as $b)<option value="{{ $b->id }}">{{ $b->name }}</option>@endforeach</select></div>
<div class="field"><label>Unique customer complaint reference *</label><input name="reference" maxlength="64" required value="{{ old('reference') }}"></div>
<div class="field"><label>Customer name *</label><input name="customer_name" maxlength="160" required value="{{ old('customer_name') }}"></div>
<div class="field"><label>Subject *</label><input name="subject" maxlength="200" required value="{{ old('subject') }}"></div>
<div class="field"><label>Category *</label><select name="category">@foreach(['repair','sale','warranty','service','other'] as $c)<option value="{{ $c }}">{{ ucfirst($c) }}</option>@endforeach</select></div>
<div class="field"><label>Priority *</label><select name="priority"><option value="normal">Normal</option><option value="urgent">Urgent</option></select></div>
<div class="field full"><label>Customer complaint details *</label><textarea name="description" required maxlength="8000">{{ old('description') }}</textarea></div></div>
<div class="field"><label class="check-row"><input type="checkbox" name="attestation" value="1" required> This is a genuine customer complaint and the information is accurate.</label></div>
<button class="btn">Register complaint</button></form></div>
@endif
<div class="card"><p class="sub">SLA targets: first meaningful response within 2 England & Wales working days; ordinary resolution within 5. Dates end at 17:00 Europe/London and exclude published bank holidays for 2026–2028. Exceptions, pauses, and cases outside the calendar require manual review. No automatic sanctions or payouts.</p><div class="pagehead"><h2>{{ $admin ? 'Platform complaint queue' : 'Your customer complaints' }}</h2>
<form method="GET"><div class="actions"><select name="sla"><option value="">All SLA states</option><option value="overdue" @selected(request('sla')==='overdue')>Overdue (recent 100)</option><option value="action_needed" @selected(request('sla')==='action_needed')>Needs SLA acknowledgement today (recent 100)</option></select><select name="status"><option value="">All statuses</option>@foreach(['open','responded','escalated','resolved','closed'] as $s)<option value="{{ $s }}" @selected(request('status')===$s)>{{ ucfirst($s) }}</option>@endforeach</select><button class="btn soft">Filter</button></div></form></div>
<div class="table-wrap"><table><thead><tr><th>Reference</th><th>Customer</th><th>Subject</th><th>Shop</th><th>Status</th><th>First response SLA</th><th>Resolution SLA</th><th>Created</th></tr></thead><tbody>
@forelse($cases as $c)<tr><td><a href="{{ route('ra.w111.complaints.show',$c->id) }}">{{ $c->reference }}</a></td><td>{{ $c->customer_name }}</td><td>{{ $c->subject }}</td><td>{{ $c->shop_name }}</td><td>{{ ucfirst($c->status) }}</td>
<td>@if($c->sla['first_done']) Responded @elseif($c->sla['first_overdue']) <strong style="color:#b42318">Overdue</strong> @else Pending @endif <div class="sub">{{ $c->sla['first_due'] ?: 'Calendar unavailable' }}</div></td>
<td>@if($c->sla['resolution_done']) Resolved/closed @elseif($c->sla['resolution_overdue']) <strong style="color:#b42318">Overdue — manual review</strong> @else Open @endif <div class="sub">{{ $c->sla['resolution_due'] ?: 'Calendar unavailable' }}</div></td>
<td>{{ $c->created_at }}@if(($c->sla['first_overdue'] && !$c->sla_ack_first_today) || ($c->sla['resolution_overdue'] && !$c->sla_ack_resolution_today))<div><strong style="color:#b42318">SLA ACTION NEEDED</strong></div>@elseif($c->sla['first_overdue'] || $c->sla['resolution_overdue'])<div class="sub">Acknowledged today</div>@endif</td></tr>
@empty<tr><td colspan="8">No complaints recorded.</td></tr>@endforelse</tbody></table></div></div>
@endif
@endsection
