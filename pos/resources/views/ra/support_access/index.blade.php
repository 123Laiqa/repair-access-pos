@extends('ra.layout')
@section('title', 'Support Access')
@section('topbar', 'Support Access')
@section('content')
<div class="pagehead"><div><h1>Support Access</h1><p class="sub">Soft Access staff ask here before they can open your POS for a support case. You choose how long (up to {{ $max }} days) and which branches. You can end access at any time.</p></div></div>
@if(session('message'))<div class="notice">{{ session('message') }}</div>@endif
@if($errors->any())<div class="notice error" role="alert">{{ $errors->first() }}</div>@endif
@php($pending = $grants->where('status', 'pending'))
<div class="card"><h2>Waiting for your decision</h2>
@forelse($pending as $g)
<div style="border-top:1px solid #eef2f6;padding:12px 0">
<p><strong>{{ $g->staff_name }}</strong> ({{ $g->staff_email }}) · case {{ $g->crm_case_ref }} · {{ $g->access_level === 'read' ? 'view only' : 'support (manager-level)' }}</p>
<p>{{ $g->reason }}</p>
<form method="POST" action="{{ route('ra.support_access.decide', $g->id) }}" class="form-grid">@csrf
<div class="field"><label for="days-{{ $g->id }}">For how long</label><select id="days-{{ $g->id }}" name="days">@for($d = 1; $d <= $max; $d++)<option value="{{ $d }}" @selected($d === (int) $g->requested_days)>{{ $d }} day{{ $d > 1 ? 's' : '' }}</option>@endfor</select></div>
<div class="field"><span class="label">Branches</span>@foreach(json_decode($g->branch_ids, true) as $b)<label style="display:flex;gap:6px;align-items:center;font-weight:400"><input type="checkbox" name="branch_ids[]" value="{{ $b }}" checked> {{ $branches[$b] ?? 'Branch #' . $b }}</label>@endforeach</div>
<div><button class="btn" name="decision" value="approve">Approve</button> <button class="btn light" name="decision" value="decline">Decline</button></div>
</form></div>
@empty<p class="tiny">No requests waiting.</p>@endforelse</div>
<div class="card"><h2>Active and past access</h2><div class="table-wrap"><table><thead><tr><th>Staff member</th><th>Case</th><th>Branches</th><th>Status</th><th>Ends</th><th></th></tr></thead><tbody>
@forelse($grants->where('status', '!=', 'pending') as $g)@php($st = \App\Http\Controllers\RaSupportAccessController::effectiveStatus($g))
<tr><td>{{ $g->staff_name }}</td><td>{{ $g->crm_case_ref }}</td><td>{{ collect(json_decode($g->branch_ids, true))->map(fn ($b) => $branches[$b] ?? '#' . $b)->join(', ') }}</td>
<td><span class="pill">{{ $st }}</span></td><td>{{ $g->expires_at ? \Illuminate\Support\Carbon::parse($g->expires_at, 'UTC')->setTimezone('Europe/London')->format('D d M Y H:i') . ' UK' : '—' }}</td>
<td>@if($st === 'approved')<form method="POST" action="{{ route('ra.support_access.revoke', $g->id) }}">@csrf<button class="btn light small">End access now</button></form>@endif</td></tr>
@empty<tr><td colspan="6" class="empty">No support access yet.</td></tr>@endforelse</tbody></table></div></div>
@endsection
