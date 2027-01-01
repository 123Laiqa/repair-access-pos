@extends('ra.layout')
@section('title', ($ranking ?? false) ? 'Most profitable customers' : (($old ?? false) ? 'Activity Report' : 'Activity'))
@section('topbar', ($ranking ?? false) ? 'Most profitable customers' : (($old ?? false) ? 'Activity Report' : 'Activity'))
@section('content')
@php $T = \App\Services\Phones\PhoneTrade::class; $show = fn ($c) => is_int($c) ? $T::money($c) : $c; $num = $rows->isEmpty() ? [] : array_keys(array_filter($rows[0], fn ($c, $i) => is_int($c) || in_array($i, $sum), ARRAY_FILTER_USE_BOTH)); $many = 1000; @endphp
@if($old ?? false)@include('ra.phones._activity_old_head')@else
<div class="pagehead"><div><h1>{{ $chosen ? \App\Services\Phones\PhoneReports::FORMS[$form] : 'Activity' }}</h1>@if($chosen)<p class="sub">{{ \Carbon\Carbon::parse($from)->format('d M Y') }}{{ $to !== $from ? ' to '.\Carbon\Carbon::parse($to)->format('d M Y') : '' }}</p>@endif</div>@if($chosen)<div class="actions"><a class="btn soft" href="{{ request()->fullUrlWithQuery(['format' => 'xlsx']) }}">Export</a><button class="btn soft" type="button" onclick="print()">Print</button><a class="btn soft" href="{{ request()->fullUrlWithQuery(['format' => 'slip']) }}" target="_blank" rel="noopener">Print 80mm</a><a class="btn soft" href="{{ $whatsapp }}" target="_blank" rel="noopener noreferrer">Send by WhatsApp</a></div>@endif</div>
@endif
@include('ra.phones._nav')
@if($ranking ?? false)
@include('ra.phones._ranking')
@elseif($old ?? false)@include('ra.phones._activity_old_form')@else
<form method="get" class="card ph-hide">@if($chosen)<details><summary style="cursor:pointer;font-weight:700">Choose another report or dates</summary><div style="margin-top:14px">@endif
<div class="pw"><div class="field" style="--w:5"><label for="v-f">From</label><input id="v-f" type="date" name="from" value="{{ $from }}"></div><div class="field" style="--w:5"><label for="v-t">To</label><input id="v-t" type="date" name="to" value="{{ $to }}"></div></div>
<fieldset style="border:0;padding:0;margin:16px 0 0"><legend style="font-weight:700;padding:0;margin-bottom:6px">Report</legend>@foreach(\App\Services\Phones\PhoneReports::FORMS as $k => $n)<label class="ph-check" style="padding:9px 0;margin:0;border-top:1px solid var(--stroke);cursor:pointer;align-items:flex-start"><input type="radio" name="form" value="{{ $k }}" @checked($form === $k)><span>{{ $n }}<span class="tiny" style="display:block;font-weight:400">{{ \App\Services\Phones\PhoneReports::ABOUT[$k] }}</span></span></label>@endforeach</fieldset>
<button class="btn" style="margin-top:14px">Show activity</button>@if($chosen)</div></details>@endif</form>
@endif
@php $first = collect($sum)->first(fn ($i) => $rows->contains(fn ($x) => is_int($x[$i]))); $over = $form === 'days'; $kindOf = $charts[$over ? 'chart' : 'share_chart']; @endphp
@if($chosen && $first !== null && $rows->count() > 1 && $kindOf !== 'none' && in_array($form, ['days', 'types', 'customers', 'models'], true))<div class="card"><h2>{{ $heads[$first] }}</h2>@include('ra.phones._chart', ['kind' => $kindOf, 'title' => $heads[$first]] + ($over ? ['points' => $rows->map(fn ($x) => (string) $x[0])->all(), 'series' => [$heads[$first] => $rows->map(fn ($x) => (int) $x[$first])->all()]] : ['parts' => $rows->groupBy(fn ($x) => (string) $x[0])->map(fn ($g) => $g->sum(fn ($x) => (int) $x[$first]))->all()]))</div>@endif
@if(($old ?? false) && $chosen && !empty($cards))@include('ra.phones._activity_old_cards')@endif
@php $word = $totalWord ?? 'Total'; $foot = isset($totalWord) ? $rows->take($many) : $rows; /* "Page Total" adds up the lines on the page, and a column with a gap in it has no total */ @endphp
@if($chosen && empty($cards))<div class="card"><div class="table-wrap"><table class="ph-list"><thead><tr>@foreach($heads as $i => $h)<th @class(['ph-num' => in_array($i, $num)])>{{ $h }}</th>@endforeach</tr></thead><tbody>
@forelse($rows->take($many) as $r)<tr>@foreach($r as $i => $c)<td @class(['ph-num' => in_array($i, $num)])>{{ $show($c) }}</td>@endforeach</tr>
@empty<tr><td colspan="{{ count($heads) }}">Nothing in these dates.</td></tr>@endforelse</tbody>
@if($rows->isNotEmpty())<tfoot><tr>@foreach($heads as $i => $h)<td @class(['ph-num' => in_array($i, $num)])>@if(!$i){{ $word }} @elseif(in_array($i, $sum) && !(isset($totalWord) && $foot->contains(fn ($r) => $r[$i] === null))){{ $foot->contains(fn ($r) => is_int($r[$i])) ? $T::money((int) $foot->sum(fn ($r) => (int) $r[$i])) : $foot->sum(fn ($r) => (int) $r[$i]) }}@endif</td>@endforeach</tr></tfoot>@endif</table></div>
@if($rows->count() > $many)<p class="tiny">Showing the first {{ number_format($many) }} of {{ number_format($rows->count()) }}. Export has them all.</p>@endif
@if($note)<p class="tiny">{{ $note }}</p>@endif</div>@endif
@endsection
