@extends('ra.layout')
@section('title', 'Accounts and resell')
@section('topbar', 'Accounts and resell')
@section('content')
@php $m = fn ($p) => '£'.number_format($p / 100, 2); @endphp
<div class="pagehead"><div><div class="eyebrow">Super Admin</div><h1>Accounts and resell</h1>
<p class="sub">Paste the keys for Repair Access's own accounts here after signing up with each provider. Secret keys are stored encrypted and never shown again; leave a secret box blank to keep what is saved. Never send keys in chat.</p></div></div>
@if(session('status'))<div class="alert success">{{ session('status') }}</div>@endif
@if($errors->any())<div class="alert error">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif

@foreach(['Priority accounts' => $priority, 'Video makers' => $video, 'Other accounts (run through Repair Access)' => $others] as $title => $slots)
<h2>{{ $title }}</h2>
@if($title === 'Video makers')<p class="sub">Saving a key here switches nothing on and spends nothing. Set your price for each one under Resell to shops, further down.</p>@endif
@foreach($slots as $s)
<details class="card" @if(!$s['configured'] && $s['priority'] < 20) open @endif>
<summary><strong>{{ $s['name'] }}</strong> · <span class="badge {{ $s['configured'] ? 'ok' : '' }}">{{ $s['configured'] ? 'Saved' : 'Not set up' }}</span>@if($s['updated_at']) <span class="tiny">updated {{ \Carbon\Carbon::parse($s['updated_at'])->format('j M Y H:i') }}</span>@endif</summary>
<p class="tiny">{{ $s['why'] }}</p>
@if(!empty($s['manage_route']) && \Illuminate\Support\Facades\Route::has($s['manage_route']))
<p><a class="btn soft" href="{{ route($s['manage_route']) }}">Set up on its own page</a></p>
@elseif(!empty($s['manage_route']))
<p class="tiny">Set up on its own page once that feature is switched on.</p>
@else
<form method="POST" action="{{ route('ra.admin.platform-accounts.save', $s['key']) }}" autocomplete="off">@csrf
<div class="form-grid">
@foreach($s['fields_state'] as $f => $field)
<div class="field"><label for="pa-{{ $s['key'] }}-{{ $f }}">{{ $field['label'] }}</label>
@if($field['type'] === 'plain')<input id="pa-{{ $s['key'] }}-{{ $f }}" name="{{ $f }}" value="{{ $field['value'] }}" maxlength="300">
@elseif($field['type'] === 'text')<textarea id="pa-{{ $s['key'] }}-{{ $f }}" name="{{ $f }}" rows="3" placeholder="{{ $field['saved'] ? 'Saved. Leave blank to keep' : '' }}"></textarea>
@else<input id="pa-{{ $s['key'] }}-{{ $f }}" name="{{ $f }}" type="password" autocomplete="new-password" placeholder="{{ $field['saved'] ? 'Saved. Leave blank to keep' : '' }}">@endif
</div>
@endforeach
</div>
<button class="btn" type="submit">Save</button>
</form>
@if($s['updated_at'])<form method="POST" action="{{ route('ra.admin.platform-accounts.forget', $s['key']) }}" onsubmit="return confirm('Remove all saved keys for {{ $s['name'] }}?')" style="margin-top:8px">@csrf<button class="btn soft small" type="submit">Remove keys</button></form>@endif
@endif
</details>
@endforeach
@endforeach

<h2>Resell to shops</h2>
<div class="card">
<p>Shops switch these on in the POS (Repair Access services) without signing up anywhere. Set your price per unit and the most a shop can use each month; shops get a warning at {{ config('ra_platform_accounts.warn_at_percent') }}% and the service pauses at the cap. {{ $resellOn ? 'Shops can see this page.' : 'Switched off: shops cannot see it yet (RA_RESELL).' }} No usage is charged yet: billing for resold services needs your yes.</p>
<div class="table-wrap"><table class="table"><thead><tr><th>Service</th><th>Account</th><th>Your price per unit (£)</th><th>Monthly cap per shop</th><th>On</th><th></th></tr></thead><tbody>
@foreach($resell as $k => $s)
<tr><form method="POST" action="{{ route('ra.admin.platform-accounts.service', $k) }}">@csrf
<td><strong>{{ $s['name'] }}</strong><div class="tiny">per {{ $s['unit'] }} · {{ $s['note'] }}</div>
@if(!empty($s['needs_terms']))<label class="check-row tiny"><input type="checkbox" name="terms_confirmed" value="1" @checked($s['terms_confirmed'])> I have the provider's written OK to resell</label>@endif</td>
<td>{!! $s['account_ready'] ? '<span class="badge ok">Keys saved</span>' : '<span class="badge">Keys needed</span>' !!}</td>
<td><input name="price" inputmode="decimal" pattern="[0-9]{1,6}(\.[0-9]{1,2})?" value="{{ number_format($s['price_pence'] / 100, 2, '.', '') }}" style="max-width:110px"></td>
<td><input name="default_cap" type="number" min="0" value="{{ $s['default_cap'] }}" style="max-width:110px"></td>
<td>@if(!empty($s['building']))<span class="tiny">Off: shop screen not built yet</span>@else<input type="checkbox" name="enabled" value="1" @checked($s['enabled']) aria-label="Offer {{ $s['name'] }} to shops">@endif</td>
<td><button class="btn soft small" type="submit">Save</button></td>
</form></tr>
@endforeach
</tbody></table></div>
</div>
<div class="card"><h2>Usage this month</h2>
<div class="table-wrap"><table class="table"><thead><tr><th>Shop</th><th>Service</th><th>Used</th><th>Warned</th></tr></thead><tbody>
@forelse($usage as $u)<tr><td>{{ $u->name ?? 'Shop '.$u->ra_shop_id }}</td><td>{{ \App\Services\RaResell::SERVICES[$u->service]['name'] ?? $u->service }}</td><td>{{ number_format($u->units) }}</td><td>{{ $u->warned_at ? 'Yes' : '' }}</td></tr>
@empty<tr><td colspan="4">No usage yet this month.</td></tr>@endforelse
</tbody></table></div></div>

<h2>Who connects what</h2>
<div class="card">
<p>Rule: if the account holds the shop's own money, listings, customers or brand, the shop connects it. Pure services run through Repair Access's accounts. Move any integration between the two groups here.</p>
<div class="table-wrap"><table class="table"><thead><tr><th>Integration</th><th>Group</th><th>Who connects</th></tr></thead><tbody>
@foreach($owners as $o)
<tr><td>{{ $o['name'] }}</td><td class="tiny">{{ $o['group'] }}</td><td>
<form method="POST" action="{{ route('ra.admin.platform-accounts.owner') }}" style="display:flex;gap:6px;align-items:center">@csrf<input type="hidden" name="name" value="{{ $o['name'] }}">
<select name="owner" aria-label="Who connects {{ $o['name'] }}">@foreach(\App\Support\RaIntegrationOwners::LABELS as $v => $l)<option value="{{ $v }}" @selected($o['owner'] === $v)>{{ $l }}</option>@endforeach</select>
<button class="btn soft small" type="submit">Save</button></form></td></tr>
@endforeach
</tbody></table></div></div>
@endsection
