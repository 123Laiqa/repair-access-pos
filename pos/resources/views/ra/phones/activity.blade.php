@extends('ra.layout')
@section('title', 'Activity')
@section('topbar', 'Activity')
@section('content')
@php $T = \App\Services\Phones\PhoneTrade::class; $show = fn ($c) => is_int($c) ? $T::money($c) : $c; $num = $rows->isEmpty() ? [] : array_keys(array_filter($rows[0], fn ($c, $i) => is_int($c) || in_array($i, $sum), ARRAY_FILTER_USE_BOTH)); $many = 1000; @endphp
<div class="pagehead"><div><h1>{{ \App\Services\Phones\PhoneReports::FORMS[$form] }}</h1><p class="sub">{{ \Carbon\Carbon::parse($from)->format('d M Y') }}{{ $to !== $from ? ' to '.\Carbon\Carbon::parse($to)->format('d M Y') : '' }}</p></div><div class="actions"><a class="btn soft" href="{{ request()->fullUrlWithQuery(['format' => 'xlsx']) }}">Export</a><button class="btn soft" type="button" onclick="print()">Print</button></div></div>
@include('ra.phones._nav')
<div class="card"><form method="get" class="ph-row ph-hide" style="margin-bottom:12px"><div class="field"><label for="v-r">Report</label><select id="v-r" name="form" onchange="this.form.submit()">@foreach(\App\Services\Phones\PhoneReports::FORMS as $k => $n)<option value="{{ $k }}" @selected($form === $k)>{{ $n }}</option>@endforeach</select></div><div class="field"><label for="v-f">From</label><input id="v-f" type="date" name="from" value="{{ $from }}"></div><div class="field"><label for="v-t">To</label><input id="v-t" type="date" name="to" value="{{ $to }}"></div><button class="btn soft">Show</button></form>
<div class="table-wrap"><table class="ph-list"><thead><tr>@foreach($heads as $i => $h)<th @class(['ph-num' => in_array($i, $num)])>{{ $h }}</th>@endforeach</tr></thead><tbody>
@forelse($rows->take($many) as $r)<tr>@foreach($r as $i => $c)<td @class(['ph-num' => in_array($i, $num)])>{{ $show($c) }}</td>@endforeach</tr>
@empty<tr><td colspan="{{ count($heads) }}">Nothing in these dates.</td></tr>@endforelse</tbody>
@if($rows->isNotEmpty())<tfoot><tr>@foreach($heads as $i => $h)<td @class(['ph-num' => in_array($i, $num)])>@if(!$i)Total @elseif(in_array($i, $sum)){{ $rows->contains(fn ($r) => is_int($r[$i])) ? $T::money((int) $rows->sum(fn ($r) => (int) $r[$i])) : $rows->sum(fn ($r) => (int) $r[$i]) }}@endif</td>@endforeach</tr></tfoot>@endif</table></div>
@if($rows->count() > $many)<p class="tiny">Showing the first {{ number_format($many) }} of {{ number_format($rows->count()) }}. Export has them all.</p>@endif
@if($note)<p class="tiny">{{ $note }}</p>@endif</div>
@endsection
