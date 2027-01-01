@extends('ra.layout')
@php $O = \App\Services\Phones\OldAccountPages::class; $old = $O::on(auth()->user()); $w = fn (string $ours) => $O::say(auth()->user(), $ours, 'dashboard'); @endphp
@section('title', $w('Money in and out'))
@section('topbar', $w('Money in and out'))
@section('content')
@php $m = fn ($p) => \App\Services\Phones\PhoneTrade::money((int) $p); $AC = \App\Services\Phones\Accounts::class; $dates = ['from' => $from, 'to' => $to]; $tables = ['By type of account' => [$w('Type'), $kinds], 'Month by month' => [$w('Month'), $months]]; @endphp
<div class="pagehead"><div><h1>{{ $w('Money in and out') }}</h1><p class="sub">What you were paid and what you paid, by type of account.</p></div><div class="actions">@if($old)<a class="btn soft" href="{{ route('ra.accounts.monthly') }}">{{ $O::MORE['dashboard']['monthly'] }}</a>@endif<a class="btn soft" href="{{ route('ra.accounts.dashboard', $dates + ['format' => 'xlsx']) }}">Export</a><button class="btn soft" type="button" onclick="print()">Print</button></div></div>
@include('ra.phones._nav')
<style>.ad-sum{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(200px,100%),1fr));gap:14px;margin-bottom:18px}.ad-sum .card{margin:0;color:var(--ink)}.ad-sum b{display:block;font-size:24px;margin-top:4px}.ad-2{display:grid;grid-template-columns:1fr 1fr;gap:18px;align-items:start}.ad-2>.card{margin:0}@media(max-width:1000px){.ad-2{grid-template-columns:minmax(0,1fr)}}</style>
@if($old){{-- A shop that is matched to its old POS. What is owed and what is in the bank are balances of today, so they stand above the dates: "everything below" is then what happened in the period. --}}
<div class="ad-sum"><a class="card" href="{{ route('ra.accounts', ['show' => 'owe_us']) }}">They owe you<b>{{ $m($owed) }}</b></a><a class="card" href="{{ route('ra.accounts', ['show' => 'we_owe']) }}">You owe<b>{{ $m($owe) }}</b></a>
@foreach($banks as $b)<a class="card" href="{{ route('ra.accounts.show', $b->id) }}">{{ $b->name }}<b>{{ $m($b->balance) }}</b></a>@endforeach</div>
@php $day = \Carbon\CarbonImmutable::now('Europe/London'); $f = 'Y-m-d'; $M = $O::MORE['dashboard'];
$sets = [$M['this'] => [$day->startOfMonth(), $day], $M['last'] => [$day->startOfMonth()->subMonth(), $day->startOfMonth()->subDay()], $M['three'] => [$day->startOfMonth()->subMonths(2), $day], $M['six'] => [$day->startOfMonth()->subMonths(5), $day], $M['year'] => [$day->startOfYear(), $day]]; @endphp
<form method="get" class="ph-row ph-hide" style="margin-bottom:10px" role="group" aria-labelledby="d-p"><b id="d-p" style="align-self:end;padding-bottom:12px">{{ $M['period'] }}</b><div class="field"><label for="d-f">From</label><input id="d-f" type="date" name="from" value="{{ $from }}"></div><div class="field"><label for="d-t">To</label><input id="d-t" type="date" name="to" value="{{ $to }}"></div><button class="btn soft">{{ $w('Show') }}</button></form>
<p class="tiny" style="margin:0 0 10px">{{ $M['text'] }}</p>
<div class="ph-row ph-hide" style="margin-bottom:16px">@foreach($sets as $t => [$a, $z])<a class="btn soft" href="{{ route('ra.accounts.dashboard', ['from' => $a->format($f), 'to' => $z->format($f)]) }}">{{ $t }}</a>@endforeach</div>
<div class="ad-sum">
@foreach(['sales' => 'Sales less refunds', 'income' => 'Other income', 'supplier' => 'Supplier payments', 'expense' => 'Expenses paid', 'capital' => 'Net capital flow'] as $key => $label)
@php $in = $kinds[$key][1] ?? 0; $out = $kinds[$key][2] ?? 0; @endphp
<div class="card">{{ $label }}<b>{{ $m(in_array($key, ['supplier','expense']) ? $out : $in - $out) }}</b></div>
@endforeach
</div>
<p class="tiny">Cash movements for the selected period. Stock purchases on credit appear when paid.</p>
@else
<form method="get" class="ph-row ph-hide" style="margin-bottom:16px"><div class="field"><label for="d-f">From</label><input id="d-f" type="date" name="from" value="{{ $from }}"></div><div class="field"><label for="d-t">To</label><input id="d-t" type="date" name="to" value="{{ $to }}"></div><button class="btn soft">Show</button></form>
<div class="ad-sum"><a class="card" href="{{ route('ra.accounts', ['show' => 'owe_us']) }}">They owe you<b>{{ $m($owed) }}</b></a><a class="card" href="{{ route('ra.accounts', ['show' => 'we_owe']) }}">You owe<b>{{ $m($owe) }}</b></a>
@foreach($banks as $b)<a class="card" href="{{ route('ra.accounts.show', $b->id) }}">{{ $b->name }}<b>{{ $m($b->balance) }}</b></a>@endforeach</div>
@endif
@if($charts['chart'] !== 'none')<div class="card"><h2>Money each month</h2>@include('ra.phones._chart', ['kind' => $charts['chart'], 'title' => 'Money in and out each month', 'points' => array_column($months, 0), 'series' => ['Money in' => array_column($months, 1), 'Money out' => array_column($months, 2)]])</div>@endif
@if($charts['share_chart'] !== 'none')<div class="ad-2" style="margin-bottom:18px">@foreach(['Money in by type' => 1, 'Money out by type' => 2] as $t => $i)@if(array_sum(array_column($kinds, $i)))<div class="card"><h2>{{ $t }}</h2>@include('ra.phones._chart', ['kind' => $charts['share_chart'], 'title' => $t, 'parts' => array_column($kinds, $i, 0)])</div>@endif @endforeach</div>@endif
<div class="ad-2">@foreach($tables as $title => [$first, $rows])
<div class="card"><h2>{{ $title }}</h2>@if($old && $title === 'Month by month' && auth()->user()->ra_role === 'owner')<p class="ph-hide" style="margin:-6px 0 12px"><a href="{{ route('ra.accounts.profit') }}">{{ $O::MORE['dashboard']['profit'] }}</a></p>@endif<div class="table-wrap"><table class="ph-list" style="min-width:0"><thead><tr><th>{{ $first }}</th><th class="ph-num">Money in</th><th class="ph-num">Money out</th><th class="ph-num">Difference</th></tr></thead><tbody>
@forelse($rows as $k => [$n, $in, $out])<tr><td>@if($title === 'By type of account')<a href="{{ $k === 'sales' ? route('ra.accounts.sales') : route('ra.accounts', ['show' => $k] + $dates) }}">{{ $n }}</a>@else{{ $n }}@endif</td><td class="ph-num">{{ $m($in) }}</td><td class="ph-num">{{ $m($out) }}</td><td class="ph-num">{{ $m($in - $out) }}</td></tr>@empty<tr><td colspan="4">No money in these dates.</td></tr>@endforelse</tbody>
<tfoot><tr><td>{{ $w('Total') }}</td><td class="ph-num">{{ $m(array_sum(array_column($rows, 1))) }}</td><td class="ph-num">{{ $m(array_sum(array_column($rows, 2))) }}</td><td class="ph-num">{{ $m(array_sum(array_column($rows, 1)) - array_sum(array_column($rows, 2))) }}</td></tr></tfoot></table></div></div>@endforeach</div>
@if($old && auth()->user()->ra_role === 'owner')
<div class="card"><h2>Account movements</h2>
<p>Statement entries across the shop for these dates. Net movement is debit less credit.</p>
<div class="table-wrap"><table class="ph-list">
<thead><tr><th>Account type</th><th class="ph-num">Debit</th><th class="ph-num">Credit</th><th class="ph-num">Net movement</th></tr></thead>
<tbody>
@forelse($movement as $group => [$debit, $credit])
<tr><td>{{ $group }}</td><td class="ph-num">{{ $m($debit) }}</td><td class="ph-num">{{ $m($credit) }}</td><td class="ph-num">{{ $m($debit - $credit) }}</td></tr>
@empty
<tr><td colspan="4">No account movements in this period.</td></tr>
@endforelse
</tbody></table></div></div>
@endif
@endsection
