@extends('ra.layout')
@section('title','Corporate reminder queue')
@section('topbar','Corporate reminder queue')
@section('content')
<div class="pagehead"><div><div class="eyebrow">C12 / INTERNAL OPERATIONS</div><h1>Corporate reminder queue</h1><p class="sub">Due-date watchlist based on C11 follow-ups. Internal-only. No email, SMS, external notifications or contractual SLA enforcement.</p></div></div>
@if(session('message'))<div class="card">{{ session('message') }}</div>@endif
@if($errors->any())<div class="card">{{ $errors->first() }}</div>@endif
<div class="card"><p><a href="{{ route('ra.corporate.index') }}">Corporate accounts</a> · <a href="{{ route('ra.corporate.followups') }}">Follow-ups</a> · <a href="{{ route('ra.corporate.ageing') }}">Ageing</a></p><h2>Reminder preferences</h2>
<form method="POST" action="{{ route('ra.corporate.reminders.settings') }}">@csrf
<label for="lead_days">Show tasks due in</label><select id="lead_days" name="lead_days">@foreach([0,1,2,3,5,7,14] as $d)<option value="{{ $d }}" @selected($lead===$d)>{{ $d }} days (plus overdue)</option>@endforeach</select>
<label for="enabled">Internal reminders</label><select id="enabled" name="enabled"><option value="1" @selected($enabled)>Enabled</option><option value="0" @selected(!$enabled)>Disabled</option></select>
<button class="btn" type="submit">Save preferences</button></form></div>
<div class="card"><h2>Due and overdue tasks</h2><form method="GET" action="{{ route('ra.corporate.reminders') }}"><label for="visibility">View</label><select id="visibility" name="visibility"><option value="unacknowledged" @selected($visibility==='unacknowledged')>Unacknowledged</option><option value="all" @selected($visibility==='all')>All due tasks</option></select><button class="btn" type="submit">Filter</button></form>
@if(!$enabled)<p>Internal reminders are disabled for this shop.</p>@else
<div class="table-wrap"><table><thead><tr><th>Task</th><th>Company</th><th>Due</th><th>Reminder</th><th>Action</th></tr></thead><tbody>
@forelse($items as $f)<tr><td><strong>{{ $f->subject }}</strong><div><a href="{{ route('ra.corporate.batch',$f->batch_id) }}">Batch #{{ $f->batch_id }}</a></div></td><td>{{ $f->company_name }}</td><td>{{ $f->due_on }} @if($f->due_on < $today)<strong>Overdue</strong>@endif</td><td>{{ $f->acknowledged_at ? 'Acknowledged '.$f->acknowledged_at : 'Needs attention' }}</td><td>@if(!$f->acknowledged_at)<form method="POST" action="{{ route('ra.corporate.reminders.ack',$f->id) }}">@csrf<button class="btn" type="submit">Acknowledge</button></form>@else<a href="{{ route('ra.corporate.followups') }}">Manage follow-up</a>@endif</td></tr>
@empty<tr><td colspan="5">No matching due reminders. Create a follow-up with a due date to test.</td></tr>@endforelse
</tbody></table></div>{{ $items->links() }}@endif</div>
@endsection
