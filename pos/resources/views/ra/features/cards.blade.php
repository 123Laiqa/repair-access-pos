@extends('ra.layout')
@section('title', 'Plugins')
@section('topbar', 'Plugins')
@section('content')
@include('ra.features._plugins_style')
<style>
.pl-grid{grid-template-columns:repeat(auto-fill,minmax(min(300px,100%),1fr))}
.pl-card ul{margin:0;padding-left:18px;display:grid;gap:5px;font-size:13.5px;line-height:1.45;color:#33475b}
.pl-price{align-self:flex-start;font-size:13px;font-weight:800;border-radius:8px;padding:4px 10px;background:#fff3df;color:#7a4a05}.pl-price.free{background:#e2f5ea;color:#13623f}.pl-price.none{background:#eef2f6;color:#4c5e6b}
.pl-price small{font-weight:600}.pl-state{font-size:12.5px;font-weight:700;color:#13623f}
.pl-opts{display:grid;gap:8px;margin:0;padding:0;list-style:none}.pl-opt{display:flex;gap:10px;align-items:center;justify-content:space-between;border-top:1px solid #e6ecf2;padding-top:8px;font-size:13.5px}.pl-opt b{display:block}
.pl-ask{border:1px solid #f0cf93;background:#fffaf0;border-radius:14px;padding:14px;margin:12px 0}.pl-ask h2{margin:0 0 6px;font-size:16px}.pl-ask-row{display:flex;gap:10px;flex-wrap:wrap;align-items:center;justify-content:space-between;border-top:1px solid #f0e2c6;padding:10px 0}
.pl-ask-row:last-child{padding-bottom:0}.pl-ask-row form{display:flex;gap:8px;margin:0}.pl-card .btn{min-height:40px}.pl-card input[name=note]{width:100%;margin:8px 0;font-size:16px}
</style>
<h1>Plugins</h1>
<p class="sub">@if($mayBuy)Switch things on, connect your apps and choose a plan.@else See what your shop can use. Press Ask on anything you’d like and the shop owner will answer.@endif “Free” means no extra charge on top of your POS plan.@if($isOwner && \App\Services\RaShopLayouts::canChoose(auth()->user())) <a href="{{ route('ra.layouts') }}">Change POS layout</a>@endif</p>
@if($free)<p class="sub"><b>Everything is free for now:</b> the prices below start later, and nothing is charged today.</p>@endif
@if(request('bought'))<div class="notice" role="status">Thank you. It shows as on here once the payment is confirmed.</div>@endif
@if($errors->any())<div class="notice error" role="alert">{{ $errors->first() }}</div>@endif
@if($isOwner && $waiting->isNotEmpty())
<section class="pl-ask" id="pl-requests"><h2>Your staff asked for {{ $waiting->count() === 1 ? 'this' : 'these' }}</h2>
@foreach($waiting as $w)
<div class="pl-ask-row" data-request="{{ $w->id }}"><div><b>{{ $w->name }}</b> · {{ $prices[$w->id] ?? 'No longer offered' }}<br><span class="muted">{{ $w->who ?? 'Someone who left' }}@if($w->note): “{{ $w->note }}”@endif</span></div>
<form method="POST" action="{{ route('ra.plugins.answer', $w->id) }}">@csrf<input type="hidden" name="price" value="{{ $prices[$w->id] ?? $w->price }}">
@if($prices[$w->id] ?? null)<button class="btn small" name="yes" value="1" type="submit">{{ $w->kind === 'app' ? 'Yes, connect it' : ($w->kind === 'product' ? 'Yes, buy it' : 'Yes') }}<span class="sr-only"> to {{ $w->name }}</span></button>@endif
<button class="btn light small" name="yes" value="0" type="submit">No<span class="sr-only"> to {{ $w->name }}</span></button></form></div>
@endforeach
</section>
@endif
<div class="pl-top">
<label for="pl-q" class="sr-only">Search plugins, plans and settings</label>
<input id="pl-q" type="search" placeholder="Search, e.g. gift cards, marketing plan, AI plan" autocomplete="off">
<div class="pl-tabs" role="group" aria-label="Show">
@foreach(['all' => 'All', 'free' => 'Free', 'paid' => 'Paid', 'plans' => 'Marketing and AI plans', 'on' => 'On', 'off' => 'Off', 'apps' => 'Connect apps'] + ($pages ? ['pages' => 'Pages and settings'] : []) as $k => $l)
<button type="button" data-pl-tab="{{ $k }}" aria-pressed="{{ $k === 'all' ? 'true' : 'false' }}">{{ $l }}</button>
@endforeach
</div></div>
<div id="pl-groups">
@include('ra.connector._plugin')
@foreach($cards as $group => $items)
<section class="pl-group" data-pl-group><h2>{{ $group }}</h2><div class="pl-grid">
@foreach($items as $c)
@php
$tabs = implode(' ', array_filter([$c['price'] === 'Free' ? 'free' : ($c['paid'] ? 'paid' : ''), $c['kind'] === 'plan' ? 'plans' : '', $c['kind'] === 'app' ? 'apps' : $c['status']]));
$on = $c['kind'] === 'feature' ? $c['preferred'] : $c['status'] === 'on';
$can = match ($c['kind']) { 'feature' => $c['entitled'], 'app' => $c['url'] !== null, 'plan' => false, default => $c['can'] };
$ask = $asked->get($c['kind'].'|'.$c['item']);
@endphp
<article class="pl-card" id="pl-{{ $c['kind'] === 'feature' ? $c['item'] : $c['kind'].'-'.\Illuminate\Support\Str::slug($c['item']) }}" data-pl="{{ $c['kind'] === 'feature' ? 'feature' : ($c['kind'] === 'app' ? 'app' : 'paid') }}" data-tabs="{{ $tabs }}" data-name="{{ mb_strtolower(($group === 'AI plans' ? 'AI plans ' : '').$c['name'].' '.($c['words'] ?? '')) }}" data-text="{{ mb_strtolower($group.' '.$c['name'].' '.implode(' ', $c['points']).' '.($c['rest'] ?? '').' '.($c['words'] ?? '').($c['kind'] === 'app' ? ' connect app' : '').' '.$c['price']) }}">
<div class="pl-head"><span class="pl-icon" aria-hidden="true">{{ mb_strtoupper(mb_substr($c['name'], 0, 1)) }}</span><h3>{{ $c['name'] }}</h3>
@if($c['kind'] === 'feature' && $c['entitled'] && $isOwner)
<form method="POST" action="{{ route('ra.features.preference', $c['item']) }}">@csrf<input type="hidden" name="enabled" value="{{ $on ? '0' : '1' }}">
<button class="pl-switch" type="submit" role="switch" aria-checked="{{ $on ? 'true' : 'false' }}" aria-label="{{ $c['name'] }}"><span></span></button></form>
@endif
</div>
<span class="pl-price {{ $c['price'] === 'Free' ? 'free' : ($c['paid'] && preg_match('/£|inside/', $c['price']) ? '' : 'none') }}">{{ $c['price'] }}</span>
<ul>@foreach($c['points'] as $p)<li>{{ $p }}</li>@endforeach</ul>
@if($c['note'] ?? null)<p class="pl-note">{{ $c['note'] }}</p>@endif
@if(($c['rest'] ?? '') || ($c['connection'] ?? null))<div class="pl-foot" style="margin-top:0"><details><summary>More<span class="sr-only"> about {{ $c['name'] }}</span></summary>@if($c['rest'] ?? '')<p>{{ $c['rest'] }}</p>@endif @if($c['connection'] ?? null)<p>{{ $c['connection']['label'] }}.</p>@endif</details></div>@endif
@if($c['kind'] === 'plan')
<ul class="pl-opts" style="margin-top:auto;padding:0">
@foreach($c['options'] as $o)
<li class="pl-opt" data-plan="{{ $o['id'] }}"><span>@if(count($c['options']) > 1)<b>{{ $o['label'] }}</b>{{ $o['price'] }}@endif</span>
@if($o['state'] !== 'off')<span class="pl-state">{{ $o['state'] === 'on' ? '✓ Your plan' : '✓ Chosen' }}</span>
@elseif(!$o['can'])
@elseif($mayBuy)<form method="POST" action="{{ route('ra.plugins.get') }}">@csrf<input type="hidden" name="kind" value="plan"><input type="hidden" name="item" value="{{ $o['id'] }}"><button class="btn small" type="submit">Choose<span class="sr-only"> {{ $c['name'] }} {{ $o['label'] }}</span></button></form>
@elseif($asked->has('plan|'.$o['id']))<span class="pl-state">Asked</span>
@else<form method="POST" action="{{ route('ra.plugins.ask') }}">@csrf<input type="hidden" name="kind" value="plan"><input type="hidden" name="item" value="{{ $o['id'] }}"><button class="btn light small" type="submit">Ask<span class="sr-only"> for {{ $c['name'] }} {{ $o['label'] }}</span></button></form>@endif
</li>
@endforeach
</ul>
@if($mayBuy)<p class="muted" style="font-size:12.5px">Choosing doesn’t charge you. We contact you first.</p>@endif
@else
<div class="pl-foot">
@if($on && !($isOwner && $c['kind'] === 'feature'))<span class="pl-state">✓ On</span>@endif
@if($isOwner && ($c['settings'] ?? null))<a class="btn light small" href="{{ $c['settings'] }}">{{ $c['connection'] && !$c['connection']['connected'] ? 'Connect' : 'Set up' }}<span class="sr-only"> {{ $c['name'] }}</span></a>@endif
@if($isOwner && $c['kind'] === 'service')<a class="btn light small" href="{{ route('ra.services') }}">Limits<span class="sr-only"> for {{ $c['name'] }}</span></a>@endif
@if(!$on && $can)
@if($isOwner && $c['kind'] === 'app')<a class="btn small" href="{{ $c['url'] }}">Connect<span class="sr-only"> {{ $c['name'] }}</span></a>
@elseif($mayBuy && $c['kind'] !== 'app' && !($isOwner && $c['kind'] === 'feature'))
<form method="POST" action="{{ route('ra.plugins.get') }}">@csrf<input type="hidden" name="kind" value="{{ $c['kind'] }}"><input type="hidden" name="item" value="{{ $c['item'] }}"><button class="btn small" type="submit">{{ $c['kind'] === 'product' ? 'Buy' : 'Switch on' }}<span class="sr-only"> {{ $c['name'] }}</span></button></form>
@elseif(!$isOwner && $ask)<span class="pl-state">Asked by {{ (int) $ask->requested_by === (int) auth()->id() ? 'you' : ($ask->who ?? 'someone') }}</span>
@elseif(!$isOwner)<details><summary>Ask for this<span class="sr-only">: {{ $c['name'] }}</span></summary><form method="POST" action="{{ route('ra.plugins.ask') }}">@csrf<input type="hidden" name="kind" value="{{ $c['kind'] }}"><input type="hidden" name="item" value="{{ $c['item'] }}">
<input name="note" maxlength="200" placeholder="Why it would help (optional)" aria-label="Why {{ $c['name'] }} would help"><button class="btn small" type="submit">Send to the owner</button></form></details>@endif
@endif
</div>
@endif
</article>
@endforeach
</div></section>
@endforeach
@foreach(collect($pages)->groupBy('group') as $group => $items)
<section class="pl-group" data-pl-group data-pl-pages><h2>{{ $group }}</h2><div class="pl-grid">
@foreach($items as $l)<a class="pl-card" href="{{ $l['href'] }}" data-pl="page" data-tabs="pages" data-name="{{ mb_strtolower($l['text']) }}" data-text="{{ mb_strtolower('settings '.$group.' '.$l['text']) }}"><span class="pl-icon" aria-hidden="true">{{ mb_strtoupper(mb_substr($l['text'], 0, 1)) }}</span>{{ $l['text'] }}</a>@endforeach
</div></section>
@endforeach
</div>
<p id="pl-none" class="muted" role="status" hidden>Nothing matches that. Try another word.</p>
@if($isOwner)
<section class="pl-setup" style="margin-top:26px"><b>Managers</b>
<form method="POST" action="{{ route('ra.plugins.managers') }}" class="pl-row">@csrf<input type="hidden" name="on" value="{{ $managersBuy ? 0 : 1 }}">
<span style="flex:1 1 220px">{{ $managersBuy ? 'Your managers can switch plugins on and buy them without asking.' : 'Your managers ask you before anything is switched on or bought.' }} Only you can switch things off or connect an outside account.</span>
<button class="btn light small" type="submit">{{ $managersBuy ? 'Make managers ask me' : 'Let managers buy' }}</button></form></section>
@include('ra.features._plugins_setup')
@endif
@include('ra.features._plugins_script')
@endsection
