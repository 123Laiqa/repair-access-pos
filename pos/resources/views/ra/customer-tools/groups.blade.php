@extends('ra.layout')
@section('title', 'Customer groups')
@section('topbar', 'Customer groups')
@section('content')
@include('ra.customer-tools._style')
@php
    $money = fn ($p) => '£'.number_format($p / 100, 2);
    $list = $edit ? $lists->get($edit->price_list_id) : null; $own = $edit && $edit->own_list;
    $by = $own ? (json_decode((string) $list?->by_category, true) ?: []) : [];
    $how = old('prices', $edit ? ($own ? 'discount' : ($edit->price_list_id ? 'list' : 'none')) : 'discount');
    $pct = fn ($bps) => rtrim(rtrim(number_format(-$bps / 100, 2, '.', ''), '0'), '.');
    $sum = function ($g) use ($lists, $pct) { $l = $lists->get($g->price_list_id); if (!$l) return 'Normal prices'; if (!$g->own_list) return $l->name.($l->active ? '' : ' (switched off)');
        $by = json_decode((string) $l->by_category, true) ?: []; return ($l->adjust_bps ? $pct($l->adjust_bps).'% off' : 'Normal prices').($by ? ', '.count($by).' '.(count($by) === 1 ? 'category' : 'categories').' different' : ''); };
