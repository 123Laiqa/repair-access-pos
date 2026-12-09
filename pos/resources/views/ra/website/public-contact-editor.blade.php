@extends('ra.layout')
@section('title', 'Public contact details')
@section('topbar', 'Website settings')
@section('content')
@if(session('message'))<p class="notice" role="status">{{ session('message') }}</p>@endif
@if($errors->any())<p role="alert">{{ $errors->first() }}</p>@endif
@include('ra.website.public-contact-fields', ['contactRoute' => 'ra.website.public-contact.update'])
@endsection
