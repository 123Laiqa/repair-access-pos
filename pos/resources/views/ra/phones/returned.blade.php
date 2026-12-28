@extends('ra.layout')
@section('title', 'Return '.$t->id)
@section('topbar', 'Return '.$t->id)
@section('content')
@php $m = fn ($p) => \App\Services\Phones\PhoneTrade::money((int) $p); $sup = $t->kind === 'supplier'; @endphp
<div class="pagehead"><div><h1>{{ $sup ? 'Supplier return' : 'Customer return' }} {{ $t->id }}</h1><p class="sub">{{ \Carbon\Carbon::parse($t->returned_on)->format('d M Y') }} · {{ $sup ? 'to '.$t->supplier : 'from '.($t->customer ?? 'customers') }}{{ $t->reference ? ' · their reference '.$t->reference : '' }} · {{ $shopName }}</p></div><div class="actions"><button class="btn soft" type="button" onclick="print()">Print</button><a class="btn soft" href="{{ route('ra.phones.returns') }}">All returns</a></div></div>
@include('ra.phones._nav')
<div class="card">@if($t->reason)<p><b>Why:</b> {{ $t->reason }}</p>@endif
<p>{{ $sup ? 'You owe '.$t->supplier.' '.$m($t->pence).' less.' : ['account' => 'The money was kept on the customer\'s account.', 'cash' => 'Money due back was given in cash.', 'card' => 'Money due back was given by card.', 'bank' => 'Money due back was sent by bank transfer.'][$t->money] }}</p>
<div class="table-wrap"><table class="ph-list"><thead><tr><th>IMEI</th><th>Item</th>@if(!$sup)<th>Sale</th><th>Went to</th>@endif<th class="ph-num">{{ $sup ? 'Credit' : 'Price' }}</th></tr></thead><tbody>
@foreach($units as $u)<tr><td><a href="{{ route('ra.phones.find', ['q' => $u->serial]) }}">{{ $u->serial }}</a></td><td>{{ $u->name }}</td>@if(!$sup)<td><a href="{{ route('ra.sales.show', $u->ra_sale_id) }}">#{{ $u->ra_sale_id }}</a></td><td>{{ \App\Services\Phones\PhoneMoves::name($u->place) }}</td>@endif<td class="ph-num">{{ $m($u->pence) }}</td></tr>@endforeach</tbody>
<tfoot><tr><td colspan="{{ $sup ? 2 : 4 }}">{{ $units->count() }} {{ $units->count() === 1 ? 'phone' : 'phones' }}</td><td class="ph-num">{{ $m($t->pence) }}</td></tr></tfoot></table></div></div>
@endsection
