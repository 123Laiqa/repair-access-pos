@extends('ra.layout')
@section('title','Corporate Billing Review')
@section('topbar','Corporate billing review')
@section('content')
<div class="pagehead"><div><div class="eyebrow">C15 / INTERNAL APPROVAL</div><h1>Billing draft review — Batch #{{ $batch->id }}</h1><p class="sub">Internal review only. Not a tax invoice or payment request.</p></div><a class="btn light" href="{{ route('ra.corporate.closeout',$batch->id) }}">Back to closeout</a></div>
@if(session('message'))<div class="notice">{{ session('message') }}</div>@endif
@if($errors->any())<div class="notice error">{{ $errors->first() }}</div>@endif
<div class="card"><h2>Original billing draft (read-only)</h2><p>Draft #{{ $draft->id }} · Status: <strong>{{ strtoupper($draft->status) }}</strong></p><p>Reference: {{ $draft->reference ?: '—' }}</p><p>Description: {{ $draft->description }}</p><p>GBP {{ number_format($draft->amount_ex_vat,2) }} excluding VAT · Indicative VAT {{ $draft->vat_rate }}%</p><p>Draft creator ID: {{ $draft->created_by }}</p><div class="notice">Approval does not issue an invoice, post VAT, change ledgers, or collect funds.</div></div>
<div class="card"><h2>Decision</h2>
@if($draft->status === 'draft')
@if((int)$draft->created_by === (int)auth()->id())<div class="notice">A different authorised Owner or Manager must review this draft.</div>
@else<form method="POST" action="{{ route('ra.corporate.billing.decide',$batch->id) }}">@csrf<label>Decision</label><select name="decision" required><option value="approved">Approve for future invoice preparation</option><option value="rejected">Reject draft</option></select><label>Review reason / note (required)</label><textarea name="reason" minlength="5" maxlength="2000" required></textarea><button class="btn" type="submit">Record decision</button></form>@endif
@else<div class="notice">Decision finalized; draft is locked.</div>@endif</div>
<div class="card"><a class="btn light" href="{{ route('ra.corporate.invoice.preparation',$batch->id) }}">Invoice preparation (C16) — not issued</a></div>
<div class="card"><h2>Decision history</h2>@forelse($decisions as $row)<p>{{ $row->decided_at }} · {{ strtoupper($row->decision) }} · Reviewer ID {{ $row->actor_id }} — {{ $row->reason }}</p>@empty<p>No decision recorded yet.</p>@endforelse</div>
@endsection
