@extends('ra.layout')
@section('title','Google review requests')
@section('topbar','Google review requests')
@section('content')
<div class="page-head"><div><div class="eyebrow">AFTER COLLECTION</div><h1>Google review requests</h1>
<p class="muted">After a repair is collected, the customer gets one message asking for a Google review, with a link to stop further requests. Customers who said no are never asked.</p></div></div>
@if(session('message'))<div class="alert success">{{ session('message') }}</div>@endif
@if($errors->any())<div class="alert danger">{{ $errors->first() }}</div>@endif
<div class="card"><form method="POST" action="{{ route('ra.aftercare.reviews') }}">@csrf
<p><input type="hidden" name="enabled" value="0"><label><input type="checkbox" name="enabled" value="1" @checked($settings->enabled)> Send review requests</label></p>
<p><label>Send by <select name="channel"><option value="email" @selected($settings->channel === 'email')>Email</option>
<option value="sms" @selected($settings->channel === 'sms')>Text (uses SMS credits, only customers who agreed to texts)</option></select></label></p>
<p><label>Hours after collection <input type="number" name="delay_hours" min="0" max="72" value="{{ $settings->delay_hours }}"></label></p>
<p><label>Review link (optional) <input type="url" name="review_url" value="{{ $settings->review_url }}" maxlength="255" style="width:100%" placeholder="https://g.page/r/..."></label></p>
<p class="muted">Link used now: {{ $linkNow ?? 'none set. Add one here or a Google place ID in Google Business settings.' }}</p>
@if(\App\Services\RaRepairAftercare::trustpilotOn())
<p><label>Trustpilot invitation address (optional) <input type="email" name="trustpilot_bcc" value="{{ $settings->trustpilot_bcc ?? '' }}" maxlength="191" style="width:100%" placeholder="yourshop.co.uk+abc123@invite.trustpilot.com"></label></p>
<p class="muted">From Trustpilot Business: Get reviews, Automatic Feedback Service. When set, email review requests are also copied to Trustpilot, and Trustpilot sends the customer its own review invitation.</p>
@endif
<button class="btn primary" type="submit">Save</button></form></div>
<div class="card"><h2>Recent requests</h2>
<table><thead><tr><th>Repair</th><th>Device</th><th>By</th><th>Status</th><th>When</th></tr></thead><tbody>
@forelse($recent as $q)<tr><td>RA-R{{ $q->ra_repair_id }}</td><td>{{ $q->device_brand }} {{ $q->device_model }}</td><td>{{ $q->channel === 'sms' ? 'Text' : 'Email' }}</td>
<td>{{ ucfirst($q->status) }}@if($q->skip_reason) ({{ str_replace('_', ' ', $q->skip_reason) }})@endif</td><td>{{ \Carbon\Carbon::parse($q->sent_at ?? $q->send_after)->format('j M H:i') }}</td></tr>
@empty<tr><td colspan="5" class="muted">No requests yet.</td></tr>@endforelse</tbody></table></div>
@endsection
