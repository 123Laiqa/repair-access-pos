@extends('ra.layout')
@section('title','Repair parts and invoice')
@section('topbar','Repair parts and invoice')
@section('content')
<div class="pagehead"><div><div class="eyebrow">R06 / R07</div><h1>RA-R{{ $r->id }} — Parts & Invoice Preview</h1><p class="sub">{{ $r->device_brand }} {{ $r->device_model }} · {{ $branch->name }}</p></div><a class="btn soft" href="{{ route('ra.repairs.show', \App\Support\RaRepairSlug::key($r->id)) }}">Repair ticket</a></div>
@if(session('success'))<div class="card" style="margin-bottom:15px;color:#166534">{{ session('success') }}</div>@endif
@if($errors->any())<div class="card" style="margin-bottom:15px;color:#b91c1c">{{ $errors->first() }}</div>@endif
<div class="card"><h2>R06 — Confirm parts consumed</h2><p class="tiny">Submitting this action immediately deducts stock from the repair branch and writes an immutable movement. Use only when a part has physically been used. Serialized/IMEI items are blocked.</p>
@if($canIssue)
<form method="POST" action="{{ route('ra.repair.parts.issue', \App\Support\RaRepairSlug::key($r->id)) }}">@csrf
<input type="hidden" name="request_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}" />
<div class="field"><label>Part (non-serialized, available in this branch)</label><select name="product_id" required><option value="">Select part</option>
@foreach($products as $p)
<option value="{{ $p->id }}">{{ $p->name }} — {{ $p->sku }} (available {{ $p->quantity }})</option>
@endforeach
</select></div><div class="field"><label>Quantity used</label><input type="number" name="quantity" min="1" max="10000" value="1" required/></div>
<button class="btn" onclick="return confirm('Confirm physical part consumption? Stock will be deducted immediately.')">Confirm parts used and deduct stock</button></form>
@else<p>Only owner or manager can confirm parts consumption.</p>@endif
</div>
<div class="card"><h2>Part usage history</h2><div class="table-wrap"><table><thead><tr><th>Date</th><th>Part</th><th>Qty</th><th>Unit cost</th><th>Movement</th></tr></thead><tbody>
@forelse($parts as $line)
<tr><td>{{ $line->created_at }}</td><td>{{ $line->product_name }} / {{ $line->sku }}</td><td>{{ $line->quantity }}</td><td>£{{ number_format($line->unit_cost_pence/100,2) }}</td><td>#{{ $line->movement_id }}</td></tr>
@empty
<tr><td colspan="5">No parts used yet.</td></tr>
@endforelse
</tbody></table></div></div>
<div class="card" id="invoice-preview"><h2>R07 — Printable repair invoice preview</h2><p class="tiny">DRAFT ONLY — not issued, not a VAT invoice, no customer payment recorded. Tax treatment and invoice numbering must be validated before production invoice issuance.</p>
<p><b>Customer:</b> {{ $customer->name ?? 'Unknown' }}</p><p><b>Device:</b> {{ $r->device_brand }} {{ $r->device_model }}</p><p><b>Repair:</b> {{ $r->fault }}</p>
<p><b>Accepted repair quote (gross indicative):</b> £{{ number_format($r->quote_pence/100,2) }}</p>
<p><b>Warranty:</b> {{ $r->warranty_days }} days (existing ticket setting; terms and start date not yet certified)</p>
<p class="tiny">Parts listed above are usage/cost records, not additional charges. Do not charge them twice.</p>
<button type="button" class="btn" onclick="window.print()">Print draft</button>
</div>
@endsection
