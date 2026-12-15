@extends('ra.layout')
@section('title','Email reports')
@section('topbar','Email reports')
@section('content')
<div class="page-head"><div><div class="eyebrow">REPORTS</div><h1>Email reports</h1>
<p class="muted">Get your shop's takings, refunds, repairs and best sellers by email at {{ $email }}.</p></div></div>
@if(session('message'))<div class="alert success">{{ session('message') }}</div>@endif
<div class="card"><form method="POST" action="{{ route('ra.email-reports.save') }}">@csrf
@foreach($frequencies as $key => $label)<label><input type="checkbox" name="frequencies[]" value="{{ $key }}" {{ in_array($key, $mine, true) ? 'checked' : '' }}> {{ $label }}</label>@endforeach
<button class="btn primary" type="submit">Save</button></form>
@if(count($others))<p class="muted">Also signed up: @foreach($others as $o){{ $o->name }} ({{ $o->frequency }})@if(!$loop->last), @endif @endforeach</p>@endif</div>
<div class="card"><h2>Yesterday's report</h2><pre style="white-space:pre-wrap">{{ $sample }}</pre></div>
@endsection
