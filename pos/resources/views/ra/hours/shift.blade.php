@extends('ra.layout')
@section('title', $s ? 'Correct a shift' : 'Add a missed shift')
@section('topbar','Staff hours')
@section('content')
@php($H = \App\Services\RaStaffHours::class)
@php($at = fn ($v) => $v ? $H::local($v)->format('Y-m-d\TH:i') : '')
@include('ra.hours._head', ['tab' => 'team', 'title' => $s ? 'Correct a shift' : 'Add a missed shift', 'intro' => $s ? $person.', '.$H::local($s->started_at)->format('l j F Y') : 'For someone who forgot to clock in.'])
<div class="card">
<form method="POST" action="{{ route('ra.hours.shift.save', $s?->id) }}" class="form-grid">@csrf
@unless($s)<div class="field"><label for="sh-u">Name</label><select id="sh-u" name="user_id" required><option value="">Choose a person</option>@foreach($team as $p)<option value="{{ $p->id }}" @selected((int) old('user_id') === (int) $p->id)>{{ $p->name }}</option>@endforeach</select></div>@endunless
<div class="field"><label for="sh-b">Branch</label><select id="sh-b" name="branch_id" required>@foreach($branches as $id => $name)<option value="{{ $id }}" @selected((int) old('branch_id', $s?->ra_branch_id) === (int) $id)>{{ $name }}</option>@endforeach</select></div>
<div class="field"><label for="sh-a">Start</label><input id="sh-a" type="datetime-local" name="start" required value="{{ old('start', $at($s?->started_at)) }}"></div>
<div class="field"><label for="sh-z">Finish</label><input id="sh-z" type="datetime-local" name="end" required value="{{ old('end', $at($s?->ended_at)) }}"></div>
<div class="field"><label for="sh-k">Break in minutes</label><input id="sh-k" type="number" min="0" max="720" name="break_minutes" value="{{ old('break_minutes', $s ? intdiv((int) $s->break_seconds, 60) : 0) }}"></div>
@if($times)<div class="field"><label for="sh-bf">Or break from</label><input id="sh-bf" type="time" name="break_from" value="{{ old('break_from') }}"></div><div class="field"><label for="sh-bt">Break to</label><input id="sh-bt" type="time" name="break_to" value="{{ old('break_to') }}"></div>@endif
<div class="field"><label for="sh-r">Why</label><input id="sh-r" name="reason" maxlength="200" required value="{{ old('reason') }}" placeholder="E.g. forgot to clock out"></div>
<div class="field"><label>&nbsp;</label><button class="btn">{{ $s ? 'Save times' : 'Add shift' }}</button></div></form>
</div>
@if($s)
@if($edits->isNotEmpty())<div class="card"><h2>Changes to this shift</h2><div class="table-wrap"><table><thead><tr><th>When</th><th>Who</th><th>Before</th><th>After</th><th>Why</th></tr></thead><tbody>
@php($show = function ($j) use ($H) { $v = json_decode((string) $j); return $v ? $H::local($v->start)->format('j M H:i').' to '.($v->end ? $H::local($v->end)->format('H:i') : 'not clocked out').', '.intdiv((int) $v->break_seconds, 60).' min break' : 'None'; })
@foreach($edits as $e)<tr><td>{{ $H::local($e->created_at)->format('j M H:i') }}</td><td>{{ $e->actor ?? 'Former employee' }}</td><td>{{ $show($e->before) }}</td><td>{{ $show($e->after) }}</td><td>{{ $e->reason }}</td></tr>@endforeach
</tbody></table></div></div>@endif
<details class="card"><summary>Remove this shift</summary><form method="POST" action="{{ route('ra.hours.shift.remove', $s->id) }}" class="hr-filter" style="margin-top:12px">@csrf @method('DELETE')
<div class="field"><label for="sh-x">Why</label><input id="sh-x" name="reason" maxlength="200" required></div><button class="btn danger">Remove shift</button></form></details>
@endif
@endsection
