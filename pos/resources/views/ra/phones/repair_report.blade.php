@extends('ra.layout')
@php $names = ['handed' => ['Handed over', 'What went back to customers, sorted by customer.'], 'days' => ['Day by day', 'Repairs and charges for each day.'], 'customers' => ['Customers', 'How many repairs each customer brought in.'], 'people' => ['Technicians', 'How many repairs each person did, and how they ended.']]; [$title, $sub] = $names[$kind];
// A shop that is matched to its old POS sees the old words on the three reports its old POS has too (OldRepairPages). "Technicians" is ours only and stays as it is.
$R = \App\Services\Phones\OldRepairPages::class; $old = $R::on(auth()->user()) && $kind !== 'people'; $w = fn (string $ours) => $old ? $R::say(auth()->user(), $ours, 'report') : $ours; $m = fn (string $k) => $R::more(auth()->user(), 'report', $k);
if ($old) $title = \App\Services\Phones\OldWords::title(auth()->user(), 'repairs-'.$kind, $R::say(auth()->user(), $title, 'report-title'));
$money = fn ($p) => \App\Services\Phones\PhoneTrade::money((int) $p); @endphp
@section('title', $title)
@section('topbar', $R::say(auth()->user(), 'Shop repairs', 'group'))
@section('content')
<div class="pagehead"><div><h1>{{ $title }}</h1><p class="sub">{{ $sub }}</p></div></div>
@include('ra.phones._nav')
@if($old){{-- The old order: the dates as one "Date Range", what to count by, the button, then the print button. --}}
<form method="get" class="card ph-row" style="align-items:flex-start"><div class="field"><label for="r-f">{{ $w('From') }}</label><div style="display:flex;gap:8px;flex-wrap:wrap"><input id="r-f" type="date" name="from" value="{{ $from }}" aria-label="From" style="width:auto"><input id="r-t" type="date" name="to" value="{{ $to }}" aria-label="To" style="width:auto"></div><p class="tiny" style="margin:6px 0 0">{{ $m('date') }}</p></div>
@if($kind === 'customers')<div class="field"><label for="r-o">{{ $w($choices['of'][0]) }}</label><select id="r-o" name="of">@foreach($R::choices(auth()->user(), 'count', $choices['of'][1]) as $k => $n)<option value="{{ $k }}" @selected($choices['of'][2] === $k)>{{ $n }}</option>@endforeach</select><p class="tiny" style="margin:6px 0 0">{{ $m('count') }}</p></div>@endif
<div class="ph-row" style="padding-top:25px"><button class="btn">{{ $w('Show') }}</button>@if($kind !== 'customers')<button class="btn soft ph-hide" type="button" onclick="print()">{{ $m('print') }}</button>@endif</div></form>
@php if ($kind === 'customers') { $keep = ($keep ?? []) + ['of' => $choices['of'][2]]; $choices = []; } @endphp
@else<form method="get" class="card ph-row"><div class="field"><label for="r-f">From</label><input id="r-f" type="date" name="from" value="{{ $from }}"></div><div class="field"><label for="r-t">To</label><input id="r-t" type="date" name="to" value="{{ $to }}"></div>@if(in_array($kind, ['customers', 'people'], true))<input type="hidden" name="of" value="{{ $choices['of'][2] }}">@endif<button class="btn">Show</button></form>@endif
@if($by->count() > 1)<div class="card"><h2 style="margin-top:0">Each customer</h2><div class="table-wrap"><table class="ph-list" style="min-width:0"><thead><tr><th>Customer</th><th class="ph-num">Devices</th><th class="ph-num">Charges</th></tr></thead><tbody>@foreach($by as $n => $x)<tr><td>{{ $n ?: 'No name' }}</td><td class="ph-num">{{ $x[0] }}</td><td class="ph-num">{{ $money($x[1]) }}</td></tr>@endforeach</tbody></table></div></div>@endif
@if($old && $kind === 'days')
<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(min(210px,100%),1fr));gap:12px">
@foreach($summary as $label => [$count, $quoted])
<section class="card"><h2>{{ $label }}</h2><table class="ph-list" style="min-width:0">
<thead><tr><th>Items</th><th>Quoted cost</th></tr></thead>
<tbody><tr><td>{{ $count }}</td><td>{{ \App\Services\Phones\PhoneTrade::money((int) $quoted) }}</td></tr></tbody>
</table></section>
@endforeach
</div>
<p class="tiny">Each stage uses its own date. A repair can appear in several stages. Quotes are not payments.</p>
@endif
@include('ra.phones._list')
@endsection
