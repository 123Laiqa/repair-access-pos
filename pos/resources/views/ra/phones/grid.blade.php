@extends('ra.layout')
@section('title', 'Phones and the price grid')
@section('topbar', 'Phones and the price grid')
@section('content')
<div class="pagehead"><div><h1>Phones and the price grid</h1><p class="sub">Phones in stock that sell at a price of their own, not the grid’s. Nothing here changes until you choose.</p></div>
<div class="actions"><a class="btn soft" href="{{ route('ra.phones.rates') }}">Phone prices</a>@if($grid) <a class="btn soft" href="{{ $grid }}">Price grid</a>@endif</div></div>
@include('ra.phones._nav')
@if($x['rows'])<div class="card"><h2>{{ $x['phones'] }} {{ $x['phones'] === 1 ? 'phone has its' : 'phones have their' }} own price</h2><p class="gp-sub">The old price is crossed out and the grid’s price is beside it. Tick the ones that should take the grid price, and leave the others as they are.</p><div id="gp-page"></div></div>
@php $rows = array_map(fn ($r) => array_diff_key($r, ['ids' => 1]), $x['rows']); @endphp
<script type="application/json" id="gp-data">{!! json_encode(['rows' => $rows], JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>
@else<div class="card"><h2>Every phone has the grid’s price</h2><p class="sub">When you change a price on the grid, phones with a price of their own show here.</p></div>@endif
@if($x['elsewhere'])<p class="tiny">{{ $x['elsewhere'] }} more at branches you don’t work at.</p>@endif
@if($x['off'])<div class="card"><h2>Not on the price grid</h2><p class="sub">The grid has no price for these, so a grid change never reaches them. Set their price on Phone prices.</p>
<div class="table-wrap"><table class="ph-list"><thead><tr><th>Phone</th><th class="ph-num">In stock</th><th>Why</th></tr></thead><tbody>@foreach($x['off'] as $o)<tr><td>{{ trim($o['name'].' '.$o['colour']) }}</td><td class="ph-num">{{ $o['n'] }}</td><td>{{ $o['why'] }}</td></tr>@endforeach</tbody></table></div></div>@endif
@include('ra.phones._grid')
@endsection
