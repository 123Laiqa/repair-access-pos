@extends('ra.layout')
@section('title','Help guides')
@section('topbar','Help guides')
@section('content')
<div class="pagehead"><div><h1>Help guides</h1><p class="muted">Step-by-step guides for the features in your POS.</p></div></div>
<form method="GET" action="{{ route('ra.help') }}" class="card"><label>Search the guides <input name="q" value="{{ $q }}" maxlength="100" placeholder="For example: email reports"></label> <button class="btn">Search</button></form>
@if(\App\Support\RaSimpler::on() && $q === '')@include('ra.simpler.help')@endif
@if($own)<div class="card"><h2 style="margin-top:0">Phones, sales and accounts</h2>@foreach($own as $slug => [$name, $steps])<p><a href="{{ route('ra.help.show', 'phones-'.$slug) }}"><strong>{{ $name }}</strong></a></p>@endforeach</div>@endif
@if($articles || !$own)<div class="card">
@forelse($articles as $a)
<p><a href="{{ route('ra.help.show', $a->slug) }}"><strong>{{ $a->title }}</strong></a><br><span class="muted">{{ \Illuminate\Support\Str::limit(strtok($a->customer_body, "\n"), 140) }}</span></p>
@empty
<p class="muted">{{ $q !== '' ? 'No guide matches that search.' : 'No guides yet.' }}</p>
@endforelse
</div>@endif
@endsection
