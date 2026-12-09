@extends('ra.layout')
@section('title', 'Review your selection')
@section('topbar', 'Business Growth Centre')
@section('content')
<div class="pagehead"><div><h1>Review your selection</h1><p class="sub">Prices are monthly, in GBP. Each service shows its plan.</p></div></div>
<div class="card"><div class="table-wrap"><table><thead><tr><th>Service</th><th>Plan</th><th>Includes</th><th style="text-align:right">Monthly</th></tr></thead><tbody>
@foreach($quote['lines'] as $l)<tr><td>{{ $l['service_name'] }}</td><td>{{ $l['mode_name'] }}{{ $l['private'] ? ' · your offer' : '' }}</td><td class="tiny">{{ $l['inclusions'] }}{{ $l['limits'] ? ' · Limits: ' . $l['limits'] : '' }}</td>
<td style="text-align:right">{{ $l['quote_only'] ? 'Quote' : '£' . number_format($l['price_pence'] / 100, 2) }}</td></tr>@endforeach
</tbody><tfoot><tr><th colspan="3">First monthly charge (priced services)</th><th style="text-align:right">£{{ number_format($quote['monthly_total_pence'] / 100, 2) }}</th></tr></tfoot></table></div>
<p class="tiny">VAT treatment follows each offer. Ad budgets are separate and paid to the ad platform.</p>
@if($quote['has_quote_lines'])<p class="notice">Services marked “Quote” have no published price yet. Soft Access will send you a quote; nothing is charged until you accept it.</p>
@elseif(!$cardReady)<p class="notice">Card billing is not switched on yet. Your choice is saved and Soft Access will contact you before anything starts.</p>
@else<p>You’ll pay by card on the next screen. It renews monthly; you can change or cancel later.</p>@endif
<form method="POST" action="{{ route('ra.growth.accept') }}">@csrf
@foreach($selection as $k => $v)<input type="hidden" name="selection[{{ $k }}]" value="{{ $v }}">@endforeach
<input type="hidden" name="hash" value="{{ $hash }}"><input type="hidden" name="key" value="{{ $key }}">
<label style="display:flex;gap:8px;align-items:center;margin:10px 0"><input type="checkbox" name="agree" value="1" required> I accept these services, plans and monthly prices.</label>
<button class="btn">{{ $quote['has_quote_lines'] ? 'Request quote' : ($cardReady ? 'Continue to payment' : 'Confirm selection') }}</button> <a class="btn light" href="{{ route('ra.growth') }}">Change</a></form></div>
@endsection
