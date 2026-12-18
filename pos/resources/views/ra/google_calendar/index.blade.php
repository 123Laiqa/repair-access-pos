@extends('ra.layout')
@section('title','Calendars')
@section('topbar','Calendars')
@section('content')
<div class="page-head"><div><div class="eyebrow">APPOINTMENTS</div><h1>{{ count($providers) > 1 ? 'Calendars' : 'Google Calendar' }}</h1>
<p class="muted">Bookings from your website, booking widget and booking API are copied into a {{ implode(' or ', $providers) }} calendar for each branch. Events show the booking number, the device and the customer's first name; phone numbers and emails stay in Repair Access.
{{ $twoWay ? 'You can also read the calendar back: other events there then block booking slots, and a booking moved in the calendar is listed here for you to check. Bookings are never changed from the calendar.' : 'Changes you make in the calendar aren\'t copied back.' }}</p></div></div>
@if(session('status'))<div class="alert success" role="status">{{ session('status') }}</div>@endif
@if($errors->any())<div class="alert error">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
@foreach($providers as $pk => $pl)@unless($ready[$pk])<div class="alert warning">{{ $pl }} isn't set up on this server yet, so Connect is switched off.</div>@endunless @endforeach
@foreach($branches as $b)
<div class="card"><h2>{{ $b->name }}</h2>
@if($b->link_id)
<p>{{ \App\Services\Connections\RaGoogleCalendar::PROVIDERS[$b->provider ?? 'google'] ?? 'Google Calendar' }} · {{ $b->active ? 'Syncing' : 'Paused' }} · calendar {{ $b->calendar_id }} · last run {{ $b->last_run_at ? \Carbon\Carbon::parse($b->last_run_at)->setTimezone('Europe/London')->format('j M H:i') : 'not yet' }}</p>
@if($b->last_error)<p class="alert warning">{{ $b->last_error }}</p>@endif
@if($twoWay)
<p class="muted">{{ ($b->read_back ?? false) ? 'Reading back: busy times block booking slots'.(($b->read_at ?? null) ? ' (last read '.\Carbon\Carbon::parse($b->read_at)->setTimezone('Europe/London')->format('j M H:i').')' : '').'.' : 'Not reading the calendar back.' }}</p>
@if(isset($moved[$b->id]))<div class="alert warning"><b>Moved in the calendar. Check with the customer:</b>@foreach($moved[$b->id] as $m)<div>{{ $m->reference }}: booked {{ \Carbon\Carbon::parse($m->appointment_at, 'UTC')->setTimezone('Europe/London')->format('D j M H:i') }}, calendar shows {{ \Carbon\Carbon::parse($m->calendar_start, 'UTC')->setTimezone('Europe/London')->format('D j M H:i') }}</div>@endforeach</div>@endif
@endif
<form method="POST" action="{{ route('ra.google-calendar.calendar', $b->id) }}">@csrf<div class="field"><label for="cal-{{ $b->id }}">Calendar ID</label>
<input id="cal-{{ $b->id }}" name="calendar_id" value="{{ $b->calendar_id }}" maxlength="255"><small class="muted">"primary" is the account's main calendar. For a shared shop calendar, paste its Calendar ID from Google's calendar settings.</small></div>
<button class="btn soft" type="submit">Save calendar</button></form>
<div class="actions">
@foreach(['sync' => 'Sync now', ($b->active ? 'pause' : 'resume') => ($b->active ? 'Pause' : 'Resume')] as $a => $label)<form method="POST" action="{{ route('ra.google-calendar.action', [$b->id, $a]) }}">@csrf<button class="btn soft" type="submit" @disabled($a === 'sync' && (!$b->active || !$configured))>{{ $label }}</button></form>@endforeach
<form method="POST" action="{{ route('ra.google-calendar.action', [$b->id, 'disconnect']) }}" onsubmit="return confirm('Disconnect Google Calendar for this branch?')">@csrf<button class="btn soft" type="submit">Disconnect</button></form>
@if($twoWay)<form method="POST" action="{{ route('ra.google-calendar.action', [$b->id, ($b->read_back ?? false) ? 'read-off' : 'read-on']) }}">@csrf<button class="btn soft" type="submit">{{ ($b->read_back ?? false) ? 'Stop reading back' : 'Read the calendar back' }}</button></form>@endif
@foreach($providers as $pk => $pl)@if($ready[$pk])<form method="POST" action="{{ route('ra.google-calendar.connect', $b->id) }}">@csrf<input type="hidden" name="provider" value="{{ $pk }}"><button class="btn soft" type="submit">{{ count($providers) > 1 ? 'Connect a different '.$pl.' account' : 'Connect a different account' }}</button></form>@endif @endforeach
</div>
@else
<p class="muted">Not connected.</p>
<div class="actions">@foreach($providers as $pk => $pl)<form method="POST" action="{{ route('ra.google-calendar.connect', $b->id) }}">@csrf<input type="hidden" name="provider" value="{{ $pk }}"><button class="btn primary" type="submit" @disabled(!$ready[$pk])>Connect {{ $pl }}</button></form>@endforeach</div>
@endif
</div>
@endforeach
@endsection
