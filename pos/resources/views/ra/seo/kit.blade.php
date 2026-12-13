@extends('ra.layout')
@section('title', 'Services and products kit')
@section('topbar', 'Website settings')
@section('content')
@include('ra.seo.nav', ['active' => 'kit'])

<div class="card">
<h2>Services and products for Google</h2>
<p class="ra-muted">Your Google Business Profile can list services with prices, and products. Until the Google connection is approved,
add them by hand in Google using the lists below, or download them as a spreadsheet. Everything comes from your published website prices and in-stock items.
Google reviews products before showing them, and some categories don't show prices.</p>
@if($error)<p role="alert">{{ $error }}</p>@endif
@unless($host)<p class="ra-muted">No customer website address is set up, so product links are left out.</p>@endunless
</div>

<div class="card"><h2>Services ({{ count($services) }})</h2>
@if($services)<p><a class="btn" href="{{ route('ra.seo.kit.csv', 'services') }}">Download services spreadsheet</a></p>
<div class="table-wrap"><table class="stack"><thead><tr><th>Service</th><th>From</th><th>Description for Google</th></tr></thead><tbody>
@foreach(array_slice($services, 0, 60) as $s)<tr><td>{{ $s['name'] }}</td><td>£{{ \App\Services\RaSeo::money($s['from']) }}</td><td>{{ $s['description'] }}</td></tr>@endforeach
</tbody></table></div>@else<p class="ra-muted">No published repair prices yet.</p>@endif
</div>

<div class="card"><h2>Products in stock ({{ count($products) }})</h2>
@if($products)<p><a class="btn" href="{{ route('ra.seo.kit.csv', 'products') }}">Download products spreadsheet</a></p>
<div class="table-wrap"><table class="stack"><thead><tr><th>Product</th><th>Price</th><th>Category</th><th>Link</th></tr></thead><tbody>
@foreach(array_slice($products, 0, 100) as $p)<tr><td>{{ $p['name'] }}</td><td>£{{ \App\Services\RaSeo::money($p['price']) }}</td><td>{{ $p['category'] }}</td>
<td>@if($p['url'])<a href="{{ $p['url'] }}" target="_blank" rel="noopener">{{ $p['url'] }}</a>@endif</td></tr>@endforeach
</tbody></table></div>@else<p class="ra-muted">No in-stock products with a price.</p>@endif
</div>
@endsection
