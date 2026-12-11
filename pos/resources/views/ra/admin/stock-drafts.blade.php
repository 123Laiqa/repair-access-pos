@extends('ra.layout')
@section('title', 'Stock drafts')
@section('topbar', 'Master catalogue · Stock drafts')
@section('content')
<style>.sd-table td,.sd-table th{padding:6px 8px;text-align:left;vertical-align:top}</style>
<div class="pagehead"><div><h1>Stock drafts</h1><p class="sub">Save a stock count file here first. Saving does not change stock in any shop. Open a draft to choose the shop and branches, check current → new quantities, and confirm.</p></div></div>
@if(session('message'))<div class="notice">{{ session('message') }}</div>@endif
@if(session('draft_error'))<div class="notice error" role="alert" id="draft-error">{{ session('draft_error') }}@if(session('existing_draft')) <a href="{{ route('ra.stock-drafts.show', session('existing_draft')) }}">Open draft {{ session('existing_draft') }}</a>@endif</div>
@if(session('draft_issues'))<table class="sd-table" id="draft-issues"><thead><tr><th>Row</th><th>SKU</th><th>Branch</th><th>Problem</th></tr></thead><tbody>@foreach(session('draft_issues') as $i)<tr><td>{{ $i['line'] }}</td><td>{{ $i['sku'] }}</td><td>{{ $i['branch'] }}</td><td>{{ $i['reason'] }}</td></tr>@endforeach</tbody></table>@endif
@endif
@if($errors->any())<div class="notice error" role="alert">{{ $errors->first() }}</div>@endif
<div class="card"><h2>Save a file as a draft</h2>
<form method="POST" action="{{ route('ra.stock-drafts.store') }}" enctype="multipart/form-data" class="form-grid">@csrf
<div class="field"><label for="file">Stock file (CSV, XLS or XLSX)</label><input id="file" type="file" name="file" accept=".csv,.xls,.xlsx" required></div>
<div class="field"><label for="name">Name (optional)</label><input id="name" name="name" maxlength="120"></div>
<div><button class="btn">Save draft</button></div></form>
<p class="tiny">Columns: <strong>sku</strong> and <strong>quantity</strong> (the full count, not a change), optional <strong>imei</strong> for tracked devices and <strong>branch</strong> (branch name). SKUs not in the file stay as they are. A file without a branch column can only be applied to one branch at a time. Price lists and listings without stock counts are refused.</p>
<p class="tiny">Agent hand-off: {{ $folderSet ? 'files are accepted from the one approved Drive folder only, as drafts'.(config('ra_stock_drafts.agent_token_sha256') ? ' (draft-only agent key set).' : '.') : 'not set up (no approved Drive folder).' }} An agent can save drafts but cannot apply them.</p></div>
<div class="card"><h2>Drafts</h2>
@if($drafts->isEmpty())<p>No drafts yet.</p>@else
<table class="sd-table"><thead><tr><th>#</th><th>Name</th><th>Source</th><th>Rows</th><th>Branch column</th><th>Saved</th></tr></thead><tbody>
@foreach($drafts as $d)<tr><td>{{ $d->id }}</td><td><a href="{{ route('ra.stock-drafts.show', $d->id) }}">{{ $d->name }}</a></td><td>{{ $d->source }}@if($d->source_name)<br><span class="tiny">{{ $d->source_name }}</span>@endif</td><td>{{ $d->row_count }}</td><td>{{ $d->has_branch_column ? 'Yes' : 'No' }}</td><td>{{ \Carbon\Carbon::parse($d->created_at)->format('j M Y H:i') }} · {{ $d->by }}</td></tr>@endforeach
</tbody></table>@endif</div>
@endsection
