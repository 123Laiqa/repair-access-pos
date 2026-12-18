@extends('ra.layout')
@section('title', 'Manage Subscriptions')
@section('topbar', 'Manage Subscriptions')
@section('content')
@php $gbp = fn ($p) => '£'.number_format(((int) $p) / 100, 2); $date = fn ($d) => \Carbon\Carbon::parse($d)->format('j F Y'); @endphp
<div class="pagehead"><div><span class="eyebrow">Your account</span><h1>Manage Subscriptions</h1>
<p class="sub">Your core POS plan and paid add-ons, with prices and the dates changes take effect. Prices are shown before any VAT.
@if($vat && $vat->vat_enabled) VAT is added on Repair Access invoices issued from {{ $date($vat->effective_from) }}.
@endif
</p></div></div>
@if($errors->any())<div class="notice error" role="alert"><ul>@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif

<div class="card" id="sub-core"><h2>Core POS</h2>
@if(!$plan)
<p>Your core POS is not billed through this page. Contact Repair Access about your plan.</p>
@else
<dl class="summary">
<dt>Plan</dt><dd>{{ $corePlans[$plan->plan]['name'] ?? $plan->plan }}, {{ $gbp($plan->monthly_pence) }} {{ $v2 ? 'per 30 days' : 'a month' }}</dd>
<dt>Status</dt><dd>{{ $plan->cancelled_at ? 'Cancelled' : ($plan->cancel_requested_at ? 'Cancelling' : (\App\Services\RaShopDelivery::awaiting($plan) ? 'Waiting for delivery' : ucfirst(str_replace('_', ' ', $plan->status)))) }}</dd>
@if($v2)
@if(\App\Services\RaShopDelivery::awaiting($plan))<dt>Free trial</dt><dd id="sub-awaiting-delivery">Starts on the day Repair Access delivers your shop to you. Nothing is charged before then.</dd>
@else<dt>Free trial</dt><dd>{{ $date($plan->started_on) }} to {{ $date($plan->trial_ends_on) }}</dd>@endif
@if(\App\Services\RaPaidOffline::planIsOffline($plan))<dt>Payment</dt><dd id="sub-paid-offline">Paid offline. Repair Access arranges payment with you directly, and nothing is charged automatically.</dd>
@elseif($next)<dt>Next payment</dt><dd id="sub-next">{{ $gbp(\App\Services\RaSubscriptions::priceFor($plan, $next[0])) }} on {{ $date($next[1]) }}, for {{ $date($next[0]) }} to {{ $date(\App\Services\RaSubscriptions::periodEnd($next[0], $plan)) }}</dd>@endif
@if($plan->access_until)<dt>Access until</dt><dd>{{ $date($plan->access_until) }}</dd>@endif
@php $accepted = \App\Services\RaSubscriptions::accepted($plan); @endphp
@if($accepted)<dt>Terms you accepted</dt><dd id="sub-accepted-terms">{{ $accepted['text'] ?? '' }} <span class="tiny">(version {{ $accepted['version'] ?? '?' }}, accepted {{ isset($accepted['accepted_at']) ? \Carbon\Carbon::parse($accepted['accepted_at'])->timezone('Europe/London')->format('j F Y') : '' }})</span></dd>@endif
@if($plan->pending_plan)<dt>Plan change</dt><dd>{{ $corePlans[$plan->pending_plan]['name'] ?? $plan->pending_plan }} from {{ $date($plan->pending_plan_from) }}</dd>@endif
@endif
</dl>
@if($v2 && $next)
<h3>Change plan</h3>
@if(count($corePlans) < 2)<p class="tiny">No other core POS plans are available yet.</p>
@else
<form method="post" action="{{ route('ra.subscriptions.change') }}">@csrf
@foreach($corePlans as $code => $cp)<label><input type="radio" name="plan" value="{{ $code }}" @checked(($plan->pending_plan ?: $plan->plan) === $code)> {{ $cp['name'] }}, {{ $gbp($cp['monthly_pence']) }} per 30 days @if($cp['monthly_pence'] > $plan->monthly_pence)(upgrade)@elseif($cp['monthly_pence'] < $plan->monthly_pence)(downgrade)@endif</label><br>@endforeach
<p class="tiny">A change starts on {{ $date($next[0]) }}, the start of your next period, at the new price. Nothing changes before then.</p>
<button class="btn small" type="submit">Save plan change</button></form>
@endif
@endif
@if($outcome)
<h3>Cancel</h3>
<p id="sub-cancel-outcome">{{ $outcome['text'] }}</p>
<form method="post" action="{{ route('ra.subscriptions.cancel') }}">@csrf
<label><input type="checkbox" name="confirm" value="1" required> I want to cancel my core POS plan</label>
<button class="btn small secondary" type="submit">Cancel plan</button></form>
@elseif(!$v2 && !$plan->cancelled_at)
<p class="tiny">To cancel this plan, use <a href="{{ route('ra.plan.index') }}">Plan and billing</a>.</p>
@endif
@if($charges)
<h3>Payments</h3><div class="table-wrap"><table><thead><tr><th>For</th><th>Collected</th><th>Amount</th><th>Status</th></tr></thead><tbody>
@foreach($charges as $c)<tr><td>{{ $date($c->period_start) }}@if($c->period_end ?? null) to {{ $date($c->period_end) }}@endif</td><td>{{ $c->paid_at ? $date($c->paid_at) : (($c->collect_on ?? null) ? 'Due '.$date($c->collect_on) : '—') }}</td>
<td>{{ $gbp($c->amount_pence) }}</td><td>{{ ucfirst(str_replace('_', ' ', $c->status)) }}@if(($c->refund_status ?? null) === 'succeeded') · refunded {{ $gbp($c->refund_pence) }}@elseif($c->refund_status ?? null) · refund {{ $c->refund_status }}@endif</td></tr>@endforeach
</tbody></table></div>
@endif
@endif
</div>

<div class="card" id="sub-addons"><h2>Paid add-ons</h2>
@forelse($addons as $a)
<p><strong>{{ $a->name }}</strong>: {{ $gbp($a->annual_fee_pence) }} a year @if($a->current_period_end)· renews {{ $date($a->current_period_end) }}@endif
@if($a->cancel_requested_at)<br><span class="tiny">Cancelling: ends {{ $date(\Carbon\Carbon::parse($a->cancel_effective_on)->subDay()) }}</span>
@else
<form method="post" action="{{ route('ra.subscriptions.addon.cancel', $a->id) }}" class="ip-row">@csrf<label class="tiny"><input type="checkbox" name="confirm" value="1" required> Cancel with {{ $notice }} days' notice (ends {{ $date($today->addDays($notice)->subDay()) }})</label> <button class="btn small secondary" type="submit">Cancel service</button></form>
@endif</p>
@empty<p class="tiny">No paid add-ons.</p>@endforelse
@if(\Illuminate\Support\Facades\Route::has('ra.store'))<p><a class="btn small" href="{{ route('ra.store') }}">Add a service (upgrade)</a></p>@endif
</div>
@endsection
