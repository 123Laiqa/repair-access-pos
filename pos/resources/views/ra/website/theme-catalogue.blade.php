@extends('ra.layout')
@section('title', 'Theme catalogue')
@section('topbar', 'Super Admin')
@section('content')
<div class="pagehead"><div><div class="eyebrow">Theme Store</div><h1>Theme catalogue</h1>
<p class="sub">Designs come from the theme folders; each new version appears here automatically. Publishing puts a theme in the POS gallery for shops.
@if($role === 'drafter') You can prepare drafts of unlisted themes and run preview checks. A publisher or Super Admin publishes them.
@elseif($role === 'publisher') You can publish, unpublish and update themes in the gallery. Prices and licences are managed by Super Admin.
@endif</p></div></div>
@if($errors->any())<p class="notice error" role="alert">⚠ {{ $errors->first() }}</p>
@endif
@if($check)
<div class="card" id="tc-check"><h2>Preview check: {{ $check['slug'] }} {{ $check['version'] }} — {{ $check['ok'] ? 'passed' : 'problems found' }}</h2>
<ul>@foreach($check['results'] as $c)<li>{{ $c[1] ? '✅' : '❌' }} {{ $c[0] }}</li>@endforeach</ul></div>
@endif
@if($admin && $freeMode !== null)
<div class="card" id="tc-free-mode"><h2>Free mode <span class="pill {{ $freeMode ? 'approved' : 'pending' }}">{{ $freeMode ? 'On' : 'Off' }}</span></h2>
<p class="sub">@if($freeMode)Every shop gets the website licence free, including new ones. If you turn this off, shops that have already joined keep it. Shops that join later pay £{{ number_format(\App\Services\RaCommercialSettings::get('website_price_pence') / 100, 2) }}.
@else New shops pay £{{ number_format(\App\Services\RaCommercialSettings::get('website_price_pence') / 100, 2) }} for the website licence. Turn this on to give it free to every shop.
@endif Premium designs keep their own price.</p>
<form method="POST" action="{{ route('ra.admin.theme-licences.free-mode') }}">@csrf<input type="hidden" name="on" value="{{ $freeMode ? 0 : 1 }}"><button class="btn small{{ $freeMode ? ' light' : '' }}">{{ $freeMode ? 'Turn free mode off' : 'Turn free mode on' }}</button></form></div>
@endif
<div class="card"><table id="tc-list"><thead><tr><th>Theme</th><th>Status</th><th>Gallery</th>@if($admin && $store)<th>Section and price</th>@endif</tr></thead><tbody>
@foreach($themes as $t)
@php($pr = $prices[$t['slug']] ?? ['tier' => $t['tier'] ?? 'standard', 'price' => 0])
<tr><td><b>{{ $t['name'] }}</b><br><span class="tiny">{{ $t['slug'] }} · showing {{ $t['version'] }} · versions {{ implode(', ', $t['versions']) }}</span>
<br><a class="tiny" href="{{ \App\Services\RaThemeShop::demoUrl($t) }}" target="_blank" rel="noopener">Open demo ↗</a></td>
<td>@if($t['claim'] && ($t['claim']->status ?? 'sold') === 'held')<span class="pill pending">Reserved</span> {{ $t['claim']->shop_name }}@elseif($t['claim'])<span class="pill rejected">Sold</span> {{ $t['claim']->shop_name }}@else<span class="pill approved">Available</span>
@endif @if(!$t['listed'])<span class="pill">Draft (not in gallery)</span>
@else<span class="pill approved">Published</span>
@endif
@if(!empty($prices))<br><span class="tiny">{{ $pr['tier'] === 'premium' ? 'Premium'.($pr['price'] ? ' £'.number_format($pr['price'] / 100, 2) : ' (no price yet)') : 'Standard' }}</span>
@endif</td>
<td>
@if($canPublish || !$t['listed'])
<form method="POST" action="{{ route('ra.admin.theme-catalogue.save', $t['slug']) }}">@csrf
@if($canPublish)<label><input type="checkbox" name="listed" value="1" @checked($t['listed'])> Published in the gallery</label>
@endif
@foreach($filters as $k => $label)<label><input type="checkbox" name="filters[]" value="{{ $k }}" @checked(in_array($k, $t['filter_keys'], true))> {{ $label }}</label>
@endforeach
<label>Version <select name="pinned_version"><option value="">Newest ready</option>@foreach($t['versions'] as $v)<option value="{{ $v }}" @selected($t['pinned'] === $v)>{{ $v }}</option>@endforeach</select></label>
<button class="btn small">{{ $canPublish ? 'Save' : 'Save draft' }}</button></form>
@else<span class="tiny">Published: only a publisher can change it.</span>
@endif
<form method="POST" action="{{ route('ra.admin.theme-catalogue.check', $t['slug']) }}">@csrf<button class="btn small light">Run preview check</button></form>
</td>
@if($admin && $store)<td><form method="POST" action="{{ route('ra.admin.theme-catalogue.price', $t['slug']) }}" class="tc-price">@csrf
<label>Section <select name="tier"><option value="standard" @selected($pr['tier'] === 'standard')>Standard (included)</option><option value="premium" @selected($pr['tier'] === 'premium')>Premium (paid)</option></select></label>
<label>Price £ <input name="price" type="number" min="0" max="10000" step="0.01" value="{{ number_format(($pr['price'] ?? 0) / 100, 2, '.', '') }}" style="width:110px"></label>
<button class="btn small light">Save</button></form></td>
@endif
</tr>
@endforeach
</tbody></table></div>

