@extends('ra.layout')
@section('title',$label.' CSV')
@section('topbar',$label.' CSV')
@section('content')
<div class="pagehead">
    <div><h1>{{ $label }} CSV</h1></div>
    <a class="btn light" href="{{ route($backRoute) }}">Back to {{ $label }}</a>
</div>
@if(session('message'))<p class="notice" role="status">{{ session('message') }}</p>@endif
@if($errors->any())<div class="notice" role="alert">@foreach($errors->all() as $issue)<p>{{ $issue }}</p>@endforeach</div>@endif
@if($step==='start')
<div class="grid two">
    <section class="card"><h2>Download</h2>
    <p>Choose the current catalogue to edit existing entries, or start with a blank template.</p>
    <details><summary>How to fill in the CSV</summary>
    @if(in_array($kind,['buy','accessories'],true))
    <p>Use the existing SKU. Enter prices in pounds, for example <strong>49.95</strong>. Blank cells keep existing values. Enter <code>CLEAR</code> in <code>website_price_gbp</code> to use the regular price online again.</p>
    <p>Use a shop model ID or a full path with a space on each side of the slash, for example <code>Mobile Phones / Apple / iPhone 15</code>.
    @if($kind==='accessories') For several compatible models, separate IDs with a pipe, for example <code>12|18</code> in <code>model_ids</code>. Enter <code>GENERAL</code> for a universal accessory.@endif</p>
    @else
    <p>Enter a shop <code>model_id</code>, or fill the three columns <code>device_type</code>, <code>brand</code> and <code>model</code>.
    @if($kind==='repair') Each repair needs a <code>service</code> and a <code>price</code> in pounds.
    @else Enter one <code>condition</code> and its <code>offer</code> in pounds on each row. Use the name of an active condition that applies to the selected model. Keep storage, memory and colour when changing its price.
    <a href="{{ route('ra.sell.conditions.index') }}">Manage trade-in conditions</a>. Older files with only a grade column can use it for a matching condition name.@endif</p>
    @endif
    <p>Keep the <code>row_version</code> column when editing an export. It prevents an older file from overwriting changes saved since you downloaded it.</p>
    @if(in_array($kind,['repair','trade'],true))
    <p>The download includes editable rates for active device models. Entries in Junk and historical entries that cannot be linked to a single active model are excluded.@if($kind==='trade') Only offers with active, applicable conditions are included. Review unresolved historical offers in Sell To Us.@endif</p>
    <p>Leave optional rate settings blank to keep their current values. Enter <strong>0</strong> in <code>category_id</code> to remove the category. New rates are active in POS and stay hidden from the website until you set <code>publish_website</code> to <strong>1</strong>.</p>
    @endif
    </details>
    <div class="actions"><a class="btn" href="{{ route('ra.catalog-files.download',$kind) }}">Download current CSV</a>
        <a class="btn light" href="{{ route('ra.catalog-files.template',$kind) }}">Blank CSV template</a></div>
    <p><a href="{{ route('ra.supplier-files.references') }}">Download category and device model IDs</a> ·
       <a href="{{ route('ra.catalog2.library') }}">Open device library</a></p>
    </section>
    <section class="card"><h2>Upload catalogue changes</h2>
    @if(in_array($kind,['buy','accessories'],true))<p>Update existing SKUs here. To add a new SKU and its opening quantity, use Physical stock below.</p>
@else<p>Add new {{ $kind==='repair' ? 'repair services' : 'trade-in offers' }} or update existing prices for models in your device library.</p>@endif
    <p>Select a UTF-8 CSV with a heading row and up to 500 data rows. You’ll review each change before saving. Price edits leave stock quantities unchanged.</p>
    <form action="{{ route('ra.catalog-files.columns',$kind) }}" method="post" enctype="multipart/form-data">@csrf
        <p><label for="catalogue-file">CSV file</label><br><input id="catalogue-file" type="file" name="file" accept=".csv,text/csv" required></p>
        <button class="btn" type="submit">Match columns</button>
    </form>
    </section>
</div>
@if(in_array($kind,['buy','accessories'],true))
<section class="card"><h2>Physical stock</h2><p>@if($kind==='buy')Enter one IMEI per opening device in the <code>imei</code> column. For a device without an IMEI, enter its serial number. @else Enter the opening quantity for each new accessory. @endif</p>
    <a class="btn light" href="{{ route('ra.supplier-files.index') }}">New SKUs and opening stock</a>
    <a class="btn light" href="{{ route('ra.stock-files.index') }}">Existing stock counts</a>
</section>
@endif
@elseif($step==='columns')
<section class="card"><h2>Match your columns</h2>
<p>Check the suggested matches. Use the blank CSV template for the standard field names.</p>
@include('ra.catalog-files.columns',['mappingToken'=>$token])
</section>
@else
<section class="card">
<h2>Review changes</h2>
@if($issues)
<p role="alert">Correct the following {{ count($issues) === 1 ? 'issue' : 'issues' }} before applying this file.</p>
<ul>@foreach($issues as $issue)<li><strong>Row {{ $issue['line'] }}</strong> · {{ $issue['reason'] }}</li>@endforeach</ul>
@endif
@if($rows)
<div class="table-wrap"><table><thead><tr><th scope="col">CSV row</th><th scope="col">Catalogue entry</th><th scope="col">Change</th></tr></thead><tbody>
@foreach($rows as $row)<tr><td>{{ $row['line'] }}</td><td>{{ $row['label'] }}</td><td>{{ ['create'=>'Create','update'=>'Update','unchanged'=>'Unchanged'][$row['action']] }}</td></tr>@endforeach
</tbody></table></div>
@endif
@if($token)
<p>{{ count($rows) }} {{ count($rows)===1 ? 'row' : 'rows' }} ready. This preview expires in 30 minutes.</p>
<form action="{{ route('ra.catalog-files.apply',$kind) }}" method="post">@csrf
<input type="hidden" name="token" value="{{ $token }}"><button class="btn" type="submit">Apply catalogue changes</button></form>
@endif
<p><a href="{{ route('ra.catalog-files.index',$kind) }}">Upload a different CSV</a></p>
<details><summary>Change column matches</summary>@include('ra.catalog-files.columns')</details>
</section>
@endif
@endsection
