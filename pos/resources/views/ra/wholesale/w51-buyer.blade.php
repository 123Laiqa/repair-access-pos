@extends('ra.layout')
@section('content')
<div style="max-width:1060px;margin:auto;padding:24px 12px;color:#102d50">
  <div style="font-size:12px;color:#2478e7;font-weight:800;letter-spacing:1.5px">W51 / BUYER</div>
  <h1 style="font-size:30px;margin:8px 0">Wholesale PO Readiness</h1>
  <p style="line-height:1.6">Prepare an existing buyer-shop inspection for the native Purchase Order workflow. This page only helps create a <strong>draft</strong> PO using the existing validated form. It never submits a PO, records a Goods Receipt, adjusts stock, creates an invoice or requests payment.</p>
  <p><a href="{{ route('ra.po.index') }}">Open native Purchase Orders</a> · <a href="{{ route('ra.products') }}">Open POS Products</a> · <a href="{{ route('ra.branches') }}">Open Branches</a> · <a href="{{ route('ra.wholesale.grnlink.buyer') }}">Return to W49 PO Handoff</a></p>
  @if($branches->isEmpty())<div style="background:#fff3db;padding:14px;border-radius:8px">No active buyer branch. Create a branch under Branches before preparing a PO.</div>@endif
  @forelse($rows as $entry)
   @php($i=$entry['inspection'])
   <div style="padding:20px;margin:16px 0;border:1px solid #d6e5f5;border-radius:14px;background:white">
    <h2 style="font-size:19px;margin:0 0 12px">Inspection #{{ $i->inspection_id }} · Enquiry #{{ $i->order_request_id }}</h2>
    <p>Supplier: <strong>{{ $i->supplier_name }}</strong> · SKU <strong>{{ $i->supplier_sku }}</strong> · Matched count <strong>{{ $i->counted_quantity }}</strong></p>
    <div style="line-height:1.8">
     <div>{{ $branches->isNotEmpty() ? '✓' : '✕' }} Active branch: {{ $branches->isNotEmpty() ? $branches->count().' available' : 'missing' }}</div>
     <div>{{ $entry['supplier'] ? '✓' : '✕' }} Native PO supplier: {{ $entry['supplier'] ? $entry['supplier']->name : 'missing — add exactly matching name via Purchase Orders' }}</div>
     <div>{{ $entry['products']->count()===1 ? '✓' : '✕' }} Active buyer POS product with matching SKU: {{ $entry['products']->count()===1 ? $entry['products']->first()->name : ($entry['products']->isEmpty() ? 'missing — create product via POS Products' : 'ambiguous duplicate SKU — resolve before proceeding') }}</div>
    </div>
    @if(count($entry['existingOrders']))
     <div style="background:#fff2df;padding:12px;margin-top:12px;border-radius:8px"><strong>Existing matching PO found. Do not create a duplicate.</strong>
      @foreach($entry['existingOrders'] as $po)<p><a href="{{ route('ra.po.show',$po->id) }}">{{ $po->reference }} ({{ $po->status }})</a> — @if($po->status==='draft')open and submit in native PO screen @else submitted: return to W49 handoff @endif</p>@endforeach
     </div>
    @elseif($branches->isNotEmpty() && $entry['supplier'] && $entry['products']->count()===1)
     <form method="POST" action="{{ route('ra.po.create') }}" style="border-top:1px solid #e5edf7;margin-top:16px;padding-top:16px">@csrf
       <input type="hidden" name="supplier_id" value="{{ $entry['supplier']->id }}">
       <input type="hidden" name="lines[0][product_id]" value="{{ $entry['products']->first()->id }}">
       <input type="hidden" name="lines[0][quantity]" value="{{ $i->counted_quantity }}">
       <input type="hidden" name="notes" value="W51 manual draft for wholesale inspection #{{ $i->inspection_id }} / enquiry #{{ $i->order_request_id }}. NO stock or financial posting.">
       <label style="display:block;font-weight:700">Active branch<br><select name="ra_branch_id" required style="width:100%;padding:10px;border:1px solid #bfd2ea;border-radius:8px;margin:6px 0 12px">@foreach($branches as $b)<option value="{{ $b->id }}">{{ $b->name }}</option>@endforeach</select></label>
       <label style="display:block;font-weight:700">Unit cost in GBP — manually verify, no inferred pricing<br><input type="text" name="lines[0][unit_cost]" required pattern="[0-9]{1,8}(\.[0-9]{1,2})?" placeholder="e.g. 80.00" style="width:100%;padding:10px;border:1px solid #bfd2ea;border-radius:8px;margin:6px 0 12px"></label>
       <p style="font-size:13px">This creates only a <strong>draft</strong> in the native POS Purchase Orders system. You must separately inspect and submit that draft. Do not use test prices for a real purchase.</p>
       <button type="submit" style="background:#287fef;border:0;padding:11px 18px;border-radius:8px;color:white;font-weight:bold;cursor:pointer">Create native draft PO (no stock change)</button>
     </form>
    @else
     <p style="color:#9c5d13;margin-top:12px">Complete the missing prerequisite(s) using the links above, then refresh this page.</p>
    @endif
   </div>
  @empty
   <div style="padding:20px;border:1px solid #d6e5f5;background:white;border-radius:12px">No unlinked, count-matched, good-condition wholesale inspections for this buyer shop.</div>
  @endforelse
</div>
@endsection
