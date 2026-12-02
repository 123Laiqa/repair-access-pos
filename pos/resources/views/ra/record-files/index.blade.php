@extends('ra.layout')
@section('title', $title.' spreadsheets')
@section('topbar', $title.' spreadsheets')
@section('content')
@php($labels=['reference'=>'Record reference','status'=>'Status','source_date'=>'Original date','model'=>'Device model','amount_pence'=>$amountLabel,'customer_id'=>'POS customer ID','device_brand'=>'Device brand','fault'=>'Reported fault','status_date'=>'Date current status began','warranty_days'=>'Warranty days','model_id'=>'Catalogue model reference','storage'=>'Storage','condition'=>'Condition','colour'=>'Colour','payout'=>'Requested payout method','visit'=>'Requested visit','customer_name'=>'Customer name','customer_email'=>'Customer email','customer_phone'=>'Customer phone','updated_date'=>'Last updated','method'=>'Fulfilment method','notes'=>'Customer notes','terms_accepted'=>'Terms accepted (1, 0 or blank)','ownership_declared'=>'Ownership declared (1, 0 or blank)'])
<div class="pagehead"><div><h1>{{ $title }} spreadsheets</h1><p class="sub">Export records for one branch or compare a file with its current records. The preview is read-only.</p></div>
<a class="btn light" href="{{ route($domain === 'repairs' ? 'ra.repairs' : 'ra.storefront.inbox') }}">Back to {{ $domain === 'repairs' ? 'repairs' : 'website requests' }}</a></div>
@if(!isset($step))
<div class="card"><h2>Export records</h2><form method="get" action="{{ route('ra.record-files.export',$domain) }}" class="form-grid">
<label>Branch<select name="branch_id" required>@foreach($branches as $b)<option value="{{ $b->id }}">{{ $b->name }}</option>@endforeach</select></label>
<label>Format<select name="format"><option value="xlsx">Excel (.xlsx)</option><option value="xls">Excel 97–2003 (.xls)</option><option value="csv">CSV</option></select></label>
<label>Page<input type="number" name="page" min="1" value="1"></label>
@if($domain === 'repairs')<label><input type="checkbox" name="include_repair_details" value="1"> Include POS customer ID and device brand, fault, status date and warranty</label>
@else<label><input type="checkbox" name="include_trade_details" value="1"> Include trade-in model reference, device details, requested payout method, visit, customer contact details and declarations</label>@endif
<div><button class="btn" @disabled($branches->isEmpty())>Download records</button></div>
</form><small>Each page holds up to 500 records, ordered by ID. Amounts are in pence. Dates use the stored record time.</small></div>
<div class="card"><h2>Compare a spreadsheet</h2><p>Upload a file, match its headings, then review differences by reference.</p>
<form method="post" enctype="multipart/form-data" action="{{ route('ra.record-files.columns',$domain) }}" class="form-grid">@csrf
<label>Branch<select name="branch_id" required>@foreach($branches as $b)<option value="{{ $b->id }}">{{ $b->name }}</option>@endforeach</select></label>
<label>Spreadsheet<input type="file" name="file" accept=".csv,.xlsx,.xls" required></label>
<div><button class="btn" @disabled($branches->isEmpty())>Match columns</button></div></form>
<p>@if($domain === 'repairs')For historical completed or cancelled jobs, fill in the repair template and choose Preview historical import after matching columns.@else For historical at-counter or cancelled trade-in requests, use the trade-in template. Include the original customer contact details and both timestamps.@endif</p><p>Blank templates @foreach(['csv','xls','xlsx'] as $ext)<a class="btn light" href="{{ route('ra.record-files.template',[$domain,$ext]) }}">{{ strtoupper($ext) }}</a> @endforeach</p>
@if($branches->isEmpty())<p class="notice">An active branch assignment is required.</p>@endif</div>
@else
@if($step === 'preview')
<div class="card"><h2>Comparison for {{ $branch->name }}</h2>
<p>{{ count($results) }} records reviewed · {{ count($issues) }} row errors · {{ $duplicates }} identical repeats skipped.</p>
@if($issues)<div class="notice error"><ul>@foreach($issues as $e)<li>Row {{ $e['line'] }} · {{ $e['reference'] }} · {{ $e['reason'] }}</li>@endforeach</ul></div>@endif
@if($results)<div class="table-wrap"><table><thead><tr><th>Row</th><th>Reference</th><th>Result</th><th>Differences</th></tr></thead><tbody>
@foreach($results as $r)<tr><td>{{ $r['line'] }}</td><td>{{ $r['reference'] }}</td><td>{{ $r['state'] }}</td><td>
@foreach($r['fields'] as $key=>$delta)<div><strong>{{ $labels[$key] }}</strong> · file {{ $delta['file'] }} · current {{ $delta['record'] }}</div>@endforeach
@if($r['state']==='Unmatched')No matching reference in this branch.@endif
</td></tr>@endforeach</tbody></table></div>@endif</div>
@endif
@if(!empty($confirmToken))
<section class="card"><h2>{{ $title }} to create in {{ $branch->name }}</h2>
<div class="table-wrap"><table><thead><tr>@foreach($keys as $key)<th>{{ $labels[$key] }}</th>@endforeach</tr></thead><tbody>
@foreach($importRows as $row)<tr>@foreach($keys as $key)<td>{{ $row[$key] }}</td>@endforeach</tr>@endforeach
</tbody></table></div><p>@if($domain === 'repairs')Each new job gets one historical status entry.@else Each trade-in retains its original estimate. Imported requests have customer email delivery switched off.@endif Existing records keep their full history.</p>
<form method="post" action="{{ route('ra.record-files.confirm',$domain) }}">@csrf
<input type="hidden" name="token" value="{{ $confirmToken }}">
<label><input type="checkbox" name="confirmed" value="1" required> I checked these records and their original dates.</label>
<button class="btn">Import {{ count($importRows) }} {{ $domain === 'repairs' ? 'historical repairs' : 'historical trade-in requests' }}</button></form></section>
@endif
<div class="card"><h2>Column mapping for {{ $branch->name }}</h2><p>Choose the reference and at least one field to compare. Dates may include a time in YYYY-MM-DD HH:MM:SS format.</p>
<form method="post" action="{{ route('ra.record-files.preview',$domain) }}" class="form-grid">@csrf
<input type="hidden" name="token" value="{{ $token }}">
@foreach($keys as $key)<label>{{ $labels[$key] }}<select data-file-column name="map[{{ $key }}]" @required($key === 'reference')>
<option value="">{{ $key === 'reference' ? 'Choose column' : 'Skip field' }}</option>@foreach($headings as $i=>$h)
<option value="{{ $i }}" @selected(isset($chosen) ? (isset($chosen[$key]) && (int)$chosen[$key] === $i) : strtolower(trim($h)) === $key)>{{ $i + 1 }} · {{ $h }}</option>@endforeach</select></label>@endforeach
<label>Repeated references<select name="duplicates"><option value="reject">Flag repeats as errors</option><option value="skip-identical" @selected(($policy ?? '') === 'skip-identical')>Skip identical rows</option></select></label>
<div><button class="btn">Preview comparison</button>
<button class="btn" name="prepare_import" value="1">Preview historical import</button> <a class="btn light" href="{{ route('ra.record-files.index',$domain) }}">Start again</a></div>
@include('ra.spreadsheet-column-check')
</form></div>
@endif
@endsection
