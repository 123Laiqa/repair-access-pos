@extends('ra.layout')
@section('title', 'Products · Review')
@section('topbar', 'Products · Review')
@section('content')
@include('ra.grids._style')
@php
    $applied = $batch->applied_at;
    $done = $batch->undone_at;
    $field = ['price_pence'=>'Sale price','category'=>'Category','quantity'=>'Stock quantity'][$batch->field];
    $display = fn ($v) => $batch->field === 'price_pence' ? '£'.number_format($v / 100, 2) : ($v ?? '(no category)');
@endphp
<div class="pg" style="max-width:900px;margin:auto">
<div class="pg-head"><div>
<h1>{{ $done ? 'Changes undone' : ($applied ? 'Changes applied' : 'Review changes') }}</h1>
<p>{{ $field }} · {{ $branch?->name ?? 'Shop-wide' }} · {{ count($changes) }} {{ Str::plural('product', count($changes)) }} affected</p>
</div><a class="btn soft small" href="{{ route('ra.products.bulk') }}">← Back to selection</a></div>
<div style="overflow:auto;background:white;border:1px solid var(--line);border-radius:12px;margin-bottom:16px">
<table style="width:100%;text-align:left;border-spacing:16px">
<thead><tr><th>Product</th><th>SKU</th><th>Original</th><th>{{ $applied ? 'Applied' : 'Proposed' }}</th></tr></thead>
<tbody>
@foreach($changes as $row)
<tr><td>{{ $row['name'] }}</td><td>{{ $row['sku'] }}</td><td>{{ $display($row['old']) }}</td><td><strong>{{ $display($row['new']) }}</strong></td></tr>
@endforeach
</tbody></table></div>
@if($applied)<p>Applied {{ $applied }} @if($done) · Undone {{ $done }} @endif</p>@endif
@if(!$done)
<p>{{ $applied ? 'Undo restores the original values only if every record still matches.' : 'Nothing has changed yet. This preview expires after 15 minutes.' }}</p>
<form class="pg-bar" method="POST" action="{{ route('ra.products.review.commit', $batch->id) }}">
@csrf
<input type="hidden" name="action" value="{{ $applied ? 'undo' : 'apply' }}">
<label style="flex-direction:row;gap:8px;align-items:center;font-size:14px"><input type="checkbox" required name="confirm" value="1"> {{ $applied ? 'Restore all original values' : 'I checked these values' }}</label>
<button style="margin-left:auto;background:#be4808">{{ $applied ? 'Undo changes' : 'Apply changes' }}</button>
</form>
@endif
</div>
@endsection
