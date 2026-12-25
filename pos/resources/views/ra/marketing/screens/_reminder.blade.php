{{-- Eva's reminder at the top of every page. It has no close button on purpose; the page under it keeps working. --}}
@php
    $rm = \App\Services\Marketing\Screens\StaffReminders::panel(auth()->user());
    $own = $rm ? null : \App\Services\Marketing\Screens\StaffReminders::forOwner(auth()->user());
    $kinds = ['call' => 'call', 'message' => 'chat', 'source' => 'person', 'cost' => 'pound', 'listings' => 'list'];
@endphp
@if($rm)
<section class="mk-remind" aria-label="Reminder" @if($rm['say']) data-say="{{ $rm['say'] }}" @endif>
<header><i class="mk-badge">@include('ra.marketing.screens._ic', ['n' => 'bell'])</i><div><h2>{{ strtok(auth()->user()->name, ' ') }}, {{ lcfirst(\App\Services\Marketing\Screens\StaffReminders::headline($rm['items'])) }}</h2><p>Reminder {{ $rm['times'] }} of {{ $rm['of'] }}. {{ $rm['times'] >= $rm['of'] ? 'Next, your admin is told.' : 'After the last one, your admin is told.' }}</p></div><span class="mk-lock">@include('ra.marketing.screens._ic', ['n' => 'lock'])Can't be closed</span></header>
@foreach($rm['items'] as $i)<div class="mk-ask"><p>@include('ra.marketing.screens._ic', ['n' => $kinds[$i->kind]])<b>{{ $i->title }}</b> <span>{{ $i->more }}</span></p>
@include('ra.marketing.screens._answers', ['i' => $i, 'branches' => $rm['branches']])</div>@endforeach
<p class="mk-rfoot">@if($rm['more'])<span class="mk-all">{{ $rm['more'] }} more after {{ $rm['items']->count() === 1 ? 'this' : 'these' }}. </span>@endif @if($n = $rm['more'] + $rm['items']->count() - 1)<span class="mk-one">{{ $n }} more after this. </span>@endif It goes away when you have answered. You can carry on serving customers.</p>
<p class="mk-rerr" role="alert" hidden></p></section>
@elseif($own && $own['kind'] === 'told')
<section class="mk-remind mk-own"><header><i class="mk-badge">@include('ra.marketing.screens._ic', ['n' => 'bell'])</i><div><h2>{{ $own['items']->count() }} {{ $own['items']->count() === 1 ? 'customer is' : 'customers are' }} not matched</h2><p>Your staff were reminded. Your marketing profit is missing {{ $own['items']->count() === 1 ? 'this customer' : 'these customers' }}.</p></div><a class="mk-main" href="{{ route('ra.marketing.waiting') }}">See the list</a></header></section>
@elseif($own)
<section class="mk-remind mk-own"><header><i class="mk-badge">@include('ra.marketing.screens._ic', ['n' => 'bell'])</i><div><h2>Staff reminders are off</h2><p>@if($own['open']){{ $own['open'] }} {{ $own['open'] === 1 ? "call or message this week isn't" : "calls and messages this week aren't" }} matched, so your marketing profit looks lower than it is. @endif Switch them back on?</p></div>
<form method="post" action="{{ route('ra.marketing.reminders.suggestion') }}" class="mk-acts">@csrf<button class="mk-main" name="say" value="on">Switch on</button><button class="mk-soft" name="say" value="later">Not now</button><button class="mk-soft" name="say" value="stop">Stop reminding me</button></form></header></section>
@endif
