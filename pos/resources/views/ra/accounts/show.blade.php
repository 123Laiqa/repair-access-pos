@extends('ra.layout')
@section('title', $a->name)
@section('topbar', 'Account')
@section('content')
@php
$m = fn ($p) => \App\Services\Phones\PhoneTrade::money($p); $bank = $a->kind === 'bank'; $owner = auth()->user()->ra_role === 'owner'; $today = now('Europe/London')->format('Y-m-d');
$branchId = old('branch_id', $branches->first()?->id);
@endphp
<div class="pagehead"><div><h1>{{ $a->name }}</h1><p class="sub">{{ \App\Services\Phones\Accounts::kind($a) }}{{ $a->vat_number ? ' · VAT '.$a->vat_number : '' }}{{ $a->company_number ? ' · Company '.$a->company_number : '' }}</p></div>
<div class="actions"><a class="btn soft" href="{{ request()->fullUrlWithQuery(['format' => 'xlsx']) }}">Export</a><button class="btn soft" type="button" onclick="print()">Print</button>@if($a->ra_customer_id)<a class="btn soft" href="{{ route('ra.phones.sale', ['customer' => $a->ra_customer_id]) }}">New sale</a>@endif</div></div>
@include('ra.phones._nav')
<div class="card"><div style="font-size:14px;color:var(--muted)">{{ $bank ? 'Balance' : ($balance > 0 ? 'They owe you' : ($balance < 0 ? 'You owe them' : 'Nothing owed')) }}</div><div style="font-size:30px;font-weight:800">{{ $m($bank ? $balance : abs($balance)) }}</div>
@if($advance)<p>{{ $m($advance) }} of this was paid in advance.@if($open > 0) They also have {{ $m($open) }} of open sales.@endif</p>@if($open > 0)<form method="post" action="{{ route('ra.accounts.use', $a->id) }}" class="ph-hide">@csrf<button class="btn soft">Use it on open sales</button></form>@endif @endif</div>

@if(!$bank)
<div class="card ph-hide" id="money"><h2>{{ $a->ra_po_supplier_id && !$a->ra_customer_id ? 'Make a payment' : 'Receive a payment' }}</h2>
<form method="post" action="{{ route('ra.accounts.money', $a->id) }}">@csrf<input type="hidden" name="request_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}">@if($branches->count() === 1)<input type="hidden" name="branch_id" value="{{ $branchId }}">@endif
<div class="ph-grid"><div class="field"><label for="m-d">Money</label><select id="m-d" name="direction"><option value="in" @selected(old('direction', $a->ra_customer_id || !$a->ra_po_supplier_id ? 'in' : 'out') === 'in')>They paid you</option><option value="out" @selected(old('direction', $a->ra_customer_id || !$a->ra_po_supplier_id ? 'in' : 'out') === 'out')>You paid them</option></select></div>
<div class="field"><label for="m-a">Amount</label><input id="m-a" name="amount" inputmode="decimal" required value="{{ old('amount') }}" placeholder="£"></div>
<div class="field"><label for="m-m">Paid by</label><select id="m-m" name="method">@foreach(\App\Services\Phones\Accounts::METHODS as $k => $t)<option value="{{ $k }}" @selected(old('method', 'bank') === $k)>{{ $t }}</option>@endforeach</select></div>
<div class="field" id="m-bw"><label for="m-b">Bank account</label><select id="m-b" name="bank_account_id"><option value="">Not chosen</option>@foreach($banks as $b)<option value="{{ $b->id }}" @selected((int) old('bank_account_id', $banks->count() === 1 ? $b->id : 0) === (int) $b->id)>{{ $b->name }}</option>@endforeach</select></div>
<div class="field"><label for="m-o">Date</label><input id="m-o" type="date" name="paid_on" max="{{ $today }}" value="{{ old('paid_on', $today) }}" required></div>
@if($branches->count() > 1)<div class="field"><label for="m-br">Branch</label><select id="m-br" name="branch_id">@foreach($branches as $b)<option value="{{ $b->id }}" @selected((int) $branchId === (int) $b->id)>{{ $b->name }}</option>@endforeach</select></div>@endif
<div class="field"><label for="m-n">Note</label><input id="m-n" name="note" maxlength="300" value="{{ old('note') }}"></div></div>
<p class="tiny">This writes the payment down; it doesn't move any money. A customer's payment goes on their oldest open sales first, and anything over is kept as paid in advance.@if($banks->isEmpty()) <a href="{{ route('ra.accounts.new', ['kind' => 'bank']) }}">Add a bank account</a> to choose where it went.@endif</p><button class="btn">Save payment</button></form></div>
@endif

