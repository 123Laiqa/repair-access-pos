@extends('ra.layout')
@section('title', 'Move from another system')
@section('topbar', 'Move from another system')
@section('content')
<div class="pagehead"><div><h1>{{ $kinds[$import->kind] }} from {{ $systems[$import->source_system] }}</h1>
<p class="sub">{{ $import->file_name }}@if($branch) · {{ $import->kind === 'products' ? 'stock goes to' : 'tickets go to' }} {{ $branch }}@endif</p></div>
<a class="btn light" href="{{ route('ra.switch.index') }}">Back</a></div>
@if($errors->any())
<div class="notice error" role="alert"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
@endif
@if($dropped)
<div class="notice" role="status">These columns were left out because they can hold ID documents, payment details, passwords or unlock codes: {{ implode(', ', $dropped) }}.</div>
@endif
@if($import->status === 'imported')
<section class="card"><h2>Imported</h2>
<ul>
<li>New customers: {{ $result['customers'] ?? 0 }}</li>
<li>Repair tickets: {{ $result['tickets'] ?? 0 }}</li>
@if($import->kind === 'products')<li>Products: {{ $result['products'] ?? 0 }} ({{ $result['stock_units'] ?? 0 }} items in stock)</li>@endif
@if($import->kind === 'invoices')<li>Past invoices: {{ $result['invoices'] ?? 0 }} (<a href="{{ route('ra.switch.invoices') }}">see them</a>)</li>@endif
<li>{{ $import->kind === 'products' ? 'Products' : 'Customers' }} matched to ones you already had: {{ $result['matched'] ?? 0 }}</li>
<li>Already brought over before: {{ $result['already'] ?? 0 }}</li>
<li>Rows left out because they need fixing: {{ $result['problems'] ?? 0 }}</li>
</ul>
<p>The uploaded rows have been cleared. Fix any left-out rows in your export and upload it again; rows already brought over are skipped.</p>
</section>
@else
<section class="card"><h2>1. Match the columns</h2>
<p>We've guessed which column holds each detail. Change any that are wrong, then save to update the preview.</p>
<form action="{{ route('ra.switch.mapping', $import->id) }}" method="post" class="form-grid">
@csrf
@foreach($fields as $field => [$label])
<label>{{ $label }}<select name="map[{{ $field }}]"><option value="">Not in this file</option>
@foreach($headings as $i => $heading)<option value="{{ $i }}" @selected(($mapping[$field] ?? null) === $i)>{{ $heading !== '' ? $heading : 'Column '.($i + 1) }}</option>@endforeach
</select></label>
@endforeach
@if($statuses)
<h3>How each old status carries over</h3>
@foreach($statusMap as $source => $state)
<input type="hidden" name="status_map[{{ $loop->index }}][source]" value="{{ $source }}">
<label>"{{ $source !== '' ? $source : 'No status' }}" ({{ $statuses[$source] }} tickets)<select name="status_map[{{ $loop->index }}][state]">
@foreach($states as $key => $label)<option value="{{ $key }}" @selected($state === $key)>{{ $label }}</option>@endforeach
</select></label>
@endforeach
@endif
<div><button class="btn light">Save and update preview</button></div>
</form>
</section>
<section class="card"><h2>2. Check the preview</h2>
<div class="table-wrap"><table><thead><tr><th>Will add</th><th>Matched to existing {{ $import->kind === 'products' ? 'products' : 'customers' }}</th><th>Already brought over</th><th>Need fixing</th></tr></thead>
<tbody><tr><td>{{ $plan['counts']['new'] }}</td><td>{{ $plan['counts']['matched'] }}</td><td>{{ $plan['counts']['already'] }}</td><td>{{ $plan['counts']['problems'] }}</td></tr></tbody></table></div>
@php($sample = array_slice(array_filter($plan['rows'], fn ($r) => $r['action'] === 'create'), 0, 15))
@if($sample)
<h3>First rows that will be added</h3>
<div class="table-wrap"><table>
@if($import->kind === 'customers')
<thead><tr><th>Row</th><th>Name</th><th>Email</th><th>Phone</th></tr></thead>
<tbody>@foreach($sample as $r)<tr><td>{{ $r['line'] }}</td><td>{{ $r['customer_row']['name'] }}</td><td>{{ $r['customer_row']['email'] }}</td><td>{{ $r['customer_row']['phone'] }}</td></tr>@endforeach</tbody>
@elseif($import->kind === 'products')
<thead><tr><th>Row</th><th>SKU</th><th>Name</th><th>Category</th><th>Price</th><th>VAT</th><th>Stock</th></tr></thead>
<tbody>@foreach($sample as $r)<tr><td>{{ $r['line'] }}</td><td>{{ $r['product']['sku'] }}</td><td>{{ $r['product']['name'] }}</td><td>{{ $r['product']['category'] }}</td>
<td>£{{ number_format($r['product']['price_pence'] / 100, 2) }}</td><td>{{ $r['product']['vat_bps'] / 100 }}%</td><td>{{ $r['product']['quantity'] }}</td></tr>@endforeach</tbody>
@elseif($import->kind === 'invoices')
<thead><tr><th>Row</th><th>Invoice</th><th>Date</th><th>Total</th><th>Items</th><th>Customer</th></tr></thead>
<tbody>@foreach($sample as $r)<tr><td>{{ $r['line'] }}</td><td>{{ $r['source_id'] }}</td><td>{{ $r['invoice']['issued_at'] ? \Illuminate\Support\Carbon::parse($r['invoice']['issued_at'])->format('d/m/Y') : '' }}</td>
<td>£{{ number_format($r['invoice']['total_pence'] / 100, 2) }}</td><td>{{ count($r['invoice']['items']) }}</td>
<td>@if(!$r['customer'])Walk-in @elseif(isset($r['customer']['existing']))Existing customer @else New: {{ $r['customer']['row']['name'] }} @endif</td></tr>@endforeach</tbody>
@else
<thead><tr><th>Row</th><th>Ticket</th><th>Device</th><th>Status here</th><th>Price</th><th>Customer</th></tr></thead>
<tbody>@foreach($sample as $r)<tr><td>{{ $r['line'] }}</td><td>{{ $r['source_id'] }}</td><td>{{ $r['ticket']['brand'] }} {{ $r['ticket']['model'] }}</td>
<td>{{ $states[$r['ticket']['state']] }}</td><td>£{{ number_format($r['ticket']['quote_pence'] / 100, 2) }}</td>
<td>{{ isset($r['customer']['existing']) ? 'Existing customer' : 'New: '.$r['customer']['row']['name'] }}</td></tr>@endforeach</tbody>
@endif
</table></div>
@endif
@if($import->kind === 'products')
<p>Products matched to ones you already have only get linked. Their price and stock stay as they are here.</p>
@elseif($import->kind === 'invoices')
<p>Past invoices are kept as history on the customer. They don't go through the till and don't change takings or VAT reports.</p>
@endif
@if($plan['issues'])
<h3>Rows that need fixing (left out)</h3>
<ul>@foreach(array_slice($plan['issues'], 0, 100) as $issue)<li>Row {{ $issue['line'] }}: {{ $issue['reason'] }}</li>@endforeach</ul>
@if(count($plan['issues']) > 100)<p>The first 100 of {{ count($plan['issues']) }} are shown.</p>@endif
@endif
@if($plan['warnings'])
<h3>Rows brought over with a change</h3>
<ul>@foreach(array_slice($plan['warnings'], 0, 50) as $w)<li>Row {{ $w['line'] }}: {{ $w['reason'] }}</li>@endforeach</ul>
@endif
</section>
<section class="card"><h2>3. Import</h2>
@if($plan['counts']['new'] + $plan['counts']['matched'] > 0)
<form action="{{ route('ra.switch.confirm', $import->id) }}" method="post">
@csrf
<input type="hidden" name="version" value="{{ $version }}">
<label><input type="checkbox" name="confirmed" value="1" required> Add these {{ ['tickets' => 'repair tickets', 'products' => 'products and stock levels', 'invoices' => 'past invoices'][$import->kind] ?? 'customers' }} to Repair Access as shown above</label>
<div><button class="btn">Import</button></div>
</form>
@else
<p>There's nothing new to import from this file.</p>
@endif
<form action="{{ route('ra.switch.discard', $import->id) }}" method="post">@csrf<button class="btn light">Remove this file without importing</button></form>
</section>
@endif
@endsection
