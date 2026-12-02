@extends('ra.layout')
@section('title','Repair Storage Location')
@section('topbar','Repair storage position')
@section('content')
<div class="pagehead"><div><div class="eyebrow">RETAIL REPAIR #{{ $repair->id }}</div><h1>Device storage position & movement</h1><p class="sub">Assign the physical bin for this actual repair and retain every movement with a genuine job reference.</p></div><a class="btn" href="{{ route('ra.w106.storage.index') }}">Storage Bins</a></div>
<div class="card" style="margin-bottom:16px"><strong>Customer handover: HOLD</strong><p>Changing a bin does not transfer staff custody (W103), change repair status, release the repaired device, alter stock or certify payment.</p></div>
<?php if(session('message')): ?><div class="card" style="margin-bottom:16px;color:#17703f">{{ session('message') }}</div><?php endif; ?>
<?php if($errors->any()): ?><div class="card" style="margin-bottom:16px;color:#a12222">{{ $errors->first() }}</div><?php endif; ?>
<?php if(!$ready): ?><div class="card"><h2>W106 migration pending</h2><p>Device position recording requires the targeted MySQL migration.</p></div>
<?php else: ?>
<div class="card" style="margin-bottom:16px"><h2>Current physical location</h2><p><strong>{{ $current ? $current->location_code : 'NOT RECORDED' }}</strong></p><p class="sub">An existing completed repair should not receive a fabricated historical position.</p></div>
<div class="card" style="margin-bottom:16px"><h2>Record real storage placement or movement</h2><form method="post" action="{{ route('ra.w106.storage.place',$repair->id) }}">@csrf
<div class="form-grid"><div class="field"><label>Destination bin in repair branch *</label><select required name="location_id"><option value="">Select an available, real bin</option><?php foreach($locations as $l): ?><option value="{{ $l->id }}">{{ $l->location_code }} — {{ $l->description }}</option><?php endforeach; ?></select></div><div class="field"><label>Actual movement reference *</label><input required name="reference" minlength="3" maxlength="160" placeholder="Real job-sheet / location log reference"></div><div class="field"><label>Reason and physical device condition *</label><textarea required name="reason" minlength="12" maxlength="2000"></textarea></div></div>
<label><input type="checkbox" name="confirmed" required value="1"> I physically checked the device placement. This is not a test movement or customer handover.</label><div style="margin-top:14px"><button class="btn btn-primary" type="submit">Save actual location movement</button></div></form></div>
<div class="card"><h2>Storage movement audit history</h2><?php if($movements->isEmpty()): ?><p>No movements recorded.</p><?php else: ?><table class="table" style="width:100%"><thead><tr><th>Date</th><th>From</th><th>To</th><th>Reference and reason</th><th>Recorded by</th></tr></thead><tbody><?php foreach($movements as $m): ?><tr><td>{{ $m->created_at }}</td><td>{{ $m->from_code ?: 'First placement' }}</td><td>{{ $m->to_code }}</td><td>{{ $m->reference }}<p>{{ $m->reason }}</p></td><td>{{ $m->performed_name ?: '#'.$m->performed_by }}</td></tr><?php endforeach; ?></tbody></table><?php endif; ?></div>
<?php endif; ?>
@endsection
