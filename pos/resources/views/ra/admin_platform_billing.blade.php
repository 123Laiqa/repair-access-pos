@extends('ra.layout')
@section('title','Commissions & billing')
@section('topbar','Commissions & billing')
@section('content')
@php($gbp = fn($p) => '£'.number_format(((int)$p)/100, 2))
<div class="pagehead"><div><div class="eyebrow">Super admin</div><h1>Commissions &amp; billing</h1><p class="sub">Your own Stripe account, the fees and commissions you charge shops, and the monthly statements they pay by card. @if(\Illuminate\Support\Facades\Route::has('ra.admin.billing.offline') && \App\Services\RaPaidOffline::available())<a href="{{ route('ra.admin.billing.offline') }}" id="paid-offline-link">Paid offline customers</a>@endif @if(\Illuminate\Support\Facades\Route::has('ra.admin.billing.delivery') && \App\Services\RaShopDelivery::adminVisible()) · <a href="{{ route('ra.admin.billing.delivery') }}" id="shop-delivery-link">Shop delivery and trial start</a>@endif</p></div></div>
@if(session('message'))<div class="notice success">{{ session('message') }}</div>@endif
@if($errors->any())<div class="notice">{{ $errors->first() }}</div>@endif

<div class="card" id="stripe"><h2>1. Your Stripe account</h2>
<p class="muted">Used to charge shops for subscriptions, fees and commissions, and for website and app purchases. Keys are stored encrypted and never shown again in full.
@if($stripe['env_fallback']) Currently using the key from the server settings file; saving a key here replaces it. @endif</p>
<form method="POST" action="{{ route('ra.admin.billing.stripe') }}">@csrf
<label>Mode</label><select name="mode"><option value="test" @selected($stripe['mode']==='test')>Test (no real money)</option><option value="live" @selected($stripe['mode']==='live')>Live</option></select>
<label>Publishable key</label><input name="publishable_key" value="{{ $stripe['publishable_key'] }}" placeholder="pk_test_…" autocomplete="off">
<label>Secret key @if($stripe['secret_key'])<span class="muted">(saved: {{ $stripe['secret_key'] }} — leave blank to keep)</span>@endif</label><input name="secret_key" type="password" placeholder="sk_test_… or rk_test_…" autocomplete="new-password">
<label>Webhook signing secret @if($stripe['webhook_secret_set'])<span class="muted">(saved — leave blank to keep)</span>@endif</label><input name="webhook_secret" type="password" placeholder="whsec_…" autocomplete="new-password">
<p class="muted">In Stripe → Developers → Webhooks, add <code>{{ $webhookUrl }}</code> with the event <code>checkout.session.completed</code> (plus the subscription events if you sell websites and apps).</p>
<label><input type="checkbox" name="charging_enabled" value="1" @checked($stripe['charging_enabled'])> Let shops pay their statements by card</label>
<button class="btn" type="submit">Save Stripe settings</button></form>
<form method="POST" action="{{ route('ra.admin.billing.check') }}" style="margin-top:10px">@csrf<button class="btn light" type="submit">Check connection</button>
@if($stripe['last_check'])<span class="muted">{{ $stripe['last_check'] }} · {{ $stripe['last_checked_at'] }}</span>@endif</form></div>

@if($vat)
<div class="card" id="company-vat"><h2>Soft Access VAT on service invoices</h2>
<p class="muted">VAT on what Repair Access charges shops (statements below). Separate from each shop's own VAT settings. Fees are entered net. When on, statements issued on or after the HMRC effective date add 20% VAT: £100 becomes £100 + £20 VAT = £120; £0 stays £0. Statements already issued keep the VAT they were issued with.</p>
<form method="POST" action="{{ route('ra.admin.billing.vat') }}">@csrf
<label><input type="checkbox" name="vat_enabled" value="1" @checked($vat->vat_enabled)> Soft Access is VAT registered: add VAT to new statements</label>
<label>VAT number</label><input name="vat_number" value="{{ $vat->vat_number }}" placeholder="GB123456789" maxlength="30" autocomplete="off">
<label>Effective date of registration (from HMRC)</label><input name="effective_from" type="date" value="{{ $vat->effective_from ? \Carbon\Carbon::parse($vat->effective_from)->format('Y-m-d') : '' }}">
<button class="btn" type="submit">Save VAT</button></form>
<p class="muted">Now: {{ $vat->vat_enabled ? 'VAT on (20%) from '.\Carbon\Carbon::parse($vat->effective_from)->format('j M Y').' · '.$vat->vat_number : 'VAT off: statements show net prices only' }}</p></div>
@endif

