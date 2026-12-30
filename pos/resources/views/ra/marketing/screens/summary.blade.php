@extends('ra.layout')
@section('title', 'Marketing')
@section('topbar', 'Marketing')
@section('content')
@php
    $S = \App\Services\Marketing\Screens\Screens::class; $t = $sum['total']; $q = array_filter(['from' => $from, 'to' => $to, 'branch' => $one]);
    $days = \Carbon\CarbonImmutable::parse($from)->format('j M').' to '.\Carbon\CarbonImmutable::parse($to)->format('j M'); $top = max(1, ...array_column($weeks, 'n'));
    $known = collect($sum['rows'])->contains(fn ($r) => $r['spent'] !== null);
@endphp
<div class="mk">
@include('ra.marketing.screens._head', ['icon' => 'horn', 'title' => 'All your marketing', 'sub' => 'What you spent, who saw you, and what it brought in'])
<section class="mk-figs">
<div><span>Spent</span><b>{{ $known ? $S::pounds($t['spent']) : '–' }}</b><small>{{ $known ? 'What your ad accounts reported' : 'No ad account has reported yet' }}</small></div>
<div><span>Earned back</span><b>{{ $S::pounds($t['earned']) }}</b><small>{{ $t['jobs'] }} paid {{ $t['jobs'] === 1 ? 'job' : 'jobs' }}@if($t['waiting']), {{ $t['waiting'] }} not paid yet @endif</small></div>
<div><span>Your cost</span><b>{{ $S::pounds($t['cost']) }}</b><small>Parts for those jobs</small></div>
<div><span>Profit</span><b>{{ $S::pounds($t['profit']) }}</b><small>@if($t['left_out'])Leaves out {{ $t['left_out'] }} {{ $t['left_out'] === 1 ? 'job' : 'jobs' }} with no cost saved, {{ $S::pounds($t['left_out_pence']) }}@else After your cost and what you spent @endif</small></div>
</section>
<p class="mk-note">@if($sum['taps'] !== null){{ number_format($sum['taps']) }} people tapped. That's not a sale: only @else Only @endif jobs paid at your till count. Wages, rent and VAT are not taken off.</p>
@if($told->isNotEmpty())<section class="mk-yes"><h2>{{ $told->count() }} {{ $told->count() === 1 ? 'customer' : 'customers' }} not matched</h2><div><i>@include('ra.marketing.screens._ic', ['n' => 'bell'])</i><p><b>Your staff were reminded and nobody answered</b><span>Match them so your profit is right</span></p><a class="mk-main" href="{{ route('ra.marketing.waiting') }}">See the list</a></div></section>@endif
@if($needs)<section class="mk-yes"><h2>{{ count($needs) }} {{ count($needs) === 1 ? 'thing needs' : 'things need' }} your yes</h2>@foreach($needs as $n)<div><i>@include('ra.marketing.screens._ic', ['n' => $n['icon']])</i><p><b>{{ $n['title'] }}</b><span>{{ $n['more'] }}</span></p><a class="mk-main" href="{{ $n['url'] }}">{{ $n['button'] }}</a></div>@endforeach</section>@endif
<section class="mk-card"><h2>Every channel</h2><p class="mk-sub">{{ count($S::CHANNELS) }} channels. A dash means that channel hasn't given the POS a figure.</p>
<div class="mk-wide"><table class="mk-table"><thead><tr><th>Channel</th><th>How it stands</th><th>Spent</th><th>Seen</th><th>Taps</th><th>Jobs</th><th>Earned back</th><th>Your cost</th><th>Profit</th><th><span class="mk-sr">Open</span></th></tr></thead><tbody>
@foreach($sum['rows'] as $k => $r)@php $link = isset($S::CHANNELS[$k]) ? $S::link($u, $k) : null; @endphp
<tr><th scope="row"><span>@include('ra.marketing.screens._ic', ['n' => $r['icon']]){{ $r['name'] }}</span></th><td><span class="mk-tag {{ $r['state']['tone'] }}">@include('ra.marketing.screens._ic', ['n' => ['ok' => 'tick', 'wait' => 'warn', 'off' => 'cross'][$r['state']['tone']]]){{ $r['state']['text'] }}</span></td>
<td data-l="Spent">{{ $r['spent'] !== null ? $S::pounds($r['spent']) : (($r['free'] ?? false) ? 'Free' : '–') }}</td><td data-l="Seen">{{ $r['seen'] === null ? '–' : number_format($r['seen']) }}</td><td data-l="Taps">{{ $r['taps'] === null ? '–' : number_format($r['taps']) }}</td>
<td data-l="Jobs">@if($r['jobs'] || $r['waiting'])<a href="{{ route('ra.marketing.screens.jobs', ['channel' => $k] + $q) }}"><b>{{ $r['jobs'] }}</b></a>@else – @endif</td><td data-l="Earned back">{{ $r['jobs'] ? $S::pounds($r['earned']) : '–' }}</td><td data-l="Your cost">{{ $r['jobs'] ? $S::pounds($r['cost']) : '–' }}</td>
<td data-l="Profit">@if($r['jobs'] || $r['spent'])@if($r['spent'] || $r['jobs'] > $r['left_out'])<b>{{ $S::pounds($r['profit']) }}</b>@endif @if($r['left_out'])<small class="mk-red">{{ $r['left_out'] }} {{ $r['left_out'] === 1 ? 'job' : 'jobs' }} left out</small>@endif @else – @endif</td>
<td>@if($link)<a class="mk-open" href="{{ $link }}" aria-label="Open {{ $r['name'] }}">Open @include('ra.marketing.screens._ic', ['n' => 'right'])</a>@endif</td></tr>
@endforeach</tbody></table></div><p class="mk-foot">{{ $days }}. Money comes from your till. A job with no cost saved is left out of the profit.@if($one) What an ad account spent is for the whole shop, not one branch.@endif</p></section>
<div class="mk-two">
<section class="mk-card"><h2>Jobs done each week</h2><p class="mk-sub">All channels, last 8 weeks</p>
<div class="mk-bars" role="img" aria-label="{{ implode(', ', array_map(fn ($w) => 'week of '.$w['day'].' '.$w['n'], $weeks)) }}">@foreach($weeks as $w)<div title="Week of {{ $w['day'] }}: {{ $w['n'] }}"><b>{{ $w['n'] }}</b><i @class(['now' => $w['now']]) style="height:{{ round($w['n'] / $top * 100) }}%"></i><span>{{ $w['day'] }}</span></div>@endforeach</div><p class="mk-foot">From your POS: paid jobs with a channel saved on them. This week isn't over yet.</p></section>
<section class="mk-card"><h2>Your budget</h2><p class="mk-sub">The most Google Ads may spend in these days</p>
@if($budget)<div class="mk-budget"><p><b>Google Ads</b><b>{{ $S::pounds($budget['spent']) }} of {{ $S::pounds($budget['most']) }}</b></p><i><b style="width:{{ min(100, round($budget['spent'] / max(1, $budget['most']) * 100)) }}%"></b></i></div><p class="mk-foot">{{ $S::pounds($budget['day']) }} a day, from the adverts you started here</p>
@else<p class="mk-none">No advert started from the POS is running, so there is no budget to show.</p>@endif
@if($c = $S::link($u, 'google_ads'))<a class="mk-soft" href="{{ $c }}">Control my budget</a>@endif<p class="mk-foot">Nothing goes over these amounts without your yes.</p></section></div>
<div class="mk-two mk-long">
<section class="mk-card"><h2>Posts going out next</h2><div class="mk-week">@foreach($posts as $d)<div><b>{{ $d['label'] }}</b>@foreach($d['posts'] as $p)<p><small>{{ $p['where'] }}</small>{{ $p['what'] }}@if($p['waiting'])<em>Needs your yes</em>@endif</p>@endforeach</div>@endforeach</div>@if(\App\Services\Marketing\Social\Social::for($u))<a class="mk-soft" href="{{ route('ra.social.week') }}">Open the week plan</a>@endif<p class="mk-foot">Every post waits for your yes first.</p></section>
<section class="mk-card"><h2>Giveaway</h2>@if($giveaway)<p class="mk-sub">{{ $giveaway['title'] }}</p><div class="mk-pair"><p><span>Entries</span><b>{{ $giveaway['entries'] }}</b></p><p><span>Ends</span><b>{{ $giveaway['ends'] }}</b></p></div>@else<p class="mk-none">No giveaway is running.</p>@endif
@if(\App\Services\RaGiveaways::available())<a class="mk-soft" href="{{ route('ra.giveaways') }}">@include('ra.marketing.screens._ic', ['n' => 'gift']){{ $giveaway ? 'Manage giveaway' : 'Start a giveaway' }}</a>@endif</section></div>
<p class="mk-links">@if(\App\Services\RaMarketing::enabled())<a class="mk-soft" href="{{ route('ra.marketing', ['accounts' => 1]) }}">Connect accounts</a>@endif<a class="mk-soft" href="{{ route('ra.starter.section', ['section' => 'marketing']) }}">Discounts, reviews and other tools</a></p>
@if($tip)<section class="mk-tip"><i class="mk-badge">@include('ra.marketing.screens._ic', ['n' => 'bulb'])</i><p><small>{{ \App\Services\RaAppWeb::noEva() ? 'Tip' : "Eva's tip" }}</small>{{ $tip }}</p></section>@endif
</div>
@endsection
