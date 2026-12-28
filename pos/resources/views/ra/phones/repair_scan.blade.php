@extends('ra.layout')
@section('title', 'Open a repair')
@section('topbar', 'Shop repairs')
@section('content')
<div class="pagehead"><div><h1>Open a repair</h1><p class="sub">Scan its label to record the work, parts or status.</p></div></div>
@include('ra.phones._nav')
<form method="get" class="card" style="max-width:620px"><div class="field"><label for="r-q">Repair label, number or IMEI</label><input id="r-q" name="q" autocomplete="off" autofocus required maxlength="200" placeholder="RA-R16" style="font-size:19px;min-height:54px"></div>@if($q !== '')<p role="alert" style="color:#8d2323;margin:0 0 12px">No repair has "{{ $q }}". Check the label and try again.</p>@endif<button class="btn">Open</button></form>
@endsection
