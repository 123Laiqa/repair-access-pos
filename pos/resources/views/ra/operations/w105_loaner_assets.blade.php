@extends('ra.layout')
@section('title','Loaner Asset Registry')
@section('topbar','Loaner asset management')
@section('content')
<div class="pagehead"><div><div class="eyebrow">STORE OPERATIONS · COURTESY LOANERS</div><h1>Loaner Asset Inventory</h1><p class="sub">Register the actual shop-owned temporary devices before issuing them to customers. Track maintenance, availability and a permanent audit history.</p></div><a class="btn" href="{{ route('ra.w91.repair_review.index') }}">Repair Review Hub</a></div>
<div class="card" style="margin-bottom:16px"><strong>W104 checkout protection</strong><p>Only registered, available devices from the same permitted branch may be issued as loaners. Devices already checked out cannot be edited, sent to maintenance or retired. W84 repaired-device customer handover remains LOCKED.</p></div>
<?php if(session('message')): ?><div class="card" style="margin-bottom:16px;color:#16744b">{{ session('message') }}</div><?php endif; ?>
<?php if($errors->any()): ?><div class="card" style="margin-bottom:16px;color:#ae2424">{{ $errors->first() }}</div><?php endif; ?>
<?php if(!$ready): ?><div class="card"><h2>W105 migration pending</h2><p>Loaner asset registration is unavailable until the targeted MySQL migration is run.</p></div>
<?php else: ?>
<div class="card" style="margin-bottom:16px"><h2>Register actual shop-owned loaner asset</h2>
<form method="POST" action="{{ route('ra.w105.assets.store') }}">@csrf
<div class="form-grid">
<div class="field"><label>Permitted branch *</label><select name="ra_branch_id" required><option value="">Choose branch</option><?php foreach($branchList as $b): ?><option value="{{ $b->id }}">{{ $b->name }}</option><?php endforeach; ?></select></div>
<div class="field"><label>Unique asset tag *</label><input name="asset_tag" required minlength="2" maxlength="100" placeholder="Shop asset inventory reference"></div>
<div class="field"><label>Device description *</label><input name="device_description" required minlength="5" maxlength="240" placeholder="Real brand, model, serial label"></div>
<div class="field"><label>Starting asset condition *</label><textarea name="starting_condition" required minlength="12" maxlength="1500"></textarea></div>
</div>
<label><input type="checkbox" required name="attested" value="1"> I am registering a real shop-owned courtesy device, not a test item.</label>
<div style="margin-top:12px"><button class="btn btn-primary" type="submit">Register asset</button></div></form></div>
<div class="card"><h2>Registered loaner devices</h2><form method="GET"><input name="q" placeholder="Search asset tag or device" value="{{ request('q') }}"><button class="btn" type="submit">Search</button></form>
<?php if($assets->isEmpty()): ?><p>No registered loaner assets found.</p><?php else: ?>
<table class="table" style="width:100%"><thead><tr><th>Asset / Branch</th><th>Availability</th><th>Update & audit</th></tr></thead><tbody>
<?php foreach($assets as $a): ?><tr><td><strong>{{ $a->asset_tag }}</strong><p>{{ $a->device_description }}</p><p>Branch #{{ $a->ra_branch_id }}</p><p>Initial condition: {{ $a->starting_condition }}</p></td>
<td><?php if($a->in_use): ?><strong>Checked out</strong><?php else: ?>{{ ucfirst($a->status) }}<?php endif; ?></td><td>
<?php if($a->in_use): ?><p>Return the device in W104 before editing.</p><?php else: ?>
<form method="POST" action="{{ route('ra.w105.assets.update',$a->id) }}">@csrf
<label>Device description</label><input name="device_description" value="{{ $a->device_description }}" required minlength="5" maxlength="240">
<label>Status</label><select name="status"><option value="available" {{ $a->status==='available'?'selected':'' }}>Available</option><option value="maintenance" {{ $a->status==='maintenance'?'selected':'' }}>Maintenance</option><option value="retired" {{ $a->status==='retired'?'selected':'' }}>Retired</option></select>
<label>Audit reason</label><input name="reason" minlength="10" maxlength="500" required placeholder="Genuine change reason"><button class="btn" type="submit">Save change</button></form>
<?php endif; ?></td></tr><?php endforeach; ?></tbody></table>
<?php endif; ?></div>
<div class="card" style="margin-top:16px"><h2>Loaner asset change audit</h2>
<?php if($audit->isEmpty()): ?><p>No registered asset events found.</p><?php else: ?>
<table class="table" style="width:100%"><thead><tr><th>Asset ID</th><th>Action</th><th>Staff ID</th><th>Reason</th><th>Time</th></tr></thead><tbody>
<?php foreach($audit as $event): ?><tr><td>#{{ $event->ra_loaner_asset_id }}</td><td>{{ $event->action }}</td><td>#{{ $event->performed_by }}</td><td>{{ $event->reason }}</td><td>{{ $event->created_at }}</td></tr><?php endforeach; ?></tbody></table>
<?php endif; ?></div>
<?php endif; ?>
@endsection
