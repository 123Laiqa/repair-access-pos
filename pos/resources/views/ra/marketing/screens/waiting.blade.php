@extends('ra.layout')
@section('title', 'Not matched yet')
@section('topbar', 'Marketing')
@section('content')
@php $who = $items->pluck('name')->filter()->unique(); $first = $who->count() === 1 ? strtok($who->first(), ' ') : null; @endphp
<div class="mk mk-slim">
@include('ra.marketing.screens._head', ['icon' => 'bell', 'title' => $items->isEmpty() ? 'All matched' : $items->count().' '.($items->count() === 1 ? 'customer' : 'customers').' not matched', 'sub' => $items->isEmpty() ? 'Nothing is waiting for you' : ($first ?? 'Your staff').' had '.$items->max('times').' '.($items->max('times') === 1 ? 'reminder' : 'reminders').', the last at '.\Carbon\CarbonImmutable::parse($items->max('last_at'))->tz('Europe/London')->format('g:i A, j M')])
@if($items->isNotEmpty())<section class="mk-card mk-list">@foreach($items as $i)<div><p><b>{{ $i->title }}</b><span>{{ $i->more }}</span>@if(!$match && $i->contact && ($g = \App\Services\Marketing\Screens\StaffReminders::guesses($i->contact, $branches)->first()))<strong>Maybe {{ \App\Services\Marketing\Screens\StaffReminders::jobName($g) }}</strong>@endif</p>
@if($match)@include('ra.marketing.screens._answers', ['i' => $i, 'branches' => $branches])@endif</div>@endforeach</section>
<section class="mk-yes mk-what"><h2>What would you like?</h2>@if(!$match)<a class="mk-main" href="{{ route('ra.marketing.waiting', ['match' => 1]) }}">Match them myself</a>@endif
<form method="post" action="{{ route('ra.marketing.waiting.decide') }}">@csrf @foreach($items as $i)<input type="hidden" name="items[]" value="{{ $i->key }}">@endforeach<button class="mk-soft" name="say" value="again">Remind {{ $first ?? 'my staff' }} again</button><button class="mk-soft" name="say" value="leave">Leave them out</button></form><p>Left out means they never count in your marketing profit.</p></section>
@else<a class="mk-soft" href="{{ route('ra.marketing.screens') }}">Back to all your marketing</a>@endif</div>
@endsection
