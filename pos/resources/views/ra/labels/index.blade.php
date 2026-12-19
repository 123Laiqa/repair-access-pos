@extends('ra.layout')
@section('title','Print labels')
@section('topbar','Print labels')
@section('content')
<div class="page-head"><div><div class="eyebrow">STOCK</div><h1>Print labels</h1>
<p class="muted">Barcode labels for products and shelves, and ticket labels for repairs. Labels use the product barcode, or the SKU when there's none.</p></div></div>
@if(session('status'))<div class="alert success">{{ session('status') }}</div>@endif
@if($errors->any())<div class="alert error">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
<div class="card"><form method="GET" class="actions"><input name="q" type="search" value="{{ $q }}" placeholder="SKU, barcode or product name" aria-label="Find products"><button class="btn soft">Find</button></form></div>
<form method="POST" action="{{ route('ra.labels.print') }}" target="_blank" id="ra-labels-form">@csrf
@if($products->isNotEmpty())<div class="card"><table class="table"><thead><tr><th>Product</th><th>SKU</th><th>Price</th><th>Copies</th></tr></thead><tbody>
@foreach($products as $p)<tr><td>{{ $p->name }}</td><td>{{ $p->sku }}</td><td>£{{ number_format($p->price_pence/100,2) }}</td>
<td><input type="number" name="copies[{{ $p->id }}]" min="0" max="200" value="0" style="width:80px" aria-label="Copies of {{ $p->name }}"></td></tr>@endforeach</tbody></table></div>
@elseif($q !== '')<div class="card muted">No products match.</div>@endif
<div class="card"><div class="field"><label>Repair tickets (numbers, for example RA-R1201, RA-R1202)</label><input name="repairs" maxlength="500"></div>
<div class="field"><label>Label size</label><select name="layout">@foreach($layouts as $k => $l)<option value="{{ $k }}">{{ $l['name'] }}</option>@endforeach</select></div>
<label class="check-row"><input type="checkbox" name="show_price" value="1" checked> Show the price on product labels</label>
<div class="field"><label>Skip labels already used on the sheet</label><input type="number" name="skip" min="0" max="64" value="0" style="width:80px"></div>
<button class="btn primary" type="submit">Print labels</button>
<button class="btn soft" type="submit" name="test" value="1">Print a test page</button>
<p class="muted">The test page prints one sample product label and one sample repair label, so you can check the size, clipping and barcode at 100% scale without using shop records.</p></div></form>
@if($canSave)
<div class="card"><h2>Custom label sizes</h2>
<p class="muted">Save a size for one of your printers. Built-in sizes stay as they are.</p>
@if($custom)<table class="table"><thead><tr><th>Printer and size</th><th></th></tr></thead><tbody>
@foreach($custom as $l)<tr><td>{{ $l['name'] }}</td><td><form method="POST" action="{{ route('ra.labels.presets.delete', $l['id']) }}">@csrf<button class="btn soft" type="submit">Delete</button></form></td></tr>@endforeach
</tbody></table>@endif
<form method="POST" action="{{ route('ra.labels.presets.save') }}" class="stack">@csrf
<div class="field"><label>Printer name</label><input name="printer" maxlength="80" required placeholder="For example Front desk Zebra"></div>
<div class="field"><label>Size name</label><input name="name" maxlength="80" required placeholder="For example Small price label"></div>
<div class="field"><label>Media</label><select name="page"><option value="roll">Label printer roll (one label per page)</option><option value="a4">A4 sheet</option></select></div>
<div class="field"><label>Orientation</label><select name="orientation"><option value="portrait">Portrait</option><option value="landscape">Landscape (swap width and height)</option></select></div>
<div class="field"><label>Label width (mm)</label><input type="number" name="w_mm" min="10" max="300" step="0.1" required></div>
<div class="field"><label>Label height (mm)</label><input type="number" name="h_mm" min="10" max="300" step="0.1" required></div>
<div class="field"><label>A4 only: columns and rows</label><input type="number" name="cols" min="1" max="10" value="1" style="width:80px" aria-label="Columns"> <input type="number" name="rows" min="1" max="30" value="1" style="width:80px" aria-label="Rows"></div>
<div class="field"><label>Margins (mm): top and left</label><input type="number" name="top_mm" min="0" max="30" step="0.1" value="0" style="width:80px" aria-label="Top margin"> <input type="number" name="left_mm" min="0" max="30" step="0.1" value="0" style="width:80px" aria-label="Left margin"></div>
<div class="field"><label>A4 only: gaps between labels (mm)</label><input type="number" name="gapx_mm" min="0" max="20" step="0.1" value="0" style="width:80px" aria-label="Gap across"> <input type="number" name="gapy_mm" min="0" max="20" step="0.1" value="0" style="width:80px" aria-label="Gap down"></div>
<button class="btn primary" type="submit">Save label size</button></form></div>
@endif
@if(config('ra_desktop_devices.printing'))<script>if (window.raTill) document.getElementById('ra-labels-form').removeAttribute('target'); {{-- the desktop till opens the sheet in place --}}</script>@endif
@endsection
