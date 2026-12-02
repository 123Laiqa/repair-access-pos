@extends('ra.layout')
@section('title','Repair quotes')
@section('topbar','Repair quotes')
@section('content')
<h1>Repair Quotes &amp; Approvals</h1>
<form method="get" action="{{ route('ra.repair_quotes.index') }}" class="card">
    <label for="quote-reference">Repair reference</label>
    <input id="quote-reference" name="reference" value="{{ $filters['reference'] ?? '' }}" placeholder="RA-R123" maxlength="23">
    <label for="quote-decision">Latest decision</label>
    <select id="quote-decision" name="decision">
        <option value="">All repairs</option>
        @foreach(['awaiting_decision'=>'Awaiting decision','approved'=>'Approved','rejected'=>'Rejected','expired'=>'Expired'] as $value=>$label)
        <option value="{{ $value }}" @selected(($filters['decision'] ?? '') === $value)>{{ $label }}</option>
        @endforeach
    </select>
    <button class="btn" type="submit">Find repairs</button>
    @if(!empty($filters['reference']) || !empty($filters['decision']))<a href="{{ route('ra.repair_quotes.index') }}">Clear filters</a>@endif
</form>
<div class="card"><div class="table-wrap"><table>
<thead><tr><th scope="col">Repair</th><th scope="col">Device</th><th scope="col">Recorded repair amount</th><th scope="col">Latest quote</th><th scope="col">Action</th></tr></thead>
<tbody>
@forelse($tickets as $t)
<tr><td>RA-R{{ $t->id }}</td><td>{{ $t->device_brand }} {{ $t->device_model }}</td><td>£{{ number_format($t->quote_pence/100,2) }}</td>
<td>@if($t->version !== null)£{{ number_format($t->amount_pence/100,2) }} · v{{ $t->version }}<div>{{ ucfirst(str_replace('_',' ',$t->decision)) }}</div>@if($t->valid_until)<div>Valid through {{ $t->valid_until }} (UK)</div>@endif @else No quote yet @endif</td>
<td><a href="{{ route('ra.repair_quotes.show', $t->slug ?: \App\Support\RaRepairSlug::key($t->id)) }}">View quotes</a></td></tr>
@empty<tr><td colspan="5">No matching repair tickets.</td></tr>@endforelse
</tbody></table></div>{{ $tickets->links() }}</div>
@endsection
