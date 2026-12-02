@extends('ra.layout')
@section('title','Customer Service Access')
@section('topbar','Staff permissions')
@section('content')
<div class="pagehead"><div><div class="eyebrow">People & security</div><h1>Customer Service access</h1>
<p class="sub">Only the shop Owner can manage these permissions. Super Admin access is separate. Branch restrictions still apply.</p></div><a class="btn soft" href="{{ route('ra.staff') }}">Back to Staff & Access</a></div>
@if(session('message'))<div class="notice">{{ session('message') }}</div>@endif
@if(!$ready)
<div class="card"><h2>W118 migration pending</h2><p>Permissions are read-only until the targeted MySQL migration is applied. Existing Manager access remains unchanged; Cashier remains denied.</p></div>
@else
<div class="card"><p class="sub"><b>Default behavior:</b> Existing Managers retain legacy access until explicitly changed. Cashiers have no Customer Service access until granted. These permissions never bypass assigned branches or another shop's data. Manager/Cashier cannot create private platform notes or change Support ticket status.</p></div>
@forelse($staff as $person)
<div class="card"><h2>{{ $person->name }} <span class="pill">{{ ucfirst($person->ra_role) }}</span></h2><p class="sub">{{ $person->email }} · {{ ucfirst($person->ra_status) }}</p>
<form method="POST" action="{{ route('ra.w118.access.update',$person->id) }}">@csrf
<div class="checkbox-grid">
@foreach(['complaints'=>'Customer Complaints','notifications'=>'Complaint Notifications','support'=>'Support Tickets'] as $module=>$label)
<label class="check-row"><input type="checkbox" name="modules[]" value="{{ $module }}" {{ !empty($grants[$person->id][$module]) ? 'checked' : '' }}>{{ $label }}</label>
@endforeach
</div><p class="sub">For cashiers, complaint access allows intake and response/follow-up only. Assignment, resolution, escalation and case reopening are restricted.</p>
<button class="btn" type="submit">Save permissions</button></form></div>
@empty <div class="card">No Manager or Cashier accounts found for this shop.</div>
@endforelse
@endif
@endsection
