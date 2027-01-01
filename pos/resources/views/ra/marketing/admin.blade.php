@extends('ra.layout')
@section('title','Marketing Studio pricing')
@section('topbar','Marketing Studio')
@section('content')
@php $gbp = fn($p) => '£'.number_format(((int) $p)/100, 2); @endphp
<div class="page-head"><div><div class="eyebrow">SUPER ADMIN</div><h1>Marketing Studio</h1>
<p class="muted">Set what each AI design costs Repair Access and what shops pay. Shops only see the shop price.</p></div></div>
@if(\App\Services\RaPageHelp::enabled())<p><a class="btn light" href="{{ route('ra.admin.page_help') }}">Page help</a></p>@endif
@if(\App\Services\RaMarketingPlans::plansOn())<p><a class="btn light" href="{{ route('ra.admin.marketing.plans') }}">Marketing plans</a></p>@endif
@if(session('message'))<div class="alert success">{{ session('message') }}</div>@endif
@if($errors->any())<div class="alert danger">{{ $errors->first() }}</div>@endif
<div class="card"><h2>Services</h2><table class="table"><tbody>@foreach($status as $name => $s)<tr><td>{{ $name }}</td><td>{{ $s }}</td></tr>@endforeach</tbody></table>
<p class="muted">Shops connect their own Google Ads, Facebook, Instagram and TikTok in their POS: Marketing, then “Your channels”. There are no Connect buttons on this Super Admin page.</p>
<p class="muted">Designs made so far: {{ (int) $spend->n }} · paid to providers {{ $gbp($spend->cost) }} · charged to shops {{ $gbp($spend->price) }} · margin {{ $gbp($spend->price - $spend->cost) }}</p></div>
<div class="card"><h2>Design prices</h2>
<table class="table"><thead><tr><th>Key</th><th>Name</th><th>Type</th><th>Provider</th><th>Our cost</th><th>Shop price</th><th>Margin</th><th>On sale</th></tr></thead><tbody>
@foreach($products as $p)<tr><td>{{ $p->key }}</td><td>{{ $p->name }}</td><td>{{ $p->kind }} {{ $p->size }}</td><td>{{ $providers[$p->provider] ?? $p->provider }}</td>
<td>{{ $gbp($p->cost_pence) }}</td><td>{{ $gbp($p->price_pence) }}</td><td>{{ $gbp($p->price_pence - $p->cost_pence) }}@if($p->price_pence) ({{ round(($p->price_pence - $p->cost_pence) / $p->price_pence * 100) }}%)@endif</td><td>{{ $p->active ? 'Yes' : 'No' }}</td></tr>@endforeach
</tbody></table>
<form method="POST" action="{{ route('ra.admin.marketing.product') }}">@csrf
<input name="key" placeholder="key e.g. banner-square" required pattern="[a-z0-9-]+"> <input name="name" placeholder="Name shops see" required>
<select name="kind"><option value="banner">Banner</option><option value="video">Video</option></select>
<select name="provider">@foreach($providers as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select>
<select name="size">@foreach(['1080x1080','1080x1350','1080x1920','1200x628','1920x1080'] as $s)<option>{{ $s }}</option>@endforeach</select>
<input type="number" name="cost" step="0.01" min="0" placeholder="Our cost £" required> <input type="number" name="price" step="0.01" min="0" placeholder="Shop price £" required>
<input type="hidden" name="active" value="0"><label><input type="checkbox" name="active" value="1"> On sale</label>
<button class="btn primary" type="submit">Save (same key updates)</button></form></div>
<div class="card"><h2>Top up a shop’s marketing balance</h2>
<form method="POST" action="{{ route('ra.admin.marketing.credit') }}">@csrf
<select name="shop_id" required>@foreach($shops as $s)<option value="{{ $s->id }}">{{ $s->name }} ({{ $gbp($s->balance) }})</option>@endforeach</select>
<input type="number" name="amount" step="0.01" placeholder="Amount £ (minus to take off)" required> <input name="note" placeholder="Invoice or reason" required>
<button class="btn primary" type="submit">Update balance</button></form></div>
@if($adsAgencyRequests->isNotEmpty())
<div class="card"><h2>Requested Google Ads access</h2><p>Review the verified shop and advertiser. This only records review; it does not send an invitation or grant permissions.</p>
@foreach($adsAgencyRequests as $a)
<form method="POST" action="{{ route('ra.admin.marketing.ads-agency.review', $a->id) }}">@csrf
<p>{{ $a->name }} · {{ $a->customer_id }}</p><button class="btn light">Record human review (no grant)</button></form>
@endforeach</div>
@endif
@endsection
