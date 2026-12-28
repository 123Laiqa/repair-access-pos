@extends('ra.layout')
@section('title', 'Returns')
@section('topbar', 'Returns')
@section('content')
<div class="pagehead"><div><h1>Returns</h1><p class="sub">{{ ['customer' => 'Phones back from customers.', 'supplier' => 'Phones you sent back to suppliers.'][$kind] ?? 'Phones back from customers, and phones you sent back to suppliers.' }}</p></div><div class="actions">@if($kind !== 'customer')<a class="btn soft" href="{{ route('ra.phones.return', 'supplier') }}">Return to supplier</a>@endif @if($kind !== 'supplier')<a class="btn" href="{{ route('ra.phones.return', 'customer') }}">Customer return</a>@endif</div></div>
@include('ra.phones._nav')
@include('ra.phones._list')
@endsection
