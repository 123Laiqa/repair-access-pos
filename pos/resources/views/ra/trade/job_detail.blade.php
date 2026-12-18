@extends('ra.layout')
@section('title','Trade Job #'.$job->id)
@section('topbar','Trade job details')
@section('content')
<div class="pagehead"><div><div class="eyebrow">TRADE REPAIR #{{ $job->id }}</div><h1>{{ $job->device_type }} — {{ $job->repair_name }}</h1><p class="sub">Sent by {{ $shop }} · Provider {{ $business }} · {{ ucwords(str_replace('_',' ',$job->status)) }}</p></div><a class="btn light" href="{{ route('ra.trade.jobs') }}">All trade jobs</a></div>
@if(session('message'))<div class="notice success">{{ session('message') }}</div>@endif
@if($errors->any())<div class="notice error">{{ $errors->first() }}</div>@endif
<div class="grid two"><div class="card"><h2>Job summary</h2><p><strong>Status:</strong> {{ ucwords(str_replace('_',' ',$job->status)) }}</p><p><strong>Repair:</strong> {{ $job->device_type }} — {{ $job->repair_name }}</p><p><strong>Delivery:</strong> {{ ucwords(str_replace('_',' ',$job->method)) }}</p><p><strong>Service charge:</strong> £{{ number_format($job->method_charge_pence/100,2) }}</p>
@if($job->pricing_type==='fixed')<p><strong>Fixed repair price:</strong> £{{ number_format($job->service_price_pence/100,2) }}</p><p><strong>Total quoted:</strong> £{{ number_format(($job->service_price_pence+$job->method_charge_pence)/100,2) }}</p>
@elseif($job->quote_price_pence!==null)<p><strong>Provider quote:</strong> £{{ number_format($job->quote_price_pence/100,2) }}</p><p><strong>Quoted total with delivery:</strong> £{{ number_format(($job->quote_price_pence+$job->method_charge_pence)/100,2) }}</p>
@else<p><strong>Pricing:</strong> Waiting for provider quotation</p>@endif
<p><strong>Reference:</strong> {{ $job->customer_reference ?: '—' }}</p><p><strong>Issue:</strong> {{ $job->device_issue ?: '—' }}</p><p class="muted">Amounts are saved snapshots. No payment has been captured.</p></div>
<div class="card"><h2>Next action</h2>
@if($provider && $job->pricing_type==='quote' && in_array($job->status,['awaiting_quote','quote_sent','quote_rejected'],true))<h3>{{ $job->status==='quote_rejected' ? 'Resubmit quotation after rejection' : 'Send or revise quotation' }}</h3><form method="POST" action="{{ route('ra.trade.jobs.quote',$job->id) }}">@csrf<label>Repair price (£), excluding saved delivery charge</label><input name="amount" type="number" min="0" max="100000" step="0.01" value="{{ $job->quote_price_pence !== null ? number_format($job->quote_price_pence/100,2,'.','') : '' }}" required><label>Explanation (optional)</label><textarea name="note" maxlength="1000"></textarea><button class="btn">Send quote</button></form>@endif
@if($sender && $job->status==='quote_sent')<h3>Approve provider quotation</h3><p><strong>Review current quote:</strong> £{{ number_format(($job->quote_price_pence ?? 0)/100,2) }} repair + £{{ number_format($job->method_charge_pence/100,2) }} delivery = <strong>£{{ number_format((($job->quote_price_pence ?? 0)+$job->method_charge_pence)/100,2) }}</strong></p><p class="muted">If the provider updates this quote before your decision, the form will reject the outdated version and ask you to reload.</p><form method="POST" action="{{ route('ra.trade.jobs.decision',$job->id) }}">@csrf<input type="hidden" name="quote_version" value="{{ $events->where('kind','quote')->last()->id ?? 0 }}"><label>Decision</label><select name="decision"><option value="accept">Accept quotation</option><option value="reject">Reject quotation</option></select><label>Comment (optional)</label><textarea name="note" maxlength="1000"></textarea><button class="btn">Save decision</button></form>@endif
@if($provider && in_array($job->status,['awaiting_provider','approved','accepted','diagnosing','in_progress','ready_to_return'],true))<h3>Provider job status</h3><form method="POST" action="{{ route('ra.trade.jobs.status',$job->id) }}">@csrf<label>Next status</label><select name="status">@php
$allowedTransitions = [
    'awaiting_provider' => ['accepted', 'cancelled'],
    'approved' => ['accepted', 'cancelled'],
    'accepted' => ['diagnosing', 'in_progress', 'cancelled'],
    'diagnosing' => ['in_progress', 'cancelled'],
    'in_progress' => ['ready_to_return'],
    'ready_to_return' => ['completed'],
];
@endphp
@foreach($allowedTransitions[$job->status] ?? [] as $status)<option value="{{ $status }}">{{ ucwords(str_replace('_',' ',$status)) }}</option>@endforeach</select><label>Update note (optional)</label><textarea name="note" maxlength="1000"></textarea><button class="btn">Update job</button></form><p class="muted">Only valid transitions are accepted by the server.</p>@endif
@if(!($provider && in_array($job->status,['awaiting_provider','approved','accepted','diagnosing','in_progress','ready_to_return'],true)) && !($sender && $job->status==='quote_sent') && !($provider && $job->pricing_type==='quote' && in_array($job->status,['awaiting_quote','quote_sent','quote_rejected'],true)))<p class="muted">There is no pending action for your account.</p>@endif</div></div>
<div class="card"><h2>Messages and activity</h2><div style="overflow:auto"><table><thead><tr><th>When</th><th>Changed by</th><th>Type</th><th>From → To</th><th>Note</th></tr></thead><tbody>@foreach($events as $event)<tr><td>{{ $event->created_at }}</td><td>{{ $event->actor_name?:'System' }}</td><td>{{ $event->kind }}</td><td>{{ $event->from_status ?? '—' }} → {{ $event->to_status }}</td><td>{{ $event->note }}</td></tr>@endforeach</tbody></table></div><h3>Add a job message</h3><form method="POST" action="{{ route('ra.trade.jobs.note',$job->id) }}">@csrf<textarea name="note" maxlength="1000" rows="2" required></textarea><button class="btn">Send job message</button></form></div>

