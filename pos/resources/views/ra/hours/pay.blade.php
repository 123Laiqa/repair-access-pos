@extends('ra.layout')
@section('title','Staff pay')
@section('topbar','Staff hours')
@section('content')
@php($m = fn ($p) => ($p < 0 ? '−£' : '£').number_format(abs($p) / 100, 2))
@php($day = fn ($d) => \Carbon\Carbon::parse($d)->format('j M Y'))
@include('ra.hours._head', ['tab' => 'pay', 'title' => 'Pay', 'intro' => 'Work out pay from hours and commission, then note what you paid. No money is sent from here, and figures are before tax and National Insurance.'])
<div class="card"><h2>Work out pay</h2>
<form method="POST" action="{{ route('ra.hours.run.create') }}" class="hr-filter">@csrf
<div class="field"><label for="r-f">From</label><input id="r-f" type="date" name="from" required value="{{ old('from', $last->startOfMonth()->toDateString()) }}"></div>
<div class="field"><label for="r-t">To</label><input id="r-t" type="date" name="to" required value="{{ old('to', $last->endOfMonth()->toDateString()) }}"></div><button class="btn">Work out pay</button></form></div>
<div class="card"><h2>Pay runs</h2><div class="table-wrap"><table><thead><tr><th>Period</th><th class="hr-num">People</th><th class="hr-num">Total before tax</th><th>Paid</th></tr></thead><tbody>
@forelse($runs as $r)<tr><td><a href="{{ route('ra.hours.run', $r->id) }}">{{ $day($r->from_date) }} to {{ $day($r->to_date) }}</a></td><td class="hr-num">{{ $r->people }}</td><td class="hr-num">{{ $m((int) $r->total) }}</td><td>{{ $r->status === 'cancelled' ? 'Cancelled' : ((int) $r->paid === (int) $r->people ? 'All paid' : $r->paid.' of '.$r->people) }}</td></tr>
@empty<tr><td colspan="4" class="empty">No pay runs yet.</td></tr>@endforelse</tbody></table></div></div>
<div class="card"><h2>Hourly rates</h2>
<div class="table-wrap"><table><thead><tr><th>Name</th><th class="hr-num">Rate now</th><th>Since</th><th>Next change</th></tr></thead><tbody>
@php($today = now('Europe/London')->toDateString())
@foreach($team as $p)@php($all = $rates[$p->id] ?? collect())@php($cur = $all->first(fn ($x) => $x->starts_on <= $today))@php($next = $all->filter(fn ($x) => $x->starts_on > $today)->last())
<tr><td>{{ $p->name }}</td><td class="hr-num">@if($cur){{ $m($cur->hourly_pence) }}@else<span class="hr-warn">Not set</span>@endif</td><td>{{ $cur ? $day($cur->starts_on) : '' }}</td><td>{{ $next ? $m($next->hourly_pence).' from '.$day($next->starts_on) : '' }}</td></tr>@endforeach
</tbody></table></div>
<form method="POST" action="{{ route('ra.hours.rate') }}" class="hr-filter" style="margin-top:14px">@csrf
<div class="field"><label for="h-u">Name</label><select id="h-u" name="user_id" required><option value="">Choose a person</option>@foreach($team as $p)<option value="{{ $p->id }}" @selected((int) old('user_id') === (int) $p->id)>{{ $p->name }}</option>@endforeach</select></div>
<div class="field"><label for="h-r">Hourly rate (£)</label><input id="h-r" name="hourly" inputmode="decimal" required value="{{ old('hourly') }}"></div>
<div class="field"><label for="h-s">Starts on</label><input id="h-s" type="date" name="starts_on" required value="{{ old('starts_on', $last->startOfMonth()->toDateString()) }}"></div><button class="btn">Save rate</button></form>
</div>
@endsection
