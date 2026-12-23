@php($T = \App\Services\Tickets\RaTicketTools::class)
@php($time = $T::time((int) $ticket->id, (int) auth()->id()))
@php($open = !in_array($ticket->status, $T::CLOSED, true))
<style>.tk-check{display:flex;gap:9px;align-items:center;min-height:44px;font-weight:700}.tk-check input{width:19px;height:19px}.tk-msg{border-left:3px solid #c9d8e8;padding:2px 0 2px 12px;margin:0 0 13px;overflow-wrap:anywhere;white-space:pre-line}.tk-msg b{display:block;font-size:12.5px;color:#56697e}</style>
<div class="grid two ra-repair-two"><div class="card" id="job"><h2>Job</h2>
<form method="POST" action="{{ route('ra.tickets.details', $ticket->id) }}">@csrf
<label class="tk-check"><input type="checkbox" name="rush" value="1" @checked($extra->rush ?? false)> Rush job</label>
<div class="field"><label for="tk-type">Type of job</label><select id="tk-type" name="task_type"><option value="">Not set</option>@foreach($T::TASKS as $k => $v)<option value="{{ $k }}" @selected(($extra->task_type ?? '') === $k)>{{ $v }}</option>@endforeach</select></div>
@if(auth()->user()->ra_role !== 'technician')<div class="field"><label for="tk-due">Due date</label><input id="tk-due" type="date" name="due_date" value="{{ $ticket->due_date ? substr($ticket->due_date, 0, 10) : '' }}"></div>@endif
<button class="btn">Save job</button></form></div>
<div class="card" id="timer"><h2>Time on this repair</h2><p style="font-size:24px;font-weight:800;margin:6px 0">{{ $T::hm($time['seconds']) }}</p>
@foreach($time['people'] as $who => $sec)<p class="tiny" style="margin:2px 0">{{ $who }}: {{ $T::hm($sec) }}</p>@endforeach
@if($time['mine'])<p>Your timer is running.</p>@endif
@if($open || $time['mine'])<form method="POST" action="{{ route('ra.tickets.timer', $ticket->id) }}">@csrf<input type="hidden" name="do" value="{{ $time['mine'] ? 'stop' : 'start' }}"><button class="btn {{ $time['mine'] ? '' : 'soft' }}">{{ $time['mine'] ? 'Stop timer' : 'Start timer' }}</button></form>@if(!$time['mine'])<p class="tiny">Starting here stops your timer on any other job.</p>@endif @endif
<form method="POST" action="{{ route('ra.tickets.pin', $ticket->id) }}" style="margin-top:14px">@csrf<button class="btn light">{{ ($extra->pinned_at ?? null) ? 'Unpin from the top of the list' : 'Pin to the top of the list' }}</button></form></div></div>
<div class="card" id="comments"><h2>Private comments</h2><p class="tiny">Only staff can see these. They are never sent to the customer.</p>
@foreach($comments as $m)<div class="tk-msg"><b>{{ $m->person ?? 'Staff' }}, {{ \App\Services\RaStaffHours::local($m->created_at)->format('j M, H:i') }}</b>{{ $m->body }}</div>@endforeach
<form method="POST" action="{{ route('ra.tickets.comment', $ticket->id) }}">@csrf<div class="field"><label for="tk-body">Add a comment</label><textarea id="tk-body" name="body" maxlength="1000" required>{{ old('body') }}</textarea></div><button class="btn soft">Add comment</button></form></div>
