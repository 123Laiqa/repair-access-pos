@extends('ra.layout')
@php $sup = $kind === 'supplier'; $v = fn ($k, $else = '') => old($k, $d[$k] ?? $else); $m = fn ($p) => \App\Services\Phones\PhoneTrade::money((int) $p); @endphp
@section('title', $sup ? 'Return to supplier' : 'Customer return')
@section('topbar', $sup ? 'Return to supplier' : 'Customer return')
@section('content')
<div class="pagehead"><div><h1>{{ $sup ? 'Return to supplier' : 'Customer return' }}</h1><p class="sub">{{ $sup ? 'Send back many phones at once. What you owe them goes down.' : 'Take back many phones at once, even from different sales. You see each one before anything changes.' }}</p></div></div>
@include('ra.phones._nav')
@if($check)<div class="card"><h2>{{ count($check['rows']) }} ready{{ $check['bad'] ? ', '.count($check['bad'])." can't be returned" : '' }}</h2>
@if($check['bad'])<div class="table-wrap"><table class="ph-list"><thead><tr><th>IMEI</th><th>Why not</th></tr></thead><tbody>@foreach($check['bad'] as $s => $w)<tr style="background:#fdecec"><td>{{ $s }}</td><td>{{ $w }}</td></tr>@endforeach</tbody></table></div>@endif
@if($check['rows'])<div class="table-wrap" style="max-height:50vh;overflow:auto"><table class="ph-list"><thead><tr><th>IMEI</th><th>Item</th>@if(!$sup)<th>Sale</th><th>Sold</th><th>Customer</th>@else<th>Place</th>@endif<th class="ph-num">{{ $sup ? 'Credit' : 'Price paid' }}</th></tr></thead><tbody>
@foreach($check['rows'] as $u)<tr><td>{{ $u->serial }}</td>@if($sup)<td>{{ $u->name }}</td><td>{{ $u->place }}</td><td class="ph-num">{{ $m($u->credit) }}</td>@else<td>{{ $u->product_name }}</td><td>#{{ $u->sale }}</td><td>{{ \Carbon\Carbon::parse($u->sold_at)->format('d M Y') }}</td><td>{{ $u->customer }}</td><td class="ph-num">{{ $m($u->line_pence) }}</td>@endif</tr>@endforeach</tbody>
<tfoot><tr><td colspan="{{ $sup ? 3 : 5 }}">Total</td><td class="ph-num">{{ $m($check['pence']) }}</td></tr></tfoot></table></div>
@if(!$sup)<p class="tiny">The price already has any discount taken off. If a sale still has money to pay, the return comes off that first.</p>@endif
<form method="post" action="{{ route('ra.phones.return.save', $kind) }}" onsubmit="this.querySelector('button').disabled=true">@csrf<input type="hidden" name="request_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}"><input type="hidden" name="expect" value="{{ $check['pence'] }}"><input type="hidden" name="imeis" value="{{ implode(' ', array_map(fn ($u) => $u->serial, $check['rows'])) }}">
@foreach($d as $k => $x)@if($k !== 'imeis')<input type="hidden" name="{{ $k }}" value="{{ $x }}">@endif @endforeach
<button class="btn" style="margin-top:12px">Return {{ count($check['rows']) }} {{ count($check['rows']) === 1 ? 'phone' : 'phones' }}</button></form>@endif</div>@endif
<form method="post" action="{{ route('ra.phones.return.check', $kind) }}">@csrf<div class="card"><div class="ph-grid" style="grid-template-columns:repeat(auto-fit,minmax(min(300px,100%),1fr))">
<div class="field"><label for="r-i">IMEIs, one per line</label><textarea id="r-i" name="imeis" rows="9" maxlength="20000" spellcheck="false" required>{{ $v('imeis') }}</textarea></div><div>
@if($sup)<div class="field"><label for="r-s">Supplier</label><select id="r-s" name="supplier_id" required><option value="">Choose</option>@foreach($suppliers as $s)<option value="{{ $s->id }}" @selected((int) $v('supplier_id') === (int) $s->id)>{{ $s->name }}</option>@endforeach</select></div>
<div class="field"><label for="r-d">Date</label><input id="r-d" type="date" name="returned_on" value="{{ $v('returned_on', now('Europe/London')->format('Y-m-d')) }}" required></div>
<div class="field"><label for="r-e">Credit for each phone</label><input id="r-e" name="each" inputmode="decimal" placeholder="Leave empty for what you paid" value="{{ $v('each') }}"></div>
<div class="field"><label for="r-f">Their reference</label><input id="r-f" name="reference" maxlength="100" value="{{ $v('reference') }}"></div><div class="field"><label for="r-w">Why</label><input id="r-w" name="reason" maxlength="300" value="{{ $v('reason') }}"></div>
@else<div class="field"><label for="r-p">Put them in</label><select id="r-p" name="place"><option value="in_stock" @selected($v('place') === 'in_stock')>Stock, checked and fine to sell</option><option value="qc" @selected($v('place') === 'qc')>QC, to be checked first</option></select></div>
<div class="field"><label for="r-m">Money</label><select id="r-m" name="money">@foreach(\App\Services\Phones\PhoneReturns::MONEY as $k => $n)<option value="{{ $k }}" @selected($v('money') === $k)>{{ $n }}</option>@endforeach</select></div>
<div class="field"><label for="r-c">Reason</label><select id="r-c" name="category">@foreach(['faulty' => 'Faulty', 'damaged' => 'Damaged', 'unwanted' => 'Not wanted', 'wrong_item' => 'Wrong item', 'other' => 'Other'] as $k => $n)<option value="{{ $k }}" @selected($v('category') === $k)>{{ $n }}</option>@endforeach</select></div>
<div class="field"><label for="r-w">What happened</label><input id="r-w" name="reason" maxlength="300" value="{{ $v('reason') }}" required></div>@endif
</div></div><button class="btn {{ $check ? 'soft' : '' }}" style="margin-top:14px">Check these</button></div></form>
@endsection
