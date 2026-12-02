@extends('ra.layout')
@section('title','Corporate Closeout & Billing Draft')
@section('topbar','Corporate batch closeout')
@section('content')
<div class="pagehead"><div><div class="eyebrow">C14 / INTERNAL OPERATIONS</div><h1>Batch #{{ $batch->id }} closeout</h1><p class="sub">{{ $account->name }} · Complete physical returns before closing. Billing drafts do not post invoices.</p></div><a class="btn light" href="{{ route('ra.corporate.batch',$batch->id) }}">Back to batch</a></div>
@if(session('message'))<div class="notice">{{ session('message') }}</div>@endif
@if($errors->any())<div class="notice error">{{ $errors->first() }}</div>@endif
<div class="card"><h2>Device completion</h2><p>Total: {{ $count }} · Remaining open: {{ $remaining }}</p>@foreach($counts as $status=>$total)<p>{{ str_replace('_',' ',$status) }}: {{ $total }}</p>@endforeach
@if($closeout)<div class="notice">Closed at {{ $closeout->closed_at }} · handover reference {{ $closeout->handover_reference }}</div>
@elseif($count && $remaining===0)<form method="POST" action="{{ route('ra.corporate.closeout.store',$batch->id) }}">@csrf<label>Handover / collection reference</label><input name="handover_reference" maxlength="120" minlength="3" required><label>Internal note (optional)</label><textarea name="internal_note" maxlength="2000"></textarea><button class="btn">Record batch closeout</button></form>
@else<div class="notice">Closeout locked until all devices are returned or rejected.</div>@endif</div>
<div class="card"><a class="btn light" href="{{ route('ra.corporate.billing.review',$batch->id) }}">Review billing draft (C15)</a></div>
<div class="card"><h2>Billing preparation — internal draft only</h2><div class="notice">No posted invoice, payment, settlement, VAT return or accounting journal will be created.</div>
@if($draft)<p>Draft #{{ $draft->id }} · {{ $draft->description }} · GBP {{ number_format($draft->amount_ex_vat,2) }} ex VAT · VAT rate {{ $draft->vat_rate }}%. Status: {{ $draft->status }}</p>
@else<form method="POST" action="{{ route('ra.corporate.billing.draft',$batch->id) }}">@csrf<label>Reference (optional)</label><input name="reference" maxlength="120"><label>Description</label><textarea name="description" maxlength="3000" required></textarea><div class="form-grid"><div><label>Amount excluding VAT (GBP)</label><input type="number" min="0" max="99999999" step="0.01" name="amount_ex_vat" required></div><div><label>Indicative VAT rate (%)</label><input type="number" min="0" max="100" step="0.01" name="vat_rate" value="20" required></div></div><button class="btn">Create billing draft</button></form>@endif</div>
@endsection
