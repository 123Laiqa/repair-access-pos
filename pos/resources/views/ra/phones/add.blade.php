@extends('ra.layout')
@section('title', 'Stock in')
@section('topbar', 'Stock in')
@section('content')
@php $v = fn ($k, $else = '') => old($k, $d[$k] ?? $else); $F = \App\Services\Phones\PhoneStock::FIELDS; @endphp
<div class="pagehead"><div><h1>Stock in</h1><p class="sub">Add phones with their cost and supplier. You see every row before anything is saved.</p></div></div>
@include('ra.phones._nav')
@php $dots = \App\Services\Phones\PhoneRules::shop((int) auth()->user()->ra_shop_id)['hide_cost'] === 'yes'; @endphp
@if($dots)<style>body:not(.ph-seen) .ph-dots{-webkit-text-security:disc}</style><p class="ph-hide"><button class="btn soft" type="button" onclick="this.textContent=document.body.classList.toggle('ph-seen')?'Hide purchase prices':'Show purchase prices'">Show purchase prices</button></p>@endif
@if($check)
<div class="card"><h2>{{ $check['ready'] }} ready{{ $check['problems'] ? ', '.$check['problems'].' to fix' : '' }}</h2>
<p>Total cost <span class="ph-dots">{{ \App\Services\Phones\PhoneTrade::money($check['cost']) }}</span>. Nothing is saved yet.</p>
<div class="table-wrap" style="max-height:60vh;overflow:auto"><table class="ph-list"><thead><tr><th>Row</th><th>IMEI</th><th>Make</th><th>Model</th><th>Capacity</th><th>Grade</th><th>Colour</th><th class="ph-num">Purchase</th><th class="ph-num">Sale</th>@if($vat)<th>Tax</th>@endif<th>Extra info</th><th>Check</th></tr></thead><tbody>
@foreach($check['rows'] as $x)<tr @if($x['why']) style="background:#fdecec" @endif><td>{{ $x['line'] }}</td><td>{{ $x['imei'] }}</td><td>{{ $x['make'] }}</td><td>{{ $x['model'] }}@if($x['specs'])<div class="tiny">{{ $x['specs'] }}</div>@endif</td><td>{{ $x['capacity'] }}</td><td>{{ $x['grade'] }}</td><td>{{ $x['colour'] }}</td><td class="ph-num ph-dots">{{ \App\Services\Phones\PhoneTrade::money($x['purchase']) }}@if($x['foreign'] ?? null)<div class="tiny">{{ \App\Services\Phones\Currency::money((int) $x['foreign'], $d['currency'] ?? null) }}</div>@endif</td><td class="ph-num">{{ \App\Services\Phones\PhoneTrade::money($x['sale']) }}</td>@if($vat)<td>{{ \App\Services\Phones\PhoneTrade::TAXES[$x['tax'] ?? ''] ?? '' }}</td>@endif<td>{{ $x['info'] }}</td><td>{{ $x['why'] ?: ($x['again'] ? 'Ready. You had this one before; it comes back in.' : 'Ready') }}</td></tr>@endforeach
</tbody></table></div>
@if($check['ready'])<form method="post" action="{{ route('ra.phones.save') }}" style="margin-top:14px" onsubmit="this.querySelector('button').disabled=true">@csrf<input type="hidden" name="key" value="{{ $key }}">@foreach($d as $k => $x)<input type="hidden" name="{{ $k }}" value="{{ $x }}">@endforeach
@if($check['problems'])<input type="hidden" name="leave_out" value="1">@endif
<button class="btn" type="submit">{{ $check['problems'] ? 'Leave out the red rows and save '.$check['ready'] : 'Save '.$check['ready'].' in stock' }}</button></form>@endif
<p class="tiny">To change something, edit the form below and check again.</p></div>
@endif
<form method="post" action="{{ route('ra.phones.check') }}" enctype="multipart/form-data">@csrf
@if($into)<div class="card"><h2>Delivery {{ $into->id }}</h2><p>{{ \Carbon\Carbon::parse($into->received_on)->format('d M Y') }}{{ $into->supplier ? ' · '.$into->supplier : '' }}{{ $into->reference ? ' · invoice '.$into->reference : '' }}. {{ $into->unit_count }}{{ $into->expected_count ? ' of '.$into->expected_count : '' }} entered so far.</p><input type="hidden" name="delivery_id" value="{{ $into->id }}"><input type="hidden" name="branch_id" value="{{ $into->ra_branch_id }}"><input type="hidden" name="received_on" value="{{ substr($into->received_on, 0, 10) }}">
@else<div class="card"><h2>Delivery</h2>
<div class="pw"><div class="field" style="--w:4"><label for="a-d">Date</label><input id="a-d" type="date" name="received_on" value="{{ $v('received_on', now('Europe/London')->format('Y-m-d')) }}" max="{{ now('Europe/London')->format('Y-m-d') }}" required></div>@if($branches->count() > 1)<div class="field at" style="--a:9;--w:6"><label for="a-b">Branch</label><select id="a-b" name="branch_id">@foreach($branches as $b)<option value="{{ $b->id }}" @selected((int) $v('branch_id') === (int) $b->id)>{{ $b->name }}</option>@endforeach</select></div>@else<input type="hidden" name="branch_id" value="{{ $branches->first()->id ?? '' }}">@endif</div>
<div class="pw"><div class="field" style="--w:12"><label for="a-s">Supplier</label><select id="a-s" name="supplier_id"><option value="">None, or a new one</option>@foreach($suppliers as $s)<option value="{{ $s->id }}" @selected((int) $v('supplier_id') === (int) $s->id)>{{ $s->name }}</option>@endforeach</select></div><div class="field at" style="--a:13;--w:6"><label for="a-n">New supplier</label><input id="a-n" name="new_supplier" maxlength="180" value="{{ $v('new_supplier') }}"></div></div>
<div class="pw"><div class="field" style="--w:12"><label for="a-o">Note</label><input id="a-o" name="note" maxlength="500" value="{{ $v('note') }}"></div><div class="field at" style="--a:13;--w:6"><label for="a-r">Their invoice number</label><input id="a-r" name="reference" maxlength="100" value="{{ $v('reference') }}"></div></div>
<div class="pw"><div class="field" style="--w:4"><label for="a-e">Phones expected</label><input id="a-e" name="expected" type="number" min="1" value="{{ $v('expected') }}" placeholder="If more are coming"></div>@if(\App\Services\Phones\Accounts::more())<div class="field at" style="--a:13;--w:6"><label for="a-x">Accessories in it</label><input id="a-x" name="other" type="number" min="0" value="{{ $v('other') }}" placeholder="How many, if any"></div>@endif</div>
@endif
<div class="pw" style="margin-top:14px">@if(\App\Services\Phones\Currency::on())@include('ra.phones._currency', ['id' => 'a', 'now' => $v('currency', $into->currency ?? ''), 'rate' => $v('rate', \App\Services\Phones\Currency::rate((int) ($into->rate_micro ?? 0))), 'rates' => $rates])<script>raCurrency('a')</script>@endif
<div class="field" style="--w:5"><label for="a-p">Put them in</label><select id="a-p" name="place">@foreach(['in_stock' => 'Stock', 'qc' => 'QC', 'unprocessed' => 'Unprocessed'] as $k => $n)<option value="{{ $k }}" @selected($v('place') === $k)>{{ $n }}</option>@endforeach</select></div>
@if($vat)<div class="field" style="--w:8"><label for="a-t">Who sold them (margin phones)</label><select id="a-t" name="supplier_type"><option value="">Not margin</option>@foreach(\App\Services\Phones\PhoneStock::SUPPLIER_TYPES as $k => $n)<option value="{{ $k }}" @selected($v('supplier_type') === $k)>{{ $n }}</option>@endforeach</select></div>@endif
</div></div>
<div class="ph-grid" style="grid-template-columns:repeat(auto-fit,minmax(min(340px,100%),1fr))">
<section class="card" style="margin:0"><h2>Scan or type</h2><p class="muted">One kind of phone at a time, any number of IMEIs.</p><div class="ph-grid" style="grid-template-columns:repeat(auto-fit,minmax(min(140px,100%),1fr))">
@foreach(['type', 'make', 'model', 'capacity', 'grade', 'colour', 'purchase', 'sale', 'info', 'cpu', 'ram', 'screen', 'year'] as $k)<div class="field"><label for="a-{{ $k }}x">{{ $F[$k][0] }}</label><input id="a-{{ $k }}x" @if($k === 'purchase') class="ph-dots" autocomplete="off" @endif name="same[{{ $k }}]" maxlength="{{ $k === 'info' ? 300 : 120 }}" value="{{ old("same.$k", request()->input("same.$k", $k === 'type' ? 'Phone' : '')) }}" @isset($lists[$k]) list="l-{{ $k }}" autocomplete="off" @endisset @if(in_array($k, ['purchase', 'sale'])) inputmode="decimal" placeholder="{{ $k === 'sale' ? '£ each' : 'Each' }}" @endif></div>@endforeach
@if($vat)<div class="field"><label for="a-tax">Tax</label><select id="a-tax" name="same[tax]"><option value="standard">Standard</option><option value="margin" @selected(request()->input('same.tax') === 'margin')>Margin</option></select></div>@endif
</div>@foreach($lists as $k => $l)<datalist id="l-{{ $k }}">@foreach($l as $x)<option value="{{ $x }}">@endforeach</datalist>@endforeach
<div class="field" style="margin-top:12px"><label for="a-i">IMEIs, one per line (<span id="a-c">0</span>)</label><textarea id="a-i" name="imeis" rows="8" maxlength="20000" spellcheck="false">{{ old('imeis', request()->input('imeis')) }}</textarea></div>
<button class="btn" name="how" value="type" type="submit">Check these</button></section>
<section class="card" style="margin:0"><h2>From Excel</h2><p class="muted">One row for each phone, up to {{ config('ra_phone_trade.max_in') }}. Make, Model and IMEI are needed; the rest is up to you.</p>
<p><a class="btn soft" href="{{ route('ra.phones.example') }}">Download the example</a></p>
<div class="field"><label for="a-f">Excel or CSV file</label><input id="a-f" type="file" name="file" accept=".xlsx,.xls,.csv"></div>
<button class="btn" name="how" value="file" type="submit">Check the file</button></section>
</div></form>
<script>(function(){var i=document.getElementById('a-i'),c=document.getElementById('a-c');function n(){c.textContent=i.value.split(/[\n,;\t]+/).filter(function(x){return x.trim()}).length}i.addEventListener('input',n);n()})()</script>
@endsection
