@extends('ra.layout')
@section('title','Repair Storage Locations')
@section('topbar','Repair storage locations')
@section('content')
<div class="pagehead"><div><div class="eyebrow">STORE OPERATIONS · REPAIR STORAGE</div><h1>Repair storage bins</h1><p class="sub">Register shelf/bin locations per permitted branch. Keep a traceable physical location for each real repair device.</p></div><a class="btn" href="{{ route('ra.w91.repair_review.index') }}">Repair Review Hub</a></div>
<div class="card" style="margin-bottom:16px"><strong>W84 customer handover: HOLD</strong><p>Storage assignment never releases a device to a customer, approves QC or records money.</p></div>
<?php if(session('message')): ?><div class="card" style="margin-bottom:16px;color:#176d42">{{ session('message') }}</div><?php endif; ?>
<?php if($errors->any()): ?><div class="card" style="margin-bottom:16px;color:#a12222">{{ $errors->first() }}</div><?php endif; ?>
<?php if(!$ready): ?><div class="card"><h2>W106 database migration pending</h2><p>Registering bins is disabled until the targeted MySQL migration has run.</p></div>
<?php else: ?>
<div class="card" style="margin-bottom:16px"><h2>Register a genuine storage bin</h2><form method="post" action="{{ route('ra.w106.storage.locations.create') }}">@csrf
<div class="form-grid"><div class="field"><label>Permitted branch *</label><select name="ra_branch_id" required><option value="">Choose branch</option><?php foreach($branches as $branch): ?><option value="{{ $branch->id }}">{{ $branch->name }} (#{{ $branch->id }})</option><?php endforeach; ?></select></div><div class="field"><label>Unique bin/shelf code *</label><input name="location_code" required maxlength="60" placeholder="e.g. SECURE-SHELF-A1"></div><div class="field"><label>Physical location description *</label><input name="description" required maxlength="240" placeholder="e.g. locked cupboard, bay 1"></div></div>
<label><input type="checkbox" name="confirmed" value="1" required> This bin physically exists in the selected branch.</label><div style="margin-top:14px"><button class="btn btn-primary" type="submit">Register storage bin</button></div></form></div>
<div class="card"><h2>Registered storage bins</h2><?php if($locations->isEmpty()): ?><p>No real storage bins registered yet.</p><?php else: ?>
<table class="table" style="width:100%"><thead><tr><th>Branch</th><th>Code</th><th>Description</th><th>Repairs here</th><th>Status / actions</th></tr></thead><tbody>
<?php foreach($locations as $l): ?><tr><td>#{{ $l->ra_branch_id }}</td><td>{{ $l->location_code }}</td><td>{{ $l->description }}</td><td>{{ $l->occupancy }}</td><td>{{ $l->is_active ? 'Available' : 'Inactive' }}
<form method="post" action="{{ route('ra.w106.storage.locations.status',$l->id) }}" style="margin-top:8px">@csrf<input type="hidden" name="status" value="{{ $l->is_active ? 'inactive' : 'active' }}"><input name="reason" required minlength="8" maxlength="300" placeholder="Genuine reason for status change"><button class="btn" type="submit">{{ $l->is_active ? 'Deactivate (must be empty)' : 'Reactivate' }}</button></form>
</td></tr><?php endforeach; ?></tbody></table><?php endif; ?></div>
<?php endif; ?>
@endsection
