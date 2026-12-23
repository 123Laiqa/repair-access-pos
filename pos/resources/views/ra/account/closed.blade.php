@extends('ra.layout')
@section('title','Not in your role')
@section('content')
<div class="card" style="max-width:560px;margin:30px auto;text-align:center"><h1 style="font-size:23px">{{ $what }} is not part of your role</h1><p>Ask the shop owner if you need it. They choose what each role can use in Staff roles.</p><a class="btn" href="{{ route('ra.pos') }}">Back to Overview</a></div>
@endsection
