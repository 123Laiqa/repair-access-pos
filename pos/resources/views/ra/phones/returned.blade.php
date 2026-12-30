@extends('ra.layout')
@section('title', 'Return '.$t->id)
@section('topbar', 'Return '.$t->id)
@section('content')
@php $m = fn ($p) => \App\Services\Phones\PhoneTrade::money((int) $p); $sup = $t->kind === 'supplier'; @endphp
<div class="pagehead"><div><h1>{{ $sup ? 'Supplier return' : 'Customer return' }} {{ $t->id }}</h1><p class="sub">{{ \Carbon\Carbon::parse($t->returned_on)->format('d M Y') }} · {{ $sup ? 'to '.$t->supplier : 'from '.($t->customer ?? 'customers') }}{{ $t->reference ? ' · their reference '.$t->reference : '' }} · {{ $shopName }}</p></div><div class="actions"><a class="btn soft" href="{{ route('ra.phones.returned.pdf', $t->id) }}" target="_blank" rel="noopener">A4 paper</a><button class="btn soft" type="button" onclick="raPrintReceipt('80')">Print 80mm</button><button class="btn soft" type="button" onclick="document.getElementById('rt-send').showModal()">Send</button><a class="btn soft" href="{{ route('ra.phones.returns') }}">All returns</a></div></div>
@include('ra.phones._nav')
@include('ra.operations.partials.retail_document_print')
<div class="card ra-sale-receipt"><h1 class="rt-p">{{ $shopName }}</h1><h2 class="rt-p">Return {{ $t->id }}, {{ \Carbon\Carbon::parse($t->returned_on)->format('d M Y') }}</h2><p class="rt-p">{{ $sup ? 'To '.$t->supplier : 'From '.($t->customer ?? 'customers') }}</p>@if($t->reason)<p><b>Why:</b> {{ $t->reason }}</p>@endif
<p>{{ $sup ? 'You owe '.$t->supplier.' '.$m($t->pence).' less.' : \App\Services\Phones\ReturnPaper::money($t) }}</p>
<div class="table-wrap"><table class="ph-list"><thead><tr><th>IMEI</th><th>Item</th>@if(!$sup)<th>Sale</th><th>Sale type</th><th>Went to</th>@endif<th class="ph-num">{{ $sup ? 'Credit' : 'Price' }}</th></tr></thead><tbody>
@foreach($units as $u)<tr><td><a href="{{ route('ra.phones.find', ['q' => $u->serial]) }}">{{ $u->serial }}</a></td><td>{{ $u->name }}</td>@if(!$sup)<td data-label="Sale"><a href="{{ route('ra.sales.show', $u->ra_sale_id) }}">#{{ $u->ra_sale_id }}</a></td><td data-label="Sale type">{{ $u->sale_type }}</td><td data-label="Went to">{{ \App\Services\Phones\PhoneMoves::name($u->place) }}</td>@endif<td class="ph-num">{{ $m($u->pence) }}</td></tr>@endforeach</tbody>
<tfoot><tr><td colspan="{{ $sup ? 2 : 5 }}">{{ $units->count() }} {{ $units->count() === 1 ? 'phone' : 'phones' }}</td><td class="ph-num">{{ $m($t->pence) }}</td></tr></tfoot></table></div></div>
<style>.rt-p{display:none}@media print{.rt-p{display:block}.pagehead,#rt-send,.ph-nav{display:none!important}}#rt-send{border:0;border-radius:16px;padding:22px;width:min(520px,94vw)}#rt-send form+form{margin-top:20px;border-top:1px solid var(--stroke);padding-top:16px}</style>
<dialog id="rt-send" aria-label="Send this return"><h2>Send this return</h2>
<form method="post" action="{{ route('ra.phones.returned.email', $t->id) }}" onsubmit="this.querySelector('button').disabled=true">@csrf<input type="hidden" name="request_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}"><div class="field"><label for="rt-e">Email</label><input id="rt-e" type="email" name="to" required maxlength="190" value="{{ old('to', $who['email']) }}"></div>
<div class="field"><label for="rt-w">Message</label><textarea id="rt-w" name="words" rows="4" maxlength="2000" required>{{ old('words', "Hello,\n\nHere is the paper for return $t->id.\n\nThank you,\n$shopName") }}</textarea></div><button class="btn">Send the email</button></form>
<form method="post" action="{{ route('ra.phones.returned.whatsapp', $t->id) }}" target="_blank">@csrf<div class="field"><label for="rt-n">WhatsApp number</label><input id="rt-n" name="phone" inputmode="tel" required maxlength="30" value="{{ $who['phone'] }}"></div><button class="btn soft">Open WhatsApp</button></form>
<p style="margin:16px 0 0"><button class="btn soft" type="button" onclick="this.closest('dialog').close()">Close</button></p></dialog>
@endsection
