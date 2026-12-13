@extends('ra.layout')
@section('title', 'SEO')
@section('topbar', 'Website settings')
@section('content')
@include('ra.seo.nav', ['active' => 'website'])
@if(session('message'))<p class="notice" role="status">{{ session('message') }}</p>@endif
@if($errors->any())<p role="alert">{{ $errors->first() }}</p>@endif

<div class="card">
<h2>Website SEO</h2>
<p class="ra-muted">Repair Access builds a page for every published repair, product and branch from your live POS data,
plus a sitemap for Google. Prices and stock update by themselves. Nothing is invented: unpublished items and costs never appear.</p>
<p><strong>Status:</strong> {{ $settings->enabled ? 'On' : 'Off' }}
@if($hosts) · Website: @foreach($hosts as $h)<a href="https://{{ $h }}/sitemap.xml" target="_blank" rel="noopener">{{ $h }}/sitemap.xml</a>@if(!$loop->last), @endif @endforeach
@else · <span class="ra-muted">No customer website address is set up for this shop yet.</span>@endif</p>
<p>Pages: {{ $counts['repair'] ?? 0 }} repair · {{ $counts['product'] ?? 0 }} product · {{ $counts['branch'] ?? 0 }} branch</p>
@if($catalogueError)<p role="alert">{{ $catalogueError }}</p>@endif
</div>

<form method="POST" action="{{ route('ra.seo.update') }}" class="card">@csrf
<h2>Settings</h2>
<label class="ra-check"><input type="checkbox" name="enabled" value="1" @checked($settings->enabled)> Switch on SEO pages and sitemap</label>
<p><label>Town or area used in titles<br><input name="area" value="{{ old('area', $settings->area) }}" maxlength="120" placeholder="{{ $area ?: 'e.g. your town' }}"></label>
<br><span class="ra-muted">Leave empty to use your main branch's town. Only use places you really serve.</span></p>
<fieldset><legend>Include</legend>
<label class="ra-check"><input type="checkbox" name="include_repairs" value="1" @checked($settings->include_repairs)> Repair pages</label>
<label class="ra-check"><input type="checkbox" name="include_products" value="1" @checked($settings->include_products)> Product pages (in-stock items only)</label>
<label class="ra-check"><input type="checkbox" name="include_branches" value="1" @checked($settings->include_branches)> Branch pages</label>
</fieldset>
<p><label>"Request a repair" button goes to<br><input name="booking_path" value="{{ old('booking_path', $settings->booking_path) }}" maxlength="190" placeholder="/"></label></p>
<details><summary>Title and description templates</summary>
<p class="ra-muted">You can use {model}, {brand}, {services}, {price}, {name}, {shop} and {area}. Keep titles under {{ \App\Services\RaSeo::TITLE_MAX }} characters and descriptions under {{ \App\Services\RaSeo::DESCRIPTION_MAX }}.</p>
@foreach(['repair_title' => 'Repair page title', 'repair_description' => 'Repair page description', 'product_title' => 'Product page title', 'product_description' => 'Product page description'] as $k => $label)
<p><label>{{ $label }}<br><input name="{{ $k }}" value="{{ old($k, $settings->$k) }}" maxlength="{{ str_contains($k, 'title') ? 190 : 300 }}" style="width:100%"></label></p>
@endforeach
</details>
<p><button class="btn">Save</button></p>
</form>

<div class="card"><h2>Things to fix ({{ count($issues) }})</h2>
@if(!$issues)<p>No problems found.</p>@else
<table class="stack"><thead><tr><th>Page</th><th>What to fix</th></tr></thead><tbody>
@foreach(array_slice($issues, 0, 50) as $i)<tr><td>/{{ $i['page'] }}</td><td>{{ $i['issue'] }}</td></tr>@endforeach
</tbody></table>@endif
<p class="ra-muted">Branch details are edited in Website settings → Branches.</p>
</div>

<div class="card"><h2>Pages</h2>
<p class="ra-muted">Showing up to 100 pages. Change a page's title or description below. Clear both boxes to go back to the automatic text.</p>
<div class="table-wrap"><table class="stack"><thead><tr><th>Page</th><th>Title and description</th></tr></thead><tbody>
@foreach(array_slice($pages, 0, 100) as $p)<tr>
<td>/{{ $p['path'] }}<div class="ra-muted">{{ ucfirst($p['type']) }}@if($p['overridden']) · edited @endif</div></td>
<td><form method="POST" action="{{ route('ra.seo.override') }}">@csrf<input type="hidden" name="page_key" value="{{ $p['key'] }}">
<input name="title" value="{{ $p['title'] }}" maxlength="190" style="width:100%" aria-label="Title for /{{ $p['path'] }}">
<span class="ra-muted">{{ mb_strlen($p['title']) }}/{{ \App\Services\RaSeo::TITLE_MAX }}</span>
<textarea name="description" maxlength="300" rows="2" style="width:100%" aria-label="Description for /{{ $p['path'] }}">{{ $p['description'] }}</textarea>
<span class="ra-muted">{{ mb_strlen($p['description']) }}/{{ \App\Services\RaSeo::DESCRIPTION_MAX }}</span>
<button class="btn">Save page</button></form></td></tr>@endforeach
</tbody></table></div>
</div>
@endsection
