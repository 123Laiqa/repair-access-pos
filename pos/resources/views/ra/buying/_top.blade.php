{{-- Cards and filters above the order list. $buying = [cards, values] --}}
@include('ra.buying._tabs')
@php($gbp = fn ($p) => '£'.number_format($p / 100, 2))
<nav class="es-c" aria-label="Orders at a glance">@foreach($buying['cards'] as $k => [$n, $c, $v])<a href="{{ route('ra.po.index', $k === 'draft' ? ['status' => 'draft'] : ['status' => 'submitted']) }}#order-history-heading"><span>{{ $n }}</span><b>{{ $c }}</b><small>{{ $gbp($v) }}</small></a>@endforeach</nav>
