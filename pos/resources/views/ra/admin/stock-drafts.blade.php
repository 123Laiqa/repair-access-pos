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
<div class="card" id="drive-inbox"><h2>Drive inbox (automatic pickup)</h2>
@php($pickup = \App\Services\RaDriveStockInbox::active())
<p>Folder: {{ $folderSet ? config('ra_stock_drafts.drive_folder_id') : 'not set' }} · Pickup: <strong>{{ $pickup ? 'on, every 10 minutes' : (config('ra_stock_drafts.drive_pickup_enabled') ? 'waiting for a Drive key' : 'off') }}</strong>@if($drive?->client_email) · Reads as {{ $drive->client_email }}@endif</p>
<p class="tiny">New .csv files directly in that folder are saved here as drafts once per file version. Nothing is applied and nothing in Drive is moved or deleted. Rejected files stay in the folder and are listed below with reasons.</p>
@if($drive?->last_checked_at)<p class="tiny" id="drive-last">Last check {{ \Carbon\Carbon::parse($drive->last_checked_at)->format('j M Y H:i') }}: {{ $drive->last_result }}</p>@endif
@if($pickup)<form method="POST" action="{{ route('ra.stock-drafts.drive-check') }}" style="display:inline">@csrf<button class="btn light" id="drive-check">Check now</button></form>@endif
@if($folderSet && config('ra_stock_drafts.drive_pickup_enabled'))
<details @if(!$drive?->credentials_encrypted) open @endif><summary>{{ $drive?->credentials_encrypted ? 'Replace or remove the Drive key' : 'Connect Drive' }}</summary>
<form method="POST" action="{{ route('ra.stock-drafts.drive-key') }}">@csrf
<div class="field"><label for="key_json">Google service account key (paste the whole JSON file)</label><textarea id="key_json" name="key_json" rows="5" required autocomplete="off" spellcheck="false"></textarea></div>
<p class="tiny">The key is stored encrypted and never shown again. Give the service account no project roles; share only this folder with it, as Viewer.</p>
<button class="btn">Save Drive key</button></form>
@if($drive?->credentials_encrypted)<form method="POST" action="{{ route('ra.stock-drafts.drive-key-remove') }}">@csrf<button class="btn soft">Remove Drive key</button></form>@endif
</details>@endif
@if($intake->isNotEmpty())<table class="sd-table" id="drive-intake"><thead><tr><th>File</th><th>Result</th><th>Details</th><th>Seen</th></tr></thead><tbody>
@foreach($intake as $i)<tr data-status="{{ $i->status }}"><td>{{ $i->file_name }}</td><td>{{ ['saved'=>'Saved as draft','duplicate'=>'Duplicate','rejected'=>'Rejected','skipped'=>'Not read','error'=>'Error'][$i->status] ?? $i->status }}@if($i->draft_id) <a href="{{ route('ra.stock-drafts.show', $i->draft_id) }}">#{{ $i->draft_id }}</a>@endif</td>
<td>{{ $i->message }}@if($i->issues)<ul class="tiny">@foreach(array_slice(json_decode($i->issues, true), 0, 10) as $x)<li>Row {{ $x['line'] }}@if($x['sku']) ({{ $x['sku'] }})@endif: {{ $x['reason'] }}</li>@endforeach</ul>@endif</td><td>{{ \Carbon\Carbon::parse($i->created_at)->format('j M H:i') }}</td></tr>@endforeach
</tbody></table>@endif
</div>
<div class="card"><h2>Drafts</h2>
@if($drafts->isEmpty())<p>No drafts yet.</p>@else
<table class="sd-table"><thead><tr><th>#</th><th>Name</th><th>Source</th><th>Rows</th><th>Branch column</th><th>Saved</th></tr></thead><tbody>
@foreach($drafts as $d)<tr><td>{{ $d->id }}</td><td><a href="{{ route('ra.stock-drafts.show', $d->id) }}">{{ $d->name }}</a></td><td>{{ $d->source }}@if($d->source_name)<br><span class="tiny">{{ $d->source_name }}</span>@endif</td><td>{{ $d->row_count }}</td><td>{{ $d->has_branch_column ? 'Yes' : 'No' }}</td><td>{{ \Carbon\Carbon::parse($d->created_at)->format('j M Y H:i') }} · {{ $d->by }}</td></tr>@endforeach
</tbody></table>@endif</div>
@endsection
