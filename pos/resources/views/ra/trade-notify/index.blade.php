@extends('ra.layout')
@section('title', 'Product alerts')
@section('topbar', 'Product alerts')
@section('content')
@php $N = \App\Services\RaTradeNotify::class; $money = fn ($p) => $p === null ? '—' : '£'.number_format($p / 100, 2); @endphp
<div class="pagehead"><div><span class="eyebrow">Trade</span><h1>New product and price alerts</h1>
<p class="sub">Tell the shops linked to you about new products and price changes. Only your linked shops can receive alerts, and each shop only hears about categories it can order from you. Alerts appear in their POS; the mobile channel is recorded for testing and not pushed yet.</p></div></div>
@if($errors->any())<div class="notice error" role="alert"><ul>@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif
<div class="card" id="tn-settings"><h2>Settings</h2>
<form method="post" action="{{ route('ra.trade-notify.save') }}">@csrf
<fieldset><legend>Sending</legend>@foreach($N::MODES as $k => $v)<label><input type="radio" name="mode" value="{{ $k }}" @checked($settings->mode === $k)> {{ $v }}</label> @endforeach</fieldset>
<fieldset><legend>Who</legend><label><input type="radio" name="audience" value="all" @checked($settings->audience === 'all')> All my linked shops</label>
<label><input type="radio" name="audience" value="tiers" @checked($settings->audience === 'tiers')> Only these tiers:</label>
@foreach($N::TIERS as $k => $v)<label><input type="checkbox" name="tiers[]" value="{{ $k }}" @checked(in_array($k, $settings->tiers, true))> {{ $v }}</label> @endforeach</fieldset>
<fieldset><legend>Channels</legend>@foreach($N::CHANNELS as $k => $v)<label><input type="checkbox" name="channels[]" value="{{ $k }}" @checked(in_array($k, $settings->channels, true))> {{ $v }}</label> @endforeach</fieldset>
<fieldset><legend>People in each shop</legend><label><input type="checkbox" checked disabled> Owner (always)</label>
@foreach(['manager' => 'Managers', 'cashier' => 'Cashiers'] as $k => $v)<label><input type="checkbox" name="roles[]" value="{{ $k }}" @checked(in_array($k, $settings->roles, true))> {{ $v }}</label> @endforeach</fieldset>
<button class="btn" type="submit">Save</button></form></div>

<div class="card" id="tn-tiers"><h2>Shop tiers</h2><div class="table-wrap"><table><thead><tr><th>Shop</th><th>Tier</th></tr></thead><tbody>
@forelse($links as $l)<tr><td>{{ $l->shop_name }}</td><td><form method="post" action="{{ route('ra.trade-notify.tier', $l->ra_shop_id) }}" style="display:flex;gap:6px">@csrf
<select name="tier" aria-label="Tier for {{ $l->shop_name }}"><option value="">No tier</option>@foreach($N::TIERS as $k => $v)<option value="{{ $k }}" @selected($l->tier === $k)>{{ $v }}</option>@endforeach</select>
<button class="btn small secondary" type="submit">Save</button></form></td></tr>
@empty<tr><td colspan="2" class="empty">No linked shops yet.</td></tr>@endforelse</tbody></table></div></div>

@if($settings->mode !== 'off')
<div class="card" id="tn-pending"><h2>Waiting to be announced</h2>
@forelse($preview as $p)<p><strong>{{ $p['shop_name'] }}</strong> ({{ count($p['users']) }} {{ count($p['users']) === 1 ? 'person' : 'people' }}): {{ collect($p['items'])->map(fn ($i) => $i['name'].' ('.($i['change'] === 'new' ? 'new, ' : $money($i['old_pence']).' → ').$money($i['new_pence']).')')->join(', ') }}</p>
@empty<p class="tiny">No new products or price changes since the last alert.</p>@endforelse
@if($preview && $settings->mode === 'manual')<form method="post" action="{{ route('ra.trade-notify.send') }}">@csrf<button class="btn" type="submit">Send alert now</button></form>@endif
@if($settings->mode === 'automatic')<p class="tiny">Automatic: these are sent by the next scheduled check.</p>@endif
</div>
@endif

<div class="card" id="tn-sent"><h2>Sent</h2>
@forelse($sent as $n)<p>{{ \Illuminate\Support\Carbon::parse($n->created_at)->format('j M H:i') }} · {{ $n->shop_name }} · {{ $n->title }} <span class="tiny">({{ $n->trigger }})</span></p>
@empty<p class="tiny">No alerts sent yet.</p>@endforelse</div>
@endsection
