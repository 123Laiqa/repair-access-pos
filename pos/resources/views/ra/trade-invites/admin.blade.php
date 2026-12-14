@extends('ra.layout')
@section('title', 'Invited shop pricing')
@section('topbar', 'Invited shop pricing')
@section('content')
@php $label = fn ($p) => \App\Services\RaTradeInviteTerms::label($p === null ? null : (int) $p); $presets = \App\Services\RaTradeInviteTerms::PRESETS; @endphp
<style>.ip-row{display:flex;gap:8px;flex-wrap:wrap;align-items:center}.ip-row form{margin:0;display:flex;gap:6px;flex-wrap:wrap;align-items:center}.ip-row input[type=number]{width:110px}</style>
<div class="pagehead"><div><span class="eyebrow">Super Admin</span><h1>Invited shop pricing</h1>
<p class="sub">Choose which traders may invite shops and the core POS monthly price their invitations offer. Traders send the offer but cannot change it. Shop owners see the price before signing up. This only records the offer: nobody is charged and no plan or billing is switched on here. Website, marketing and app add-ons stay separate.</p></div></div>
@if($errors->any())<div class="notice error" role="alert"><ul>@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif

<div class="card" id="ip-traders">
<h2>Traders</h2>
<p class="tiny">A trader with no setting may invite shops for free. A new price applies to new invitations only.</p>
<div class="table-wrap"><table><thead><tr><th>Trader</th><th>Current</th><th>Change</th></tr></thead><tbody>
@forelse($traders as $t)
@php $cur = (int) ($t->default_monthly_pence ?? 0); $allowed = $t->invites_allowed === null ? true : (bool) $t->invites_allowed; @endphp
<tr><td>{{ $t->name }}</td><td>{{ $allowed ? 'Can invite' : 'Invites off' }} · {{ $label($cur) }}</td>
<td><form method="post" action="{{ route('ra.trade-invite-terms.trader', $t->id) }}" class="ip-row">@csrf
<label class="tiny"><input type="checkbox" name="invites_allowed" value="1" @checked($allowed)> Can invite</label>
<label class="tiny" title="Lets this trader offer existing POS shops a sponsored transfer. The shop owner must still opt in separately."><input type="checkbox" name="sponsored_transfers_allowed" value="1" @checked((bool) ($t->sponsored_transfers_allowed ?? false))> Sponsored transfers</label>
<select name="tier" aria-label="Price for {{ $t->name }}">@foreach($presets as $p => $name)<option value="{{ $p }}" @selected($cur === $p)>{{ $name }}</option>@endforeach<option value="custom" @selected(!array_key_exists($cur, $presets))>Custom</option></select>
<input type="number" name="custom_pounds" min="0" max="500" step="0.01" placeholder="£ custom" aria-label="Custom monthly price for {{ $t->name }}" value="{{ array_key_exists($cur, $presets) ? '' : number_format($cur / 100, 2, '.', '') }}">
<button class="btn small" type="submit">Save</button></form></td></tr>
@empty<tr><td colspan="3" class="empty">No approved trade shops.</td></tr>@endforelse
</tbody></table></div>
</div>

<div class="card" id="ip-open">
<h2>Open invites</h2>
<p class="tiny">Change the price on one invite before it is accepted. If the owner already has the page open, they are shown the new price and asked to accept again.</p>
<div class="table-wrap"><table><thead><tr><th>Invite</th><th>Trader</th><th>Shop</th><th>Price</th><th>Change for this shop</th></tr></thead><tbody>
@forelse($open as $i)
<tr><td>{{ $i->id }}</td><td>{{ $i->trader_name }}</td><td>{{ $i->shop_name ?: ($i->email ?: 'Shared link') }}</td>
<td>{{ $label($i->offer_monthly_pence ?? 0) }} <span class="tiny">{{ $i->offer_source === 'override' ? '(set for this shop)' : '(trader default)' }}</span></td>
<td><form method="post" action="{{ route('ra.trade-invite-terms.invite', $i->id) }}" class="ip-row">@csrf
<select name="tier" aria-label="Price for invite {{ $i->id }}"><option value="default">Trader default</option>@foreach($presets as $p => $name)<option value="{{ $p }}">{{ $name }}</option>@endforeach<option value="custom">Custom</option></select>
<input type="number" name="custom_pounds" min="0" max="500" step="0.01" placeholder="£ custom" aria-label="Custom price for invite {{ $i->id }}">
<button class="btn small secondary" type="submit">Set price</button></form></td></tr>
@empty<tr><td colspan="5" class="empty">No open invites.</td></tr>@endforelse
</tbody></table></div>
</div>

<div class="card" id="ip-accepted">
<h2>Accepted shops</h2>
<p class="tiny">The price each owner accepted. It is never changed from here.</p>
<div class="table-wrap"><table><thead><tr><th>Shop</th><th>Trader</th><th>Accepted price</th><th>Accepted</th></tr></thead><tbody>
@forelse($accepted as $l)
<tr><td>{{ $l->shop_name }}</td><td>{{ $l->trader_name }}</td><td>{{ $label($l->core_monthly_pence ?? 0) }}</td><td>{{ $l->core_terms_accepted_at ? \Illuminate\Support\Carbon::parse($l->core_terms_accepted_at)->format('j M Y H:i') : '—' }}</td></tr>
@empty<tr><td colspan="4" class="empty">No invited shops yet.</td></tr>@endforelse
</tbody></table></div>
</div>
@endsection
