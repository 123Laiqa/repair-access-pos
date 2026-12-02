@extends('ra.layout')
@section('title', 'Royal Mail Click & Drop')
@section('topbar', 'Manage Features')
@section('content')
<div class="pagehead"><div><h1>Royal Mail Click &amp; Drop</h1><p class="sub">Connect your shop to check which postal services your Royal Mail account offers.</p></div>
<a class="btn light" href="{{ route('ra.features.shop') }}">Manage Features</a></div>
@if($connection)
<section class="card"><h2>Connected</h2><p>Last successful check {{ $connection->last_verified_at }} ({{ config('app.timezone') }}).</p>
<form method="post" action="{{ route('ra.royal-mail.refresh') }}">@csrf<button class="btn">Test connection and refresh services</button></form>
<h3>Available services</h3>
@if($services)<div class="table-wrap"><table><thead><tr><th>Shipping account</th><th>Service</th><th>Code</th></tr></thead><tbody>
@foreach($services as $service)<tr><td>{{ $service['account'] }}</td><td>{{ $service['name'] }}</td><td>{{ $service['code'] }}</td></tr>@endforeach
</tbody></table></div>@else<p>Royal Mail returned no services. Check your account settings in Click &amp; Drop.</p>@endif
</section>
@endif
<section class="card"><h2>{{ $connection ? 'Replace integration key' : 'Connect your account' }}</h2>
<p>In Click &amp; Drop, open Settings → Integrations → Click &amp; Drop API and copy the authorisation key for this shop.</p>
<form method="post" action="{{ route('ra.royal-mail.connect') }}">@csrf @method('PUT')
<div class="field"><label for="rm-key">Click &amp; Drop integration key</label><input id="rm-key" name="password" type="password" autocomplete="new-password" required maxlength="500"></div>
<p>This check reads your available services. Postage is charged separately when you buy a label.</p><button class="btn">{{ $connection ? 'Test and replace key' : 'Test and connect' }}</button></form>
</section>
@if($connection)<section class="card"><h2>Disconnect this shop</h2><p>Removes the saved key from this POS. Your parcels and packaging records are kept.</p>
<form method="post" action="{{ route('ra.royal-mail.disconnect') }}">@csrf @method('DELETE')<button class="btn light">Disconnect Royal Mail</button></form></section>@endif
@endsection
