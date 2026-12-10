@extends('ra.layout')
@section('title','Stock spreadsheets')
@section('topbar','Stock spreadsheets')
@section('content')
<div class="pagehead"><div><h1>Stock spreadsheets</h1><p class="sub">Count existing devices and accessories at one branch.</p></div><a class="btn soft" href="{{ route('ra.inventory') }}">Back to inventory</a></div>
@if(isset($step))
    <p><strong>Shop</strong> {{ \Illuminate\Support\Facades\DB::table('ra_shops')->where('id', $branch->ra_shop_id)->value('name') }} · <strong>Branch</strong> {{ $branch->name }}</p>
    @if(!empty($proposal))
        <div class="notice @if($proposal['problems']) error @endif" role="status" id="proposal-result">
            @if($proposal['used'])<p>Columns pre-selected from the suggested mapping: {{ implode(', ', $proposal['used']) }}. Check them before previewing.</p>@endif
            @foreach($proposal['problems'] as $problem)<p>{{ $problem }}</p>@endforeach
        </div>
    @endif
    @if($step === 'preview')
        <div class="card"><h2>Review your stock counts</h2>
        <p>{{ count($rows) }} valid rows, {{ count($issues) }} errors and {{ $duplicates }} identical repeats skipped.</p>
        @if($issues)
            <div class="notice error" role="alert">Correct the rows below or change the column mapping, then preview again.</div>
            <div class="table-wrap"><table><thead><tr><th>File row</th><th>SKU</th><th>What to change</th></tr></thead><tbody>@foreach($issues as $e)<tr><td>{{ $e['line'] }}</td><td>{{ $e['sku'] }}</td><td>{{ $e['reason'] }}</td></tr>@endforeach</tbody></table></div>
        @endif
        @if($rows)
            <div class="table-wrap"><table><thead><tr><th>Row</th><th>SKU</th><th>IMEI</th><th>Current</th><th>Counted</th><th>Source date</th></tr></thead><tbody>@foreach($rows as $row)<tr><td>{{ $row['line'] }}</td><td>{{ $row['sku'] }}</td><td>{{ $row['serial'] }}</td><td>{{ $row['current'] }}</td><td>{{ $row['quantity'] }}</td><td>{{ $row['source_date'] }}</td></tr>@endforeach</tbody></table></div>
        @endif
        @if($token)
        <form method="POST" action="{{ route('ra.stock-files.confirm') }}">@csrf<input type="hidden" name="token" value="{{ $token }}">
        <p>Confirming sets the listed counts. Each change creates an audited correction. We keep the source date on the import and record the stock movement at confirmation.</p>
        <button type="submit" class="btn">Confirm stock counts</button></form>
        @endif
        </div>
    @endif
    <div class="card"><h2>{{ $step === 'preview' ? 'Change column mapping' : 'Match your columns' }}</h2>
    <form method="POST" action="{{ route('ra.stock-files.preview') }}">@csrf<input type="hidden" name="token" value="{{ $mappingToken ?? $token }}">
      <div class="form-grid">
      @foreach(['sku'=>'Product SKU','quantity'=>'Counted quantity','imei'=>'IMEI','source_date'=>'Original count date'] as $field=>$label)
      <div class="field"><label for="map-{{ $field }}">{{ $label }}</label>
      <select data-file-column id="map-{{ $field }}" name="map[{{ $field }}]" @required(in_array($field,['sku','quantity'],true))>
      <option value="">{{ in_array($field,['sku','quantity'],true) ? 'Choose a column' : 'Leave unmapped' }}</option>
      @foreach($headings as $col=>$heading)
      <option value="{{ $col }}" @selected(isset($chosen[$field]) && (int)$chosen[$field] === $col)>{{ $col+1 }} · {{ $heading ?: 'Untitled' }}</option>
      @endforeach</select></div>
      @endforeach
      <div class="field"><label for="duplicates">Duplicate rows</label><select name="duplicates" id="duplicates"><option value="reject">Show all duplicates as errors</option><option value="skip-identical" @selected(($policy ?? '') === 'skip-identical')>Skip identical repeats</option></select></div>
      </div><button class="btn" type="submit">Preview counts</button> <a href="{{ route('ra.stock-files.index') }}">Choose a different file</a>
    
