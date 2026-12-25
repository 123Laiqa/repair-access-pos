<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover"><meta name="theme-color" content="#f5f8fd">
<title>{{ $page === 'usage' ? 'Who can use what' : 'Repair Agent' }}</title><style>*{box-sizing:border-box}</style>
<link rel="stylesheet" href="{{ asset('css/ra-agent.css') }}?v={{ filemtime(public_path('css/ra-agent.css')) }}"></head>
@php $me = auth()->user(); $pen = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 5H6a2 2 0 0 0-2 2v11a2 2 0 0 0 2 2h11a2 2 0 0 0 2-2v-6M10 14l1-4 8-7 2 2-7 8z"/></svg>'; @endphp
<body class="ap">
<button type="button" class="ap-shade" aria-label="Close menu" onclick="document.body.classList.remove('ap-open')"></button>
<aside class="ap-side" id="ap-side"><a class="ap-mark" href="{{ route('ra.agent') }}" aria-label="Repair Agent">RA</a>
@if($page === 'chat')<button type="button" class="rc-new">{!! $pen !!}New chat</button>@else<a class="rc-new" href="{{ route('ra.agent') }}">{!! $pen !!}New chat</a>@endif
<nav aria-label="POS menu">@foreach(\App\Services\RaMenuPrefs::apply($me, \App\Services\RaStarterMenus::topItems($me)) as $i)<a href="{{ $page === 'chat' ? $i['href'] : route('ra.agent', ['page' => parse_url($i['href'], PHP_URL_PATH).(($iq = parse_url($i['href'], PHP_URL_QUERY)) ? '?'.$iq : '')]) }}"><span aria-hidden="true">{{ $i['icon'] }}</span>{{ $i['label'] }}</a>@endforeach</nav>
@if($chats)<h2>Your chats</h2>@endif
<div class="rc-chats" role="group" aria-label="Your chats">@if($page !== 'chat') @foreach($chats as $c)<button type="button" onclick="location.href='{{ route('ra.agent', ['chat' => $c['id']]) }}'"><span>{{ $c['title'] }}</span></button>@endforeach @endif</div>
@if($me->ra_role === 'owner')<nav class="ap-who" aria-label="Repair Agent settings"><a href="{{ route('ra.agent.usage') }}" @if($page === 'usage') aria-current="page" @endif><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M9 11a3.500 3.500 0 1 0 0-7 3.500 3.500 0 0 0 0 7M3 20a6 6 0 0 1 12 0M16 5a3 3 0 0 1 0 6M18 14a5 5 0 0 1 3 5"/></svg>Who can use what</a></nav>@endif
</aside>
<main class="ap-main"><header class="ap-top"><button type="button" class="ap-round" aria-label="Menu" aria-controls="ap-side" onclick="document.body.classList.toggle('ap-open')"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 9h14M5 15h9"/></svg></button><h1>Repair Agent</h1>@include('ra.agent._views', ['ai' => true])
@if($page === 'chat')<button type="button" class="ap-round rc-new" aria-label="New chat">{!! $pen !!}</button>@else<a class="ap-round" href="{{ route('ra.agent') }}" aria-label="Back to the chat">{!! $pen !!}</a>@endif</header>
@if($page === 'chat')
@include('ra.agent._chat', ['size' => 'full'])
@else
@include('ra.agent._usage')
@endif
</main>
@if(\App\Services\Till\RaTillCare::canLock($me))@include('ra.till-care._lock')@endif
</body></html>
