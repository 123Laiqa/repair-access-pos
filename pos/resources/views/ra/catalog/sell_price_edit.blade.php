@extends('ra.layout')
@section('title','Edit trade-in valuation')
@section('topbar','Sell To Us')
@section('content')
<div class="pagehead"><h1>Edit valuation</h1><a class="btn light" href="{{ route('ra.sell.index') }}">All valuations</a></div>
<section class="card">@include('ra.catalog.sell_price_form')</section>
@endsection
