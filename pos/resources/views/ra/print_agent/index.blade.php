@extends('ra.layout')
@section('title','Print agent')
@section('topbar','Print agent')
@section('content')
<div class="page-head"><div><div class="eyebrow">HARDWARE</div><h1>Print agent</h1>
<p class="muted">Print receipts and repair tickets straight to the receipt printer in your shop, without the browser's print box. A small program on a shop computer collects the jobs and sends them to the printer.</p></div></div>
@if(session('status'))<div class="alert success" role="status">{{ session('status') }}</div>@endif
@if($errors->any())<div class="alert error">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
<div class="card"><h2>Shop computers</h2>
<table class="table"><thead><tr><th>Name</th><th>Branch</th><th>Last seen</th><th></th></tr></thead><tbody>
@forelse($agents as $a)<tr><td>{{ $a->name }} <span class="muted">(key ends {{ $a->token_last4 }})</span></td><td>{{ $a->branch_name }}</td>
<td>{{ $a->last_seen_at ? \Carbon\Carbon::parse($a->last_seen_at)->setTimezone('Europe/London')->format('j M H:i') : 'Not connected yet' }}</td>
<td>@if($isOwner)<form method="POST" action="{{ route('ra.print-agent.revoke', $a->id) }}" onsubmit="return confirm('Remove this print agent?')">@csrf<button class="btn soft" type="submit">Remove</button></form>@endif</td></tr>
@empty<tr><td colspan="4" class="muted">No print agent yet.</td></tr>@endforelse</tbody></table>
@if($agents->isNotEmpty())<form method="POST" action="{{ route('ra.print-agent.test') }}" class="actions">@csrf<select name="branch_id" aria-label="Branch">@foreach($agents->unique('ra_branch_id') as $a)<option value="{{ $a->ra_branch_id }}">{{ $a->branch_name }}</option>@endforeach</select>@if($agents->count() > 1)<select name="printer" aria-label="Printer"><option value="">Any printer there</option>@foreach($agents as $a)<option value="{{ $a->id }}">{{ $a->name }}{{ $agents->unique('ra_branch_id')->count() > 1 ? ', '.$a->branch_name : '' }}</option>@endforeach</select>@endif<button class="btn soft" type="submit">Print a test page</button></form>@endif
</div>
@if($isOwner)
<div class="card"><h2>Add a shop computer</h2>
<ol class="muted"><li>Download the print agent below. It needs Python 3 on the computer.</li><li>Add the computer here to get its key. The key is shown once.</li><li>Run the agent with the key and your printer's address, as the next page shows.</li></ol>
<p><a class="btn soft" href="{{ route('ra.print-agent.download') }}">Download the print agent</a></p>
<form method="POST" action="{{ route('ra.print-agent.issue') }}">@csrf
<div class="field"><label for="pa-name">Computer or printer name</label><input id="pa-name" name="name" maxlength="80" placeholder="Front counter PC"></div>
<div class="field"><label for="pa-branch">Branch</label><select id="pa-branch" name="branch_id">@foreach($branches as $b)<option value="{{ $b->id }}">{{ $b->name }}</option>@endforeach</select></div>
<button class="btn primary" type="submit">Add computer and show its key</button></form></div>
@endif
<div class="card"><h2>Recent print jobs</h2><table class="table"><thead><tr><th>When</th><th>What</th><th>Status</th></tr></thead><tbody>
@forelse($jobs as $j)<tr><td>{{ \Carbon\Carbon::parse($j->created_at)->setTimezone('Europe/London')->format('j M H:i') }}</td><td>{{ \App\Services\Printing\RaPrintAgent::KINDS[$j->kind] ?? $j->kind }}</td>
<td>{{ ['queued' => 'Waiting for the printer', 'claimed' => 'Printing', 'printed' => 'Printed', 'failed' => 'Failed'][$j->status] ?? $j->status }}@if($j->error) <span class="muted">· {{ $j->error }}</span>@endif</td></tr>
@empty<tr><td colspan="3" class="muted">Nothing printed yet.</td></tr>@endforelse</tbody></table></div>
@endsection
