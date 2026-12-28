@extends('ra.layout')
@section('title', 'New account')
@section('topbar', 'New account')
@section('content')
<div class="pagehead"><div><h1>New account</h1><p class="sub">A customer, a supplier, a bank, or anyone else you pay or get paid by.</p></div></div>
@include('ra.phones._nav')
<form class="card" method="post" action="{{ route('ra.accounts.store') }}">@csrf
<div class="field" style="max-width:260px"><label for="f-k">Type</label><select id="f-k" name="kind">@foreach(['customer' => 'Customer', 'supplier' => 'Supplier', 'both' => 'Customer and supplier', 'bank' => 'Bank', 'staff' => 'Staff', 'expense' => 'Expense', 'other' => 'Other'] as $k => $t)<option value="{{ $k }}" @selected(old('kind', $kind) === $k)>{{ $t }}</option>@endforeach</select></div>
@include('ra.accounts._fields', ['a' => null])
<button class="btn" style="margin-top:16px">Add account</button></form>
@endsection
