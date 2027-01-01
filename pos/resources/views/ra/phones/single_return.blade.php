@extends('ra.layout')
@section('title', 'Return one item to a supplier')
@section('topbar', 'Return one item to a supplier')
@section('content')
<div class="pagehead"><h1>Return one item to a supplier</h1></div>
@include('ra.phones._nav')
<div class="card">
<form method="get">
<input type="hidden" name="single" value="1">
<div class="field"><label for="one-serial">Scan or type one IMEI or serial number</label>
<input id="one-serial" name="serial" maxlength="100" required autocomplete="off" autofocus></div>
<p>Continue to the return form to check the device and supplier. This step only fills in the serial number.</p>
<button class="btn">Continue</button>
<a class="btn soft" href="{{ route('ra.phones.return', ['kind' => 'supplier']) }}">Return multiple items</a>
</form>
</div>
@endsection
