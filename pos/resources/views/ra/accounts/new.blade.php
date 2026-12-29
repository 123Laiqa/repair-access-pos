@extends('ra.layout')
@section('title', 'New account')
@section('topbar', 'New account')
@section('content')
<div class="pagehead"><div><h1>New account</h1><p class="sub">A customer, a supplier, a bank, or anyone else you pay or get paid by.</p></div><div class="actions"><a class="btn soft" href="{{ route('ra.accounts') }}">All accounts</a></div></div>
@include('ra.phones._nav')
<form class="card" method="post" action="{{ route('ra.accounts.store') }}">@csrf
@include('ra.accounts._fields', ['a' => null, 'pick' => ['customer' => 'Customer', 'supplier' => 'Supplier', 'both' => 'Customer and supplier', 'bank' => 'Bank', 'staff' => 'Staff', 'expense' => 'Expense', 'other' => 'Other']])
<button class="btn" style="margin-top:16px">Add account</button></form>
@endsection
