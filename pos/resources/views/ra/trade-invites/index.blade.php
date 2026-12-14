@extends('ra.layout')
@section('title', 'Invited shops')
@section('topbar', 'Invited shops')
@section('content')
@php $stage = fn ($i) => \App\Services\RaTradeInvites::stage($i); @endphp
<style>.ti-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:12px}.ti-link{display:flex;gap:8px}.ti-link input{flex:1;font-family:monospace}.ti-actions{display:flex;gap:6px;flex-wrap:wrap}.ti-actions form{margin:0}</style>
<div class="pagehead"><div><span class="eyebrow">Trade</span><h1>Invited shops</h1>
<p class="sub">Invite retailers you supply. They get Repair Access POS free, set their own password and look after their own shop. You can pause or restore an invited shop's till here. That never closes their account or affects their paid services.</p></div></div>
<div class="card tiny" id="ti-repairs">Trade repairs: your invited shops can book trade repairs only with you, at your own trade repair prices.
@if($repairProvider && auth()->user()->ra_role === 'owner') <a href="{{ route('ra.trade.services.manage', $repairProvider) }}">Set your trade repair prices</a>.@elseif(!$repairProvider) You do not offer trade repairs yet, so they cannot book any.@endif</div>
@if($errors->any())<div class="notice error" role="alert"><ul>@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif
@if($newLink)
<div class="card" id="ti-new-link"><h2>Setup link</h2><p class="tiny">Send this link to the shop owner yourself. It works once and is shown only now. Resend makes a new link if it is lost.</p>
<div class="ti-link"><input id="ti-link" readonly value="{{ $newLink }}" aria-label="Setup link"><button class="btn small" type="button" onclick="navigator.clipboard&&navigator.clipboard.writeText(document.getElementById('ti-link').value)">Copy</button>
<a class="btn small secondary" id="ti-whatsapp" target="_blank" rel="noopener" href="https://wa.me/?text={{ rawurlencode($traderName.' has invited your shop to Repair Access POS (free). Set up your account here: '.$newLink) }}">Share on WhatsApp</a></div>
<p class="tiny">WhatsApp opens with the message ready; you choose who to send it to. Nothing is sent by Repair Access.</p></div>
@endif

<div class="card">
<h2>Invite a shop</h2>
<p class="tiny">Only an email is needed, or leave the email empty to get a link to share on WhatsApp. Anything else is optional: the owner checks it and fills in what is missing when they sign up. We check for an existing account first. {{ $emailing ? 'With an email, the owner is emailed the setup link.' : 'Email is switched off here, so you will get the setup link to pass on.' }}</p>
<form method="post" action="{{ route('ra.trade-invites.store') }}" class="ti-grid">@csrf
<div class="field"><label for="ti-email">Owner's email (empty = share a link)</label><input id="ti-email" name="email" type="email" maxlength="190" value="{{ old('email') }}"></div>
<div class="field"><label for="ti-shop">Shop name (optional)</label><input id="ti-shop" name="shop_name" maxlength="160" value="{{ old('shop_name') }}"></div>
<div class="field"><label for="ti-owner">Owner's name (optional)</label><input id="ti-owner" name="owner_name" maxlength="100" value="{{ old('owner_name') }}"></div>
<div class="field"><label for="ti-phone">Phone (optional)</label><input id="ti-phone" name="phone" maxlength="40" value="{{ old('phone') }}"></div>
<div class="field"><label for="ti-address">Address (optional)</label><input id="ti-address" name="address" maxlength="255" value="{{ old('address') }}"></div>
<div class="field"><label for="ti-city">Town (optional)</label><input id="ti-city" name="city" maxlength="100" value="{{ old('city') }}"></div>
<div class="field"><label for="ti-postcode">Postcode (optional)</label><input id="ti-postcode" name="postcode" maxlength="20" value="{{ old('postcode') }}"></div>
<div class="field"><label>&nbsp;</label><button class="btn small" type="submit">Create invite</button></div>
</form>
</div>

