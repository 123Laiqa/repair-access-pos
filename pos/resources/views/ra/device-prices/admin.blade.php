@extends('ra.layout')
@section('title', 'Buy and sell prices')
@section('topbar', 'Master catalogue · Buy and sell prices')
@section('content')
<div class="pagehead"><div><h1>Buy and sell prices</h1>
<p class="sub">Every shop sets its own prices on its Buy and sell prices page. <b>Sell</b> means a customer sells to the shop, so the shop pays. <b>Buy</b> means a customer buys from the shop.</p></div>
<a class="btn soft" href="{{ route('ra.master.manage') }}">Back to catalogue</a></div>
@if(session('message'))<div class="notice">{{ session('message') }}</div>@endif
@if($errors->any())<div class="notice error" role="alert">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
<form class="card" method="POST" action="{{ route('ra.admin.device-prices.words') }}">@csrf
<h2>Words for each condition</h2>
<p>{{ $approved ? 'Shops can pick Short or Detailed and then change any word.' : 'Shops can pick the Short words now. The Detailed ones are a draft: no shop sees them until you approve them.' }} Write one point on each line. Words a shop already uses stay as they are.</p>
@foreach($words as $key => $w)
<h3 style="margin:22px 0 8px">{{ $w['name'] }}</h3><div class="grid2" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:16px">
@foreach(['short' => 'Short', 'detailed' => $approved ? 'Detailed' : 'Detailed (draft)'] as $k => $n)<div class="field"><label for="w-{{ $key }}-{{ $k }}">{{ $n }}</label><textarea id="w-{{ $key }}-{{ $k }}" name="words[{{ $key }}][{{ $k }}]" rows="3" required>{{ old("words.$key.$k", implode("\n", $w[$k])) }}</textarea></div>@endforeach
</div>@endforeach
<button class="btn">Save the words</button>@if(!$approved) <button class="btn soft" name="detailed_ok" value="1">Approve the Detailed words</button>@endif</form>
<div class="card"><h2>Shops</h2><p>{{ $market ? number_format($market).' market prices are accepted.' : 'No market prices are loaded, so Low, Medium and High show a dash.' }}@if(\App\Services\DevicePricing\RaReferencePrices::enabled()) <a href="{{ route('ra.reference-prices') }}">Price sources</a>@endif</p>
<div style="overflow-x:auto"><table class="table"><thead><tr><th>Shop</th><th>New sheet</th><th>Models</th><th>Sell prices</th><th>Buy prices</th><th>Conditions</th></tr></thead><tbody>
@foreach($shops as $s)<tr><td>{{ $s->name }}</td><td>{{ $s->on ? 'On' : 'Off' }}</td><td>{{ $s->models }}</td><td>{{ $s->sell }}</td><td>{{ $s->buy }}</td><td>{{ $s->on ? $s->conditions : '–' }}</td></tr>@endforeach
</tbody></table></div></div>
@endsection