@includeWhen(\Illuminate\Support\Facades\Route::has('ra.trade.tracking'), 'ra.trade-tracking._job')
{{-- T18 TRADE CASES --}}
<div class="card"><h2>Warranty, quality & disputes</h2><p class="muted">Track a warranty query, quality issue or trade dispute without changing payment/job status.</p><a class="btn light" href="{{ route('ra.trade.cases.index',$job->id) }}">Open job cases</a> <a class="btn light" href="{{ route('ra.trade.ops.report') }}">Trade operations report</a></div>
{{-- T16 PRIVATE EVIDENCE --}}
<div class="card"><h2>Evidence & attachments</h2><p class="muted">JPG, PNG, WebP or PDF; up to 5 MB. Files remain private to both trade-job participants.</p>
@if($errors->any())<div class="notice">{{ $errors->first() }}</div>@endif
<form method="POST" action="{{ route('ra.trade.evidence.store',$job->id) }}" enctype="multipart/form-data">@csrf
<label>Evidence file</label><input type="file" name="evidence" accept=".jpg,.jpeg,.png,.webp,.pdf" required>
<label>Caption (optional)</label><input type="text" name="caption" maxlength="300"><button class="btn" type="submit">Upload private evidence</button></form>
@php $tradeEvidence=\Illuminate\Support\Facades\DB::table('ra_trade_job_attachments')->where('job_id',$job->id)->orderByDesc('id')->limit(100)->get(); @endphp
@if($tradeEvidence->isEmpty())<p class="muted">No evidence attached yet.</p>@else
<div style="overflow:auto"><table><thead><tr><th>Uploaded</th><th>File</th><th>Caption</th><th>Action</th></tr></thead><tbody>
@foreach($tradeEvidence as $item)<tr><td>{{ $item->created_at }}</td><td>{{ $item->original_name }}</td><td>{{ $item->caption ?? '—' }}</td><td><a href="{{ route('ra.trade.evidence.download',[$job->id,$item->id]) }}">Download securely</a></td></tr>@endforeach
</tbody></table></div>@endif</div>
@endsection
