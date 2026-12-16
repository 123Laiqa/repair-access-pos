@extends('ra.layout')
@section('title', 'Theme catalogue')
@section('topbar', 'Super Admin')
@section('content')
<div class="pagehead"><div><div class="eyebrow">Super Admin</div><h1>Theme catalogue</h1>
<p class="sub">Designs come from the theme folders; each new version appears here automatically. Choose which themes shops can see, their filters and the version shown. A design used by a shop is Sold to everyone else.</p></div></div>
@if($errors->any())<p class="notice error" role="alert">⚠ {{ $errors->first() }}</p>
@endif
<div class="card"><table id="tc-list"><thead><tr><th>Theme</th><th>Status</th><th>Settings</th></tr></thead><tbody>
@foreach($themes as $t)
<tr><td><b>{{ $t['name'] }}</b><br><span class="tiny">{{ $t['slug'] }} · showing {{ $t['version'] }} · versions {{ implode(', ', $t['versions']) }}</span></td>
<td>@if($t['claim'] && ($t['claim']->status ?? 'sold') === 'held')<span class="pill pending">Reserved</span> {{ $t['claim']->shop_name }}@elseif($t['claim'])<span class="pill rejected">Sold</span> {{ $t['claim']->shop_name }}@else<span class="pill approved">Available</span>
@endif @if(!$t['listed'])<span class="pill">Hidden</span>
@endif</td>
<td><form method="POST" action="{{ route('ra.admin.theme-catalogue.save', $t['slug']) }}">@csrf
<label><input type="checkbox" name="listed" value="1" @checked($t['listed'])> Listed</label>
@foreach($filters as $k => $label)<label><input type="checkbox" name="filters[]" value="{{ $k }}" @checked(in_array($k, $t['filter_keys'], true))> {{ $label }}</label>
@endforeach
<label>Version <select name="pinned_version"><option value="">Newest ready</option>@foreach($t['versions'] as $v)<option value="{{ $v }}" @selected($t['pinned'] === $v)>{{ $v }}</option>@endforeach</select></label>
<button class="btn small">Save</button></form>
@if($store)<form method="POST" action="{{ route('ra.admin.theme-catalogue.price', $t['slug']) }}" class="tc-price">@csrf
<label>Price £ <input name="price" type="number" min="0" max="10000" step="0.01" value="{{ number_format(($prices[$t['slug']] ?? 0) / 100, 2, '.', '') }}" style="width:110px"></label>
<span class="tiny">0 = standard design</span> <button class="btn small light">Save price</button></form>
@endif</td></tr>
@endforeach
</tbody></table></div>
@if($store)
<div class="card" id="tc-licences"><h2>Website licences</h2>
<p class="sub">The £{{ number_format(config('ra_storefront_themes.licence_pence', 85000) / 100, 2) }} licence includes one standard design. Grant it at no charge to a shop that already pays for its website.</p>
<form method="POST" action="{{ route('ra.admin.theme-licences.grant') }}">@csrf
<label>Shop <select name="shop" required>@foreach($shops as $sh)<option value="{{ $sh->id }}">{{ $sh->name }}</option>@endforeach</select></label>
<label>Reason <input name="note" maxlength="300" required placeholder="e.g. existing website customer since 2024"></label>
<button class="btn small">Grant licence</button></form>
<table><thead><tr><th>Shop</th><th>Source</th><th>Amount</th><th>Note</th><th>Date</th></tr></thead><tbody>
@forelse($licences as $l)<tr><td>{{ $l->shop_name }}</td><td>{{ $l->source }}</td><td>£{{ number_format($l->amount_pence / 100, 2) }}</td><td>{{ $l->note }}</td><td>{{ \Illuminate\Support\Carbon::parse($l->created_at)->format('j M Y') }}</td></tr>
@empty<tr><td colspan="5">No licences yet.</td></tr>
@endforelse</tbody></table></div>
<div class="card" id="tc-orders"><h2>Recent theme orders</h2>
<table><thead><tr><th>#</th><th>Shop</th><th>Design</th><th>Total</th><th>Status</th></tr></thead><tbody>
@forelse($orders as $o)<tr><td>{{ $o->id }}</td><td>{{ $o->shop_name }}</td><td>{{ $o->theme_slug }} {{ $o->version }}</td><td>£{{ number_format($o->total_pence / 100, 2) }}</td>
<td>@if($o->status === 'needs_refund')<span class="pill rejected">Needs refund</span>@else{{ $o->status }}@endif</td></tr>
@empty<tr><td colspan="5">No orders yet.</td></tr>
@endforelse</tbody></table></div>
@endif
@endsection
