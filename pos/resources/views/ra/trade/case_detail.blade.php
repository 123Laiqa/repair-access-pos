@extends('ra.layout')
@section('title','Trade Case Review')
@section('topbar','Trade repairs · Case review')
@section('content')
<div class="pagehead"><div><div class="eyebrow">T18 / CASE #{{ $case->id }}</div><h1>{{ $case->subject }}</h1><p class="sub">Job #{{ $job->id }} · {{ ucfirst($case->type) }} · {{ str_replace('_',' ',$case->status) }}</p></div><a class="btn light" href="{{ route('ra.trade.cases.index',$job->id) }}">All job cases</a></div>
@if(session('message'))<div class="notice">{{ session('message') }}</div>@endif
@if($errors->any())<div class="notice error">{{ $errors->first() }}</div>@endif
<div class="card"><h2>Case details</h2><p style="white-space:pre-wrap">{{ $case->description }}</p><p class="muted">This is a case-management record, not an automatic warranty decision or refund.</p></div>
<div class="card"><h2>Case timeline</h2><div class="table-wrap"><table><thead><tr><th>Time</th><th>Action</th><th>From</th><th>To</th><th>Note</th></tr></thead><tbody>@foreach($events as $e)<tr><td>{{ $e->created_at }}</td><td>{{ $e->action }}</td><td>{{ $e->from_status ?? '—' }}</td><td>{{ $e->to_status }}</td><td>{{ $e->note ?? '—' }}</td></tr>@endforeach</tbody></table></div></div>
@if($case->status!=='closed')<div class="card"><h2>Update case</h2><form method="POST" action="{{ route('ra.trade.cases.update',[$job->id,$case->id]) }}">@csrf<label>Next status</label><select name="status">@if($case->status==='open')<option value="in_review">In review</option><option value="resolved">Resolved</option>@elseif($case->status==='in_review')<option value="resolved">Resolved</option>@elseif($case->status==='resolved')<option value="closed">Closed</option>@endif</select><label>Reason or outcome</label><textarea name="note" maxlength="2000" required></textarea><button class="btn" type="submit">Save case update</button></form></div>@endif
@endsection
