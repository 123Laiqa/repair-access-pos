@extends('ra.layout')
@php $names = ['handed' => ['Handed over', 'What went back to customers, sorted by customer.'], 'days' => ['Day by day', 'Repairs and charges for each day.'], 'customers' => ['Customers', 'How many repairs each customer brought in.'], 'people' => ['Technicians', 'How many repairs each person did, and how they ended.']]; [$title, $sub] = $names[$kind]; $money = fn ($p) => \App\Services\Phones\PhoneTrade::money((int) $p); @endphp
@section('title', $title)
@section('topbar', 'Shop repairs')
@section('content')
<div class="pagehead"><div><h1>{{ $title }}</h1><p class="sub">{{ $sub }}</p></div></div>
@include('ra.phones._nav')
<form method="get" class="card ph-row"><div class="field"><label for="r-f">From</label><input id="r-f" type="date" name="from" value="{{ $from }}"></div><div class="field"><label for="r-t">To</label><input id="r-t" type="date" name="to" value="{{ $to }}"></div>@if(in_array($kind, ['customers', 'people'], true))<input type="hidden" name="of" value="{{ $choices['of'][2] }}">@endif<button class="btn">Show</button></form>
@if($by->count() > 1)<div class="card"><h2 style="margin-top:0">Each customer</h2><div class="table-wrap"><table class="ph-list" style="min-width:0"><thead><tr><th>Customer</th><th class="ph-num">Devices</th><th class="ph-num">Charges</th></tr></thead><tbody>@foreach($by as $n => $x)<tr><td>{{ $n ?: 'No name' }}</td><td class="ph-num">{{ $x[0] }}</td><td class="ph-num">{{ $money($x[1]) }}</td></tr>@endforeach</tbody></table></div></div>@endif
@include('ra.phones._list')
@endsection
