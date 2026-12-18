@extends('ra.layout')
@section('title', 'Accessories website')
@section('topbar', 'Accessories website')
@section('content')
@php $gbp = fn ($p) => '£'.number_format(((int) $p) / 100, 2); @endphp
<style>.at-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:10px;align-items:end}.at-grid .field{margin:0}.at-mode label{display:block;margin:6px 0}</style>
<div class="pagehead"><div><span class="eyebrow">Website</span><h1>Accessories website</h1>
<p class="sub">Settings for the Accessories design in the Theme Store. Your products, stock and prices come straight from POS. Choose for each design whether everyone sees prices or only approved trade accounts do.</p></div></div>
@if(session('message'))<div class="notice success" role="status">{{ session('message') }}</div>@endif
@if($errors->any())<div class="notice error" role="alert"><ul>@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif

<div class="card">
<h2>Prices on the website</h2>
<p class="sub"><strong>Public prices:</strong> anyone sees prices and can order, like a normal online shop.
<strong>Trade prices:</strong> everyone can see every product, but each price shows a “View prices” button. Visitors sign in and apply for a trade account; once you approve them in Website trade accounts they see their trade prices without VAT and can order on account. The website does not send prices to anyone else.</p>
@unless($tradeAccounts)<p class="notice" role="note">Website trade accounts are switched off, so only public prices can be chosen for now.</p>@endunless
@forelse($themes as $slug => $t)
<form method="post" action="{{ route('ra.accessories-theme.mode') }}" class="at-mode">@csrf
<input type="hidden" name="theme" value="{{ $slug }}">
<h3>{{ $t['name'] }}</h3>
@foreach($modeNames as $mode => $name)
<label><input type="radio" name="mode" value="{{ $mode }}" @checked(($modes[$slug] ?? 'public') === $mode) @disabled($mode === 'trade_only' && !$tradeAccounts)> {{ $name }}</label>
@endforeach
<button class="btn small" type="submit">Save for {{ $t['name'] }}</button>
</form>
@empty
<p class="empty">No design with a trade prices setup is available yet.</p>
@endforelse
</div>

<div class="card">
<h2>Top bar and promotion</h2>
<form method="post" action="{{ route('ra.accessories-theme.settings') }}" class="at-grid">@csrf
<div class="field"><label for="at-top">Top bar message</label><input id="at-top" name="top_message" maxlength="160" value="{{ old('top_message', $settings->top_message) }}" placeholder="Order before 3pm for same-day dispatch"></div>
<div class="field"><label for="at-free">Free delivery from (£, shown in the top bar)</label><input id="at-free" name="free_delivery_from" type="number" min="0" step="0.01" value="{{ old('free_delivery_from', $settings->free_delivery_from_pence !== null ? number_format($settings->free_delivery_from_pence / 100, 2, '.', '') : '') }}"></div>
<div class="field"><label for="at-banner">Promotion banner</label><input id="at-banner" name="promo_banner" maxlength="200" value="{{ old('promo_banner', $settings->promo_banner) }}" placeholder="10% off cases this week"></div>
<div class="field"><label for="at-code">Code shown in the banner (optional)</label><input id="at-code" name="promo_banner_code" maxlength="30" value="{{ old('promo_banner_code', $settings->promo_banner_code) }}"></div>
<div class="field"><button class="btn" type="submit">Save</button></div>
</form>
<p class="sub">The free delivery amount is shown to customers only. Delivery charges still come from your delivery settings.</p>
</div>

@if($promosReady)
<div class="card">
<h2>Promo codes on the website</h2>
<p class="sub">These are your shop promo codes. Switch a code on to let customers enter it in the website basket. The discount comes off each matching item, the same as at the till, and is checked again when the order is placed.</p>
<div class="table-wrap"><table><thead><tr><th>Code</th><th>Discount</th><th>Dates</th><th>Used</th><th>Website</th></tr></thead><tbody>
@forelse($promos as $p)
<tr><td><strong>{{ $p->code }}</strong>@if($p->description)<br><small>{{ $p->description }}</small>@endif @unless($p->active)<br><small>Paused</small>@endunless</td>
<td>{{ $p->kind === 'percent' ? $p->value.'% off' : $gbp($p->value).' off each item' }}@if($p->category)<br><small>{{ $p->category }} only</small>@endif @if($p->min_spend_pence)<br><small>Spend {{ $gbp($p->min_spend_pence) }} or more</small>@endif</td>
<td>{{ $p->starts_on ?: 'Now' }} to {{ $p->ends_on ?: 'no end' }}</td>
<td>{{ $p->uses }}{{ $p->max_uses ? ' of '.$p->max_uses : '' }}</td>
<td><form method="post" action="{{ route('ra.accessories-theme.promo-website', $p->id) }}">@csrf<input type="hidden" name="website" value="{{ $p->website ? 0 : 1 }}"><button class="btn small {{ $p->website ? 'secondary' : '' }}" type="submit">{{ $p->website ? 'Switch off' : 'Switch on' }}</button></form></td></tr>
@empty<tr><td colspan="5" class="empty">No promo codes yet.</td></tr>@endforelse
</tbody></table></div>
<h3>New website promo code</h3>
<form method="post" action="{{ route('ra.accessories-theme.promo') }}" class="at-grid">@csrf
<div class="field"><label for="at-pc">Code</label><input id="at-pc" name="code" maxlength="30" required placeholder="CASES10"></div>
<div class="field"><label for="at-pk">Type</label><select id="at-pk" name="kind"><option value="percent">Percent off</option><option value="amount">£ off each item</option></select></div>
<div class="field"><label for="at-pv">Amount</label><input id="at-pv" name="value" type="number" step="0.01" min="0.01" required></div>
<div class="field"><label for="at-pd">Description (optional)</label><input id="at-pd" name="description" maxlength="160"></div>
<div class="field"><label for="at-pcat">Only this product category (optional)</label><input id="at-pcat" name="category" maxlength="100"></div>
<div class="field"><label for="at-pmin">Minimum spend £ (optional)</label><input id="at-pmin" name="min_spend" type="number" step="0.01" min="0"></div>
<div class="field"><label for="at-ps">Starts</label><input id="at-ps" name="starts_on" type="date"></div>
<div class="field"><label for="at-pe">Ends</label><input id="at-pe" name="ends_on" type="date"></div>
<div class="field"><label for="at-pm">Use limit (optional)</label><input id="at-pm" name="max_uses" type="number" min="1"></div>
<div class="field"><button class="btn" type="submit">Add code</button></div>
</form>
</div>
@endif
@endsection
