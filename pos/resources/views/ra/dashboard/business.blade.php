@extends('ra.layout')
@section('title','Business figures')
@section('topbar','Shop overview')
@section('content')
@include('ra.dashboard._style')
@php
    $day = fn ($d) => \Carbon\Carbon::parse($d)->format('j M Y');
    $sh = fn ($v, $t) => $v === null ? 'Not enough yet' : ($t === 'num' ? rtrim(rtrim(number_format($v, 1), '0'), '.') : \App\Services\Reports\RaShopReports::show($v, $t));
@endphp
@include('ra.dashboard._tabs')
<div class="pagehead"><div><h1>Business figures</h1><p class="sub">{{ $day($from) }}{{ $from === $to ? '' : ' to '.$day($to) }}, next to {{ $day($a) }}{{ $a === $b ? '' : ' to '.$day($b) }}.</p></div></div>
@include('ra.dashboard._filter', ['route' => 'ra.dashboard.business'])
<div class="card"><div class="table-wrap"><table class="bf" style="min-width:0"><thead><tr><th scope="col">Figure</th><th scope="col" class="rp-num">Now</th><th scope="col" class="rp-num">Before</th><th scope="col">Change</th></tr></thead><tbody>
@foreach($now as $k => [$n, $v, $t, $how, $up])@php($w = $was[$k][1])@php($d = $v === null || $w === null ? null : $v <=> $w)
<tr><td><b>{{ $n }}</b>@if($how)<div class="tiny">{{ $how }}</div>@endif</td><td class="rp-num"><b>{{ $sh($v, $t) }}</b></td><td class="rp-num">{{ $sh($w, $t) }}</td><td>@if($d === null)<span class="tiny">No comparison</span>@elseif($d === 0)Same @else<span style="font-weight:700;color:{{ ($d > 0) === $up ? '#0b5f44' : '#94231f' }}">{{ $d > 0 ? '▲ Up' : '▼ Down' }}, {{ ($d > 0) === $up ? 'better' : 'worse' }}</span>@endif</td></tr>@endforeach
</tbody></table></div></div>
@endsection
