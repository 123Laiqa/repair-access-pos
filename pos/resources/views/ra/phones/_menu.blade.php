{{-- The phone trader menu. It stays open on a computer; the usual menu is one tap below it. --}}
@php $ptU = auth()->user(); $ptSvg = fn ($d) => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="'.$d.'"/></svg>'; @endphp
@if(\App\Services\Phones\OldWords::for($ptU))<div class="pt-h">Quick Links</div>@endif
<div class="pt-quick" role="group" aria-label="Quick links">@foreach(\App\Services\Phones\PhoneMenu::QUICK as [$w, $n, $p, $i])@if(Route::has($n) && (!($k = \App\Services\Phones\PhoneRules::tick($n)) || \App\Services\Phones\PhoneRules::may(auth()->user(), $k))) <a class="nav-link pt-q" href="{{ route($n, $p) }}"><span class="nav-icon">{!! $ptSvg($i) !!}</span> {{ \App\Services\Phones\OldWords::quick($ptU, $w) }}</a>@endif @endforeach</div>
@foreach(\App\Services\Phones\PhoneMenu::groups($ptU) as $g)
@if(count($g['items']) === 1) <a class="nav-link pt-one {{ $g['items'][0]['on'] ? 'active' : '' }}" href="{{ $g['items'][0]['url'] }}" @if($g['items'][0]['on']) aria-current="page" @endif><span class="nav-icon">{!! $ptSvg($g['icon']) !!}</span> {{ $g['title'] }}</a>
@else <details class="pt-g" name="pt-menu" @if($g['open']) open @endif><summary><span class="nav-icon">{!! $ptSvg($g['icon']) !!}</span> {{ $g['title'] }}</summary>
@foreach($g['items'] as $i)@if(isset($i['head']))<div class="pt-h">{{ $i['head'] }}</div>@else<a class="nav-link {{ $i['on'] ? 'active' : '' }}" href="{{ $i['url'] }}" @if($i['on']) aria-current="page" @endif>{{ $i['words'] }}</a>@endif @endforeach</details>@endif
@endforeach
@include('ra.phones._language', ['class' => 'nav-link pt-one'])
{{-- A whole IMEI in the top search opens that phone's history straight away. --}}
<script>document.addEventListener('submit',function(e){if(e.target.id!=='ra-lookup-form')return;var v=document.getElementById('ra-lookup-q').value.replace(/[\s-]/g,'');if(/^\d{14,16}$/.test(v)){e.preventDefault();e.stopImmediatePropagation();location={{ Js::from(route('ra.phones.find')) }}+'?q='+v}},true)</script>
{{-- When the page is in this menu, the usual menu below stays shut. --}}
<script>document.addEventListener('DOMContentLoaded',function(){if(document.querySelector('.pt-g[open]:not(.pt-rest),.pt-one.active')){var r=document.querySelector('.pt-rest');if(r)r.open=false}})</script>
<script>(function(){var a=document.querySelector('.pt-menu .sidebar .nav-link.active'),s=document.getElementById('ra-sidebar');if(a&&s&&a.offsetTop>s.clientHeight-80)s.scrollTop=a.offsetTop-s.clientHeight/2})()</script>
