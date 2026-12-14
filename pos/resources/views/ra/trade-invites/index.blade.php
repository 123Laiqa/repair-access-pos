@extends('ra.layout')
@section('title', 'Invited shops')
@section('topbar', 'Invited shops')
@section('content')
@php $stage = fn ($i) => \App\Services\RaTradeInvites::stage($i); @endphp
<style>.ti-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:12px}.ti-link{display:flex;gap:8px}.ti-link input{flex:1;font-family:monospace}.ti-actions{display:flex;gap:6px;flex-wrap:wrap}.ti-actions form{margin:0}</style>
<div class="pagehead"><div><span class="eyebrow">Trade</span><h1>Invited shops</h1>
<p class="sub">Invite retailers you supply. They get Repair Access POS free, set their own password and look after their own shop. You can pause or restore an invited shop's till here. That never closes their account or affects their paid services.</p></div></div>
@if($errors->any())<div class="notice error" role="alert"><ul>@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif
@if($newLink)
<div class="card" id="ti-new-link"><h2>Setup link</h2><p class="tiny">Send this link to the shop owner yourself. It works once and is shown only now. Resend makes a new link if it is lost.</p>
<div class="ti-link"><input id="ti-link" readonly value="{{ $newLink }}" aria-label="Setup link"><button class="btn small" type="button" onclick="navigator.clipboard&&navigator.clipboard.writeText(document.getElementById('ti-link').value)">Copy</button></div></div>
@endif

<div class="card">
<h2>Invite a shop</h2>
<p class="tiny">We check for an existing account first. {{ $emailing ? 'The owner is emailed a setup link.' : 'Email is switched off here, so you will get the setup link to pass on.' }}</p>
<form method="post" action="{{ route('ra.trade-invites.store') }}" class="ti-grid">@csrf
<div class="field"><label for="ti-shop">Shop name</label><input id="ti-shop" name="shop_name" maxlength="160" required value="{{ old('shop_name') }}"></div>
<div class="field"><label for="ti-owner">Owner's name</label><input id="ti-owner" name="owner_name" maxlength="100" required value="{{ old('owner_name') }}"></div>
<div class="field"><label for="ti-email">Owner's email</label><input id="ti-email" name="email" type="email" maxlength="190" required value="{{ old('email') }}"></div>
<div class="field"><label for="ti-phone">Phone (optional)</label><input id="ti-phone" name="phone" maxlength="40" value="{{ old('phone') }}"></div>
<div class="field"><label for="ti-address">Address (optional)</label><input id="ti-address" name="address" maxlength="255" value="{{ old('address') }}"></div>
<div class="field"><label for="ti-city">Town (optional)</label><input id="ti-city" name="city" maxlength="100" value="{{ old('city') }}"></div>
<div class="field"><label for="ti-postcode">Postcode (optional)</label><input id="ti-postcode" name="postcode" maxlength="20" value="{{ old('postcode') }}"></div>
<div class="field"><label>&nbsp;</label><button class="btn small" type="submit">Invite shop</button></div>
</form>
</div>

<div class="card">
<h2>Your invited shops</h2>
<div class="table-wrap"><table><thead><tr><th>Shop</th><th>Owner</th><th>Onboarding</th><th>Till</th><th></th></tr></thead><tbody>
@forelse($invites as $i)
@php $link = $i->ra_shop_id ? ($links[$i->ra_shop_id] ?? null) : null; @endphp
<tr>
<td>{{ $link->shop_name ?? $i->shop_name }}</td>
<td>{{ $i->owner_name }}<br><span class="tiny">{{ $i->email }}</span></td>
<td><span class="pill {{ $i->status === 'accepted' ? 'approved' : ($i->status === 'cancelled' ? 'rejected' : 'pending') }}">{{ $stage($i) }}</span>
@if($i->status === 'sent')<br><span class="tiny">Sent {{ $i->send_count }}× · expires {{ \Illuminate\Support\Carbon::parse($i->expires_at)->format('j M H:i') }}</span>@endif</td>
<td>@if($link)
<form method="post" action="{{ route('ra.trade-invites.pos', $link->ra_shop_id) }}">@csrf<input type="hidden" name="pos_enabled" value="{{ $link->pos_enabled ? 0 : 1 }}">
<span class="pill {{ $link->pos_enabled ? 'approved' : 'rejected' }}">{{ $link->pos_enabled ? 'On' : 'Paused' }}</span>
<button class="btn small {{ $link->pos_enabled ? 'secondary' : '' }}" type="submit">{{ $link->pos_enabled ? 'Pause till' : 'Turn till on' }}</button></form>
@else<span class="tiny">After set-up</span>@endif</td>
<td>@if($i->status === 'sent')<div class="ti-actions">
<form method="post" action="{{ route('ra.trade-invites.resend', $i->id) }}">@csrf<button class="btn small secondary" type="submit">Resend</button></form>
<form method="post" action="{{ route('ra.trade-invites.cancel', $i->id) }}">@csrf<button class="btn small secondary" type="submit">Cancel</button></form></div>@endif</td>
</tr>
@empty<tr><td colspan="5" class="empty">No invited shops yet.</td></tr>@endforelse
</tbody></table></div>
</div>
@endsection
