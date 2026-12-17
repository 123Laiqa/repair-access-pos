@extends('ra.layout')
@section('title','Auto-replies')
@section('topbar','Email Management')
@section('content')
<div class="pagehead"><div><div class="eyebrow">Email Management</div><h1>Auto-replies</h1>
<p class="sub">Send a template automatically when an email mentions certain words. Every rule starts switched off and in dry run, which only shows who would get a reply. Automatic emails, mailing lists and bounces never get one, and each person gets at most one a day.</p></div></div>
@include('ra.business_email._hub', ['hub' => 'auto'])
<div class="card"><h2>Rules</h2><div class="table-wrap"><table><thead><tr><th>Rule</th><th>Mailbox</th><th>Status</th><th></th></tr></thead><tbody>
@forelse($rules as $rule)<tr>
<td><div class="table-title">{{ $rule->name }}</div><div class="table-sub">{{ $rule->trigger_type==='keywords' ? 'Words: '.$rule->keywords : 'Event: '.($events[$rule->event_key] ?? $rule->event_key) }}</div></td>
<td>{{ $rule->mailbox_email }}</td>
<td><span class="pill {{ $rule->enabled?'active':'disabled' }}">{{ $rule->enabled ? 'On' : 'Off' }}</span> <span class="pill">{{ $rule->dry_run ? 'Dry run' : 'Sending replies' }}</span></td>
<td class="actions">
<form method="post" action="{{ route('ra.email.auto-replies.toggle',$rule->id) }}" style="display:inline">@csrf<input type="hidden" name="on" value="{{ $rule->enabled?0:1 }}"><button class="btn light small" type="submit">{{ $rule->enabled ? 'Switch off' : 'Switch on' }}</button></form>
@if($rule->trigger_type==='keywords')<form method="post" action="{{ route('ra.email.auto-replies.preview',$rule->id) }}" style="display:inline">@csrf<button class="btn soft small" type="submit">Dry run now</button></form>@endif
@if($rule->dry_run)<form method="post" action="{{ route('ra.email.auto-replies.live',$rule->id) }}" style="display:inline">@csrf<input type="hidden" name="live" value="1">
<label style="display:inline-flex;gap:4px;align-items:center;font-weight:500"><input type="checkbox" name="confirm" value="1" style="width:auto;min-height:0"> Real replies go to customers</label>
<button class="btn small" type="submit">Start sending</button></form>
@else<form method="post" action="{{ route('ra.email.auto-replies.live',$rule->id) }}" style="display:inline">@csrf<input type="hidden" name="live" value="0"><button class="btn light small" type="submit">Back to dry run</button></form>@endif
</td></tr>
@empty<tr><td colspan="4"><div class="empty"><b>No rules yet</b></div></td></tr>@endforelse</tbody></table></div></div>
<form method="post" action="{{ route('ra.email.auto-replies.store') }}" class="card">@csrf<h2>New rule</h2>
<div style="display:grid;gap:12px">
<div><label for="name">Name</label><input id="name" name="name" maxlength="120" value="{{ old('name') }}" placeholder="Booking enquiries"></div>
<div><label for="mailbox_id">Mailbox</label><select id="mailbox_id" name="mailbox_id">@foreach($boxes as $b)<option value="{{ $b->id }}">{{ $b->email }}</option>@endforeach</select></div>
<div><label for="trigger_type">When</label><select id="trigger_type" name="trigger_type"><option value="keywords">An email mentions these words</option><option value="event">A POS event happens (not connected yet)</option></select></div>
<div><label for="keywords">Words or phrases, separated by commas</label><input id="keywords" name="keywords" maxlength="500" value="{{ old('keywords') }}" placeholder="booking, appointment"></div>
<div><label for="event_key">Event</label><select id="event_key" name="event_key"><option value="">Choose</option>@foreach($events as $k => $label)<option value="{{ $k }}">{{ $label }}</option>@endforeach</select></div>
<div><label for="template_ref">Reply with</label><select id="template_ref" name="template_ref">@foreach($templates as $t)<option value="{{ $t['ref'] }}">{{ $t['name'] }}</option>@endforeach</select>
<span class="tiny">Only templates that need no booking, repair or order details are listed.</span></div>
</div><p class="actions" style="margin-top:16px"><button class="btn" type="submit">Save rule</button></p></form>
<div class="card"><h2>Recent activity</h2><div class="table-wrap"><table><thead><tr><th>When</th><th>Sender</th><th>Result</th><th>Subject</th></tr></thead><tbody>
@forelse($log as $l)<tr><td>{{ \Illuminate\Support\Carbon::parse($l->created_at)->format('j M H:i') }}</td><td>{{ $l->sender_masked }}</td>
<td>{{ ['would_send'=>'Would reply (dry run)','sent'=>'Replied','skipped'=>'Skipped','failed'=>'Failed','sending'=>'Sending'][$l->status] ?? $l->status }}@if($l->reason)<div class="table-sub">{{ $l->reason }}</div>@endif</td><td>{{ $l->subject }}</td></tr>
@empty<tr><td colspan="4">Nothing yet.</td></tr>@endforelse</tbody></table></div></div>
@endsection