@endphp
<div class="pagehead"><div><div class="eyebrow">Customers</div><h1>Customer groups</h1><p class="sub">Give trade, staff or insurance customers their own prices and terms.</p></div><div class="actions"><a class="btn soft" href="{{ route('ra.customers') }}">Customers</a></div></div>
@include('ra.customer-tools._msg')
@if($groups->isNotEmpty())<div class="card"><h2>Your groups</h2>
@foreach($groups as $g)<div class="ct-row"><div><b>{{ $g->name }}</b><span class="tiny">{{ $sum($g) }}@unless($g->active) · <span class="ct-off">Off</span>@endunless</span></div>
<div class="tiny">{{ $g->terms_days ? $g->terms_days.' days to pay' : 'Pays at the till' }}@if($g->bill_to_customer_id) · Bill goes to {{ $payers[$g->bill_to_customer_id] ?? 'another customer' }}@endif</div>
<a class="ct-num" href="{{ route('ra.customers', ['group' => $g->id]) }}">{{ number_format($counts[$g->id] ?? 0) }} {{ ($counts[$g->id] ?? 0) == 1 ? 'customer' : 'customers' }}</a><div class="actions"><a class="btn soft small" href="{{ route('ra.customer-groups.edit', $g->id) }}#group-form">Edit</a></div></div>@endforeach</div>@endif
<div class="card" id="group-form"><h2>{{ $edit ? 'Edit '.$edit->name : 'New group' }}</h2>
<form method="POST" action="{{ $edit ? route('ra.customer-groups.update', $edit->id) : route('ra.customer-groups.save') }}">@csrf
<div class="field"><label for="g-n">Name *</label><input id="g-n" name="name" maxlength="60" required value="{{ old('name', $edit->name ?? '') }}" placeholder="For example: Trade"></div>
<div class="field"><label for="g-p">Prices</label><select id="g-p" name="prices">@foreach(['discount' => 'Take a percentage off', 'list' => 'Use one of my price lists', 'none' => 'Normal prices'] as $k => $l)<option value="{{ $k }}" @selected($how === $k)>{{ $l }}</option>@endforeach</select></div>
<div data-when="discount" @if($how !== 'discount') hidden @endif><div class="field" style="max-width:220px"><label for="g-d">Discount (%)</label><input id="g-d" name="percent" inputmode="decimal" value="{{ old('percent', $own && $list ? $pct($list->adjust_bps) : '') }}" placeholder="10"></div>
@if($categories->isNotEmpty())<details class="retail-details" @if($by || old('category')) open @endif><summary>Different discount for some categories</summary><p class="tiny">Leave a box empty to use the discount above. Enter 0 for no discount.</p><div class="ct-pct">@foreach($categories as $i => $c)@php $k = mb_strtolower(trim($c)); @endphp<label><span>{{ $c }}</span><input name="category[{{ $k }}]" inputmode="decimal" aria-label="Discount on {{ $c }} (%)" value="{{ old('category.'.$k, isset($by[$k]) ? $pct($by[$k]) : '') }}"></label>@endforeach</div></details>@endif</div>
<div data-when="list" @if($how !== 'list') hidden @endif><div class="field"><label for="g-l">Price list</label><select id="g-l" name="price_list_id"><option value="">Choose</option>@foreach($lists as $l)@if($l->active && !($own && $l->id === $edit->price_list_id))<option value="{{ $l->id }}" @selected((string) old('price_list_id', $own ? '' : ($edit->price_list_id ?? '')) === (string) $l->id)>{{ $l->name }}</option>@endif @endforeach</select><small class="field-help"><a href="{{ route('ra.price-lists.index') }}">Open price lists</a></small></div></div>
@if($credit)
<div class="form-grid"><div class="field"><label for="g-t">Time to pay</label><select id="g-t" name="terms_days"><option value="">Pays at the till</option>@foreach($terms as $t)<option value="{{ $t }}" @selected((string) old('terms_days', $edit->terms_days ?? '') === (string) $t)>{{ $t }} days</option>@endforeach</select></div>
<div class="field"><label for="g-c">Credit limit (£)</label><input id="g-c" name="limit" inputmode="decimal" value="{{ old('limit', isset($edit->limit_pence) ? number_format($edit->limit_pence / 100, 2, '.', '') : '') }}" placeholder="Empty for no limit"></div></div>
<p class="tiny">You still open each customer’s credit account yourself. These fill it in for you on their record.</p>
@php $payerId = (string) old('bill_to_customer_id', $edit->bill_to_customer_id ?? ''); $accounts = \Illuminate\Support\Facades\DB::table('ra_credit_accounts as a')->join('ra_customers as c', 'c.id', '=', 'a.ra_customer_id')->where('a.ra_shop_id', auth()->user()->ra_shop_id)->where(fn ($q) => $q->where('a.enabled', true)->orWhere('c.id', (int) $payerId))->orderBy('c.name')->get(['c.id', 'c.name']); @endphp
<div class="field"><label for="g-b">Who pays for sales on account</label><select id="g-b" name="bill_to_customer_id"><option value="">The customer</option>@foreach($accounts as $a)<option value="{{ $a->id }}" @selected($payerId === (string) $a->id)>{{ $a->name }}</option>@endforeach</select><small class="field-help">For example an insurance company. It must have a credit account.</small></div>
@else<input type="hidden" name="terms_days" value="{{ $edit->terms_days ?? '' }}"><input type="hidden" name="limit" value="{{ isset($edit->limit_pence) ? number_format($edit->limit_pence / 100, 2, '.', '') : '' }}"><input type="hidden" name="bill_to_customer_id" value="{{ $edit->bill_to_customer_id ?? '' }}">@endif
@if($edit)<label class="check-row"><input type="checkbox" name="active" value="1" @checked(old('_token') ? old('active') : $edit->active)> This group is on</label>@endif
<p class="tiny">Groups change prices, not VAT. VAT is charged as it is on each product.</p>
<div class="actions"><button class="btn">{{ $edit ? 'Save group' : 'Add group' }}</button>@if($edit)<a class="btn light" href="{{ route('ra.customer-groups') }}">Cancel</a>@endif</div></form></div>
<script>(()=>{const s=document.getElementById('g-p'),go=()=>document.querySelectorAll('[data-when]').forEach(e=>e.hidden=e.dataset.when!==s.value);s.addEventListener('change',go);go();})();</script>
@endsection
