@extends('ra.layout')
@section('title', 'Website speed')
@section('topbar', 'Website settings')
@section('content')
@php($busy = $now && in_array($now->status, ['asked', 'running'], true))
@include('ra.seo.nav', ['active' => 'speed'])
<style>
.ws{max-width:820px;display:grid;grid-template-columns:minmax(0,1fr);gap:16px}.ws>*{margin:0}.ws h2{margin:0 0 4px}.ws .two{display:grid;grid-template-columns:1fr 1fr;gap:12px;margin:16px 0}.ws .two>div{border:1px solid #dbe4ee;border-radius:12px;padding:16px;border-left:6px solid #8496a8}.ws .two .ok{border-left-color:#0b7a4b}.ws .two .mid{border-left-color:#b87400}.ws .two .bad{border-left-color:#b3261e}.ws .two b{display:block;font-size:22px}.ws .btn{min-height:44px}.ws ul{margin:8px 0 0;padding-left:20px}.ws li{margin:6px 0}
@media(max-width:480px){.ws .two{grid-template-columns:1fr}}
</style>
<div class="ws">
@if($errors->any())<p role="alert" class="notice">{{ $errors->first() }}</p>@endif
<section class="card"><h2>Website speed</h2>
@if(!$host)<p class="sub">Connect your website first, then you can check its speed here.</p>
@elseif(!$ready)<p class="sub">Speed checks are not open yet. Repair Access is setting them up.</p>
@else<p class="sub">How fast {{ $host }} opens, measured by Google.</p>
@if($last)<div class="two">@foreach([['phone', 'On a phone'], ['computer', 'On a computer']] as [$k, $n])
<div class="{{ \App\Services\RaWebsiteChecks::word($last->$k)[1] }}"><span>{{ $n }}</span><b>{{ \App\Services\RaWebsiteChecks::word($last->$k)[0] }}</b><span class="tiny">{{ $last->$k }} out of 100</span></div>@endforeach</div>
@if($last->details['seconds'] ?? null)<p>The main part of the page shows after about {{ $last->details['seconds'] }} seconds on a phone.</p>@endif
@if($last->details['fix'] ?? [])<h3>What would help most</h3><ul>@foreach($last->details['fix'] as $f)<li>{{ $f }}</li>@endforeach</ul>@endif
<p class="tiny">{{ $last->host }}, checked {{ \Carbon\Carbon::parse($last->updated_at, 'UTC')->tz('Europe/London')->format('j F, g:i A') }}</p>@endif
@if($busy)<p role="status"><b>Google is checking your website.</b> It takes a minute or two.</p><script>setTimeout(()=>location.reload(),20000)</script>
@else @if($now && $now->status === 'failed')<p role="status">{{ \App\Services\RaWebsiteChecks::PROBLEMS[$now->problem] ?? \App\Services\RaWebsiteChecks::PROBLEMS['no_answer'] }}</p>@endif
<form method="POST" action="{{ route('ra.seo.speed.check') }}">@csrf<button class="btn">{{ $last ? 'Check again' : 'Check my website' }}</button></form>@endif @endif</section>
<section class="card"><h2>Tell search engines about changes</h2>
<p class="sub">When a page or price changes, Bing and some other search engines are told straight away. Google finds changes by itself.</p>
@if(!$real)<p>This starts once your own website is live. A test website is never sent to search engines.</p>
@elseif(!$seo)<p>Switch on your search pages first: <a href="{{ route('ra.seo.index') }}">Website SEO</a>.</p>
@else @if($news?->on)<p><b>On</b>@if($news->told_at). {{ $news->told }} {{ $news->told === 1 ? 'page was' : 'pages were' }} sent {{ \Carbon\Carbon::parse($news->told_at, 'UTC')->tz('Europe/London')->format('j F, g:i A') }}.@endif</p>@if($news->problem)<p role="status">{{ \App\Services\RaWebsiteChecks::NEWS_PROBLEMS[$news->problem] }}</p>@endif @endif
<form method="POST" action="{{ route('ra.seo.speed.news') }}">@csrf<input type="hidden" name="on" value="{{ $news?->on ? 0 : 1 }}"><button class="btn{{ $news?->on ? ' light' : '' }}">{{ $news?->on ? 'Switch off' : 'Switch on' }}</button></form>@endif</section>
</div>
@endsection
