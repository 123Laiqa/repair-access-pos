@extends('ra.layout')
@php
// The old title says who is on the list, so it stands only over the list of those who are due.
$O = \App\Services\Phones\OldAccountPages::class; $old = $O::on(auth()->user()); $w = fn (string $ours) => $O::say(auth()->user(), $ours, 'visits'); $raTitle = $all ? 'Customers to visit' : $w('Customers to visit');
@endphp
@section('title', $raTitle)
@section('topbar', $raTitle)
@section('content')
@php $m = fn ($p) => \App\Services\Phones\PhoneTrade::money((int) $p); $wa = function ($p) { $n = preg_replace('/\D/', '', (string) $p); if (str_starts_with($n, '00')) $n = substr($n, 2); if (str_starts_with($n, '0')) $n = '44'.substr($n, 1); return preg_match('/^\d{10,15}$/D', $n) ? $n : null; }; @endphp
<div class="pagehead"><div><h1>{{ $raTitle }}</h1><p class="sub">{{ $all ? 'Everyone who has bought from you, best customers first.' : 'People who have not bought for longer than usual, best customers first.' }}</p></div><div class="actions"><a class="btn soft" href="{{ request()->fullUrlWithQuery(['format' => 'xlsx']) }}">Export</a><button class="btn soft" type="button" onclick="print()">Print</button><a class="btn soft" href="{{ route('ra.accounts.visits', $all ? [] : ['show' => 'all']) }}">{{ $all ? 'Only those due' : 'Show everyone' }}</a></div></div>
@include('ra.phones._nav')
@php $raOld = fn (string $k, string $ours) => \App\Services\Phones\OldWords::word(auth()->user(), 'visits', $k, $ours); @endphp
@if($old){{-- A shop that is matched to its old POS: the old columns in the old order, then the ones only we have. --}}
@php $raMore = \App\Services\Phones\Accounts::more() ? 1 : 0; @endphp
<div class="card"><div class="table-wrap"><table class="ph-list"><thead><tr><th>{{ $w('Name') }}</th><th>{{ $w('Contact') }}</th><th>{{ $w('Company number') }}</th><th class="ph-num">{{ $w('Buys within') }}</th><th>{{ $w('Last bought') }}</th>@if($raMore)<th>{{ $w('Mobile') }}</th>@endif<th>{{ $w('Phone') }}</th>@if($raMore)<th>{{ $w('City') }}</th>@endif<th class="ph-num">{{ $w('They owe') }}</th><th class="ph-num">Days ago</th><th class="ph-num">Sales</th><th class="ph-num">Spent</th><th class="ph-hide">{{ $O::MORE['visits']['actions'] }}</th></tr></thead><tbody>
@forelse($rows as $a)<tr><td><a href="{{ route('ra.accounts.show', $a->id) }}">{{ $a->name }}</a></td><td>{{ $a->contact }}</td><td>{{ $a->company_number }}</td><td class="ph-num">{{ $a->visit_days ?: $gap }} days</td><td style="white-space:nowrap">{{ $a->last->format('d M Y') }}</td>@if($raMore)<td>{{ $a->mobile ?? '' }}</td>@endif<td>{{ $a->phone }}</td>@if($raMore)<td>{{ $a->city ?? '' }}</td>@endif<td class="ph-num">{{ $a->balance > 0 ? $m($a->balance) : '' }}</td><td class="ph-num">{{ $a->days }}</td><td class="ph-num">{{ $a->sales }}</td><td class="ph-num">{{ $m($a->spent) }}</td>
<td class="ph-hide"><div class="ph-row" style="flex-wrap:nowrap;justify-content:flex-end"><a class="btn soft" href="{{ route('ra.accounts.show', $a->id) }}#details">{{ $O::MORE['visits']['edit'] }}</a><a class="btn soft" href="{{ route('ra.accounts.show', $a->id) }}">{{ $O::MORE['visits']['ledger'] }}</a>@if($a->phone)<a class="btn soft" href="tel:{{ preg_replace('/[^\d+]/', '', $a->phone) }}">Call</a>@endif @if($n = $wa($a->phone))<a class="btn soft" href="https://wa.me/{{ $n }}" target="_blank" rel="noopener">WhatsApp</a>@endif <a class="btn soft" href="{{ route('ra.phones.sale', ['customer' => $a->ra_customer_id]) }}">New sale</a></div></td></tr>
@empty<tr><td colspan="{{ 11 + 2 * $raMore }}">Nobody is due.</td></tr>@endforelse</tbody></table></div>
@else
<div class="card"><div class="table-wrap"><table class="ph-list"><thead><tr><th>{{ $raOld('name', 'Name') }}</th><th>{{ $raOld('last', 'Last bought') }}</th><th class="ph-num">Days ago</th><th class="ph-num">{{ $raOld('visit', 'Buys within') }}</th><th class="ph-num">Sales</th><th class="ph-num">Spent</th><th class="ph-num">{{ $raOld('balance', 'They owe') }}</th><th class="ph-hide"></th></tr></thead><tbody>
@forelse($rows as $a)<tr><td><a href="{{ route('ra.accounts.show', $a->id) }}">{{ $a->name }}</a>@if($a->phone)<div class="tiny">{{ $a->phone }}</div>@endif</td><td style="white-space:nowrap">{{ $a->last->format('d M Y') }}</td><td class="ph-num">{{ $a->days }}</td><td class="ph-num">{{ $a->visit_days ?: $gap }} days</td><td class="ph-num">{{ $a->sales }}</td><td class="ph-num">{{ $m($a->spent) }}</td><td class="ph-num">{{ $a->balance > 0 ? $m($a->balance) : '' }}</td>
<td class="ph-hide"><div class="ph-row" style="flex-wrap:nowrap;justify-content:flex-end">@if($a->phone)<a class="btn soft" href="tel:{{ preg_replace('/[^\d+]/', '', $a->phone) }}">Call</a>@endif @if($n = $wa($a->phone))<a class="btn soft" href="https://wa.me/{{ $n }}" target="_blank" rel="noopener">WhatsApp</a>@endif <a class="btn soft" href="{{ route('ra.phones.sale', ['customer' => $a->ra_customer_id]) }}">New sale</a></div></td></tr>
@empty<tr><td colspan="8">Nobody is due.</td></tr>@endforelse</tbody></table></div>
@endif
@if($more)<p class="tiny">{{ $more }} more are in the export.</p>@endif
<p class="tiny">The usual gap is {{ $gap }} days. Set a different one for a customer on their account.</p></div>
@endsection
