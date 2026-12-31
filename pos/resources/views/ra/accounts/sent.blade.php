@extends('ra.layout')
@php $raTitle = \App\Services\Phones\OldWords::title(auth()->user(), 'invoices-sent', \App\Services\Phones\OldRepairPages::say(auth()->user(), 'Invoices sent', 'sent')); @endphp
@section('title', $raTitle)
@section('topbar', $raTitle)
@section('content')
<div class="pagehead"><div><h1>{{ $raTitle }}</h1><p class="sub">Who was sent an invoice, how and by whom. WhatsApp opens with the message ready; we can't see whether it was then sent.</p></div></div>
@include('ra.phones._nav')
@include('ra.phones._list')
@endsection
