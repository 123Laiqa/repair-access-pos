@extends('ra.layout')
@section('title', 'Correct sale #'.$s->id)
@section('topbar', 'Correct a sale')
@section('content')
@php $m = fn ($p) => \App\Services\Phones\PhoneTrade::money((int) $p); @endphp
<div class="pagehead"><div><h1>Correct sale #{{ $s->id }}</h1><p class="sub">{{ $s->customer ?? 'Walk-in' }}, {{ \Carbon\Carbon::parse($s->created_at, 'UTC')->setTimezone('Europe/London')->format('d M Y') }}, {{ $m($s->total_pence) }}</p></div></div>
@include('ra.phones._nav')
@if($lines->isEmpty())<div class="card"><p>None of the phones on this sale can be taken back now.</p>@if($draft)<a class="btn" href="{{ route('ra.phones.sale', ['draft' => $draft]) }}">Open its draft</a>@else<a class="btn soft" href="{{ route('ra.accounts.sales') }}">Back to the sales list</a>@endif</div>@else
<div class="card"><p>These phones come back into stock and open on a new bulk sale, with the same customer and prices. You change what was wrong and take payment again. Sale #{{ $s->id }} and its return stay on record, and the corrected sale gets its own invoice number.</p>
@if($others)<p><b>{{ $others }} other {{ $others === 1 ? 'item stays' : 'items stay' }} on sale #{{ $s->id }}.</b> Accessories and extra charges are not part of this. Use a normal return for them.</p>@endif
<div class="table-wrap" style="max-height:46vh;overflow:auto"><table class="ph-list"><thead><tr><th>IMEI</th><th>Item</th><th class="ph-num">Price paid</th></tr></thead><tbody>@foreach($lines as $l)<tr><td>{{ $l->serial }}</td><td>{{ $l->product_name }}</td><td class="ph-num">{{ $m($l->line_pence) }}</td></tr>@endforeach</tbody><tfoot><tr><td colspan="2">{{ $lines->count() }} {{ $lines->count() === 1 ? 'phone' : 'phones' }}</td><td class="ph-num">{{ $m($lines->sum('line_pence')) }}</td></tr></tfoot></table></div>
<form method="post" action="{{ route('ra.phones.correct.save', $s->id) }}" onsubmit="this.querySelector('button').disabled=true" style="margin-top:14px">@csrf<input type="hidden" name="request_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
<div class="ph-grid"><div class="field"><label for="c-r">What was wrong</label><input id="c-r" name="reason" maxlength="200" required value="{{ old('reason') }}"></div>
<div class="field"><label for="c-m">Money already paid</label><select id="c-m" name="money">@foreach(\App\Services\Phones\PhoneReturns::MONEY as $k => $n)<option value="{{ $k }}" @selected(old('money', $s->ra_customer_id ? 'account' : 'cash') === $k)>{{ $n }}</option>@endforeach</select></div></div>
@if($s->ra_customer_id)<p class="tiny">On their account is usually right: what they paid is then used on the corrected sale.</p>@endif
<button class="btn" style="margin-top:12px">Take back and correct</button></form></div>@endif
@endsection
