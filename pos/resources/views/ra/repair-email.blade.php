@extends('ra.layout')
@section('title','Repair Status Emails')
@section('topbar','R10 — customer email updates')
@section('content')
<div class="pagehead"><div><div class="eyebrow">R10 / EMAIL</div><h1>Repair Status Emails</h1><p class="sub">Owner / manager control. Send only with recorded customer consent; updates are sent after future repair status changes by the server mail sender.</p></div><div><a class="btn light" href="{{ route('ra.repair_notifications.index') }}">Staff Notifications</a></div></div>
@if(session('success'))<div class="card">{{ session('success') }}</div>@endif
@if($errors->any())<div class="card" style="color:#b91c1c">{{ $errors->first() }}</div>@endif
<div class="card"><h2>Mail transport</h2>
<p>Current Laravel mailer: <strong>{{ $mailer }}</strong></p>
@if(in_array($mailer,['log','array','failover','roundrobin']))
<p style="color:#b91c1c">Actual email delivery is not enabled. Configure a real SMTP/provider mailer before running the sender.</p>
@else <p>Mail driver configured. Successful delivery still requires valid credentials, network access and sender domain authentication.</p>@endif
<p class="sub">No past repair events are emailed when opt-in is enabled. Email recipients are taken from the linked customer record. Do not enable notifications without customer consent.</p></div>
@if(auth()->user()->ra_role === 'owner')
<section class="card"><h2>Shop repair email settings</h2>
<form method="POST" action="{{ route('ra.repair_email.save') }}">@csrf
<input type="hidden" name="action" value="save_template">
<input type="hidden" name="revision" value="{{ $statusTemplate['revision'] }}">
<div class="form-grid">
<label>Repair status emails<select name="enabled">
<option value="1" @selected($statusTemplate['enabled'])>Send to opted-in customers</option>
<option value="0" @selected(!$statusTemplate['enabled'])>Paused for this shop</option></select></label>
<label>Subject prefix (optional)<input type="text" name="subject_prefix" maxlength="70" value="{{ old('subject_prefix', $statusTemplate['subject_prefix']) }}"></label>
<label>Shop message (optional)<textarea name="message" rows="3" maxlength="700">{{ old('message', $statusTemplate['message']) }}</textarea></label>
</div><p class="sub">Each repair needs customer consent. Pausing cancels waiting updates. Resuming sends future status changes only. An email already being sent may still arrive.</p>
<button type="submit" class="btn">Save repair email settings</button>
</form></section>
@elseif(!$statusTemplate['enabled'])
<div class="card">Repair status emails are paused for this shop.</div>
@endif
<div class="card"><h2>Per-repair email consent</h2><div class="table-wrap"><table><thead><tr><th>Repair</th><th>Customer</th><th>Status</th><th>Consent</th><th>Action</th></tr></thead><tbody>
@forelse($repairs as $r)
@php($hasValidEmail = (bool) filter_var(trim((string) $r->customer_email), FILTER_VALIDATE_EMAIL))
<tr><td><a href="{{ route('ra.repairs.show',$r->slug ?: $r->id) }}">RA-R{{ $r->id }}</a> — {{ $r->device_brand }} {{ $r->device_model }}</td>
<td>{{ $r->customer_name }}
<div class="sub">{{ $hasValidEmail ? 'Email on file' : ($r->customer_email ? 'Email needs correction' : 'No email on file') }}</div>
@unless($hasValidEmail)
<a href="{{ route('ra.customer-records.show', $r->email_customer_id) }}#customer-email">Add customer email</a>
@endunless
</td>
<td>{{ $r->status }}</td><td>{{ $r->email_enabled ? 'Enabled' : 'Disabled' }}</td>
<td><form method="POST" action="{{ route('ra.repair_email.save') }}">@csrf
<input type="hidden" name="repair_id" value="{{ $r->id }}" />
@if($r->email_enabled)
<input type="hidden" name="action" value="disable" /><button class="btn light" type="submit">Disable</button>
@else
<input type="hidden" name="action" value="enable" /><label style="font-size:12px;display:block"><input type="checkbox" name="consent" value="1" required/> I confirm the customer consented to email status updates</label>
<button class="btn" type="submit" @disabled(!$hasValidEmail)>Enable future emails</button>
@endif
</form></td></tr>
@empty<tr><td colspan="5">No permitted repairs.</td></tr>@endforelse
</tbody></table></div></div>
<div class="card"><h2>Email delivery log (most recent 50)</h2><p class="sub">No email body or customer email is shown here. Failed sends require admin review.</p><div class="table-wrap"><table><thead><tr><th>Repair</th><th>Event ID</th><th>Status</th><th>Attempts</th><th>Sent at</th></tr></thead><tbody>
@forelse($history as $m)<tr><td>RA-R{{ $m->ra_repair_id }}</td><td>{{ $m->ra_repair_event_id }}</td><td>{{ $m->status }}</td><td>{{ $m->attempts }}</td><td>{{ $m->sent_at ?: '—' }}</td></tr>
@empty<tr><td colspan="5">No outgoing messages queued.</td></tr>@endforelse
</tbody></table></div></div>
@endsection
