@extends('ra.layout')
@section('title','Trade Provider Approvals')
@section('topbar','Trade provider verification')
@section('content')
<div class="pagehead"><div><div class="eyebrow">Super Admin · Verified B2B network</div><h1>Trade provider approvals</h1><p class="sub">Verify physical workshops before publication. Freelancers are not eligible.</p></div></div>
<div class="card"><form method="GET" class="quick"><select style="max-width:225px" name="status">@foreach(['pending','approved','rejected','suspended','all'] as $s)<option value="{{ $s }}" @selected($status===$s)>{{ ucfirst($s) }}</option>@endforeach</select><button class="btn">Filter applications</button></form>
@forelse($applications as $a)
<div class="card" style="margin:12px 0;background:#fafcff"><div class="pagehead"><div><h3>{{ $a->business_name }} <span class="pill {{ $a->status }}">{{ ucfirst($a->status) }}</span></h3><span class="tiny">#{{ $a->id }} · {{ $a->application_type==='existing_shop'?'POS shop':'Independent workshop' }} · {{ $a->created_at }}</span></div></div>
<div class="form-grid"><p><b>Contact</b><br>{{ $a->contact_name }}<br>{{ $a->contact_email }}<br>{{ $a->contact_phone }}</p><p><b>Workshop</b><br>{{ $a->workshop_address }}, {{ $a->city }}, {{ $a->postcode }}</p><p><b>Services</b><br>{{ $a->specialisms }}</p><p><b>Verification notes from applicant</b><br>{{ $a->verification_details }}</p></div>
@if($a->warranty_policy)<p><b>Quality/warranty</b> {{ $a->warranty_policy }}</p>@endif
@if($a->review_note)<p class="muted"><b>Previous review:</b> {{ $a->review_note }}</p>@endif
<details class="details"><summary>Verify and review this workshop</summary><p class="tiny">Before approving, independently verify trading premises/business and workmanship/complaint arrangements. Approval immediately publishes a basic directory card.</p>
<form method="POST" action="{{ route('ra.trade.admin.review',$a->id) }}">@csrf @method('PATCH')<div class="form-grid"><div class="field"><label>Decision</label><select name="status" required>@foreach(['approved','rejected','suspended','pending'] as $decision)<option value="{{ $decision }}" @selected($a->status===$decision)>{{ ucfirst($decision) }}</option>@endforeach</select></div><div class="field full"><label>Reason and evidence checked *</label><textarea required minlength="5" maxlength="2000" name="review_note">{{ $a->review_note }}</textarea></div></div><button class="btn">Save decision</button></form></details>
</div>
@empty <p class="empty">No provider applications match this filter.</p>@endforelse
{{ $applications->links() }}</div>
@endsection