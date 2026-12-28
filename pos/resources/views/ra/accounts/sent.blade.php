@extends('ra.layout')
@section('title', 'Invoices sent')
@section('topbar', 'Invoices sent')
@section('content')
<div class="pagehead"><div><h1>Invoices sent</h1><p class="sub">Who was sent an invoice, how and by whom. WhatsApp opens with the message ready; we can't see whether it was then sent.</p></div></div>
@include('ra.phones._nav')
@include('ra.phones._list')
@endsection
