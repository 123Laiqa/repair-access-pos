@extends('ra.layout')
@section('title','Repair warranty claims')
@section('topbar','Warranty claims')
@section('content')
<div class="pagehead"><div><h1>Warranty claims — RA-R{{ $repair->id }}</h1><p class="sub">{{ $repair->device_brand }} {{ $repair->device_model }} · Warranty {{ $repair->warranty_days }} days{{ $coverage['warranty_ends_on'] ? ' · covered '.$coverage['warranty_starts_on'].' to '.$coverage['warranty_ends_on'].' (from '.$coverage['coverage_basis'].')' : ' · start date not recorded' }}. Eligibility needs manual verification.</p></div></div>
@if(session('status'))<div class="notice">{{session('status')}}</div>@endif
@if($errors->any())<div class="notice error">{{ $errors->first() }}</div>@endif
<div class="card"><h2>Register a warranty claim</h2><p class="sub">Does not determine eligibility, authorize free work, deduct stock or issue refunds.</p>
@if(in_array($repair->status,['completed','collected'],true))<form method="POST" action="{{ route('ra.warranty.claim.store',$repair->id) }}">@csrf<label for="issue">Customer-reported issue</label><textarea id="issue" name="issue" required minlength="10" maxlength="3000"></textarea><button class="btn">Create claim</button></form>
@else<p class="notice error">Claims can be logged after repair is completed or collected.</p>@endif</div>
<div class="card"><h2>Claim history</h2><div class="table-wrap"><table><thead><tr><th>Reference</th><th>Issue</th><th>Status / review</th></tr></thead><tbody>
@forelse($claims as $c)<tr><td>{{ $c->reference }}<div class="tiny">{{ $c->created_at }}</div></td><td>{{ $c->issue }}</td><td><span class="pill">{{ $c->status }}</span>
@if(!empty($c->warranty_ends_on))<div class="tiny">Cover at claim: {{ $c->warranty_starts_on }} to {{ $c->warranty_ends_on }} ({{ $c->warranty_days }} days) · {{ $c->within_warranty ? 'within warranty' : 'outside warranty' }}</div>@endif
<div class="tiny">Assigned to: {{ $c->assignee_name ?? 'nobody' }}</div>
@if(in_array(auth()->user()->ra_role,['owner','manager'],true) && !in_array($c->status,['declined','resolved'],true))<form method="POST" action="{{ route('ra.warranty.claim.assign',[$repair->id,$c->id]) }}">@csrf<select name="assigned_to" aria-label="Assign claim"><option value="">Nobody</option>@foreach($assignees as $a)<option value="{{ $a['id'] }}" @selected((int)($c->assigned_to ?? 0)===(int)$a['id'])>{{ $a['name'] }}</option>@endforeach</select><button class="btn small soft">Assign</button></form>@endif
@if(in_array(auth()->user()->ra_role,['owner','manager'],true) && !in_array($c->status,['declined','resolved'],true))
<form method="POST" action="{{ route('ra.warranty.claim.review',[$repair->id,$c->id]) }}">@csrf<select name="status" required><option value="under_review">Under review</option><option value="approved">Approved in principle</option><option value="declined">Declined</option><option value="resolved">Resolved</option></select><textarea name="staff_notes" maxlength="2000" required placeholder="Review evidence / reason"></textarea><button class="btn small">Save review</button></form>@else<p class="tiny">{{ $c->staff_notes }}</p>@endif</td></tr>
@empty<tr><td colspan="3">No warranty claims recorded.</td></tr>@endforelse</tbody></table></div></div>
@endsection
