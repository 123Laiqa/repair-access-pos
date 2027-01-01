@extends('layout')
@section('title', 'Super Admin')
@section('content')
<h1>Super Admin</h1>
<p>Owner only. Select a page to create a one-time navigation code. Your existing Super Admin sign-in and authenticator are still required.</p>
@foreach($destinations as $key => $label)
<form method="post" action="{{ route('crm.super-admin.issue', [], false) }}">
    @csrf
    <button class="btn" name="destination" value="{{ $key }}">{{ $label }}</button>
</form>
@endforeach
@endsection
