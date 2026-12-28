@extends('ra.layout')
@section('title', 'Phone returns')
@section('topbar', 'Phone returns')
@section('content')
<div class="pagehead"><div><h1>Returns</h1><p class="sub">Phones back from customers, and phones you sent back to suppliers.</p></div><div class="actions"><a class="btn soft" href="{{ request()->fullUrlWithQuery(['format' => 'xlsx', 'page' => null]) }}">Export</a><button class="btn soft" type="button" onclick="print()">Print</button><a class="btn soft" href="{{ route('ra.phones.return', 'supplier') }}">Return to supplier</a><a class="btn" href="{{ route('ra.phones.return', 'customer') }}">Customer return</a></div></div>
@include('ra.phones._nav')
<div class="card"><div class="table-wrap"><table class="ph-list"><thead><tr><th>Return</th><th>Date</th><th>From or to</th><th class="ph-num">Phones</th><th class="ph-num">Amount</th><th>Reason</th><th>By</th></tr></thead><tbody>
@forelse($page as $t)<tr><td><a href="{{ route('ra.phones.returned', $t->id) }}">{{ $t->id }}</a></td><td>{{ \Carbon\Carbon::parse($t->returned_on)->format('d M Y') }}</td><td>{{ $t->kind === 'supplier' ? 'To '.$t->supplier : 'From '.($t->customer ?? 'customers') }}</td><td class="ph-num">{{ $t->unit_count }}</td><td class="ph-num">{{ \App\Services\Phones\PhoneTrade::money((int) $t->pence) }}</td><td>{{ $t->reason }}</td><td>{{ $t->person }}</td></tr>
@empty<tr><td colspan="7">No returns yet.</td></tr>@endforelse</tbody></table></div><div class="ph-hide">{{ $page->links() }}</div></div>
@endsection