@if($admin && $store)
<div class="card" id="tc-licences"><h2>Website licences</h2>
<p class="sub">The £{{ number_format(\App\Services\RaCommercialSettings::get('website_price_pence') / 100, 2) }} licence includes one standard design. Grant it at no charge to a shop that already pays for its website.</p>
<form method="POST" action="{{ route('ra.admin.theme-licences.grant') }}">@csrf
<label>Shop <select name="shop" required>@foreach($shops as $sh)<option value="{{ $sh->id }}">{{ $sh->name }}</option>@endforeach</select></label>
<label>Reason <input name="note" maxlength="300" required placeholder="e.g. existing website customer since 2024"></label>
<button class="btn small">Grant licence</button></form>
<table><thead><tr><th>Shop</th><th>Source</th><th>Amount</th><th>Note</th><th>Date</th></tr></thead><tbody>
@forelse($licences as $l)<tr><td>{{ $l->shop_name }}</td><td>{{ $l->source }}</td><td>£{{ number_format($l->amount_pence / 100, 2) }}</td><td>{{ $l->note }}</td><td>{{ \Illuminate\Support\Carbon::parse($l->created_at)->format('j M Y') }}</td></tr>
@empty<tr><td colspan="5">No licences yet.</td></tr>
@endforelse</tbody></table></div>
<div class="card" id="tc-orders"><h2>Recent theme orders</h2>
<table><thead><tr><th>#</th><th>Shop</th><th>Design</th><th>Total</th><th>Payment</th><th>Status</th></tr></thead><tbody>
@forelse($orders as $o)<tr><td>{{ $o->id }}</td><td>{{ $o->shop_name }}</td><td>{{ $o->theme_slug }} {{ $o->version }}</td><td>£{{ number_format($o->total_pence / 100, 2) }}</td><td>{{ $o->provider ?? '—' }}</td>
<td>@if($o->status === 'needs_refund')<span class="pill rejected">Needs refund</span>
<form method="POST" action="{{ route('ra.admin.theme-orders.refund', $o->id) }}">@csrf<label><input type="checkbox" name="confirm" value="1"> Refund £{{ number_format($o->total_pence / 100, 2) }}</label> <button class="btn small light">Refund</button></form>
@else{{ $o->status }}@endif</td></tr>
@empty<tr><td colspan="6">No orders yet.</td></tr>
@endforelse</tbody></table></div>
@endif

@if($admin)
<div class="card" id="tc-roles"><h2>Gallery roles</h2>
<p class="sub">Publisher: a Soft Access developer who may publish and update themes in the gallery (nothing else). Drafts and checks: the CRM agent's account, which can prepare drafts and run checks but never publish. Platform staff accounts only.</p>
<form method="POST" action="{{ route('ra.admin.theme-roles.grant') }}">@csrf
<label>Account email <input name="email" type="email" required maxlength="190"></label>
<label>Role <select name="role">@foreach(\App\Services\RaThemeGallery::ROLES as $k => $label)<option value="{{ $k }}">{{ $label }}</option>@endforeach</select></label>
<button class="btn small">Save role</button></form>
<table><tbody>@forelse($galleryRoles as $g)<tr><td>{{ $g->name }} ({{ $g->email }})</td><td>{{ \App\Services\RaThemeGallery::ROLES[$g->role] ?? $g->role }}</td>
<td><form method="POST" action="{{ route('ra.admin.theme-roles.revoke', $g->user_id) }}">@csrf<button class="btn small light">Remove</button></form></td></tr>
@empty<tr><td>No gallery roles yet.</td></tr>
@endforelse</tbody></table></div>
@endif

<div class="card" id="tc-history"><h2>Publication history</h2>
<table><thead><tr><th>When</th><th>Theme</th><th>Version</th><th>Action</th><th>By</th></tr></thead><tbody>
@forelse($history as $h)<tr><td>{{ \Illuminate\Support\Carbon::parse($h->created_at)->format('j M Y H:i') }}</td><td>{{ $h->slug }}</td><td>{{ $h->version }}</td>
<td>{{ str_replace('_', ' ', $h->action) }}</td><td>{{ $h->actor_name }} ({{ $h->actor_role }})</td></tr>
@empty<tr><td colspan="5">Nothing yet.</td></tr>
@endforelse</tbody></table></div>
@endsection
