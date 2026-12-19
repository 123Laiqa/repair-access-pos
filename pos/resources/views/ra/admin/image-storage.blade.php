@extends('ra.layout')
@section('title', 'Image storage')
@section('topbar', 'Image storage')
@section('content')
<div class="pagehead"><div><div class="eyebrow">Super Admin</div><h1>Image storage</h1>
<p class="sub">Shops' item photos are stored on Repair Access's ImageKit account, one folder per shop ({{ config('ra_image_storage.root_folder') }}/shop-ID/products), not on the POS server.</p></div></div>
@if(session('status'))<div class="alert success">{{ session('status') }}</div>@endif
@if($errors->any())<div class="alert error">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
<div class="card"><h2>ImageKit keys</h2>
<form method="POST" action="{{ route('ra.admin.image-storage.save') }}" class="form-grid">@csrf
<label>Public key<input name="public_key" value="{{ $settings->public_key ?? '' }}" required></label>
<label>Private key<input name="private_key" type="password" autocomplete="off" placeholder="{{ ($settings->private_key_encrypted ?? null) ? 'Saved. Leave blank to keep' : '' }}"></label>
<label>URL endpoint<input name="url_endpoint" value="{{ $settings->url_endpoint ?? '' }}" placeholder="https://ik.imagekit.io/your_id" required></label>
<div><button class="btn" type="submit">Save</button></div></form>
<p class="tiny">From ImageKit → Developer options → API keys. The private key is stored encrypted and never shown again.</p></div>
<div class="card"><h2>Add-on</h2>
<p>Image storage add-on: £{{ number_format($addonPence / 100, 2) }} a month (change it in Commercial settings). {{ config('ra_image_storage.addon_enabled') ? 'Switched on.' : 'Switched off: storage is free for every shop.' }} Charging shops is not connected to billing yet and needs Taswar's yes.</p></div>
<div class="card"><h2>Usage per shop</h2><div class="table-wrap"><table><thead><tr><th>Shop</th><th>Photos</th><th>Storage</th><th>Add-on at current price</th></tr></thead><tbody>
@forelse($usage as $u)<tr><td>{{ $u->name ?? 'Shop '.$u->ra_shop_id }}</td><td>{{ number_format($u->photos) }}</td><td>{{ number_format($u->bytes / 1048576, 1) }} MB</td><td>£{{ number_format($addonPence / 100, 2) }} / month</td></tr>
@empty<tr><td colspan="4">No photos stored yet.</td></tr>@endforelse
</tbody></table></div></div>
@endsection
