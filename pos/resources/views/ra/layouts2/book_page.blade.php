@extends('ra.layout')
@section('title','Book a repair')
@section('topbar','Book a repair')
@section('content')
<section id="repair-booking" aria-label="Book a repair">
@if($branches->isEmpty())<h1>Book a repair</h1><div class="notice error">Add an active branch to start booking. <a href="{{ route('ra.branches') }}">Manage branches</a></div>
@else @include('ra.layouts2._book', ['narrow' => false, 'after' => null]) @endif
</section>
@endsection
