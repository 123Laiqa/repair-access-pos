@php($P = \App\Services\PhoneScreens::class) @php($boss = $P::boss($u)) @php($p = in_array(request('p'), ['late', 'check', 'next', 'done'], true) ? request('p') : 'today')
@php($today = $P::today($u))
@if($boss)
@php($late = $today->filter(fn ($t) => $P::late($t))) @php($check = $today->where('status', 'review')) @php($later = $P::later($u))
<div class="p-chips">@foreach(['today' => 'Today', 'late' => 'Late '.$late->count(), 'check' => 'To check '.$check->count(), 'next' => $later->isNotEmpty() ? 'Coming up' : null] as $k => $n)@if($n)<a href="{{ route('work.index', $k === 'today' ? [] : ['p' => $k]) }}" @class(['on' => $p === $k])>{{ $n }}</a>@endif @endforeach</div>
@forelse($P::people(['late' => $late, 'check' => $check, 'next' => $later][$p] ?? $today) as $x)
<details class="p-card" @if($loop->first || $p !== 'today') open @endif><summary><span class="p-face" style="background:{{ $P::colour($x['user']) }}">{{ $x['user'] ? mb_substr($P::first($x['user']), 0, 1) : '?' }}</span><span class="p-prog"><span><b>{{ $x['user'] ? $P::first($x['user']) : 'No one yet' }}</b>@if($x['note'] && $p === 'today')<em class="p-pill {{ $x['tone'] }}">{{ $x['note'] }}</em>@endif</span>
@if($p === 'today')<span><i class="p-line"><i style="width:{{ round($x['done'] / $x['all'] * 100) }}%"></i></i><small>{{ $x['done'] }} of {{ $x['all'] }} done</small></span>@endif</span></summary>
@foreach($x['open'] as $t)@php([$say, $tone] = $P::label($t, true))<a class="p-row slim" href="{{ route('work.show', $t) }}"><span class="p-two"><b>{{ $t->title }}</b><i>{{ $t->client_id ? $t->client->displayName().' · ' : '' }}by {{ $t->due_at->copy()->timezone(config('crm.office_timezone'))->isToday() ? $P::clock($t->due_at) : $P::when($t->due_at) }}</i></span><span class="p-pill {{ $tone }}">{{ $say }}</span></a>@endforeach</details>
@empty<div class="p-card"><p class="p-none">{{ ['late' => 'Nothing is late.', 'check' => 'Nothing to check.', 'next' => 'Nothing coming up.'][$p] ?? 'No tasks for today. Press Give task to add one.' }}</p></div>@endforelse
@else
<div class="p-chips">@foreach(['today' => 'Today', 'next' => 'Coming up', 'done' => 'Finished'] as $k => $n)<a href="{{ route('work.index', $k === 'today' ? [] : ['p' => $k]) }}" @class(['on' => $p === $k])>{{ $n }}</a>@endforeach</div>
@if($p === 'next' || $p === 'done')
@php($list = $p === 'next' ? $P::later($u) : $P::finished($u))
<div class="p-card">@forelse($list as $t)@include('phone._row')@empty<p class="p-none">{{ $p === 'next' ? 'Nothing coming up.' : 'Nothing finished in the last two weeks.' }}</p>@endforelse</div>
@else
@foreach(['To do' => $today->where('status', '!=', 'done'), 'Finished today' => $today->where('status', 'done')] as $name => $list)
<div class="p-head"><h2>{{ $name }}</h2><span>{{ $list->count() }}</span></div>
<div class="p-card">@forelse($list as $t)@include('phone._row', ['clock' => $t->status === 'done' || $t->due_at->copy()->timezone(config('crm.office_timezone'))->isToday()])@empty<p class="p-none">{{ $name === 'To do' ? 'No tasks left for today.' : 'Nothing yet.' }}</p>@endforelse</div>
@endforeach
@endif
@endif
