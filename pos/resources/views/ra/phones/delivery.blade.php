@extends('ra.layout')
@section('title', 'Delivery '.$batch->id)
@section('topbar', 'Delivery '.$batch->id)
@section('content')
@php $m = fn ($p) => \App\Services\Phones\PhoneTrade::money($p); @endphp
<div class="pagehead"><div><h1>Delivery {{ $batch->id }}</h1><p class="sub">{{ \Carbon\Carbon::parse($batch->received_on)->format('d M Y') }}{{ $batch->supplier ? ' · '.$batch->supplier : '' }}{{ $batch->reference ? ' · invoice '.$batch->reference : '' }}{{ $batch->note ? ' · '.$batch->note : '' }}</p></div><div class="actions"><button class="btn soft" type="button" onclick="print()">Print</button><a class="btn" href="{{ route('ra.phones.add') }}">Add more phones</a></div></div>
@include('ra.phones._nav')
<div class="card ph-hide"><h2>Labels</h2>@include('ra.phones._labels', ['units' => $units->pluck('id')->implode(',')])</div>
@if($margin)<div class="card ph-hide"><h2>Margin VAT</h2><p>{{ $margin }} {{ $margin === 1 ? 'phone is' : 'phones are' }} waiting for you to confirm margin VAT. Until then they can't be sold as margin.</p>
<form method="post" action="{{ route('ra.phones.margin', $batch->id) }}">@csrf<label class="ph-check" style="margin-bottom:12px"><input type="checkbox" name="sure" value="1" required> I checked the supplier's invoice and these phones can be sold under the margin scheme</label><button class="btn">Confirm margin VAT</button></form></div>@endif
<div class="card"><div class="table-wrap"><table class="ph-list"><thead><tr><th>IMEI</th><th>Phone</th><th>Colour</th><th>Extra info</th><th class="ph-num">Purchase</th><th class="ph-num">Extra costs</th><th class="ph-num">Sale price</th><th>Status</th></tr></thead><tbody>
@foreach($units as $u)<tr><td><a href="{{ route('ra.phones.find', ['q' => $u->serial]) }}">{{ $u->serial }}</a></td><td>{{ $u->group }}</td><td>{{ $u->colour }}</td><td>{{ $u->extra_info }}</td><td class="ph-num">{{ $m($u->purchase) }}</td><td class="ph-num">{{ $u->extra ? $m($u->extra) : '' }}</td><td class="ph-num">{{ $m($u->price) }}</td><td>{{ ucfirst(str_replace('_', ' ', $u->status)) }}</td></tr>@endforeach</tbody>
<tfoot><tr><td colspan="4">{{ $units->count() }} phones</td><td class="ph-num">{{ $m((int) $units->sum('purchase')) }}</td><td class="ph-num">{{ $m((int) $units->sum('extra')) }}</td><td class="ph-num">{{ $m((int) $units->sum('price')) }}</td><td></td></tr></tfoot></table></div></div>
@endsection
