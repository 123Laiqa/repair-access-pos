@extends('ra.layout')
@php $O = \App\Services\Phones\OldAccountPages::class; $old = $O::on(auth()->user()); $w = fn (string $ours) => $O::say(auth()->user(), $ours, 'profit'); @endphp
@section('title', $w('Profit and loss'))
@section('topbar', $w('Profit and loss'))
@section('content')
@php $m = fn ($p) => \App\Services\Phones\PhoneTrade::money((int) $p); @endphp
<div class="pagehead"><div><h1>{{ $w('Profit and loss') }}</h1><p class="sub">What you earned and what it cost, before VAT.</p></div><div class="actions"><a class="btn soft" href="{{ route('ra.accounts.profit', ['by' => $by, 'from' => $from, 'to' => $to, 'format' => 'xlsx']) }}">Export</a><button class="btn soft" type="button" onclick="print()">Print</button></div></div>
@include('ra.phones._nav')
@if($old)
@php $day = \Carbon\CarbonImmutable::now('Europe/London'); $month = $day->startOfMonth(); @endphp
<form method="get" class="ph-hide" style="margin-bottom:16px">
<fieldset class="ph-row" style="border:0;padding:0;min-width:0"><legend>Date range</legend>
<div class="field"><label for="profit-start">From</label><input type="date" name="from" id="profit-start" value="{{ $from }}" max="{{ $day->toDateString() }}"></div>
<div class="field" style="max-width:220px"><label for="p-t">Up to</label><input id="p-t" type="date" name="to" value="{{ $to }}" max="{{ now('Europe/London')->format('Y-m-d') }}"></div>
</fieldset>
<div class="ph-row">
@foreach(['This month' => [$month, $day], 'Last month' => [$month->subMonth(), $month->subDay()], 'Last 3 months' => [$month->subMonths(2), $day], 'Last 6 months' => [$month->subMonths(5), $day]] as $label => [$first, $last])
<a class="btn soft" href="{{ route('ra.accounts.profit', ['from' => $first->toDateString(), 'to' => $last->toDateString(), 'by' => $by]) }}">{{ $label }}</a>
@endforeach
</div>
<div class="ph-stack" role="radiogroup" aria-label="Show" style="margin:12px 0">@foreach($O::choices(auth()->user(), 'by', ['week' => 'Week by week', 'month' => 'Month by month', 'year' => 'Year by year']) as $k => $n)<label class="ph-check"><input type="radio" name="by" value="{{ $k }}" @checked($by === $k)> <span>{{ $n }} <span class="tiny">{{ $O::MORE['profit'][$k] }}</span></span></label>@endforeach</div>
<button class="btn soft">{{ $w('Show') }}</button></form>
@else
<form method="get" class="ph-row ph-hide" style="margin-bottom:16px"><div class="field"><label for="p-b">Show</label><select id="p-b" name="by">@foreach(['week' => 'Week by week', 'month' => 'Month by month', 'year' => 'Year by year'] as $k => $n)<option value="{{ $k }}" @selected($by === $k)>{{ $n }}</option>@endforeach</select></div><div class="field"><label for="p-t">Up to</label><input id="p-t" type="date" name="to" value="{{ $to }}" max="{{ now('Europe/London')->format('Y-m-d') }}"></div><button class="btn soft">Show</button></form>
@endif
<div class="card"><div class="table-wrap"><table class="ph-list"><thead><tr>@foreach($heads as $n => $h)<th @if($n) class="ph-num" @endif>{{ $h }}</th>@endforeach</tr></thead><tbody>
@foreach(array_reverse($rows) as $x)<tr>@foreach($x as $n => $v)<td @if($n) class="ph-num" @endif>{{ $n ? $m($v) : $v }}</td>@endforeach</tr>@endforeach</tbody>
<tfoot><tr><td>Total</td>@foreach(range(1, 6) as $n)<td class="ph-num">{{ $m(array_sum(array_column($rows, $n))) }}</td>@endforeach</tr></tfoot></table></div>
<p class="tiny">Shop costs come from the Expenses page and your usual monthly costs. It is a guide for running the shop, not a set of accounts. @if(\Illuminate\Support\Facades\Route::has('ra.reports.view') && \App\Services\Reports\RaShopReports::enabled((int) auth()->user()->ra_shop_id))<a href="{{ route('ra.reports.view', 'profit') }}">Every cost for any dates</a>@endif</p></div>
@endsection
