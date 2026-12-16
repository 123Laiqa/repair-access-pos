@extends('ra.comms.public_layout')
@section('title', $t->title)
@section('body')
<div class="card"><div class="muted">{{ $shop->name }} · Repair RA-R{{ $repair->id }} · {{ $repair->device_brand }} {{ $repair->device_model }}</div>
<h1>{{ $t->title }}</h1>
<div style="white-space:pre-wrap;line-height:1.5;margin:14px 0">{{ $t->body }}</div>
@if($errors->any())<p style="color:#b42318">{{ $errors->first() }}</p>@endif
<form method="POST" action="{{ route('ra.aftercare.accept', [$repair->id, $t->id]) }}">@csrf
<p><label><input type="checkbox" name="agree" value="1" required> I have read this and I agree.</label></p>
<p><label>Your full name<br><input type="text" name="signed_name" required maxlength="120" autocomplete="off" style="width:100%;padding:10px;font-size:1rem"></label></p>
<button class="btn primary" type="submit">Agree</button>
<a class="btn light" href="{{ route('ra.aftercare.repair', $repair->id) }}">Cancel</a></form></div>
@endsection
