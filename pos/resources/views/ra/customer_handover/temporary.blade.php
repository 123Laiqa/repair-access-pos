@extends('ra.layout')
@section('title','Temporary customer sign-in')
@section('content')
<h1>Customer handover armed</h1>
<p>The temporary password below is shown once. Give it privately to the verified owner of {{ $email }}. Do not email, log or store it. It is replaced when the customer sets their own password.</p>
<p><code>{{ $temporary }}</code></p>
<p><a href="{{ route('ra.customer_handover.index') }}">Return to handovers</a></p>
@endsection
