@extends('ra.layout')
@section('title','Online repair requests')
@section('topbar','Repair requests')
@section('content')
<div class="quick"><a class="btn" href="{{ route('ra.pos_repair_requests.create') }}">New repair request</a></div>
<div class="pagehead"><div><h1>Online repair requests</h1><p class="sub">Customer-selected branch. Reviewing a request does not create a repair, charge a payment or reserve a time.</p></div></div>
@if(session('status'))<div class="notice">{{session('status')}}</div>@endif
<div class="card"><div class="table-wrap"><table><thead><tr><th>Reference / branch</th><th>Customer</th><th>Device / problem</th><th>Decision</th></tr></thead><tbody>
@forelse($requests as $r)
<tr><td><strong>{{ $r->reference }}</strong><div class="tiny">{{ $r->branch_name }}</div><div class="tiny">{{ $r->created_at }}</div></td><td>{{ $r->customer_name }}<div class="tiny">{{ $r->customer_phone }}</div><div class="tiny">{{ $r->customer_email }}</div></td><td>{{ $r->device_brand }} {{ $r->device_model }}@if(!empty($r->device_identifier))<div class="tiny">IMEI/serial {{ $r->device_identifier }}</div>@endif @if(!empty($r->batch_reference))<div class="tiny">Trade batch {{ $r->batch_reference }}</div>@endif<p>{{ $r->issue }}</p></td><td><span class="pill">{{ $r->status }}</span>
@if($r->status==='pending')<form method="POST" action="{{ route('ra.online_requests.review',$r->id) }}">@csrf<select name="decision" required><option value="accepted">Accept for follow-up</option><option value="declined">Decline</option></select><textarea name="staff_notes" placeholder="Reason and next steps" required maxlength="2000"></textarea><button class="btn small">Save decision</button></form>@else<p class="tiny">{{ $r->staff_notes }}</p>@endif</td></tr>
@empty<tr><td colspan="4">No online repair requests.</td></tr>@endforelse
</tbody></table></div>{{ $requests->links() }}</div>
@endsection
