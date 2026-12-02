@extends('ra.layout')
@section('title','Repair Internal Custody')
@section('topbar','Repair internal custody')
@section('content')
<div class="pagehead"><div><div class="eyebrow">RETAIL REPAIR #{{ $repair->id }}</div><h1>Internal device custody transfers</h1><p class="sub">A recorded staff-to-staff handoff request followed by independent recipient acceptance or rejection. This is NOT a customer handover.</p></div><a class="btn" href="{{ route('ra.w91.repair_review.index') }}">Repair Review Hub</a></div>
<div class="card" style="margin-bottom:16px"><strong>Customer handover: HOLD</strong><p>W84 HTTP423 remains unchanged. Internal custody confirmation is not a payment, QC approval, identity verification or customer release.</p></div>
<?php if(session('message')): ?><div class="card" style="margin-bottom:16px;color:#16744b">{{ session('message') }}</div><?php endif; ?>
<?php if($errors->any()): ?><div class="card" style="margin-bottom:16px;color:#a12222">{{ $errors->first() }}</div><?php endif; ?>
<?php if(!$ready): ?><div class="card"><h2>W103 migration pending</h2><p>This page is read-only until the targeted MySQL table is created.</p></div>
<?php else: ?>
<div class="card" style="margin-bottom:16px"><h2>Request genuine internal handoff</h2><p class="sub">Only a current authorized custodian may start the next transfer. A new handoff is blocked while another is awaiting confirmation.</p>
<form method="POST" action="{{ route('ra.w103.custody.request',$repair->id) }}">@csrf
<div class="form-grid"><div class="field"><label>Receiving authorized staff member *</label><select name="recipient_user_id" required><option value="">Select a different permitted user</option><?php foreach($users as $person): ?><option value="{{ $person->id }}">{{ $person->name }} ({{ $person->ra_role }})</option><?php endforeach; ?></select></div><div class="field"><label>Actual handoff reference *</label><input name="handoff_reference" maxlength="160" required placeholder="Real internal job-sheet or signed custody reference"></div><div class="field"><label>Device/accessories condition at handoff *</label><textarea name="handoff_note" minlength="12" maxlength="2000" required></textarea></div></div>
<label><input type="checkbox" name="confirmed" value="1" required> I am recording an actual staff-to-staff device handoff, not a test or customer collection.</label>
<div style="margin-top:14px"><button class="btn btn-primary" type="submit">Request internal custody transfer</button></div></form></div>
<div class="card"><h2>Internal custody audit history</h2>
<?php if($entries->isEmpty()): ?><p>No internal device transfers recorded.</p><?php else: ?>
<table class="table" style="width:100%"><thead><tr><th>From</th><th>To</th><th>Reference / notes</th><th>Status</th><th>Review</th></tr></thead><tbody>
<?php foreach($entries as $e): ?><tr><td>{{ $e->giver_name ?: '#'.$e->requested_by }}</td><td>{{ $e->receiver_name ?: '#'.$e->recipient_user_id }}</td><td>{{ $e->handoff_reference }}<p>{{ $e->handoff_note }}</p></td><td>{{ $e->status }}</td><td>
<?php if($e->status==='pending' && (int)$e->recipient_user_id===(int)$u->id && (int)$e->requested_by!==(int)$u->id): ?>
<form method="POST" action="{{ route('ra.w103.custody.decide',[$repair->id,$e->id]) }}">@csrf
<label>Review explanation</label><input name="decision_note" minlength="8" maxlength="1000" required>
<button class="btn" name="decision" value="accepted" type="submit">Confirm received</button> <button class="btn" name="decision" value="rejected" type="submit">Reject handoff</button></form>
<?php else: ?>
{{ $e->decision_note ?: 'Awaiting recipient decision' }}
<?php endif; ?>
</td></tr><?php endforeach; ?></tbody></table>
<?php endif; ?>
</div>
<?php endif; ?>
@endsection
