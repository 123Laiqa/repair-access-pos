@extends('ra.layout')
@section('title','Review unmatched trade-in offer')
@section('topbar','Trade-in conditions')
@section('content')
<div class="pagehead"><h1>Review offer #{{ $source['id'] }}</h1><a class="btn light" href="{{ route('ra.sell.conditions.index') }}">Trade-in conditions</a></div>
<section class="card"><h2>Original offer</h2><p>{{ $source['reason'] }}</p>
<p>Model ID {{ $source['device_id'] }} · {{ $source['condition'] ?: 'Condition missing' }} · £{{ number_format($source['offer_pence']/100,2) }}</p>
<p>{{ collect([$source['storage_gb']!==null?$source['storage_gb'].' GB storage':null,$source['memory_gb']!==null?$source['memory_gb'].' GB RAM':null,$source['colour']])->filter()->implode(' · ') }}</p></section>
<section class="card"><h2>Replacement offer</h2><p>Select the correct catalogue model and condition, then enter the specifications and price. The original offer stays in the history.</p>
@include('ra.catalog.sell_price_form')</section>
@endsection