@include('ra.spreadsheet-column-check')
</form></div>
@else
    <div class="card" id="stock-assistant"><h2>Stock CSV assistant</h2>
    <p>Use a stock count prepared by a helper tool, such as your own AI assistant. Nothing changes until you review the preview and confirm it.</p>
    <ul>
        <li>Counted quantities replace the branch's on-hand count. They are not added to it.</li>
        <li>Products that are not listed in the file stay unchanged.</li>
        <li>This only updates stock counts. New products, prices and supplier feeds are separate.</li>
    </ul>
    @if($branches->isEmpty())<p class="notice">An active branch assignment is needed to import stock.</p>@endif
    <form method="POST" action="{{ route('ra.stock-files.columns') }}" enctype="multipart/form-data">@csrf
      <div class="form-grid">
        <div class="field"><label>Shop</label><p><strong>{{ \Illuminate\Support\Facades\DB::table('ra_shops')->where('id', auth()->user()->ra_shop_id)->value('name') }}</strong></p></div>
        <div class="field"><label for="assistant-branch">Branch</label><select id="assistant-branch" name="branch_id" required><option value="">Select branch</option>@foreach($branches as $b)<option value="{{ $b->id }}">{{ $b->name }}</option>@endforeach</select></div>
        <div class="field"><label for="assistant-file">Stock count file</label><input type="file" id="assistant-file" name="file" accept=".csv,.xls,.xlsx" required><small>Columns: SKU and counted quantity; optional IMEI or serial, and source date (YYYY-MM-DD).</small></div>
        <div class="field"><label for="assistant-map">Suggested column mapping (optional)</label><textarea id="assistant-map" name="proposed_map" rows="3" maxlength="2000" placeholder='{"sku":"Item code","quantity":"Counted"}'></textarea><small>Fields: sku, quantity, imei, source_date. Each value must be a column heading in the file.</small></div>
      </div>
      <button class="btn" @disabled($branches->isEmpty())>Check columns</button>
    </form></div>
    <div class="card"><h2>New supplier products</h2><p>Create new device or accessory SKUs with their opening stock.</p><a class="btn light" href="{{ route('ra.supplier-files.index') }}">Import new products</a></div>
    <div class="card"><h2>Import a stock count</h2>
    <p>For tracked devices, enter one IMEI per row. Use the device serial for models without an IMEI. Enter 1 if the unit is present or 0 to remove it. For quantity-tracked products such as accessories, leave IMEI blank and enter the total count.</p>
    <p>Blank templates
        @foreach(['csv','xls','xlsx'] as $f)<a href="{{ route('ra.stock-files.template',$f) }}">{{ strtoupper($f) }}</a> @endforeach
    </p>
    @if($branches->isEmpty())<p class="notice">An active branch assignment is needed to import or export stock.</p>@endif
    <form method="POST" action="{{ route('ra.stock-files.columns') }}" enctype="multipart/form-data">@csrf
      <div class="form-grid"><div class="field"><label for="import-branch">Branch</label><select id="import-branch" name="branch_id" required><option value="">Select branch</option>@foreach($branches as $b)<option value="{{ $b->id }}" @selected($branches->count() === 1)>{{ $b->name }}</option>@endforeach</select></div>
      <div class="field"><label for="import-file">Stock file</label><input type="file" id="import-file" name="file" accept=".csv,.xls,.xlsx" required><small>One worksheet, up to 500 rows, 24 columns and 2 MB. Format the IMEI column as text to preserve leading zeros.</small></div></div>
      <button class="btn" @disabled($branches->isEmpty())>Choose columns</button>
    </form></div>
    <div class="card"><h2>Export branch stock</h2><p>Leave File part blank for the complete branch inventory. CSV supports the full list. Excel supports 5,000 rows per workbook, or choose a 500-row part to re-import.</p>
    <form method="GET" action="{{ route('ra.stock-files.export') }}"><div class="form-grid">
      <div class="field"><label for="export-branch">Branch</label><select id="export-branch" name="branch_id" required><option value="">Select branch</option>@foreach($branches as $b)<option value="{{ $b->id }}" @selected($branches->count() === 1)>{{ $b->name }} · {{ $bulkCount + $serialCounts->get($b->id,0) }} rows · {{ max(1,ceil(($bulkCount + $serialCounts->get($b->id,0))/500)) }} parts</option>@endforeach</select></div>
      <div class="field"><label for="format">File format</label><select id="format" name="format"><option value="xlsx">Excel (.xlsx)</option><option value="xls">Excel 97–2003 (.xls)</option><option value="csv">CSV (.csv)</option></select></div>
      <div class="field"><label for="page">File part (optional)</label><input type="number" id="page" name="page" min="1" placeholder="Complete inventory"></div></div>
      <button class="btn" @disabled($branches->isEmpty())>Download stock</button>
    </form></div>
    @if($recent->total() > 0)
    <div class="card" id="stock-count-history"><h2>Stock count history</h2><p>Receipts include original count dates, previous quantities and posting times.</p>
      <div class="table-wrap"><table><thead><tr><th>Posted</th><th>Branch</th><th>Download receipt</th></tr></thead><tbody>
      @foreach($recent as $batch)<tr><td>{{ $batch->created_at }}</td><td>{{ $branches->firstWhere('id',$batch->ra_branch_id)?->name }}</td><td>@foreach(['csv','xls','xlsx'] as $f)<a href="{{ route('ra.stock-files.receipt',[$batch->id,$f]) }}">{{ strtoupper($f) }}</a> @endforeach</td></tr>@endforeach
      </tbody></table></div>{{ $recent->fragment('stock-count-history')->links() }}</div>@endif
@endif
@endsection
