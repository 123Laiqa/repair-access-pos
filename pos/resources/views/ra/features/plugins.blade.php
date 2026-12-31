@extends('ra.layout')
@section('title', 'Plugins')
@section('topbar', 'Plugins')
@section('content')
@include('ra.features._plugins_style')
<h1>Plugins</h1>
<p class="sub">Switch features on, connect your apps and open any setting.@if(\App\Services\RaShopLayouts::canChoose(auth()->user())) <a href="{{ route('ra.layouts') }}">Change POS layout</a>@endif</p>
@if($errors->any())<div class="notice error" role="alert">{{ $errors->first() }}</div>@endif
<div class="pl-top">
<label for="pl-q" class="sr-only">Search plugins and settings</label>
<input id="pl-q" type="search" placeholder="Search, e.g. gift cards, card reader, staff" autocomplete="off">
<div class="pl-tabs" role="group" aria-label="Show">
@foreach(['all' => 'All features', 'on' => 'On', 'off' => 'Off', 'apps' => 'Connect apps', 'pages' => 'Pages and settings'] as $k => $l)
<button type="button" data-pl-tab="{{ $k }}" aria-pressed="{{ $k === 'all' ? 'true' : 'false' }}">{{ $l }}</button>
@endforeach
</div></div>
<div id="pl-groups">
@include('ra.connector._plugin')
@foreach($cards as $group => $items)
<section class="pl-group" data-pl-group><h2>{{ $group }}</h2><div class="pl-grid">
@foreach($items as $c)
<article class="pl-card" id="pl-{{ $c['key'] }}" data-pl="feature" data-name="{{ mb_strtolower($c['name']) }}" data-status="{{ $c['status'] }}" data-text="{{ mb_strtolower($group.' '.$c['name'].' '.$c['short'].' '.$c['more']) }}">
<div class="pl-head"><span class="pl-icon" aria-hidden="true">{{ mb_strtoupper(mb_substr($c['name'], 0, 1)) }}</span><h3>{{ $c['name'] }}</h3>
@if($c['entitled'])
<form method="POST" action="{{ route('ra.features.preference', $c['key']) }}">@csrf<input type="hidden" name="enabled" value="{{ $c['preferred'] ? '0' : '1' }}">
<button class="pl-switch" type="submit" role="switch" aria-checked="{{ $c['preferred'] ? 'true' : 'false' }}" aria-label="{{ $c['name'] }}"><span></span></button></form>
@endif
</div>
<p>{{ $c['short'] }}</p>
@if($c['note'])<p class="pl-note">{{ $c['note'] }}</p>@endif
@if($c['more'] || $c['connection'] || $c['settings'])
<div class="pl-foot">
@if($c['more'] || $c['connection'])<details><summary>More<span class="sr-only"> about {{ $c['name'] }}</span></summary>@if($c['more'])<p>{{ $c['more'] }}</p>@endif @if($c['connection'])<p>{{ $c['connection']['label'] }}.</p>@endif</details>@endif
@if($c['settings'])<a class="btn light small" href="{{ $c['settings'] }}">{{ $c['connection'] && !$c['connection']['connected'] ? 'Connect' : 'Set up' }}<span class="sr-only"> {{ $c['name'] }}</span></a>@endif
</div>
@endif
</article>
@endforeach
</div></section>
@endforeach
@foreach($integrations as $group => $items)
<section class="pl-group" data-pl-group><h2>{{ $group }}</h2><div class="pl-grid">
@foreach(collect($items)->sortByDesc(fn ($i) => $i['url'] !== null) as $i)
<article class="pl-card" data-pl="app" data-name="{{ mb_strtolower($i['name']) }}" data-text="{{ mb_strtolower('connect app '.$group.' '.$i['name'].' '.$i['note']) }}">
<div class="pl-head"><span class="pl-icon" aria-hidden="true">{{ mb_strtoupper(mb_substr($i['name'], 0, 1)) }}</span><h3>{{ $i['name'] }}</h3>
@if($i['url'])<a class="btn small" href="{{ $i['url'] }}">Connect<span class="sr-only"> {{ $i['name'] }}</span></a>@else<span class="pl-tag">{{ \App\Support\RaIntegrationsDirectory::LABELS[$i['state']] }}</span>@endif
</div><p>{{ $i['note'] }}</p></article>
@endforeach
</div></section>
@endforeach
@foreach(collect($pages)->groupBy('group') as $group => $items)
<section class="pl-group" data-pl-group data-pl-pages><h2>{{ $group }}</h2><div class="pl-grid">
@foreach($items as $l)<a class="pl-card" href="{{ $l['href'] }}" data-pl="page" data-name="{{ mb_strtolower($l['text']) }}" data-text="{{ mb_strtolower('settings '.$group.' '.$l['text']) }}"><span class="pl-icon" aria-hidden="true">{{ mb_strtoupper(mb_substr($l['text'], 0, 1)) }}</span>{{ $l['text'] }}</a>@endforeach
</div></section>
@endforeach
</div>
<p id="pl-none" class="muted" role="status" hidden>Nothing matches that. Try another word.</p>
@include('ra.features._plugins_setup')
@include('ra.features._plugins_script')
@endsection
