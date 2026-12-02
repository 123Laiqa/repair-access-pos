@extends('ra.layout')
@section('title','Corporate Follow-ups')
@section('topbar','Corporate follow-ups')
@section('content')
<div class="pagehead"><div><div class="eyebrow">C11 / INTERNAL OPERATIONS</div><h1>Corporate follow-ups</h1><p class="sub">Internal task notes and due dates only. No emails, external access or contractual SLA enforcement.</p></div></div>
@if(session('message'))<div class="card">{{ session('message') }}</div>@endif
@if($errors->any())<div class="card"><strong>Please correct:</strong><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
<div class="card"><p><a href="{{ route('ra.corporate.index') }}">Corporate accounts</a> · <a href="{{ route('ra.corporate.workload') }}">Workload</a> · <a href="{{ route('ra.corporate.ageing') }}">Ageing watchlist</a></p><h2>Add internal follow-up</h2>
<form method="POST" action="{{ route('ra.corporate.followups.store') }}">@csrf
<label for="batch_id">Corporate batch</label><select id="batch_id" name="batch_id" required><option value="">Select batch</option>@foreach($batches as $b)<option value="{{ $b->id }}" @selected(old('batch_id') == $b->id)>#{{ $b->id }} · {{ $b->company_name }} · {{ $b->reference ?: 'No reference' }}</option>@endforeach</select>
<label for="device_id">Device ID (optional; must belong to batch)</label><input id="device_id" type="number" min="1" name="device_id" value="{{ old('device_id') }}" />
<label for="subject">Task subject</label><input id="subject" name="subject" maxlength="160" required value="{{ old('subject') }}" />
<label for="note">Internal note</label><textarea id="note" name="note" maxlength="3000">{{ old('note') }}</textarea>
<label for="due_on">Due date (optional)</label><input id="due_on" type="date" name="due_on" value="{{ old('due_on') }}" />
<button class="btn" type="submit">Create follow-up</button></form></div>
<div class="card"><h2>Follow-up register</h2><form method="GET" action="{{ route('ra.corporate.followups') }}"><label>Status</label><select name="status">@foreach(['open'=>'Open','done'=>'Completed','all'=>'All'] as $k=>$v)<option value="{{ $k }}" @selected($status===$k)>{{ $v }}</option>@endforeach</select><label>Company</label><select name="account_id"><option value="">All companies</option>@foreach($accounts as $a)<option value="{{ $a->id }}" @selected($accountId===(int)$a->id)>{{ $a->name }}</option>@endforeach</select><button class="btn" type="submit">Filter</button></form>
<div class="table-wrap"><table><thead><tr><th>Task</th><th>Company / batch</th><th>Due</th><th>Status</th><th>Notes / Action</th></tr></thead><tbody>
@forelse($items as $f)<tr><td><strong>{{ $f->subject }}</strong><div>#{{ $f->id }} @if($f->device_id) · Device #{{ $f->device_id }}: {{ $f->device_label }}@endif</div></td><td>{{ $f->company_name }}<div><a href="{{ route('ra.corporate.batch',$f->batch_id) }}">Batch #{{ $f->batch_id }}</a></div></td><td>{{ $f->due_on ?: 'Not set' }}@if($f->status==='open' && $f->due_on && $f->due_on < now()->toDateString())<strong> · Overdue</strong>@endif</td><td>{{ $f->status==='done' ? 'Completed' : 'Open' }}</td><td><div style="white-space:pre-wrap">{{ $f->note }}</div>@if($f->status==='open')<form method="POST" action="{{ route('ra.corporate.followups.complete',$f->id) }}">@csrf<label for="resolve_{{ $f->id }}">Resolution note</label><input id="resolve_{{ $f->id }}" name="resolution_note" minlength="3" maxlength="1000" required placeholder="What was done?"/><button class="btn" type="submit">Complete</button></form>@else<small>Completed {{ $f->completed_at }}</small>@endif</td></tr>
@empty<tr><td colspan="5">No matching follow-ups.</td></tr>@endforelse
</tbody></table></div>{{ $items->links() }}</div>
@endsection
