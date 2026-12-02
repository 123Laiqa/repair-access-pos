@extends('ra.layout')
@section('title','Import new products')
@section('topbar','Stock spreadsheets')
@section('content')
@php
$labels=['sku'=>'SKU','name'=>'Product name','kind'=>'Product kind','category_id'=>'Category ID','price'=>'Selling price (£)','cost'=>'Cost (£)','quantity'=>'Opening quantity','model_ids'=>'Model IDs','imei'=>'IMEI','source_date'=>'Original stock date','vat_percent'=>'VAT rate (%)','barcode'=>'Barcode','brand'=>'Brand (optional)','grade'=>'Device grade','condition'=>'Device condition','colour'=>'Device colour','storage_gb'=>'Storage (GB)','memory_gb'=>'Memory (GB)','accessory_type'=>'Accessory type'];
@endphp
<div class="pagehead"><div><h1>Import new products</h1><p class="sub">Create new supplier SKUs and record their opening stock at one branch.</p></div><a class="btn light" href="{{ route('ra.stock-files.index') }}">Stock spreadsheets</a></div>
@if($step==='start')
<div class="card"><h2>Prepare your file</h2>
<p>Download a template and the category and model IDs for your shop. Enter prices in pounds and quantities as whole numbers.</p>
<p>@foreach(['csv','xls','xlsx'] as $format)<a class="btn light" href="{{ route('ra.supplier-files.template',$format) }}">{{ strtoupper($format) }} template</a> @endforeach
<a class="btn light" href="{{ route('ra.supplier-files.references') }}">Download category and model IDs</a></p>
<ul><li>Enter <strong>device</strong> or <strong>accessory</strong> for product kind. Each row needs a unique SKU and a category ID.</li>
<li>For a device, enter one model ID and one IMEI per opening unit. For a device without an IMEI, enter its serial number in the same column. Separate multiple identifiers with <code>|</code>.</li>
<li>For an accessory, enter compatible model IDs separated by <code>|</code> or leave them blank for general accessories. Leave IMEI blank.</li>
<li>Use <strong>YYYY-MM-DD</strong> for the original stock date. A blank VAT rate saves the product at 0%. You can review website visibility in the catalogue after import.</li></ul></div>
<div class="card"><h2>Upload supplier file</h2>
<form method="post" enctype="multipart/form-data" action="{{ route('ra.supplier-files.columns') }}">@csrf
<div class="form-grid"><div class="field"><label for="supplier-branch">Receiving branch</label><select name="branch_id" id="supplier-branch" required><option value="">Choose a branch</option>@foreach($branches as $b)<option value="{{ $b->id }}" @selected($branches->count()===1)>{{ $b->name }}</option>@endforeach</select></div>
<div class="field"><label for="supplier-file">Product file</label><input id="supplier-file" name="file" type="file" accept=".csv,.xls,.xlsx" required><small>One worksheet, up to 500 products and 2 MB. Format the SKU and IMEI columns as text to preserve leading zeros.</small></div></div>
<button class="btn" @disabled($branches->isEmpty())>Choose columns</button></form></div>
@else
<p><strong>Receiving branch</strong> {{ $branch->name }}</p>
@if($step==='preview')
<div class="card"><h2>Review new products</h2><p>{{ count($rows) }} new products, {{ count($issues) }} errors, {{ $skipped }} identical rows skipped.</p>
@if($issues)<div class="table-wrap" role="alert"><table><thead><tr><th>File row</th><th>SKU</th><th>What to change</th></tr></thead><tbody>@foreach($issues as $issue)<tr><td>{{ $issue['line'] }}</td><td>{{ $issue['sku'] }}</td><td>{{ $issue['reason'] }}</td></tr>@endforeach</tbody></table></div>@endif
@if($rows)<div class="table-wrap"><table><thead><tr><th>Row</th><th>Product</th><th>Kind</th><th>Category</th><th>Models</th><th>IMEI</th><th>Cost</th><th>Price</th><th>Quantity</th></tr></thead><tbody>@foreach($rows as $row)
<tr><td>{{ $row['line'] }}</td><td>{{ $row['fields']['name'] }}<br><small>{{ $row['fields']['sku'] }}</small></td><td>{{ ucfirst($row['fields']['kind']) }}</td><td>{{ $row['category'] }}</td><td>{{ implode(', ', $row['models']) ?: 'General accessory' }}</td><td>
@php($identifiers = array_map('trim',explode('|',$row['fields']['serials'] ?? '')))
@if(count($identifiers)===1){{ $identifiers[0] === '' ? '—' : $identifiers[0] }}@else<details><summary>{{ count($identifiers) }} identifiers</summary>@foreach($identifiers as $identifier)<div>{{ $identifier }}</div>@endforeach</details>@endif
</td><td>£{{ number_format((float)$row['fields']['cost'],2) }}</td><td>£{{ number_format((float)$row['fields']['price'],2) }}</td><td>{{ $row['fields']['quantity'] }}</td></tr>@endforeach</tbody></table></div>@endif
@if($confirmToken)<form method="post" action="{{ route('ra.supplier-files.confirm') }}">@csrf<input type="hidden" name="token" value="{{ $confirmToken }}">
<p><label><input type="checkbox" name="confirmed" value="1" required> Create these products and record the opening stock at {{ $branch->name }}.</label></p><button class="btn">Create products</button></form>@endif
</div>
@endif
<div class="card"><h2>{{ $step==='preview' ? 'Change column mapping' : 'Match your columns' }}</h2>
<form method="post" action="{{ route('ra.supplier-files.preview') }}">@csrf<input type="hidden" name="token" value="{{ $token }}">
@if($ambiguousImei ?? false)<p>More than one column could contain IMEI values. Choose the column to use below.</p>@endif
<div class="form-grid">@foreach($fields as $field)<div class="field"><label for="supplier-map-{{ $field }}">{{ $labels[$field] }}{{ in_array($field,$required,true) ? ' (required)' : '' }}</label>
<select name="map[{{ $field }}]" id="supplier-map-{{ $field }}" @required(in_array($field,$required,true))><option value="">Choose column</option>@foreach($headings as $i=>$title)
<option value="{{ $i }}" @selected(isset($chosen[$field]) && (int)$chosen[$field]===$i)>{{ $i+1 }} · {{ $title }}</option>@endforeach</select></div>@endforeach
<div class="field"><label for="supplier-duplicates">Duplicate rows</label><select name="duplicates" id="supplier-duplicates"><option value="reject">Show duplicates as errors</option><option value="skip-identical" @selected(($policy??'')==='skip-identical')>Skip identical rows</option></select></div></div>
<button class="btn">Preview new products</button> <a href="{{ route('ra.supplier-files.index') }}">Choose another file</a></form></div>
@endif
@endsection
