@extends('layout')
@section('title', $ticket->reference())
@section('content')
<h1>{{ $ticket->reference() }} {{ $ticket->subject }}</h1>
@endsection
