@extends('ra.layout')
@section('title','Clock in and out')
@section('topbar','Staff hours')
@section('content')
@php($H = \App\Services\RaStaffHours::class)
@include('ra.hours._head', ['tab' => 'mine', 'title' => 'Clock in and out', 'intro' => 'Start and finish your shift here. Breaks are taken off your hours.'])
<div class="hr-grid">
<div class="card">
<h2>{{ auth()->user()->name }}</h2>
@if($open)
<p class="hr-now">{{ $open->break_started_at ? 'On a break' : 'Clocked in' }}</p>
<p class="tiny">Since {{ $H::local($open->break_started_at ?? $open->started_at)->format('D j M, H:i') }}. Worked so far: {{ $H::hm($H::minutes($open)) }}.</p>
<form method="POST" action="{{ route('ra.hours.clock') }}" class="hr-row">@csrf
@if($open->break_started_at)<button class="btn hr-big" name="action" value="back">Back from break</button>@else<button class="btn soft hr-big" name="action" value="break">Start break</button>@endif
<button class="btn {{ $open->break_started_at ? 'soft' : '' }} hr-big" name="action" value="out">Clock out</button></form>
@elseif($branches->isEmpty())
<p class="hr-now">Not clocked in</p><p>You are not set up at a branch yet. Ask the shop owner to add you to one.</p>
@else
<p class="hr-now">Not clocked in</p>
<form method="POST" action="{{ route('ra.hours.clock') }}">@csrf
@if($branches->count() > 1)<div class="field"><label for="hr-branch">Branch</label><select id="hr-branch" name="branch_id" required><option value="">Choose a branch</option>@foreach($branches as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</select></div>@endif
<div class="hr-row"><button class="btn hr-big" name="action" value="in">Clock in</button></div></form>
@endif
</div>
<div class="card">
<h2>Someone else on this till</h2>
@if($people->isEmpty())<p>Nobody else here has a PIN yet. Each person sets their own below, while signed in as themselves.</p>
@else
<form method="POST" action="{{ route('ra.hours.clock_pin') }}" autocomplete="off">@csrf
<div class="field"><label for="hr-who">Name</label><select id="hr-who" name="user_id" required><option value="">Choose your name</option>@foreach($people as $p)<option value="{{ $p->id }}" @selected((int) old('user_id') === (int) $p->id)>{{ $p->name }}</option>@endforeach</select></div>
<div class="field"><label for="hr-pin">Your PIN</label><input id="hr-pin" name="pin" type="password" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" required autocomplete="off"></div>
@if($branches->count() > 1)<div class="field"><label for="hr-pbranch">Branch (when clocking in)</label><select id="hr-pbranch" name="branch_id"><option value="">Their only branch</option>@foreach($branches as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</select></div>
@else<input type="hidden" name="branch_id" value="{{ $branches->keys()->first() }}">@endif
<div class="hr-row"><button class="btn" name="action" value="in">Clock in</button><button class="btn soft" name="action" value="break">Start break</button><button class="btn soft" name="action" value="back">Back from break</button><button class="btn soft" name="action" value="out">Clock out</button></div>
</form>
@endif
</div>
</div>
<div class="card" style="margin-top:18px">
<h2>My hours</h2>
@include('ra.hours._week', ['route' => 'ra.hours'])
<div class="table-wrap"><table><thead><tr><th>Day</th><th>Branch</th><th>Start</th><th>Finish</th><th class="hr-num">Break</th><th class="hr-num">Worked</th></tr></thead><tbody>
@forelse($shifts as $s)<tr><td>{{ $H::local($s->started_at)->format('D j M') }}</td><td>{{ $s->branch }}</td><td>{{ $H::local($s->started_at)->format('H:i') }}</td><td>{{ $s->ended_at ? $H::local($s->ended_at)->format('H:i') : 'Still in' }}</td><td class="hr-num">{{ intdiv((int) $s->break_seconds, 60) }} min</td><td class="hr-num">{{ $H::hm($s->minutes) }}</td></tr>
@empty<tr><td colspan="6" class="empty">No shifts this week.</td></tr>@endforelse
</tbody>@if($shifts->isNotEmpty())<tfoot><tr><th colspan="5">Total</th><th class="hr-num">{{ $H::hm($shifts->sum('minutes')) }}</th></tr></tfoot>@endif</table></div>
<p class="tiny">Something wrong? Ask your manager or the owner to correct it.</p>
</div>
<div class="card" id="pin">
<h2>{{ $hasPin ? 'Change your PIN' : 'Set your PIN' }}</h2>
<p class="tiny">A six-digit PIN lets you clock in on a till someone else is signed in to. It is the same PIN as your till PIN.</p>
<form method="POST" action="{{ route('ra.hours.pin') }}" class="form-grid">@csrf
<div class="field"><label for="hr-new">New PIN</label><input id="hr-new" name="pin" type="password" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" required autocomplete="new-password"></div>
<div class="field"><label for="hr-new2">New PIN again</label><input id="hr-new2" name="pin_confirmation" type="password" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" required autocomplete="new-password"></div>
<div class="field"><label for="hr-pass">Your password</label><input id="hr-pass" name="password" type="password" required autocomplete="current-password"></div>
<div class="field"><label>&nbsp;</label><button class="btn">Save PIN</button></div></form>
</div>
@endsection
