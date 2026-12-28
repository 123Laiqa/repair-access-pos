@extends('ra.layout')
@section('title', 'Deliveries')
@section('topbar', 'Deliveries')
@section('content')
<div class="pagehead"><div><h1>Deliveries</h1><p class="sub">Every time phones came into stock.</p></div><div class="actions"><a class="btn" href="{{ route('ra.phones.add') }}">Add phones</a></div></div>
@include('ra.phones._nav')
<div class="card"><form method="get" class="ph-row" style="margin-bottom:12px"><div class="field"><label for="d-q">Supplier or invoice number</label><input id="d-q" name="q" value="{{ $q }}" maxlength="80"></div><button class="btn soft">Search</button></form>
<div class="table-wrap"><table class="ph-list"><thead><tr><th>Number</th><th>Date</th><th>Supplier</th><th>Invoice</th><th class="ph-num">Phones</th><th>State</th><th class="ph-num">Cost</th>@if($many)<th>Branch</th>@endif<th>Note</th><th>Added by</th></tr></thead><tbody>
@forelse($page as $b)<tr><td><a href="{{ route('ra.phones.delivery', $b->id) }}">{{ $b->id }}</a></td><td>{{ \Carbon\Carbon::parse($b->received_on)->format('d M Y') }}</td><td>{{ $b->supplier }}</td><td>{{ $b->reference }}</td><td class="ph-num">{{ $b->unit_count }}{{ $b->expected_count ? ' of '.$b->expected_count : '' }}</td><td><span class="pill">{{ $b->finished ? 'Finished' : 'Open' }}</span></td><td class="ph-num">{{ \App\Services\Phones\PhoneTrade::money((int) $b->cost_pence) }}</td>@if($many)<td>{{ $b->branch }}</td>@endif<td>{{ $b->note }}</td><td>{{ $b->person }}</td></tr>
@empty<tr><td colspan="10">No deliveries yet.</td></tr>@endforelse</tbody></table></div>{{ $page->links() }}</div>
@endsection
