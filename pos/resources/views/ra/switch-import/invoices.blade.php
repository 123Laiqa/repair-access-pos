@extends('ra.layout')
@section('title', 'Past invoices brought over')
@section('topbar', 'Past invoices brought over')
@section('content')
<div class="pagehead"><div><h1>Past invoices brought over</h1><p class="sub">History from your old system. These don't change your till, takings or VAT reports.</p></div>
<a class="btn light" href="{{ route('ra.switch.index') }}">Back</a></div>
<form method="get" action="{{ route('ra.switch.invoices') }}" class="form-grid">
<label>Find by invoice number or customer<input type="search" name="q" value="{{ $search }}" maxlength="80"></label>
<div><button class="btn light">Search</button></div>
</form>
<section class="card">
@if($invoices->isEmpty())
<p>No past invoices{{ $search !== '' ? ' match that search' : ' have been brought over yet' }}.</p>
@else
<div class="table-wrap"><table>
<thead><tr><th>Invoice</th><th>From</th><th>Date</th><th>Customer</th><th>Total</th><th>Paid</th><th>Status</th><th>Items</th></tr></thead>
<tbody>@foreach($invoices as $i)
<tr><td>{{ $i->source_id }}</td><td>{{ $systems[$i->source_system] ?? $i->source_system }}</td>
<td>{{ $i->issued_at ? \Illuminate\Support\Carbon::parse($i->issued_at)->format('d/m/Y') : '' }}</td>
<td>{{ $i->customer_name ?? 'Walk-in' }}</td><td>£{{ number_format($i->total_pence / 100, 2) }}</td>
<td>{{ $i->paid_pence !== null ? '£'.number_format($i->paid_pence / 100, 2) : '' }}</td><td>{{ $i->status }}</td>
<td style="white-space:pre-line">{{ \Illuminate\Support\Str::limit((string) $i->items, 300) }}</td></tr>
@endforeach</tbody></table></div>
{{ $invoices->links() }}
@endif
</section>
@endsection
