@extends('ra.layout')
@section('title','Repair Intake Condition')
@section('topbar','Repair intake condition')
@section('content')
<div class="pagehead"><div><div class="eyebrow">RETAIL REPAIR #{{ $repair->id }}</div><h1>Device intake condition & accessories</h1><p class="sub">Document physical condition and included items for a real customer repair. Does not approve QC, payment or device handover.</p></div><a class="btn" href="{{ route('ra.w91.repair_review.index') }}?repair_id={{ $repair->id }}">Repair Review Hub</a></div>
@if(session('message'))<div class="card" style="color:#176c47;margin-bottom:16px">{{ session('message') }}</div>@endif
@if($errors->any())<div class="card" style="color:#a12222;margin-bottom:16px">{{ $errors->first() }}</div>@endif
@if(!$ready)<div class="card"><h2>W102 migration pending</h2><p>Intake recording is unavailable until the targeted MySQL migration completes.</p></div>
@elseif($entries->isEmpty())
<div class="card" style="padding:20px"><h2>Record actual intake condition</h2><p class="sub">One immutable original intake snapshot per repair; do not create a test customer transaction.</p>
<form method="POST" action="{{ route('ra.w102.intake.store',$repair->id) }}">@csrf
<div class="form-grid">
<div class="field"><label>Screen *</label><select name="screen_condition" required><option value="">Choose</option><option value="intact">Intact</option><option value="cracked">Cracked</option><option value="scratched">Scratched</option><option value="not_checked">Not checked</option></select></div>
<div class="field"><label>Housing *</label><select name="housing_condition" required><option value="">Choose</option><option value="intact">Intact</option><option value="damaged">Damaged</option><option value="scratched">Scratched</option><option value="not_checked">Not checked</option></select></div>
<div class="field"><label>Power *</label><select name="power_status" required><option value="">Choose</option><option value="powers_on">Powers on</option><option value="does_not_power_on">Does not power on</option><option value="not_checked">Not checked</option></select></div>
<div class="field"><label>Accessories / items received *</label><input name="included_items" required maxlength="500" placeholder="e.g., device only (no charger)"></div>
<div class="field"><label>Customer acknowledgement reference (optional)</label><input name="ack_reference" maxlength="160" placeholder="Actual receipt or signed record reference"></div>
<div class="field"><label>Condition notes *</label><textarea name="condition_notes" minlength="10" maxlength="3000" required></textarea></div>
</div>
<label><input name="confirmed" type="checkbox" value="1" required> I have inspected the actual device and documented only genuine intake evidence.</label>
<div style="margin-top:14px"><button class="btn btn-primary" type="submit">Save original intake snapshot</button></div>
</form></div>
@else
<div class="card" style="padding:20px"><h2>Original intake evidence (locked)</h2>
@foreach($entries as $e)
<p><strong>Screen:</strong> {{ $e->screen_condition }} · <strong>Housing:</strong> {{ $e->housing_condition }} · <strong>Power:</strong> {{ $e->power_status }}</p>
<p><strong>Items:</strong> {{ $e->included_items }}</p><p><strong>Notes:</strong> {{ $e->condition_notes }}</p><p><strong>Customer acknowledgement reference:</strong> {{ $e->ack_reference ?: 'Not supplied' }}</p>
<p class="sub">Recorded {{ $e->created_at }} · Internal evidence only</p>
@endforeach
</div>
@endif
<div class="card" style="margin-top:18px"><strong>Customer handover: HOLD</strong><p>W84 server-side HTTP423 protection remains unchanged. This intake record cannot unlock it or certify warranty, payment or QC.</p></div>
@endsection
