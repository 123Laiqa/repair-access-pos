@extends('ra.layout')
@section('title', 'Check stock changes')
@section('topbar', 'Stock')
@section('content')
@php $gbp = fn ($p) => ($p < 0 ? '−' : '').'£'.number_format(abs($p) / 100, 2); $bad = $rows->where('after', '<', 0); @endphp
@include('ra.customer-tools._style')
<div class="pagehead"><div><h1>Check before saving</h1><p class="sub">{{ $branchName }}, {{ \App\Services\Stock\RaStockTools::REASONS[$reason] }}. Nothing is saved yet.</p></div></div>
@if($bad->isNotEmpty())<div class="notice error" role="alert">There isn’t enough stock to take away that many: {{ $bad->pluck('name')->unique()->implode(', ') }}.</div>@endif
<form class="card" method="POST" action="{{ route('ra.stock-tools.save') }}" onsubmit="setTimeout(()=>this.querySelectorAll('button').forEach(b=>b.disabled=true))">@csrf<input type="hidden" name="branch" value="{{ $branch }}"><input type="hidden" name="reason" value="{{ $reason }}"><input type="hidden" name="note" value="{{ $note }}">
@foreach($rows as $i => $r)<div class="ct-row"><div><b>{{ $r->name }}</b><span class="tiny">{{ $r->sku }}@if($r->serial), {{ $r->serial }}@endif</span>
@if($r->price !== null)<span class="tiny">Sale price {{ $gbp($r->was_price) }} → {{ $gbp($r->price) }}</span>@endif
@if($r->box || $r->row)<span class="tiny">{{ trim(($r->box ? 'Box '.$r->box : '').' '.($r->row ? 'Row '.$r->row : '')) }}</span>@endif</div>
<span class="ct-num" style="font-size:18px">{{ $r->now }} → {{ $r->after }}</span><span class="ct-num {{ $r->change < 0 ? 'ct-off' : '' }}">{{ $r->change > 0 ? '+' : '−' }}{{ abs($r->change) }}</span><span class="tiny ct-num">{{ $gbp($r->value) }} at cost</span>
@foreach(['product' => $r->id, 'change' => $r->change, 'serial' => $r->serial, 'price' => $r->price === null ? null : number_format($r->price / 100, 2, '.', ''), 'box' => $r->box, 'row' => $r->row, 'now' => $r->now] as $k => $v)@if($v !== null)<input type="hidden" name="lines[{{ $i }}][{{ $k }}]" value="{{ $v }}">@endif
@endforeach</div>@endforeach
<p><b>Change in stock value: {{ $gbp($rows->sum('value')) }}</b></p>@if($note)<p>Note: {{ $note }}</p>@endif
<div class="actions"><button class="btn" @disabled($bad->isNotEmpty())>Save changes</button><button class="btn light" name="do" value="back">Change the list</button></div></form>
@endsection
