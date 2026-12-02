@extends('ra.layout')
@section('title','Complaint Case')
@section('topbar','Customer complaint')
@section('content')
<div class="pagehead"><div><div class="eyebrow">W111 · CASE #{{ $case->id }}</div><h1>{{ $case->subject }}</h1><p class="sub">Reference {{ $case->reference }} · {{ ucfirst($case->status) }} · Customer: {{ $case->customer_name }}</p></div><a class="btn soft" href="{{ route('ra.w111.complaints.index') }}">Back to complaints</a></div>
@if(session('message'))<div class="card">{{ session('message') }}</div>@endif
<div class="card"><h2>Complaint SLA — action required</h2>
<p>First response due: <strong>{{ $sla['first_due'] ?: 'Calendar unavailable — manual review' }}</strong> · @if($sla['first_done']) Response recorded @elseif($sla['first_overdue']) <strong style="color:#b42318">OVERDUE</strong> @else Pending @endif</p>
<p>Resolution target: <strong>{{ $sla['resolution_due'] ?: 'Calendar unavailable — manual review' }}</strong> · @if($sla['resolution_done']) Resolved/closed @elseif($sla['resolution_overdue']) <strong style="color:#b42318">OVERDUE — requires human follow-up</strong> @else Open @endif</p>
<p class="sub">England & Wales working days, 17:00 UK time; weekends and 2026–2028 bank holidays excluded. Deadline flags are advisory; no automatic escalation, suspension, refund or payment hold. Exceptional cases require manual handling.</p>
</div>
<div class="card"><h2>W115 · Overdue SLA acknowledgement</h2>
<p class="sub">Internal reminder for a human to follow up. Acknowledgement is recorded once per SLA type per UK calendar day, does not reply to the customer, stop the SLA clock, resolve or escalate the case, send email or change payment or account status.</p>
@if(($sla['first_overdue'] && !$slaAckedToday['first_response']) || ($sla['resolution_overdue'] && !$slaAckedToday['resolution']))
<form method="POST" action="{{ route('ra.w111.complaints.act',$case->id) }}">@csrf
<input type="hidden" name="action" value="sla_ack">
<div class="field"><label>Overdue deadline *</label><select name="sla_kind" required>
@if($sla['first_overdue'] && !$slaAckedToday['first_response'])<option value="first_response">First response overdue</option>@endif
@if($sla['resolution_overdue'] && !$slaAckedToday['resolution'])<option value="resolution">Resolution overdue</option>@endif
</select></div><div class="field"><label>Responsible next action / evidence *</label><textarea name="message" maxlength="8000" required></textarea></div>
<button class="btn">Acknowledge overdue SLA reminder</button></form>
@else<p>No unacknowledged overdue SLA deadline for this complaint today.</p>@endif
</div>
<div class="card"><h2>Response & event history</h2><p class="sub">First response: {{ $case->first_responded_at ?: 'Not recorded' }} · Escalated: {{ $case->escalated_at ?: 'No' }} · Resolved: {{ $case->resolved_at ?: 'No' }}</p>
@forelse($events as $e)<div class="panel"><p><b>{{ ucfirst(str_replace('_',' ',$e->event_type)) }}</b> · {{ $e->created_at }} · {{ $e->from_status ?: 'new' }} → {{ $e->to_status }}</p><p style="white-space:pre-wrap">{{ $e->message }}</p></div>
@empty<p>No history.</p>@endforelse</div>
@if(!$admin && auth()->user()->ra_role !== 'cashier')
<div class="card"><h2>Assign complaint to staff</h2>
<p class="sub">Current assignee: {{ $case->assigned_to ? '#'.$case->assigned_to : 'Unassigned' }}. Only active staff with access to this shop and branch are eligible.</p>
@if($eligibleAssignees->isNotEmpty())
<form method="POST" action="{{ route('ra.w111.complaints.act',$case->id) }}">@csrf
<input type="hidden" name="action" value="assign">
<div class="field"><label>Authorized Owner / Manager *</label><select name="assigned_to" required><option value="">Choose staff member</option>
@foreach($eligibleAssignees as $person)<option value="{{ $person->id }}">{{ $person->name }} ({{ ucfirst($person->ra_role) }})</option>@endforeach
</select></div>
<div class="field"><label>Assignment reason *</label><textarea name="message" required maxlength="8000"></textarea></div>
<button class="btn">Assign or reassign complaint</button></form>
@else<p>No active authorized Owner or Manager found for this branch.</p>@endif
</div>
@endif
<div class="card"><h2>Record a genuine case action</h2><p class="sub">Manual follow-up records an audit entry without resetting SLA deadlines or changing case status. Escalation remains human-reviewed. No automatic financial adjustment or suspension.</p>
<form method="POST" action="{{ route('ra.w111.complaints.act',$case->id) }}">@csrf
<div class="field"><label>Action</label><select name="action">
@if($admin)
<option value="respond">Platform response</option><option value="follow_up">Record internal follow-up (private)</option><option value="resolve">Mark resolved</option><option value="close">Close case</option><option value="platform_note">Private platform note</option>
@else
<option value="respond">Record customer response/action</option><option value="follow_up">Record manual follow-up action plan</option>@if(auth()->user()->ra_role !== 'cashier')<option value="resolve">Mark resolved</option><option value="escalate">Escalate to platform review</option><option value="reopen">Reopen case</option>@endif
@endif
</select></div><div class="field"><label>Reason / evidence / action plan *</label><textarea name="message" maxlength="8000" required></textarea></div><button class="btn">Save case action</button>
</form></div>
@endsection
