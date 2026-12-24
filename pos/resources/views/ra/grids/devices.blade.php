@extends('ra.layout')
@section('title', 'Device prices')
@section('topbar', 'Device buy and sell prices')
@section('content')
@include('ra.grids._style')
@php $sizeLabel = fn ($s) => $s >= 1024 && $s % 1024 === 0 ? ($s / 1024).'TB' : $s.'GB'; @endphp
<div class="pg">
<div class="pg-head"><div><h1>Device buy and sell prices</h1><p>Models down the left, memory size and condition across the top. <b>Sell</b>: the customer sells to you, so it is what you pay. <b>Buy</b>: the customer buys from you, so it is your price. Type a price and press Enter. Stock and IMEIs are added in Inventory, where these prices are already filled in.</p></div>
<div><a class="btn soft small" href="{{ route('ra.sell.index') }}">Sell To Us list</a> <a class="btn soft small" href="{{ route('ra.retail.index') }}">Retail devices list</a></div></div>

<nav class="pg-tabs" aria-label="Which prices">
@foreach(['both' => 'Buy and sell', 'buy' => 'Sell to us', 'sell' => 'Buy from us'] as $t => $label)
<a href="{{ request()->fullUrlWithQuery(['tab' => $t, 'page' => null]) }}" class="{{ $tab === $t ? 'on' : '' }}" @if($tab === $t) aria-current="page" @endif>{{ $label }}</a>
@endforeach
</nav>

<form method="GET" class="pg-bar" action="{{ route('ra.grid.devices') }}">
<input type="hidden" name="tab" value="{{ $tab }}">
@include('ra.grids._filter')
<label>Memory sizes (GB)<input name="sizes" value="{{ implode(',', $sizes) }}" placeholder="64,128,256" style="width:150px"></label>
<button>Show</button>
</form>
@if(!$hasConditions && $tab !== 'sell')<p class="pg-note">Sell prices need your trade-in conditions. Add them in <a href="{{ route('ra.sell.index') }}">Sell To Us</a> → Conditions, then come back.</p>@endif

@if($brands->isEmpty())
<p class="pg-note">No brands yet. Add devices in Catalogue Management to fill the grid.</p>
@elseif(empty($models->items()))
<p class="pg-note">No models for this choice.</p>
@else
<div class="pg-wrap"><table>
<thead>
<tr><th rowspan="2">Model</th>@foreach($sizes as $s)<th colspan="{{ count($conds) }}">{{ $sizeLabel($s) }}</th>@endforeach</tr>
<tr class="pg-sub">@foreach($sizes as $s)@foreach($conds as $c)<th>{{ $c['name'] }}@if($tab === 'both')<br><span class="pg-k">Sell · Buy</span>@endif</th>@endforeach @endforeach</tr>
</thead>
<tbody>
@foreach($models->items() as $m)
<tr><th>{{ $m->model }}</th>
@foreach($sizes as $s)
@foreach($conds as $c)
@php
  $cid = (int) $c['id'];
  $canBuy = $cid > 0 && isset($applies[$m->id][$cid]);
  $b = $buy[$m->id][$s][$cid] ?? null; $bv = $b === null ? '' : number_format($b / 100, 2, '.', '');
  $v = $sell[$m->id][$s][mb_strtolower($cid > 0 ? $c['name'] : '')] ?? null; $sv = $v === null ? '' : number_format($v / 100, 2, '.', '');
  $p = 'data-p-device-id='.$m->id.' data-p-storage-gb='.$s.' data-p-condition-id='.$cid;
  $lbl = $m->model.' '.$sizeLabel($s).' '.$c['name'];
@endphp
<td>
@if($tab === 'both')
<div class="pg-pair">
@if($canBuy)<input class="pg-cell buy" inputmode="decimal" placeholder="sell" aria-label="Sell price {{ $lbl }}" value="{{ $bv }}" data-was="{{ $bv }}" {!! $p !!} data-p-kind="buy">@else<span class="pg-cell" style="color:#d1d5db" title="This condition doesn't apply to this model">—</span>@endif
<input class="pg-cell" inputmode="decimal" placeholder="buy" aria-label="Buy price {{ $lbl }}" value="{{ $sv }}" data-was="{{ $sv }}" {!! $p !!} data-p-kind="sell">
</div>
@elseif($tab === 'buy')
@if($canBuy)<input class="pg-cell buy" inputmode="decimal" placeholder="—" aria-label="Sell price {{ $lbl }}" value="{{ $bv }}" data-was="{{ $bv }}" {!! $p !!} data-p-kind="buy">@else<span class="pg-cell" style="color:#d1d5db" title="This condition doesn't apply to this model">—</span>@endif
@else
<input class="pg-cell" inputmode="decimal" placeholder="—" aria-label="Buy price {{ $lbl }}" value="{{ $sv }}" data-was="{{ $sv }}" {!! $p !!} data-p-kind="sell">
@endif
</td>
@endforeach
@endforeach
</tr>
@endforeach
</tbody></table></div>
@include('ra.grids._columns', ['gridKey' => 'devices-'.$tab])
<div style="margin-top:10px">{{ $models->links() }}</div>
<p class="pg-note">A Buy price you type for a new size or condition creates that device in your retail list (IMEI-tracked, no stock yet). If you already sell it in several colours, the price changes for all of them.</p>
@endif
</div>
@include('ra.grids._script', ['cellUrl' => route('ra.grid.devices.cell')])
@endsection
