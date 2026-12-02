@extends('ra.layout')
@section('title','Repair Loaner Checkout')
@section('topbar','Repair loaner register')
@section('content')
<div class="pagehead"><div><div class="eyebrow">RETAIL REPAIR #{{ $repair->id }}</div><h1>Courtesy device checkout & return</h1><p class="sub">Register an actual temporary loaner issued to this repair customer and independently record its return.</p></div><a class="btn" href="{{ route('ra.w91.repair_review.index') }}">Repair Review Hub</a></div>
<div class="card" style="margin-bottom:16px"><strong>Repaired device handover: HOLD</strong><p>This loaner register does not issue a customer invoice, collect a deposit, change inventory, or override W84 HTTP423 repaired-device handover.</p></div>
<?php if(session('message')): ?><div class="card" style="margin-bottom:16px;color:#16744b">{{ session('message') }}</div><?php endif; ?>
<?php if($errors->any()): ?><div class="card" style="margin-bottom:16px;color:#ae2424">{{ $errors->first() }}</div><?php endif; ?>
<?php if(!$ready): ?><div class="card"><h2>W104 migration pending</h2><p>Loaner records cannot be saved until the targeted MySQL migration is complete.</p></div>
<?php else: ?>
<div class="card" style="margin-bottom:16px"><h2>Checkout real courtesy device</h2><p class="sub">The loaner remains a separate temporary asset, not the customer's repaired device. An asset can have only one active checkout per shop.</p>
<form method="POST" action="{{ route('ra.w104.loaner.checkout',$repair->id) }}">@csrf
<div class="form-grid">
<div class="field"><label>Loaner asset tag *</label><input name="asset_tag" required maxlength="100" placeholder="Actual shop asset code"></div>
<div class="field"><label>Loaner device description *</label><input name="device_description" required maxlength="240" placeholder="Brand, model, identifying details"></div>
<div class="field"><label>Actual signed agreement reference *</label><input name="agreement_reference" required maxlength="160"></div>
<div class="field"><label>Expected return date *</label><input type="date" name="due_date" min="{{ date('Y-m-d') }}" required></div>
<div class="field"><label>Condition when issued *</label><textarea name="checkout_condition" required minlength="12" maxlength="1500"></textarea></div>
</div>
<label><input type="checkbox" name="attested" value="1" required> I confirm this is a real customer loaner checkout with documented authorization, not a test.</label>
<div style="margin-top:14px"><button class="btn btn-primary" type="submit">Record loaner checkout</button></div></form></div>
<div class="card"><h2>Loaner issue & return history</h2>
<?php if($entries->isEmpty()): ?><p>No courtesy devices have been issued for this repair.</p><?php else: ?>
<table class="table" style="width:100%"><thead><tr><th>Device / asset</th><th>Checkout</th><th>Status</th><th>Return</th></tr></thead><tbody>
<?php foreach($entries as $e): ?><tr><td><strong>{{ $e->asset_tag }}</strong><p>{{ $e->device_description }}</p><p>{{ $e->checkout_condition }}</p></td><td>{{ $e->agreement_reference }}<p>Due: {{ $e->due_date }}</p><p>Issued: {{ $e->checked_out_at }}</p></td><td>{{ $e->status }}<?php if($e->status==='out' && $e->due_date<date('Y-m-d')): ?> — OVERDUE<?php endif; ?></td><td>
<?php if($e->status==='out'): ?><form method="POST" action="{{ route('ra.w104.loaner.return',[$repair->id,$e->id]) }}">@csrf
<label>Actual return reference *</label><input name="return_reference" maxlength="160" required>
<label>Condition on return *</label><textarea name="return_condition" minlength="12" maxlength="1500" required></textarea>
<label><input type="checkbox" name="returned_attested" value="1" required> I inspected the actual returned loaner.</label>
<button class="btn" type="submit">Confirm device returned</button></form>
<?php else: ?>Returned: {{ $e->returned_at }}<p>{{ $e->return_reference }}</p><p>{{ $e->return_condition }}</p><?php endif; ?>
</td></tr><?php endforeach; ?></tbody></table><?php endif; ?>
</div>
<?php endif; ?>
@endsection
