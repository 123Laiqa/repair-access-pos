@extends('ra.layout')
@section('title', \App\Services\Marketing\Screens\Screens::CHANNELS[$channel][0])
@section('topbar', 'Marketing')
@section('content')
@php $S = \App\Services\Marketing\Screens\Screens::class; [$name, $icon] = $S::CHANNELS[$channel]; $jobsUrl = route('ra.marketing.screens.jobs', ['channel' => $channel, 'from' => $from, 'to' => $to] + ($one ? ['branch' => $one] : [])); @endphp
<div class="mk">
@include('ra.marketing.screens._head', ['title' => $name, 'sub' => $d['sub']])
@if($d['main'])<p><a class="mk-main" href="{{ $d['main'][1] }}">@include('ra.marketing.screens._ic', ['n' => $d['main'][2]]) {{ $d['main'][0] }}</a></p>@endif
<div class="mk-strip">@foreach($d['strip'] as [$tone, $label, $value])<div><i class="{{ $tone }}">@include('ra.marketing.screens._ic', ['n' => ['ok' => 'tick', 'wait' => 'warn'][$tone] ?? 'cross'])</i><p><span>{{ $label }}</span><b>{{ $value }}</b></p></div>@endforeach</div>
@if($d['warn'])<p class="mk-warn">@include('ra.marketing.screens._ic', ['n' => 'warn']) {{ $d['warn'] }}</p>@endif
@if($d['sample'])<p class="mk-warn">These are sample figures.</p>@endif
<div class="mk-figs">@foreach($d['figs'] as [$label, $value, $note])<div><span>{{ $label }}</span><b>{{ $value }}</b><small>{{ $note }}</small></div>@endforeach</div>
@foreach($d['blocks'] as $b)@if($b['t'] === 'pair')<div class="mk-two {{ $b['long'] ? 'mk-long' : '' }}">@foreach($b['of'] as $x)@include('ra.marketing.screens._block', ['b' => $x])@endforeach</div>@else @include('ra.marketing.screens._block') @endif @endforeach
@if($d['later'])<section class="mk-card"><h2>Not here yet</h2><ul>@foreach($d['later'] as $l)<li>{{ ucfirst($l) }}</li>@endforeach</ul><p class="mk-sub">We leave a gap rather than guess.</p></section>@endif
@if($d['tip'])<section class="mk-tip"><i class="mk-badge">@include('ra.marketing.screens._ic', ['n' => 'bulb'])</i><p><small>A tip</small>{{ $d['tip'][0] }}</p>@if($d['tip'][1] && $d['tip'][1][1])<a class="mk-soft" href="{{ $d['tip'][1][1] }}">{{ $d['tip'][1][0] }}</a>@endif</section>@endif
</div>
@endsection
