<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover"><meta name="theme-color" content="#0f2540">
<title>{{ $page === 'usage' ? 'Who can use what' : 'Repair Agent' }}</title><style>*{box-sizing:border-box}</style>
<link rel="stylesheet" href="{{ asset('css/ra-agent.css') }}?v={{ filemtime(public_path('css/ra-agent.css')) }}"></head>
@php
    $me = auth()->user(); $chat = $page === 'chat';
    [$first] = \App\Services\AgentChat\RaAgentChat::menu($me);
    $in = fn ($u) => $chat ? $u : route('ra.agent', ['page' => $u]);
@endphp
<body class="ap">
<button type="button" class="ap-shade" aria-label="Close menu" onclick="document.body.classList.remove('ap-open')"></button>
<aside class="ap-side" id="ap-side"><div class="ap-shop"><a class="ap-mark" href="{{ route('ra.agent') }}" aria-label="Repair Agent">RA</a><b>{{ \Illuminate\Support\Facades\DB::table('ra_shops')->where('id', $me->ra_shop_id)->value('name') }}</b><button type="button" class="ap-x" aria-label="Close menu" onclick="document.body.classList.remove('ap-open')">@include('ra.agent._icon', ['n' => 'x'])</button></div>
@if(\App\Services\AgentChat\RaAgentChat::finds((int) $me->ra_shop_id))@include('ra.agent._find')@endif
@if($chat)<button type="button" class="rc-new">@include('ra.agent._icon', ['n' => 'slip'])New chat</button>@else<a class="rc-new" href="{{ route('ra.agent') }}">@include('ra.agent._icon', ['n' => 'slip'])New chat</a>@endif
<nav class="ap-tiles" aria-label="POS menu">@foreach($first as $i)<a href="{{ $in($i['url']) }}">@include('ra.agent._icon', ['n' => $i['icon']])<span>{{ $i['label'] }}</span></a>@endforeach
@if($chat)<button type="button" class="ap-pages">@include('ra.agent._icon', ['n' => 'grid'])<span>All pages</span></button>@else<a href="{{ route('ra.agent', ['all' => 1]) }}">@include('ra.agent._icon', ['n' => 'grid'])<span>All pages</span></a>@endif</nav>
@if($chat && \App\Services\Marketing\Screens\Screens::for($me))<div id="ap-mk" hidden><h2>Marketing</h2><nav class="ap-mk" aria-label="Marketing">@foreach(\App\Services\Marketing\Screens\Screens::menu($me) as $m)<a href="{{ $m['url'] }}">@include('ra.marketing.screens._ic', ['n' => $m['icon']])<span>{{ $m['label'] }}</span>@if($m['off'])<small>Off</small>@elseif($m['n'] ?? 0)<em>{{ $m['n'] }}</em>@endif</a>@endforeach</nav></div>@endif
@if($chat)<h2 id="ap-web" hidden>Website chats</h2><div class="rc-chats rc-web" role="group" aria-label="Website chats"></div>@endif
<h2 id="ap-chats" @if(!$chats) hidden @endif>Your chats</h2>
<div class="rc-chats rc-mine" role="group" aria-label="Your chats">@if(!$chat) @foreach($chats as $c)<button type="button" onclick="location.href='{{ route('ra.agent', ['chat' => $c['id']]) }}'"><time datetime="{{ $c['at'] }}"></time><span>{{ $c['title'] }}</span></button>@endforeach @endif</div>
<div class="ap-foot">
@if($chat)<div class="ap-use" id="ap-use" hidden></div>@endif
@if($me->ra_role === 'owner')<nav class="ap-who" aria-label="Repair Agent settings"><a href="{{ route('ra.agent.usage') }}" @if(!$chat) aria-current="page" @endif>@include('ra.agent._icon', ['n' => 'gear'])Who can use what</a></nav>@endif
</div></aside>
<main class="ap-main"><header class="ap-top"><button type="button" class="ap-menu" aria-controls="ap-side" onclick="document.body.classList.toggle('ap-open')">Menu</button><h1>{{ $chat ? 'New chat' : 'Who can use what' }}</h1>@include('ra.agent._views', ['ai' => true])
@if($chat)<button type="button" class="ap-round rc-new" aria-label="New chat">@include('ra.agent._icon', ['n' => 'slip'])</button>@else<a class="ap-round" href="{{ route('ra.agent') }}" aria-label="Back to the chat">@include('ra.agent._icon', ['n' => 'slip'])</a>@endif</header>
@if(\App\Services\Marketing\Screens\Screens::on((int) $me->ra_shop_id)) @include('ra.marketing.screens._box') @endif
@if($chat)<div class="ap-strip" id="ap-strip" hidden></div>
@include('ra.agent._chat', ['size' => 'full'])
@else
@include('ra.agent._usage')@include('ra.grow._gifts')
@endif
</main>
@if(!$chat)<script>document.querySelectorAll('.rc-chats time').forEach(t => { const d = new Date(t.dateTime), n = new Date(); t.textContent = d.toDateString() === n.toDateString() ? d.toLocaleTimeString('en-GB', {hour: 'numeric', minute: '2-digit'}) : n - d < 6 * 864e5 ? d.toLocaleDateString('en-GB', {weekday: 'short'}) : d.toLocaleDateString('en-GB', {day: 'numeric', month: 'short'}); });</script>@endif
@if(\App\Services\Till\RaTillCare::canLock($me))@include('ra.till-care._lock')@endif
</body></html>
