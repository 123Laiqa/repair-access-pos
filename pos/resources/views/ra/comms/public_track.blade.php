@extends('ra.comms.public_layout')
@section('title', 'Repair '.$reference)
@section('body')
<div class="card"><div class="muted">{{ $shop->name }}</div><h1>{{ $device }}</h1><div class="muted">Repair {{ $reference }}</div>
<p><span class="status">{{ $status }}</span></p>@if($due_date)<p class="muted">Expected by {{ \Carbon\Carbon::parse($due_date)->format('j M Y') }}</p>@endif</div>
@if($quote && $quote['status']==='awaiting_decision')<div class="card"><h2>Quote waiting for you</h2><p>£{{ number_format($quote['amount_pence']/100,2) }}: {{ $quote['description'] }}</p><p class="muted">The shop will send you a link to approve it.</p></div>@endif
@foreach($pay as $p)<div class="card"><h2>{{ $p['description'] }}</h2><p>£{{ number_format($p['amount_pence']/100,2) }}</p><a class="btn primary" href="{{ $p['url'] }}">Pay now</a></div>@endforeach
<div class="card"><h2>Progress</h2><ol>@foreach($timeline as $t)<li>{{ $t['label'] }} <span class="muted">{{ \Carbon\Carbon::parse($t['at'])->timezone('Europe/London')->format('j M, H:i') }}</span></li>@endforeach</ol></div>
<div class="card"><h2>{{ $branch->name }}</h2><p>{{ $branch->address }} {{ $branch->city }} {{ $branch->postcode }}</p>@if($branch->phone)<p><a href="tel:{{ preg_replace('/\s+/','',$branch->phone) }}">{{ $branch->phone }}</a></p>@endif</div>
@endsection
