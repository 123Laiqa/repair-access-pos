@extends('ra.layout')
@section('title', 'POS migration review')
@section('topbar', 'POS migration review')
@section('content')
<div class="pagehead"><div><h1>POS migration review</h1><p class="sub">Check an export before importing. This step only shows validation and reconciliation totals.</p></div>
@if(config('ra_switch_import.enabled'))<a class="btn light" href="{{ route('ra.switch.index') }}">Move customers and tickets</a>@endif</div>
@if($errors->any())
<div class="notice error" role="alert"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
@endif
@if(isset($report))
<section class="card" aria-labelledby="migration-result">
<h2 id="migration-result">Review for {{ $source }}</h2>
<div class="table-wrap"><table>
<thead><tr><th>File</th><th>Rows</th><th>Passed checks</th><th>Need attention</th></tr></thead>
<tbody>@foreach($report['files'] as $kind => $result)
<tr><td>{{ $definitions[$kind]['title'] }}</td><td>{{ $result['rows'] }}</td><td>{{ $result['ready'] }}</td><td>{{ $result['rows'] - $result['ready'] }}</td></tr>
@endforeach</tbody></table></div>
<p>Passed rows only. Stock units {{ $report['totals']['stock_quantity'] }} · Deposits £{{ number_format($report['totals']['deposits_pence'] / 100, 2) }} · Sales £{{ number_format($report['totals']['sales_pence'] / 100, 2) }} · Refunds £{{ number_format($report['totals']['refunds_pence'] / 100, 2) }}</p>
@if($report['totals']['vat_unavailable'])<p>{{ $report['totals']['vat_unavailable'] }} transaction rows need VAT or margin scheme details reviewed.</p>@endif
@if($report['errors'])
<h3>Rows that need attention</h3>
<ul>@foreach($report['errors'] as $issue)<li>{{ $definitions[$issue['kind']]['title'] }} · Row {{ $issue['line'] }} · {{ $issue['reason'] }}</li>@endforeach</ul>
@if($report['error_count'] > count($report['errors']))<p>The first 100 of {{ $report['error_count'] }} row errors are shown.</p>@endif
@endif
</section>
@endif
<section class="card">
<h2>Check migration files</h2>
<form action="{{ route('ra.migration.preview') }}" method="post" enctype="multipart/form-data" class="form-grid">
@csrf
<label>Original POS or spreadsheet<input name="source" required maxlength="100" value="{{ old('source', $source ?? '') }}"></label>
@foreach($branches as $branch)
<label>Original branch reference for {{ $branch->name }}<input name="branch_map[{{ $branch->id }}]" maxlength="120" value="{{ old('branch_map.'.$branch->id, $currentMap[$branch->id] ?? '') }}"></label>
@endforeach
@foreach($definitions as $kind => $definition)
<div><label>{{ $definition['title'] }}<input name="{{ $kind }}" type="file" accept=".csv,.xls,.xlsx"></label>
<a href="{{ route('ra.migration.template', $kind) }}">Download {{ strtolower($definition['title']) }} template</a></div>
@endforeach
<p>Use the template headings and keep original IDs, IMEIs and serials in text columns. Use whole pence for amounts and leave out card details and payment credentials. Each file can contain up to 500 rows.</p>
<div><button class="btn">Review files</button></div>
</form>
</section>
@endsection
