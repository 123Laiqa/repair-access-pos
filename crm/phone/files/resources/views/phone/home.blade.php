@php($P = \App\Services\PhoneScreens::class) @php($boss = $P::boss($u)) @php($today = $P::today($u)) @php($new = $P::fresh($u))
<div class="p-hello"><i>{{ now(config('crm.office_timezone'))->format('l j F') }}</i><h1>Hello, {{ $P::first($u) }}</h1></div>
@if($new)<a class="p-new" href="{{ route('work.show', $new) }}">@include('phone._icon', ['i' => 'bell', 'w' => 21])<span class="p-two"><b>New task from {{ $P::first($new->giver) }}</b><i class="p-split"><span>{{ $new->title }}</span><span>&nbsp;· by {{ $new->due_at->copy()->timezone(config('crm.office_timezone'))->isToday() ? $P::clock($new->due_at) : $P::when($new->due_at) }}</span></i></span>@include('phone._icon', ['i' => 'go', 'w' => 18, 'sw' => 2.2])</a>@endif
<div class="p-quick">@foreach($P::buttons($u) as $n => [$name, $url, $icon])<a href="{{ $url }}" @class(['main' => !$n])>@include('phone._icon', ['i' => $icon, 'w' => 25])<b>{{ $name }}</b></a>@endforeach</div>
@if($boss)
<div class="p-counts"><span><b>{{ $today->where('status', '!=', 'done')->count() }}</b>to do</span><span><b class="ok">{{ $today->where('status', 'done')->count() }}</b>done today</span><span><b class="bad">{{ $today->filter(fn ($t) => $P::late($t))->count() }}</b>late</span></div>
<div class="p-head"><h2>Needs you</h2></div>
<div class="p-card">@forelse($P::needs($u, $today) as $x)<a class="p-row" href="{{ route('work.show', $x['task']) }}"><span class="p-face" style="background:{{ $P::colour($x['task']->owner) }}">{{ mb_substr($P::first($x['task']->owner), 0, 1) }}</span><span class="p-two"><b>{{ $x['say'] }}</b><i>{{ $x['task']->title }}@if($x['task']->client_id) · {{ $x['task']->client->displayName() }}@endif</i></span>@include('phone._icon', ['i' => 'go', 'w' => 18, 'sw' => 2.2])</a>
@empty<p class="p-none">Nothing needs you right now.</p>@endforelse</div>
@else
@php($left = $today->where('status', '!=', 'done'))
<div class="p-head"><h2>Next up</h2><a href="{{ route('work.index') }}">All tasks</a></div>
<div class="p-card">@forelse($left->take(4) as $t)@include('phone._row', ['clock' => $t->due_at->copy()->timezone(config('crm.office_timezone'))->isToday()])@empty<p class="p-none">No tasks left for today.</p>@endforelse</div>
@endif
