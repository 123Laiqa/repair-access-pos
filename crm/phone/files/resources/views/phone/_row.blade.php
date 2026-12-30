<a class="p-row" href="{{ route('work.show', $t) }}"><span @class(['p-ring', 'done' => $t->status === 'done'])>@if($t->status === 'done')@include('phone._icon', ['i' => 'tick', 'w' => 16, 'sw' => 3])@endif</span>
<span class="p-two"><b>{{ $t->title }}</b><i>{{ $t->client_id ? $t->client->displayName() : 'No customer' }}</i></span>
@php([$say, $tone] = $P::label($t))
@if($t->status === 'done')<span class="p-pill ok">{{ $clock ?? false ? $P::clock($t->completed_at) : ucfirst($P::when($t->completed_at)) }}</span>
@elseif(in_array($tone, ['bad', 'warn'], true))<span class="p-pill {{ $tone }}">{{ $say }}</span>
@else<span class="p-pill blue">{{ $clock ?? false ? $P::clock($t->due_at) : ucfirst($P::when($t->due_at)) }}</span>@endif</a>
