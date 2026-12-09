@extends('ra.layout')
@section('title','Repair #'.$repair->id.' collection identity')
@section('topbar','Customer collection identity')
@section('content')
<div class="pagehead"><div><div class="eyebrow">RETAIL REPAIR · #RA-R{{ $repair->id }}</div><h1>Recipient identity verification</h1><p class="sub">{{ $repair->device_brand }} {{ $repair->device_model }}</p></div><a class="btn light" href="{{ route('ra.w82.qc.show',$repair->id) }}">QC &amp; Handover</a></div>
<div class="notice"><b>REPAIRED DEVICE HANDOVER: HOLD.</b> An authorised cashier, manager or Owner records the recipient check. A different Owner reviews the evidence. It does not create an invoice, settle payment, approve QC or bypass W84 HTTP 423. Do not enter identity-document numbers or upload ID copies here.</div>
@if(session('success'))<div class="notice">{{ session('success') }}</div>@endif
@if($errors->any())<div class="card"><b>Action not saved</b><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
@if(!$ready)
<div class="card"><h2>W108 targeted MySQL migration pending</h2><p>No identity records can be saved before the migration is reviewed and applied.</p></div>
@else
@php $latest=$entries->first(); $canCreate=in_array($repair->status,['completed','ready_for_collection'],true) && (!$latest || $latest->status==='rejected'); @endphp
<div class="card"><h2>Current decision</h2><p><b>{{ $latest ? strtoupper($latest->status) : 'NOT RECORDED' }}</b> — identity is not payment clearance or device collection.</p></div>
@if($canCreate && $canRecord)
<div class="card"><h2>Record genuine recipient verification</h2><p>Staff must inspect genuine evidence first. No fake production identity or historical collection records.</p>
<form method="POST" action="{{ route('ra.w108.identity.record',$repair->id) }}">@csrf
<label>Recipient name * <input name="recipient_name" required maxlength="160" value="{{ old('recipient_name') }}"></label>
<label>Recipient relationship * <select name="recipient_relation" required><option value="customer">Customer</option><option value="authorized_representative">Authorized representative</option></select></label>
<label>Verification method * <select name="verification_method" required><option value="in_person_known">Known customer in person</option><option value="photo_id_inspected">Photo ID inspected (no ID number stored)</option><option value="authorization_letter">Authorization letter inspected</option></select></label>
<label>Real evidence/job reference * <input name="evidence_reference" required minlength="5" maxlength="160"></label>
<label>Condition / verification notes * <textarea name="notes" required minlength="8" maxlength="2000"></textarea></label>
<label><input type="checkbox" name="ack" value="1" required> I personally checked authentic recipient evidence; this does NOT hand over the device.</label>
<p><button class="btn" type="submit">Record identity evidence — awaiting review</button></p></form></div>
@endif
<div class="card"><h2>Immutable review history</h2>
@if($entries->isEmpty())<p>No recipient checks recorded.</p>@endif
@foreach($entries as $e)
<div style="padding:14px 0;border-bottom:1px solid #ddd"><p><b>#{{ $e->id }} — {{ strtoupper($e->status) }}</b> · {{ $e->created_at }}</p><p>Recipient: {{ $e->recipient_name }} · {{ $e->recipient_relation }} · {{ $e->verification_method }}</p><p>Reference: {{ $e->evidence_reference }} · Recorded by staff #{{ $e->recorded_by }}</p><p>Notes: {{ $e->notes }}</p>
@if($e->reviewed_by)<p>Reviewed by #{{ $e->reviewed_by }} · {{ $e->reviewed_at }} · {{ $e->decision_note }}</p>@endif
@if($e->status==='pending_review' && auth()->user()->ra_role==='owner' && (int)$e->recorded_by !== (int)auth()->id())
<form method="POST" action="{{ route('ra.w108.identity.review',[$repair->id,$e->id]) }}">@csrf
<label>Independent review reason * <textarea name="decision_note" required minlength="5" maxlength="500"></textarea></label>
<label><input type="checkbox" name="ack" value="1" required> I independently inspected the original evidence; W84 remains LOCKED.</label>
<button class="btn" name="decision" value="verify" type="submit">Verify evidence</button> <button class="btn light" name="decision" value="reject" type="submit">Reject evidence</button>
</form>
@endif</div>
@endforeach</div>
@endif
@endsection
