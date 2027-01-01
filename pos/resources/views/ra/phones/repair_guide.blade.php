@extends('ra.layout')
@section('title', 'Shop repair guide')
@section('topbar', 'Shop repair guide')
@section('content')
<div class="pagehead"><h1>Shop repair guide</h1></div>
@include('ra.phones._nav')
<div class="card">
<ol>
<li>Start a <a href="{{ route('ra.phones.repairs.new') }}">new repair</a>. Check the location and customer before entering device details.</li>
<li>Add each device separately. Check its identifier and fault against the device before saving.</li>
<li>Find the job in pending repairs to check progress. Review each device before handover.</li>
<li>Use the complete repair list to find earlier jobs. A stock movement alone does not confirm a completed repair.</li>
</ol>
</div>
@endsection
