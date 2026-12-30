@extends('ra.layout')
@section('title', $g[0])
@section('topbar', 'Help guides')
@section('content')
<div class="pagehead"><div><div class="eyebrow"><a href="{{ route('ra.help') }}">Help guides</a></div><h1>{{ $g[0] }}</h1></div></div>
<div class="card" style="max-width:760px"><div style="white-space:pre-line;font-size:16px;line-height:1.7">{{ $g[1] }}</div>
<p style="margin:20px 0 0"><a class="btn" href="{{ route($g[2], $g[3]) }}">Open this page</a></p></div>
@endsection
