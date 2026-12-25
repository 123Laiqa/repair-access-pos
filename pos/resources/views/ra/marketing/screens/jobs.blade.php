@extends('ra.layout')
@section('title', 'Jobs from '.\App\Services\Marketing\Screens\JobChannels::name($channel))
@section('topbar', 'Marketing')
@section('content')
@php $S = \App\Services\Marketing\Screens\Screens::class; $J = \App\Services\Marketing\Screens\JobChannels::class; $each = $spent && $sum['jobs'] ? (int) round($spent / $sum['jobs']) : null; @endphp
<div class="mk">
@include('ra.marketing.screens._head', ['icon' => $S::CHANNELS[$channel][1] ?? 'look', 'title' => $J::name($channel), 'sub' => 'Each job it brought in'])
<section class="mk-card"><h2>Did it pay for itself?</h2><p class="mk-sub">Only jobs paid at your till</p><div class="mk-sum"><p><span>Earned back</span><b>{{ $S::pounds($sum['earned']) }}</b><small>{{ $sum['jobs'] }} paid {{ $sum['jobs'] === 1 ? 'job' : 'jobs' }}</small></p><em>−</em><p><span>Your cost</span><b>{{ $S::pounds($sum['cost']) }}</b><small>Parts</small></p><em>−</em><p><span>Spent</span><b>{{ $spent === null ? '–' : $S::pounds($spent) }}</b><small>{{ $spent === null ? 'Nothing reported' : 'The exact total' }}</small></p>
@if($sum['left_out'])<em>−</em><p><span>Not counted</span><b>{{ $S::pounds($sum['left_out_pence']) }}</b><small>{{ $sum['left_out'] }} with no cost saved</small></p>@endif<em>=</em><p class="mk-gold"><span>Profit</span><b>{{ $S::pounds($sum['profit']) }}</b></p></div><p class="mk-foot">Wages, rent and VAT are not taken off.</p></section>
<section class="mk-card"><h2>Each job</h2>@if($each)<p class="mk-sub">The ad account gives one total, not a price for each customer. So {{ $S::pounds($spent) }} is shared over {{ $sum['jobs'] }} jobs, about {{ $S::pounds($each) }} each.</p>@endif
@if($jobs->isEmpty())<p class="mk-none">No jobs in these days.</p>@else @include('ra.marketing.screens._jobs')<p class="mk-foot">@if($each)A job's own profit is an estimate, because the ad cost is shared out. The total spent is exact. @endif Money and cost come from your POS.</p>@endif</section></div>
@endsection
