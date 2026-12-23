@extends('ra.layout')
@section('title','Timesheets')
@section('topbar','Staff hours')
@section('content')
@php($H = \App\Services\RaStaffHours::class)
@include('ra.hours._head', ['tab' => 'team', 'title' => 'Timesheets', 'intro' => 'See who is in now and the hours each person worked. Tap a shift to correct it.'])
<div class="card"><h2>In now</h2>
@if($now->isEmpty())<p>Nobody is clocked in.</p>@else
<div class="table-wrap"><table><thead><tr><th>Name</th><th>Branch</th><th>Since</th><th>Now</th></tr></thead><tbody>
@foreach($now as $s)<tr><td>{{ $s->person }}</td><td>{{ $s->branch }}</td><td>{{ $H::local($s->started_at)->format('D H:i') }}</td><td>@if(\Carbon\Carbon::parse($s->started_at)->lt(now()->subHours($H::LONG_SHIFT_HOURS)))<span class="hr-warn">Probably forgot to clock out</span>@else{{ $s->break_started_at ? 'On a break' : 'Working' }}@endif</td></tr>@endforeach
</tbody></table></div>@endif</div>
<div class="card">
<form method="GET" class="hr-filter">@if($branches->count() > 1)<input type="hidden" name="week" value="{{ $week['from'] }}"><div class="field"><label for="hr-b">Branch</label><select id="hr-b" name="branch"><option value="">All branches</option>@foreach($branches as $id => $name)<option value="{{ $id }}" @selected($branch === $id)>{{ $name }}</option>@endforeach</select></div><button class="btn soft">Show</button>@endif
<a class="btn" href="{{ route('ra.hours.shift.new') }}">Add a missed shift</a><a class="btn soft" href="{{ route('ra.hours.download', array_filter(['week' => $week['from'], 'branch' => $branch])) }}">Download spreadsheet</a></form>
@include('ra.hours._week', ['route' => 'ra.hours.team'])
@if($shifts->isEmpty())<p class="empty">No hours recorded this week.</p>@else
<div class="table-wrap"><table><thead><tr><th>Name</th>@foreach($week['days'] as $d)<th>{{ $d->format('D j') }}</th>@endforeach<th class="hr-num">Total</th></tr></thead><tbody>
@foreach($shifts->groupBy('user_id') as $uid => $mine)<tr><td><strong>{{ $mine->first()->person }}</strong></td>
@foreach($week['days'] as $d)<td>@foreach($mine->where('day', $d->toDateString()) as $s)@php($txt = $H::local($s->started_at)->format('H:i').'–'.($s->ended_at ? $H::local($s->ended_at)->format('H:i') : 'now'))
<div>@if(isset($editable[$uid]))<a href="{{ route('ra.hours.shift', $s->id) }}">{{ $txt }}</a>@else{{ $txt }}@endif @if($s->forgotten)<span class="hr-warn">No finish</span>@endif<br><span class="tiny">{{ $H::hm($s->minutes) }}</span></div>@endforeach</td>@endforeach
<td class="hr-num"><strong>{{ $H::hm($mine->sum('minutes')) }}</strong></td></tr>@endforeach
</tbody></table></div>@endif
</div>
@endsection
