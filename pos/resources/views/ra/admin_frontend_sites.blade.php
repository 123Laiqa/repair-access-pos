@extends('ra.layout')
@section('title','Shop POS addresses')
@section('topbar','Shop POS addresses')
@section('content')
<style>.form-grid>.btn,.form-grid>button{grid-column:1/-1;justify-self:start;width:auto}.ra-check{display:flex!important;align-items:center;gap:10px;font-weight:600;margin:4px 0}.ra-check input{width:18px!important;height:18px!important;margin:0;flex:none}.ra-actions{display:flex;flex-wrap:wrap;gap:6px}.ra-actions form{margin:0}.ra-muted{color:#64748b;font-size:13px}</style>
<div class="pagehead"><div><div class="eyebrow">Super admin</div><h1>Shop POS addresses</h1>
<p class="sub">Give a shop the POS on its own address (for example pos.theirshop.co.uk). Their cPanel holds only a small forwarding file and their look (colours, logo). The POS, database and customer records stay on our server.</p></div></div>
@if(session('message'))<div class="notice">{{ session('message') }}</div>@endif
@if($errors->any())<div class="notice">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif

<div class="card"><h2>Add an address</h2>
<form method="POST" action="{{ route('ra.admin.frontend.store') }}" class="form-grid">@csrf
<div class="field"><label for="fs-host">Address</label><input id="fs-host" name="host" value="{{ old('host') }}" placeholder="pos.halifaxrepairs.co.uk" required maxlength="190"></div>
<div class="field"><label for="fs-shop">Shop</label><select id="fs-shop" name="ra_shop_id" required>@foreach($shops as $s)<option value="{{ $s->id }}" @selected(old('ra_shop_id') == $s->id)>{{ $s->name }} (#{{ $s->id }})</option>@endforeach</select></div>
<div class="field"><label for="fs-branch">Main branch (optional)</label><select id="fs-branch" name="default_branch_id"><option value="">First active branch</option>@foreach($branches as $shopId => $list)<optgroup label="Shop #{{ $shopId }}">@foreach($list as $b)<option value="{{ $b->id }}">{{ $b->name }}</option>@endforeach</optgroup>@endforeach</select></div>
<div class="field"><label for="fs-notes">Notes</label><input id="fs-notes" name="notes" value="{{ old('notes') }}" maxlength="500" placeholder="Who set it up, cPanel login holder…"></div>
<label class="ra-check"><input type="checkbox" name="storefront_enabled" value="1" @checked(old('storefront_enabled'))> Also show the shop’s customer website on the home page</label>
<button class="btn">Add address</button></form></div>

<div class="card"><h2>Addresses</h2><div class="table-wrap"><table class="stack"><thead><tr><th>Address</th><th>Shop</th><th>Status</th><th>Last used</th><th>Actions</th></tr></thead><tbody>
@forelse($sites as $s)<tr>
<td><a href="https://{{ $s->host }}/login" target="_blank" rel="noopener">{{ $s->host }}</a><div class="ra-muted">{{ $s->storefront_enabled ? 'POS + customer website' : 'POS only' }}@if($s->preview_only ?? false) · preview only (no requests)@endif · look v{{ $s->assets_version }}@if($s->notes) · {{ $s->notes }}@endif</div></td>
<td>{{ $s->shop_name }}<div class="ra-muted">{{ $s->branch_name ?? 'first active branch' }}@if($s->shop_status !== 'approved') · shop not approved @endif</div></td>
<td>{{ $s->status === 'active' ? 'On' : ($s->status === 'released' ? 'Released for website' : 'Off') }}@if($s->active_branches === 0)<div class="pill pending" data-not-ready>Not ready: no active branch</div>
@elseif($s->main_inactive)<div class="pill pending" data-not-ready>Not ready: main branch is inactive</div>
@endif</td>
<td class="ra-muted">{{ $s->last_seen_at ? \Illuminate\Support\Carbon::parse($s->last_seen_at)->diffForHumans() : 'not yet' }}</td>
<td><div class="ra-actions">
<a class="btn" href="{{ route('ra.admin.frontend.package', $s->id) }}">Download package</a>
@foreach(($s->status === 'active' ? [['disable','Switch off']] : [['enable','Switch on']]) as [$a,$l])<form method="POST" action="{{ route('ra.admin.frontend.update', $s->id) }}">@csrf<button class="btn" name="action" value="{{ $a }}">{{ $l }}</button></form>@endforeach
@if($s->status === 'disabled')<form method="POST" action="{{ route('ra.admin.frontend.update', $s->id) }}" onsubmit="return confirm('Release {{ $s->host }} so the shop can add it as its customer website domain? It stops being a POS address. Switch on undoes this.')">@csrf<button class="btn" name="action" value="release" title="Use this when a customer website address was added here by mistake">Release for website</button></form>@endif
<form method="POST" action="{{ route('ra.admin.frontend.update', $s->id) }}">@csrf<button class="btn" name="action" value="{{ $s->storefront_enabled ? 'storefront_off' : 'storefront_on' }}">{{ $s->storefront_enabled ? 'Hide customer website' : 'Show customer website' }}</button></form>
@if($s->storefront_enabled)<form method="POST" action="{{ route('ra.admin.frontend.update', $s->id) }}">@csrf<button class="btn" name="action" value="{{ ($s->preview_only ?? false) ? 'preview_off' : 'preview_on' }}">{{ ($s->preview_only ?? false) ? 'Take requests' : 'Preview only' }}</button></form>@endif
<form method="POST" action="{{ route('ra.admin.frontend.update', $s->id) }}">@csrf<button class="btn" name="action" value="assets">Refresh look</button></form>
@if($s->active_branches === 0)<details class="ra-first-branch"><summary class="btn">Add first branch</summary>
<form method="POST" action="{{ route('ra.admin.frontend.first-branch', $s->id) }}" class="form-grid">@csrf
<div class="field"><label>Branch name<input name="name" required maxlength="120"></label></div>
<div class="field"><label>Address<input name="address" maxlength="190"></label></div>
<div class="field"><label>Town<input name="city" maxlength="120"></label></div>
<div class="field"><label>Postcode<input name="postcode" maxlength="12"></label></div>
<div class="field"><label>Phone<input name="phone" maxlength="40"></label></div>
<p class="ra-muted">Only for {{ $s->shop_name }}. It becomes the main branch for {{ $s->host }}.</p>
<button class="btn">Add branch</button></form></details>
@endif
<form method="POST" action="{{ route('ra.admin.frontend.update', $s->id) }}" onsubmit="return confirm('Make a new key? The POS on {{ $s->host }} stops working until the new package is uploaded there.')">@csrf<button class="btn" name="action" value="rotate">New key</button></form>
</div></td></tr>
@empty<tr><td colspan="5">No shop addresses yet.</td></tr>@endforelse
</tbody></table></div>
<p class="ra-muted">Requests from each address are signed with its own key and sent to {{ $origin }}. {{ $legacyHost }} also keeps working through its original set-up.</p></div>

<div class="card"><h2>How to install on a shop’s cPanel</h2><ol>
<li>In the shop’s cPanel, create the subdomain (for example pos.theirshop.co.uk) and run AutoSSL so it has HTTPS.</li>
<li>Download the package above and upload everything in it to that subdomain’s folder, then extract it. Keep <code>ra-config.php</code> private.</li>
<li>Open https://the-address/login. You should see the shop’s POS sign-in. Staff of other shops cannot sign in there.</li>
<li>To change the shop’s look, edit <code>site-assets/custom.css</code> (and add a logo) on their cPanel, then press “Refresh look”. Bigger page changes are made on our side for that shop only.</li>
</ol></div>
@endsection