<div class="card" id="rules"><h2>2. Fees and commissions</h2>
<p class="muted">Set a rate for all shops, then override it for any shop. A new rate starts at the time you choose and closes the previous one; it is never backdated and earlier charges are not recalculated. No rate = no charge.</p>
<table><thead><tr><th>Fee</th><th>Applies to</th><th>All shops now</th></tr></thead><tbody>
@foreach($types as $key => [$label, $about, $unit])
@php($g = $rules->first(fn($r) => $r->fee_type === $key && !$r->ra_shop_id && $r->effective_from <= now() && (!$r->effective_until || $r->effective_until > now())))
<tr><td><strong>{{ $label }}</strong></td><td class="muted">{{ $about }}</td><td>@if($g){{ $g->rate_bps ? number_format($g->rate_bps/100,2).'%' : '' }}{{ $g->rate_bps && $g->fixed_pence ? ' + ' : '' }}{{ $g->fixed_pence ? $gbp($g->fixed_pence) : '' }}{{ !$g->rate_bps && !$g->fixed_pence ? 'Free' : '' }}@else <span class="muted">Not set</span>@endif</td></tr>
@endforeach
<tr><td><strong>Trade repair commission</strong></td><td class="muted">Percentage of the repair charge on trade jobs (delivery excluded).</td><td>{{ $tradeRule ? number_format($tradeRule->rate_basis_points/100,2).'%' : 'Not set' }} · <a href="{{ route('ra.trade.finance.rates') }}">Manage</a></td></tr>
</tbody></table>
<h3>Set a rate</h3>
<form method="POST" action="{{ route('ra.admin.billing.rules') }}">@csrf
<label>Fee</label><select name="fee_type" required>@foreach($types as $key => [$label, , $unit])<option value="{{ $key }}" @selected(old('fee_type')===$key)>{{ $label }} ({{ ['percent'=>'%','fixed'=>'£','both'=>'% and/or £'][$unit] }})</option>@endforeach</select>
<label>Shop</label><select name="ra_shop_id"><option value="">All shops (default)</option>@foreach($shops as $s)<option value="{{ $s->id }}" @selected((string)old('ra_shop_id')===(string)$s->id)>{{ $s->name }} (#{{ $s->id }})</option>@endforeach</select>
<label>Percentage (%) — e.g. 2.50</label><input name="percentage" value="{{ old('percentage') }}" inputmode="decimal" placeholder="0">
<label>Fixed amount (£) — e.g. 0.20</label><input name="fixed" value="{{ old('fixed') }}" inputmode="decimal" placeholder="0.00">
<label>Starts</label><input type="datetime-local" name="effective_from" value="{{ old('effective_from', now()->addMinutes(2)->format('Y-m-d\TH:i')) }}" required>
<label>Reason</label><input name="reason" value="{{ old('reason') }}" maxlength="500" required>
<button class="btn" type="submit">Save rate</button></form>
<details><summary>Rate history ({{ $rules->count() }})</summary><table><thead><tr><th>Fee</th><th>Shop</th><th>Rate</th><th>Starts</th><th>Ends</th><th>Reason</th></tr></thead><tbody>
@forelse($rules as $r)<tr><td>{{ $types[$r->fee_type][0] ?? $r->fee_type }}</td><td>{{ $r->shop_name ?? 'All shops' }}</td><td>{{ number_format($r->rate_bps/100,2) }}% + {{ $gbp($r->fixed_pence) }}</td><td>{{ $r->effective_from }}</td><td>{{ $r->effective_until ?? 'Open' }}</td><td>{{ $r->reason }}</td></tr>@empty<tr><td colspan="6">No rates yet.</td></tr>@endforelse
</tbody></table></details></div>

<div class="card" id="charges"><h2>3. Charges for {{ $period }}</h2>
<form method="GET" action="{{ route('ra.admin.billing') }}" style="display:inline"><input type="month" name="period" value="{{ $period }}"> <button class="btn light">Show</button></form>
<form method="POST" action="{{ route('ra.admin.billing.accrue') }}" style="display:inline">@csrf<input type="hidden" name="period" value="{{ $period }}"><button class="btn">Work out charges and statements</button></form>
<p class="muted">Safe to press again: each payment, booking, order and month is charged once. Waive anything not yet paid.</p>
<table><thead><tr><th>Shop</th><th>Fee</th><th>For</th><th>Amount</th><th>Status</th><th></th></tr></thead><tbody>
@forelse($charges as $c)<tr><td>{{ $c->shop_name }}</td><td>{{ $types[$c->fee_type][0] ?? $c->fee_type }}</td><td>{{ $c->description }}</td><td>{{ $gbp($c->amount_pence) }}</td><td>{{ $c->status }}{{ $c->waive_reason ? ' — '.$c->waive_reason : '' }}</td>
<td>@if(in_array($c->status,['open','billed']))<form method="POST" action="{{ route('ra.admin.billing.waive',$c->id) }}">@csrf<input name="reason" placeholder="Reason" required maxlength="500"><button class="btn light">Waive</button></form>@endif</td></tr>@empty<tr><td colspan="6">No charges for this month.</td></tr>@endforelse
</tbody></table></div>

<div class="card" id="statements"><h2>Statements</h2><table><thead><tr><th>Shop</th><th>Month</th><th>Net</th><th>VAT</th><th>Total</th><th>Status</th><th>Paid</th></tr></thead><tbody>
@forelse($statements as $s)<tr><td>{{ $s->shop_name }}</td><td>{{ $s->period }}</td><td>{{ $gbp($s->net_pence ?? $s->total_pence) }}</td><td>{{ ($s->vat_rate_bps ?? null) !== null ? $gbp($s->vat_pence).' ('.($s->vat_rate_bps / 100).'%)' : 'No VAT' }}</td><td>{{ $gbp($s->total_pence) }}</td><td>{{ $s->status }}</td><td>{{ $s->paid_at ?? '—' }}</td></tr>@empty<tr><td colspan="7">No statements yet.</td></tr>@endforelse
</tbody></table></div>
@endsection
