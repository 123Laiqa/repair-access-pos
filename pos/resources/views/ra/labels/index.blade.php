@extends('ra.layout')
@section('title','Print labels')
@section('topbar','Print labels')
@section('content')
<div class="page-head"><div><div class="eyebrow">STOCK</div><h1>Print labels</h1>
<p class="muted">Barcode labels for products and shelves, and ticket labels for repairs. Labels use the product barcode, or the SKU when there's none.</p></div></div>
@if($errors->any())<div class="alert error">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
<div class="card"><form method="GET" class="actions"><input name="q" type="search" value="{{ $q }}" placeholder="SKU, barcode or product name" aria-label="Find products"><button class="btn soft">Find</button></form></div>
<form method="POST" action="{{ route('ra.labels.print') }}" target="_blank">@csrf
@if($products->isNotEmpty())<div class="card"><table class="table"><thead><tr><th>Product</th><th>SKU</th><th>Price</th><th>Copies</th></tr></thead><tbody>
@foreach($products as $p)<tr><td>{{ $p->name }}</td><td>{{ $p->sku }}</td><td>£{{ number_format($p->price_pence/100,2) }}</td>
<td><input type="number" name="copies[{{ $p->id }}]" min="0" max="200" value="0" style="width:80px" aria-label="Copies of {{ $p->name }}"></td></tr>@endforeach</tbody></table></div>
@elseif($q !== '')<div class="card muted">No products match.</div>@endif
<div class="card"><div class="field"><label>Repair tickets (numbers, for example RA-R1201, RA-R1202)</label><input name="repairs" maxlength="500"></div>
<div class="field"><label>Label size</label><select name="layout">@foreach($layouts as $k => $l)<option value="{{ $k }}">{{ $l['name'] }}</option>@endforeach</select></div>
<label class="check-row"><input type="checkbox" name="show_price" value="1" checked> Show the price on product labels</label>
<div class="field"><label>Skip labels already used on the sheet</label><input type="number" name="skip" min="0" max="64" value="0" style="width:80px"></div>
<button class="btn primary" type="submit">Print labels</button></div></form>
@endsection
