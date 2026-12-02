@extends('ra.layout')
@section('title','Trade Cases')
@section('topbar','Trade repairs · Cases')
@section('content')
<div class="pagehead"><div><div class="eyebrow">T18 / WARRANTY & DISPUTES</div><h1>Trade job #{{ $job->id }} cases</h1><p class="sub">Case tracking does not change job status, invoice or payment.</p></div><a class="btn light" href="{{ route('ra.trade.jobs.show',$job->id) }}">Back to job</a></div>
@if(session('message'))<div class="notice">{{ session('message') }}</div>@endif
@if($errors->any())<div class="notice error">{{ $errors->first() }}</div>@endif
<div class="card"><h2>Open a case</h2><form method="POST" action="{{ route('ra.trade.cases.store',$job->id) }}">@csrf<div class="form-grid"><div><label>Case type</label><select name="type"><option value="warranty">Warranty query</option><option value="dispute">Dispute</option><option value="quality">Quality issue</option></select></div><div><label>Subject</label><input name="subject" maxlength="180" required></div></div><label>Description</label><textarea name="description" maxlength="4000" required></textarea><button class="btn" type="submit">Open case</button></form></div>
<div class="card"><h2>Case history</h2><div class="table-wrap"><table><thead><tr><th>ID</th><th>Type</th><th>Subject</th><th>Status</th><th>Action</th></tr></thead><tbody>@forelse($cases as $case)<tr><td>#{{ $case->id }}</td><td>{{ ucfirst($case->type) }}</td><td>{{ $case->subject }}</td><td>{{ str_replace('_',' ',$case->status) }}</td><td><a href="{{ route('ra.trade.cases.show',[$job->id,$case->id]) }}">Review</a></td></tr>@empty<tr><td colspan="5">No cases on this trade job.</td></tr>@endforelse</tbody></table></div></div>
@endsection
