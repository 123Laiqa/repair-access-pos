@extends('ra.layout')
@section('title', 'Trade suppliers')
@section('topbar', 'Trade suppliers')
@section('content')
@php $label = fn ($p) => \App\Services\RaTradeInviteTerms::label((int) $p); $lineNames = \App\Services\RaTradeLines::NAMES; @endphp
<div class="pagehead"><div><span class="eyebrow">Trade</span><h1>Your trade suppliers</h1>
<p class="sub">@if($managing){{ $managing->trader_name }} manages your till and can pause or restore counter sales. Your website, marketing, apps and paid add-ons stay with Repair Access.@else Your shop is managed directly by Repair Access. No supplier can pause your till.@endif</p></div></div>
@if($errors->any())<div class="notice error" role="alert"><ul>@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif
<div class="card" id="ts-list"><div class="table-wrap"><table><thead><tr><th>Supplier</th><th>Relationship</th><th>You can order</th><th>Counter sales</th></tr></thead><tbody>
@foreach($links as $l)
@php $managed = \App\Services\RaTradeInvites::managed($l); $only = \App\Services\RaTradeCategoryAccess::exclusive($l); @endphp
<tr><td>{{ $l->trader_name }}</td><td>{{ \App\Services\RaTradeSupplierLinks::relationship($l) }}@if($managed && ($l->core_monthly_pence ?? null) !== null)<br><span class="tiny">Core POS price you accepted: {{ $label($l->core_monthly_pence) }}</span>@endif</td>
<td>{{ collect(\App\Services\RaTradeBuying::offered($l))->map(fn ($x) => $lineNames[$x] ?? $x)->join(', ') ?: '—' }}@if($only)<br><span class="tiny">Only from this supplier: {{ collect($only)->map(fn ($x) => $lineNames[$x] ?? $x)->join(', ') }}</span>@endif</td>
<td>{{ !$managed || $l->pos_enabled ? 'On' : 'Paused by '.$l->trader_name }}</td></tr>
@endforeach
</tbody></table></div>
@if($direct)<p class="tiny">Managed directly since {{ \Illuminate\Support\Carbon::parse($direct->direct_since)->format('j M Y H:i') }}@if($direct->direct_monthly_pence !== null) at {{ $label($direct->direct_monthly_pence) }}@endif.</p>@endif
</div>
@if($managing && $canSwitch)
<div class="card" id="ts-direct"><h2>Switch to direct Repair Access management</h2>
<p>Your core POS will be <strong>{{ $label($directPence) }}</strong> from today, {{ $today->format('j M Y') }}, with no new free trial. Repair Access will arrange payment with you; nothing is charged on this page.</p>
<p>The switch happens straight away and does not need {{ $managing->trader_name }}'s or anyone else's approval. {{ $managing->trader_name }} will no longer be able to pause your till, and counter sales are switched back on. Your account, records, website and paid add-ons stay as they are, and you can still order from your suppliers.</p>
<form method="POST" action="{{ route('ra.trade-supplier.direct') }}">@csrf<input type="hidden" name="direct_pence" value="{{ $directPence }}">
<label><input type="checkbox" name="confirm" value="1" required> I want my shop managed directly by Repair Access at {{ $label($directPence) }} from today</label>
<button class="btn" type="submit">Switch now</button></form></div>
@elseif($managing)
<div class="card" id="ts-no-switch"><p>To change who manages your shop, please contact Repair Access. Your paid add-ons stay available.</p></div>
@endif
@endsection
