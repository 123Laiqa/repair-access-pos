@extends('ra.layout')
@section('title', 'Money in and out')
@section('topbar', 'Money in and out')
@section('content')
@php $m = fn ($p) => \App\Services\Phones\PhoneTrade::money((int) $p); $AC = \App\Services\Phones\Accounts::class; $dates = ['from' => $from, 'to' => $to]; $tables = ['By type of account' => ['Type', $kinds], 'Month by month' => ['Month', $months]]; @endphp
<div class="pagehead"><div><h1>Money in and out</h1><p class="sub">What you were paid and what you paid, by type of account.</p></div><div class="actions"><a class="btn soft" href="{{ route('ra.accounts.dashboard', $dates + ['format' => 'xlsx']) }}">Export</a><button class="btn soft" type="button" onclick="print()">Print</button></div></div>
@include('ra.phones._nav')
<style>.ad-sum{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(200px,100%),1fr));gap:14px;margin-bottom:18px}.ad-sum .card{margin:0;color:var(--ink)}.ad-sum b{display:block;font-size:24px;margin-top:4px}.ad-2{display:grid;grid-template-columns:1fr 1fr;gap:18px;align-items:start}.ad-2>.card{margin:0}@media(max-width:1000px){.ad-2{grid-template-columns:minmax(0,1fr)}}</style>
<form method="get" class="ph-row ph-hide" style="margin-bottom:16px"><div class="field"><label for="d-f">From</label><input id="d-f" type="date" name="from" value="{{ $from }}"></div><div class="field"><label for="d-t">To</label><input id="d-t" type="date" name="to" value="{{ $to }}"></div><button class="btn soft">Show</button></form>
<div class="ad-sum"><a class="card" href="{{ route('ra.accounts', ['show' => 'owe_us']) }}">They owe you<b>{{ $m($owed) }}</b></a><a class="card" href="{{ route('ra.accounts', ['show' => 'we_owe']) }}">You owe<b>{{ $m($owe) }}</b></a>
@foreach($banks as $b)<a class="card" href="{{ route('ra.accounts.show', $b->id) }}">{{ $b->name }}<b>{{ $m($b->balance) }}</b></a>@endforeach</div>
<div class="ad-2">@foreach($tables as $title => [$first, $rows])
<div class="card"><h2>{{ $title }}</h2><div class="table-wrap"><table class="ph-list" style="min-width:0"><thead><tr><th>{{ $first }}</th><th class="ph-num">Money in</th><th class="ph-num">Money out</th><th class="ph-num">Difference</th></tr></thead><tbody>
@forelse($rows as $k => [$n, $in, $out])<tr><td>@if($title === 'By type of account')<a href="{{ $k === 'sales' ? route('ra.accounts.sales') : route('ra.accounts', ['show' => $k] + $dates) }}">{{ $n }}</a>@else{{ $n }}@endif</td><td class="ph-num">{{ $m($in) }}</td><td class="ph-num">{{ $m($out) }}</td><td class="ph-num">{{ $m($in - $out) }}</td></tr>@empty<tr><td colspan="4">No money in these dates.</td></tr>@endforelse</tbody>
<tfoot><tr><td>Total</td><td class="ph-num">{{ $m(array_sum(array_column($rows, 1))) }}</td><td class="ph-num">{{ $m(array_sum(array_column($rows, 2))) }}</td><td class="ph-num">{{ $m(array_sum(array_column($rows, 1)) - array_sum(array_column($rows, 2))) }}</td></tr></tfoot></table></div></div>@endforeach</div>
@endsection
