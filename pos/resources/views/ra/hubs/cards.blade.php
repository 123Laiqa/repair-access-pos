@extends('ra.layout')
@section('title', $title)
@section('topbar', $title)
@section('content')
<style>.hub{display:grid;grid-template-columns:repeat(auto-fill,minmax(250px,1fr));gap:14px}.hub a,.hub div{display:block;border:1px solid var(--stroke,#d6e0ea);border-radius:14px;padding:16px;background:#fff;color:inherit;text-decoration:none}.hub a:hover,.hub a:focus-visible{border-color:#12568d;box-shadow:0 4px 14px #182f4818}.hub strong{display:block;font-size:17px;margin-bottom:4px}.hub div{opacity:.65}.hub small{color:#4c5e6b}</style>
<div class="pagehead"><div><h1>{{ $title }}</h1><p class="sub">{{ $intro }}</p></div>@if($stepsLink ?? false)<div class="actions"><a class="btn light" href="{{ route('ra.website.hub') }}">Step-by-step setup</a></div>@endif</div>
<div class="hub">
@foreach($cards as $c)
@if($c['url'])<a href="{{ $c['url'] }}"><strong>{{ $c['title'] }}</strong><small>{{ $c['text'] }}</small></a>
@else<div aria-disabled="true"><strong>{{ $c['title'] }}</strong><small>{{ $c['text'] }}</small></div>@endif
@endforeach
</div>
@endsection
