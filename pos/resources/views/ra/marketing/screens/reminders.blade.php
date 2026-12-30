@extends('ra.layout')
@section('title', \App\Services\RaAppWeb::noEva() ? 'Reminders' : "Eva's reminders")
@section('topbar', 'Marketing')
@section('content')
@php $R = \App\Services\Marketing\Screens\StaffReminders::class;
    $pick = fn ($name, $all, $now) => view('ra.marketing.screens._pick', compact('name', 'all', 'now')); @endphp
<div class="mk">
@include('ra.marketing.screens._head', ['icon' => 'bell', 'title' => \App\Services\RaAppWeb::noEva() ? 'Reminders to staff' : "Eva's reminders to staff", 'sub' => 'So every call and message is matched to its job'])
@if($told->isNotEmpty())<section class="mk-yes"><h2>{{ $told->count() }} not matched</h2><div><i>@include('ra.marketing.screens._ic', ['n' => 'bell'])</i><p><b>Your staff were reminded and nobody answered</b></p><a class="mk-main" href="{{ route('ra.marketing.waiting') }}">See the list</a></div></section>@endif
<form method="post" action="{{ route('ra.marketing.reminders.save') }}" class="mk-form">@csrf
<section class="mk-card mk-big"><label class="mk-row"><span><b>Staff reminders are <span class="mk-onoff">{{ $rules->is_on ? 'on' : 'off' }}</span></b><small>Staff can't close them, hide them or switch them off. Only you can change this.</small></span><input type="checkbox" role="switch" name="is_on" value="1" @checked($rules->is_on)><i></i></label></section>
<div class="mk-two">
<section class="mk-card"><h2>Who gets reminded</h2><p class="mk-sub">Only while they're signed in and working</p>@foreach($people as $p)<label class="mk-row"><span><b>{{ $p->name }}</b><small>{{ $R::roleName($p->ra_role) }}</small></span><input type="checkbox" role="switch" name="people[]" value="{{ $p->id }}" @checked($p->reminded)><i></i></label>@endforeach<p class="mk-foot">A job goes to the person who booked it. A call goes to whoever sees it first.</p></section>
<section class="mk-card"><h2>{{ \App\Services\RaAppWeb::noEva() ? 'What they are reminded about' : 'What Eva reminds them about' }}</h2>@foreach($R::TOPICS as $k => [$t, $s])<label class="mk-row"><span><b>{{ $t }}</b><small>{{ $s }}</small></span><input type="checkbox" role="switch" name="topics[]" value="{{ $k }}" @checked($rules->topics[$k])><i></i></label>@endforeach<p class="mk-foot">Eva stops as soon as it's done.</p></section></div>
<section class="mk-card"><h2>How often, and when you're told</h2><p class="mk-sub">We suggest three reminders, one hour apart. You can change it.</p>
<div class="mk-row"><span><b>First reminder</b><small>After the call or the job</small></span>{{ $pick('first', $R::FIRST, $rules->first_minutes) }}</div><div class="mk-row"><span><b>Then again every</b><small>While it isn't done</small></span>{{ $pick('every', $R::EVERY, $rules->every_minutes) }}</div>
<div class="mk-row"><span><b>Tell me after</b><small>Then you get the list</small></span>{{ $pick('after', $R::AFTER, $rules->tell_after) }}</div>
<label class="mk-row"><span><b>Tell me on my phone</b><small>{{ \App\Services\RaMobilePush::enabled() ? 'In the admin phone app' : 'Phone notifications are not switched on yet. Your choice is kept.' }}</small></span><input type="checkbox" role="switch" name="tell_phone" value="1" @checked($rules->tell_phone)><i></i></label>
<label class="mk-row"><span><b>Tell me in the POS</b><small>At the top of your pages</small></span><input type="checkbox" role="switch" name="tell_pos" value="1" @checked($rules->tell_pos)><i></i></label>
<label class="mk-row"><span><b>Say it out loud</b><small>Spoken once, on the second reminder, by the computer's own voice</small></span><input type="checkbox" role="switch" name="aloud" value="1" @checked($rules->aloud)><i></i></label></section>
<div class="mk-two">
<section class="mk-card"><h2>If you switch staff reminders off</h2><p class="mk-sub">Your staff won't be asked at all</p><p>Calls and messages with no match won't count as customers, so your marketing profit will look lower than it is.</p><label class="mk-row"><span><b>Suggest once a week that I switch it back on</b><small>Fridays, only to you</small></span><input type="checkbox" role="switch" name="suggest" value="1" @checked($rules->suggest)><i></i></label><p class="mk-foot">You can also type “stop reminding me” to Repair Agent. What you spent on ads stays right either way.</p></section>
<section class="mk-card"><h2>This week</h2><p class="mk-sub">{{ now('Europe/London')->format('j M, g:i A') }}</p>@if($week)<table class="mk-table mk-small"><thead><tr><th>Who</th><th>Answered</th><th>Waiting</th><th>You told</th></tr></thead><tbody>@foreach($week as $w)<tr><th scope="row">{{ $w['name'] }}</th><td>{{ $w['answered'] }}</td><td><b>{{ $w['waiting'] }}</b></td><td>{{ $w['told'] ?: 'No' }}</td></tr>@endforeach</tbody></table>@else<p class="mk-none">Nobody is being reminded.</p>@endif<p class="mk-foot">From your POS, since Monday</p></section></div>
<div class="mk-save"><button class="mk-main">Save</button></div></form></div>
@endsection