<div class="card">
<h2>Your invited shops</h2>
<div class="table-wrap"><table><thead><tr><th>Shop</th><th>Owner</th><th>Onboarding</th><th>Till</th><th></th></tr></thead><tbody>
@forelse($invites as $i)
@php $link = $i->ra_shop_id ? ($links[$i->ra_shop_id] ?? null) : null; @endphp
<tr>
<td>{{ $link->shop_name ?? ($i->shop_name ?: 'Owner adds at sign-up') }}</td>
<td>{{ $i->owner_name }}<br><span class="tiny">{{ $i->email ?: 'Shared link' }}</span></td>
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

@if($buying)
@php $money = fn ($p) => '£'.number_format($p / 100, 2); $lineNames = \App\Services\RaTradeLines::NAMES; @endphp
<div class="card" id="ti-offers">
<h2>What each shop can order from you</h2>
<p class="tiny">Tick what each shop may buy and choose its price list. With no list, your trade price is used (your retail price if a product has no trade price). Your own counter and retail prices do not change.</p>
<div class="table-wrap"><table><thead><tr><th>Shop</th><th>Can order</th><th>Price list</th><th></th></tr></thead><tbody>
@forelse($links as $l)
<tr><form method="post" action="{{ route('ra.trade-buying.offer', $l->ra_shop_id) }}">@csrf
<td>{{ $l->shop_name }}</td>
<td>@foreach(\App\Services\RaTradeBuying::OFFERS as $line => $col)<label class="tiny" style="margin-right:10px"><input type="checkbox" name="lines[]" value="{{ $line }}" @checked($l->{$col})> {{ $lineNames[$line] === 'Device' ? 'Devices' : $lineNames[$line] }}</label>@endforeach</td>
<td><select name="price_list_id" aria-label="Price list for {{ $l->shop_name }}"><option value="">Trade price</option>@foreach($priceLists as $pl)<option value="{{ $pl->id }}" @selected((int) $l->price_list_id === (int) $pl->id)>{{ $pl->name }}</option>@endforeach</select></td>
<td><button class="btn small" type="submit">Save</button></td>
</form></tr>
@empty<tr><td colspan="4" class="empty">Shops appear here once they finish set-up.</td></tr>@endforelse
</tbody></table></div>
</div>

<div class="card" id="ti-orders">
<h2>Trade orders from your shops</h2>
<p class="tiny">Orders are requests. Accepting one records your answer only: it does not move stock, raise an invoice or take a payment.</p>
@forelse($orders as $o)
<div class="card" style="margin:8px 0">
<strong>#{{ $o->id }} · {{ $o->buyer_name }}</strong> · {{ \Illuminate\Support\Carbon::parse($o->created_at)->format('j M H:i') }}
<span class="pill {{ $o->status === 'accepted' ? 'approved' : ($o->status === 'requested' ? 'pending' : 'rejected') }}">{{ ucfirst($o->status) }}</span>
@if($o->price_list_name)<span class="tiny">· {{ $o->price_list_name }}</span>@endif
<div class="table-wrap"><table><thead><tr><th>Item</th><th>Type</th><th>Qty</th><th>Each</th><th>Total</th></tr></thead><tbody>
@foreach($o->lines as $ln)<tr><td>{{ $ln->name }} <span class="tiny">{{ $ln->sku }}</span></td><td>{{ $lineNames[$ln->line] ?? $ln->line }}</td><td>{{ $ln->quantity }}</td><td>{{ $money($ln->unit_price_pence) }}</td><td>{{ $money($ln->line_total_pence) }}</td></tr>@endforeach
<tr><td colspan="4"><strong>Order total</strong></td><td><strong>{{ $money($o->total_pence) }}</strong></td></tr>
</tbody></table></div>
@if($o->buyer_note)<p class="tiny">Note: {{ $o->buyer_note }}</p>@endif
@if($o->status === 'requested')
<form method="post" action="{{ route('ra.trade-buying.decide', $o->id) }}" class="ti-actions">@csrf
<input name="trader_note" maxlength="1000" placeholder="Note to the shop (optional)" aria-label="Note to the shop">
<button class="btn small" name="decision" value="accepted" type="submit">Accept</button>
<button class="btn small secondary" name="decision" value="rejected" type="submit">Decline</button></form>
@elseif($o->trader_note)<p class="tiny">Your note: {{ $o->trader_note }}</p>@endif
</div>
@empty<p class="empty">No trade orders yet.</p>@endforelse
</div>
@endif
@endsection
