@extends('ra.layout')
@section('title', $card['title'].' guide')
@section('topbar', 'Delivery Methods')
@section('content')
<div class="pagehead"><div><div class="eyebrow"><a href="{{ route('ra.hub.delivery') }}">Delivery Methods</a> › Guide</div><h1><span aria-hidden="true">{{ $card['icon'] }}</span> {{ $card['title'] }}</h1><p class="sub">{{ $card['text'] }}</p></div></div>
@foreach($card['guide'] as $heading => $text)
<section class="card"><h2>{{ $heading }}</h2><p>{{ $text }}</p></section>
@endforeach
<p><a class="btn soft" href="{{ route('ra.hub.delivery') }}">Back to Delivery Methods</a></p>
@endsection
