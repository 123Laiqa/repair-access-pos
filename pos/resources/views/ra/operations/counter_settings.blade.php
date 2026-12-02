@extends('ra.layout')
@section('title','Counter Preferences')
@section('topbar','Counter preferences')
@section('content')
<div class="pagehead"><div><div class="eyebrow">Simple shop experience</div><h1>Counter preferences</h1><p class="sub">Choose only the optional fields needed at your counter. Mandatory customer, repair and accounting checks remain unchanged.</p></div><a class="btn soft" href="{{ route('ra.fast_repair') }}">New repair →</a></div>
<div class="card"><h2>Booking defaults</h2><form method="POST" action="{{ route('ra.counter.settings.save') }}">@csrf
<div class="field"><label for="default_branch">Preferred branch (optional)</label><select id="default_branch" name="default_branch_id"><option value="">First accessible active branch</option>@foreach($branches as $branch)<option value="{{ $branch->id }}" @selected((int)$preferences['default_branch_id']===(int)$branch->id)>{{ $branch->name }}</option>@endforeach</select><small class="field-help">Staff can still change the branch during booking. Only active branches in your shop are listed.</small></div>
<h3 style="margin-top:22px">Optional fields on quick booking</h3>
@foreach(['show_technician'=>'Technician assignment','show_imei'=>'IMEI / serial number','show_notes'=>'Quick notes'] as $key=>$label)
<div style="margin:12px 0"><label style="display:flex;align-items:center;gap:12px"><input type="checkbox" name="{{ $key }}" value="1" @checked($preferences[$key]) style="width:18px;height:18px"> {{ $label }}</label></div>
@endforeach
<p class="tiny">Disabling an optional field hides it for new counter bookings. Historical tickets and existing assignments remain preserved. Technician jobs can be assigned later from the repair workflow.</p>
<button class="btn">Save counter preferences</button></form></div>
@endsection
