@extends('ra.layout')
@section('title','Appointment settings')
@section('topbar','Appointment settings')
@section('content')
<div class="page-head"><div><div class="eyebrow">BOOKINGS</div><h1>Appointment settings</h1>
<p class="muted">Close days to online bookings, cap bookings per day and send reminder emails the day before.</p></div></div>
@if(session('status'))<div class="alert success">{{ session('status') }}</div>@endif
@if($errors->any())<div class="alert error">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
@if($clashes)<div class="alert warning"><strong>Bookings on closed days.</strong> Please contact these customers to move them:
<ul>@foreach($clashes as $c)<li>{{ \Carbon\Carbon::parse($c['date'])->format('D j M') }} {{ $c['time'] }}: {{ $c['customer'] }} ({{ $c['reference'] }})</li>@endforeach</ul></div>@endif
<div class="card"><h2>Reminder emails</h2>
@if($isOwner)<form method="POST" action="{{ route('ra.appointments.reminders') }}">@csrf
<label class="check-row"><input type="hidden" name="reminders_enabled" value="0"><input type="checkbox" name="reminders_enabled" value="1" @checked($settings->reminders_enabled)> Email customers before their appointment</label>
<div class="field"><label>Hours before</label><input type="number" name="reminder_hours" min="3" max="72" value="{{ $settings->reminder_hours }}"></div>
<small>Only bookings made after you switch this on get a reminder, and only when the customer gave an email.</small>
<button class="btn primary" type="submit">Save</button></form>
@else<p>{{ $settings->reminders_enabled ? 'On, '.$settings->reminder_hours.' hours before.' : 'Off.' }} The shop owner can change this.</p>@endif
<p class="muted">Last 30 days: {{ (int) ($sent['sent'] ?? 0) }} sent, {{ (int) ($sent['failed'] ?? 0) }} failed.</p></div>
<div class="card"><h2>Daily booking limit</h2>
@foreach($branches as $b)<form method="POST" action="{{ route('ra.appointments.cap') }}" class="actions">@csrf<input type="hidden" name="branch_id" value="{{ $b->id }}">
<span style="min-width:160px">{{ $b->name }}</span><input type="number" name="daily_cap" min="1" max="500" value="{{ $b->daily_cap }}" placeholder="No limit" aria-label="Daily limit for {{ $b->name }}">
<button class="btn soft" type="submit">Save</button></form>@endforeach</div>
<div class="card"><h2>Closed days</h2>
<form method="POST" action="{{ route('ra.appointments.block') }}" class="actions">@csrf
<select name="branch_id" aria-label="Branch">@foreach($branches as $b)<option value="{{ $b->id }}">{{ $b->name }}</option>@endforeach</select>
<input type="date" name="blocked_on" required min="{{ now('Europe/London')->toDateString() }}" aria-label="Date">
<input name="reason" maxlength="120" placeholder="Reason (staff only)" aria-label="Reason"><button class="btn primary" type="submit">Close day</button></form>
<table class="table"><thead><tr><th>Date</th><th>Branch</th><th>Reason</th><th></th></tr></thead><tbody>
@forelse($blocked as $d)<tr><td>{{ \Carbon\Carbon::parse($d->blocked_on)->format('D j M Y') }}</td><td>{{ $d->branch }}</td><td>{{ $d->reason }}</td>
<td><form method="POST" action="{{ route('ra.appointments.unblock', $d->id) }}">@csrf<button class="btn soft" type="submit">Open again</button></form></td></tr>
@empty<tr><td colspan="4" class="muted">No closed days coming up.</td></tr>@endforelse</tbody></table></div>
@endsection
