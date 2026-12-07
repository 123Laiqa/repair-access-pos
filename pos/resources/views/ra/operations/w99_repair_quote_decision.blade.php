@extends('ra.layout')
@section('title','Repair quote decision evidence')
@section('topbar','Repair quote decision evidence')
@section('content')
<div class="page-head"><div><div class="eyebrow">RETAIL REPAIR #{{ $repair->id }}</div><h1>Customer quote decision — evidence review</h1><p class="muted">An authorised cashier, manager or Owner records the customer’s approval or decline. A different Owner reviews the evidence.</p></div><a class="btn light" href="{{ route('ra.w91.repair_review.index') }}">Repair Review Hub</a></div>
<div class="card"><h2>Internal evidence only — handover HOLD</h2><p>Quote: <strong>£{{ number_format(((int)$repair->quote_pence)/100,2) }}</strong>. Recording a decision does not create a customer digital signature, issue an invoice, capture a payment, approve an amount change or unlock W84 handover.</p>
@if(!$ready)
<p><strong>W99 migration pending.</strong> No records can be entered.</p>
@else
@if(session('success'))<p>{{ session('success') }}</p>@endif
@if($errors->any())<p>{{ $errors->first() }}</p>@endif
@if($canRecord)
<h3>Record actual customer communication</h3><form method="POST" action="{{ route('ra.w99.quote_decision.record',$repair->id) }}">@csrf
<label>Customer decision <select name="decision" required><option value="approved">Approved</option><option value="declined">Declined</option></select></label>
<label>Evidence channel <select name="channel" required><option value="in_person">In person</option><option value="phone">Phone</option><option value="email">Email</option><option value="sms">SMS</option><option value="other">Other</option></select></label>
<label>Genuine communication reference <input type="text" name="evidence_reference" minlength="5" maxlength="160" required></label>
<label>Customer communication notes (20+ chars) <textarea name="evidence_note" minlength="20" maxlength="2000" required></textarea></label>
<label><input type="checkbox" name="ack" value="1" required> I have reviewed actual customer communication. This is internal evidence, not electronic customer signature.</label>
<button class="btn primary" type="submit">Record evidence for independent Owner review</button></form>
@endif
@endif</div>
<div class="card"><h2>Recorded evidence</h2>
@if($ready && $entries->count())
<div style="overflow-x:auto"><table class="table"><thead><tr><th>Record</th><th>Decision</th><th>Quote</th><th>Channel</th><th>Reference</th><th>Status</th><th>Review</th></tr></thead><tbody>
@foreach($entries as $e)
<tr><td>#{{ $e->id }}</td><td>{{ $e->decision }}</td><td>£{{ number_format(((int)$e->quote_snapshot_pence)/100,2) }}</td><td>{{ $e->channel }}</td><td>{{ $e->evidence_reference }}</td><td>{{ $e->status }}@if((int)$e->quote_snapshot_pence!==(int)$repair->quote_pence) — OLD QUOTE @endif</td><td>
@if($e->status==='pending_review' && auth()->user()->ra_role==='owner' && (int)$e->recorded_by!==(int)auth()->id())
<form method="POST" action="{{ route('ra.w99.quote_decision.review',[$repair->id,$e->id]) }}">@csrf
<select name="decision" required><option value="confirm">Confirm evidence</option><option value="reject">Reject evidence</option></select><input name="review_note" minlength="10" maxlength="500" placeholder="Review notes" required><label><input type="checkbox" name="ack" value="1" required> I independently reviewed source evidence</label><button class="btn light" type="submit">Submit review</button></form>
@else
{{ $e->review_note ?? 'Not eligible for review here' }}
@endif
</td></tr>
@endforeach
</tbody></table></div>
@else
<p>No customer quote-decision evidence recorded.</p>
@endif
</div>
@endsection
