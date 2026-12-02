@extends('ra.layout')
@section('title','Marketplaces')
@section('topbar','Marketplaces')
@section('content')
<div class="pagehead"><div><div class="eyebrow">Sell online</div><h1>Marketplaces</h1><p class="sub">Connect your own seller accounts. Orders come into the POS, your POS stock (and prices if you choose) go out, and customer messages can be answered here.</p></div></div>
@if(session('message'))<div class="notice">{{ session('message') }}</div>@endif
<div class="grid" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:16px">
@foreach($platforms as $key=>[$label,$available])
@php $c=$connections->get($key); @endphp
<div class="card"><h2>{{ $label }}</h2>
@if(!$available)<p class="sub">Coming soon.</p>
@elseif($c && $c->enabled)<p><span class="badge">Connected</span></p><p class="tiny">Last sync: {{ $c->last_sync_at ?? 'never' }}@if($c->last_error)<br><b>Problem:</b> {{ $c->last_error }}@endif</p>
<p>{{ (int)($counts[$key]??0) }} order(s) to handle · {{ (int)($unread[$key]??0) }} unread message(s)</p><a class="btn" href="{{ route('ra.marketplaces.show',$key) }}">Open</a>
@else<p class="sub">Not connected.</p><a class="btn primary" href="{{ route('ra.marketplaces.show',$key) }}">Connect</a>@endif
</div>
@endforeach
</div>
@endsection
