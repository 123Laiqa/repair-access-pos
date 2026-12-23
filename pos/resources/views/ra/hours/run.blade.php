@extends('ra.layout')
@section('title','Pay run')
@section('topbar','Staff hours')
@section('content')
@php($H = \App\Services\RaStaffHours::class)
@php($m = fn ($p) => ($p < 0 ? '−£' : '£').number_format(abs($p) / 100, 2))
@php($day = fn ($d) => \Carbon\Carbon::parse($d)->format('j M Y'))
@php($open = $run->status === 'open')
@php($paid = $run->lines->whereNotNull('paid_on'))
@include('ra.hours._head', ['tab' => 'pay', 'title' => 'Pay for '.$day($run->from_date).' to '.$day($run->to_date), 'intro' => 'Figures are before tax and National Insurance. Pay people the way you normally do, then mark them as paid here.'])
@unless($open)<div class="notice">This pay run was cancelled.</div>@endunless
@if($run->lines->sum('unpriced_minutes'))<div class="notice error" role="alert">Some hours have no hourly rate, so they are worth £0 here: {{ $run->lines->where('unpriced_minutes', '>', 0)->pluck('person')->implode(', ') }}. Cancel this pay run, set the rate, then work out pay again.</div>@endif
<div class="hr-stats"><div><span>Total before tax</span><strong>{{ $m($run->lines->sum('total_pence')) }}</strong></div><div><span>Marked as paid</span><strong>{{ $m($paid->sum('total_pence')) }}</strong></div><div><span>Still to pay</span><strong>{{ $m($run->lines->sum('total_pence') - $paid->sum('total_pence')) }}</strong></div></div>
@foreach($run->lines as $l)
<section class="hr-line" aria-labelledby="ln-{{ $l->id }}">
<div class="hr-row" style="justify-content:space-between"><h3 id="ln-{{ $l->id }}">{{ $l->person }}</h3><strong>{{ $m($l->total_pence) }}</strong></div>
<p class="tiny">{{ $H::hm($l->minutes) }} worked: {{ $m($l->hours_pence) }}@if($l->commission_pence). Commission: {{ $m($l->commission_pence) }}@endif @if($l->extra_pence). {{ $l->extra_note }}: {{ $m($l->extra_pence) }}@endif</p>
@if($l->paid_on)<div class="hr-row"><span class="pill active">Paid {{ $day($l->paid_on) }}, {{ $H::PAY_METHODS[$l->paid_method] ?? $l->paid_method }}{{ $l->paid_reference ? ' ('.$l->paid_reference.')' : '' }}</span>
<form method="POST" action="{{ route('ra.hours.line', [$run->id, $l->id, 'unpaid']) }}">@csrf<button class="btn soft small">Undo</button></form></div>
@elseif($open)
<details><summary>Mark as paid</summary><form method="POST" action="{{ route('ra.hours.line', [$run->id, $l->id, 'paid']) }}" class="hr-filter" style="margin-top:10px">@csrf
<div class="field"><label for="p-d{{ $l->id }}">Paid on</label><input id="p-d{{ $l->id }}" type="date" name="paid_on" required value="{{ now('Europe/London')->toDateString() }}"></div>
<div class="field"><label for="p-m{{ $l->id }}">How</label><select id="p-m{{ $l->id }}" name="method">@foreach($H::PAY_METHODS as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select></div>
<div class="field"><label for="p-r{{ $l->id }}">Reference (optional)</label><input id="p-r{{ $l->id }}" name="reference" maxlength="80"></div><button class="btn">Save</button></form></details>
<details><summary>Add a bonus or take something off</summary><form method="POST" action="{{ route('ra.hours.line', [$run->id, $l->id, 'extra']) }}" class="hr-filter" style="margin-top:10px">@csrf
<div class="field"><label for="x-a{{ $l->id }}">Amount (£)</label><input id="x-a{{ $l->id }}" name="extra" inputmode="text" required value="{{ number_format($l->extra_pence / 100, 2, '.', '') }}"><small class="field-help">Use a minus to take money off, such as -20.</small></div>
<div class="field"><label for="x-n{{ $l->id }}">What for</label><input id="x-n{{ $l->id }}" name="extra_note" maxlength="200" value="{{ $l->extra_note }}"></div><button class="btn">Save</button></form></details>
@endif
</section>
@endforeach
<div class="hr-row"><a class="btn soft" href="{{ route('ra.hours.run.download', $run->id) }}">Download spreadsheet</a>
@if($open && $paid->isEmpty())<form method="POST" action="{{ route('ra.hours.run.cancel', $run->id) }}">@csrf @method('DELETE')<button class="btn soft">Cancel this pay run</button></form>@endif</div>
@endsection