<div class="card"><h2>Statement</h2><form method="get" class="ph-row ph-hide" style="margin-bottom:12px"><div class="field"><label for="s-f">From</label><input id="s-f" type="date" name="from" value="{{ $from }}"></div><div class="field"><label for="s-t">To</label><input id="s-t" type="date" name="to" value="{{ $to }}"></div><button class="btn soft">Show</button></form>
<div class="table-wrap"><table class="ph-list"><thead><tr><th>Date</th><th>What</th><th>Details</th><th class="ph-num">{{ $bank ? 'In' : 'They owe' }}</th><th class="ph-num">{{ $bank ? 'Out' : 'Paid or credited' }}</th><th class="ph-num">Balance</th><th class="ph-hide"></th></tr></thead><tbody>
@if($from)<tr><td>{{ \Carbon\Carbon::parse($from)->format('d M Y') }}</td><td>Balance before</td><td></td><td></td><td></td><td class="ph-num">{{ $m($before) }}</td><td class="ph-hide"></td></tr>@endif
@forelse($lines as $l)<tr><td style="white-space:nowrap">{{ \Carbon\Carbon::parse($l[0])->format('d M Y') }}</td><td>{{ $l[1] }}</td><td>@if($l[5])<a href="{{ route('ra.sales.show', $l[5]) }}">{{ $l[2] }}</a>@elseif(isset($l[6]['delivery']))<a href="{{ route('ra.phones.delivery', $l[6]['delivery']) }}">{{ $l[2] }}</a>@else{{ $l[2] }}@endif</td><td class="ph-num">{{ $l[3] ? $m($l[3]) : '' }}</td><td class="ph-num">{{ $l[4] ? $m($l[4]) : '' }}</td><td class="ph-num">{{ $m($l[7]) }}</td>
<td class="ph-hide">@if(isset($l[6]['money']) && !$l[6]['fixed'])<form method="post" action="{{ route('ra.accounts.money.delete', $l[6]['money']) }}" onsubmit="return confirm('Take this payment off?')">@csrf @method('DELETE')<button class="btn soft">Take off</button></form>@elseif($owner && isset($l[6]['entry']))<form method="post" action="{{ route('ra.accounts.entry.delete', $l[6]['entry']) }}" onsubmit="return confirm('Take this entry off?')">@csrf @method('DELETE')<button class="btn soft">Take off</button></form>@endif</td></tr>
@empty<tr><td colspan="7">Nothing here yet.</td></tr>@endforelse</tbody></table></div></div>

@php $kinds = ['bill' => 'Supplier bill', 'credit' => 'Credit'] + ($owner ? ['opening' => 'Opening balance', 'journal' => 'Journal between two accounts'] : []); if ($bank) unset($kinds['bill'], $kinds['credit']); @endphp
@if($kinds)<details class="card ph-hide" @if(old('kind') || old('entry_on')) open @endif><summary><b>Add a bill, credit or opening balance</b></summary>
<form method="post" action="{{ route('ra.accounts.entry', $a->id) }}" style="margin-top:14px">@csrf<input type="hidden" name="request_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
<div class="ph-grid"><div class="field"><label for="e-k">What</label><select id="e-k" name="kind">@foreach($kinds as $k => $t)<option value="{{ $k }}" @selected(old('kind') === $k)>{{ $t }}</option>@endforeach</select></div>
<div class="field" id="e-ww"><label for="e-w">Which way</label><select id="e-w" name="way"><option value="owe_us">{{ $bank ? 'Adds to the bank' : 'They owe you more' }}</option><option value="we_owe" @selected(old('way') === 'we_owe')>{{ $bank ? 'Comes off the bank' : 'They owe you less, or you owe them' }}</option></select></div>
<div class="field"><label for="e-a">Amount</label><input id="e-a" name="amount" inputmode="decimal" required placeholder="£"></div>
<div class="field" id="e-ow"><label for="e-o">Other account</label><select id="e-o" name="other_id"><option value="">Choose</option>@foreach($others as $o)<option value="{{ $o->id }}">{{ $o->name }}</option>@endforeach</select></div>
<div class="field"><label for="e-d">Date</label><input id="e-d" type="date" name="entry_on" max="{{ $today }}" value="{{ $today }}" required></div><div class="field"><label for="e-r">Reference</label><input id="e-r" name="reference" maxlength="100"></div><div class="field"><label for="e-n">Note</label><input id="e-n" name="note" maxlength="300"></div></div><button class="btn" style="margin-top:14px">Save</button></form></details>@endif

<details class="card ph-hide" @if($errors->hasAny(['name', 'company_number', 'vat_number', 'email'])) open @endif><summary><b>Details</b></summary><form method="post" action="{{ route('ra.accounts.update', $a->id) }}" style="margin-top:14px">@csrf @include('ra.accounts._fields')<button class="btn" style="margin-top:14px">Save details</button></form></details>
@if($owner)<details class="card ph-hide" @if($errors->hasAny(['into', 'sure'])) open @endif><summary><b>Merge with another account</b></summary><form method="post" action="{{ route('ra.accounts.merge', $a->id) }}" style="margin-top:14px">@csrf<p>Use this when a customer and a supplier are the same business. Both sides then share one balance. It can't be undone.</p>
<div class="field" style="max-width:420px"><label for="g-i">Move {{ $a->name }} into</label><select id="g-i" name="into"><option value="">Choose</option>@foreach($others as $o)<option value="{{ $o->id }}">{{ $o->name }} ({{ \App\Services\Phones\Accounts::KINDS[$o->kind] ?? '' }})</option>@endforeach</select></div>
<label class="ph-check"><input type="checkbox" name="sure" value="1"> They are the same</label><button class="btn soft" style="margin-top:14px">Merge</button></form></details>@endif
<script>(function(){function on(a,b){var s=document.getElementById(a),f=function(){b(s.value)};if(s){s.addEventListener('change',f);f()}}var g=function(i){return document.getElementById(i)};
on('m-m',function(v){g('m-bw').hidden=v==='cash'});on('e-k',function(v){g('e-ww').hidden=v==='bill';g('e-ow').hidden=v!=='journal'})})();</script>
@endsection
