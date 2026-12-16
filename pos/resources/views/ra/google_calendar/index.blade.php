@extends('ra.layout')
@section('title','Google Calendar')
@section('topbar','Google Calendar')
@section('content')
<div class="page-head"><div><div class="eyebrow">APPOINTMENTS</div><h1>Google Calendar</h1>
<p class="muted">Bookings from your website, booking widget and booking API are copied into a Google Calendar for each branch. Events show the booking number, the device and the customer's first name; phone numbers and emails stay in Repair Access. Changes you make in Google aren't copied back.</p></div></div>
@if(session('status'))<div class="alert success" role="status">{{ session('status') }}</div>@endif
@if($errors->any())<div class="alert error">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
@unless($configured)<div class="alert warning">Google Calendar isn't set up on this server yet, so Connect is switched off.</div>@endunless
@foreach($branches as $b)
<div class="card"><h2>{{ $b->name }}</h2>
@if($b->link_id)
<p>{{ $b->active ? 'Syncing' : 'Paused' }} · calendar {{ $b->calendar_id }} · last run {{ $b->last_run_at ? \Carbon\Carbon::parse($b->last_run_at)->setTimezone('Europe/London')->format('j M H:i') : 'not yet' }}</p>
@if($b->last_error)<p class="alert warning">{{ $b->last_error }}</p>@endif
<form method="POST" action="{{ route('ra.google-calendar.calendar', $b->id) }}">@csrf<div class="field"><label for="cal-{{ $b->id }}">Calendar ID</label>
<input id="cal-{{ $b->id }}" name="calendar_id" value="{{ $b->calendar_id }}" maxlength="255"><small class="muted">"primary" is the account's main calendar. For a shared shop calendar, paste its Calendar ID from Google's calendar settings.</small></div>
<button class="btn soft" type="submit">Save calendar</button></form>
<div class="actions">
@foreach(['sync' => 'Sync now', ($b->active ? 'pause' : 'resume') => ($b->active ? 'Pause' : 'Resume')] as $a => $label)<form method="POST" action="{{ route('ra.google-calendar.action', [$b->id, $a]) }}">@csrf<button class="btn soft" type="submit" @disabled($a === 'sync' && (!$b->active || !$configured))>{{ $label }}</button></form>@endforeach
<form method="POST" action="{{ route('ra.google-calendar.action', [$b->id, 'disconnect']) }}" onsubmit="return confirm('Disconnect Google Calendar for this branch?')">@csrf<button class="btn soft" type="submit">Disconnect</button></form>
@if($configured)<form method="POST" action="{{ route('ra.google-calendar.connect', $b->id) }}">@csrf<button class="btn soft" type="submit">Connect a different account</button></form>@endif
</div>
@else
<p class="muted">Not connected.</p>
<form method="POST" action="{{ route('ra.google-calendar.connect', $b->id) }}">@csrf<button class="btn primary" type="submit" @disabled(!$configured)>Connect Google Calendar</button></form>
@endif
</div>
@endforeach
@endsection
