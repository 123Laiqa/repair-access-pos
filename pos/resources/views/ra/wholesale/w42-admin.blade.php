@extends('ra.layout')
@section('title','Wholesale Quantity Audit')
@section('content')
<div style="max-width:1100px;margin:auto"><div class="eyebrow">W42 / SUPERADMIN</div><h1>Reported Quantity Audit</h1>
<p style="color:#64748b">Read-only supplier-reported catalogue quantity change log. These are not physical inventory movements, reserved stock, invoices or payouts.</p>
@forelse($history as $a)<section class="card" style="margin:14px 0"><b>{{$a->supplier_name}}</b> · {{$a->name}} ({{$a->sku}})<p>{{$a->previous_quantity}} → {{$a->new_quantity}} · Changed by user #{{$a->changed_by}} · {{$a->created_at}}</p><p>Reason: {{$a->reason}}</p></section>@empty<section class="card">No quantity revisions recorded.</section>@endforelse
{{$history->links()}}</div>
@endsection
