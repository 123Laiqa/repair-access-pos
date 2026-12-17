@extends('ra.layout')
@section('title', $v->title)
@section('topbar','Help guides')
@section('content')
<div class="pagehead"><div><div class="eyebrow"><a href="{{ route('ra.help') }}">Help guides</a></div><h1>{{ $v->title }}</h1></div></div>
@unless($a->delivery_verified)<div class="alert warning">Email delivery for this feature hasn't been tested yet.</div>@endunless
<div class="card"><div style="white-space:pre-line">{{ $v->customer_body }}</div></div>
@endsection
