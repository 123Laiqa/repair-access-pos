@extends('ra.layout')
@php
// A shop that is matched to its old POS sees that page's words and order (OldRepairPages). Everybody else sees ours, as before.
$R = \App\Services\Phones\OldRepairPages::class; $old = $R::on(auth()->user()); $w = fn (string $ours, string $page = 'scan') => $R::say(auth()->user(), $ours, $page);
@endphp
@section('title', $w('Open a repair'))
@section('topbar', $w('Shop repairs', 'group'))
@section('content')
<div class="pagehead"><div><h1>{{ $w('Open a repair') }}</h1><p class="sub">Scan its label to record the work, parts or status.</p></div></div>
@include('ra.phones._nav')
<form method="get" class="card" style="max-width:620px"><div class="field">@if($old)<h2 style="margin-top:0"><label for="r-q" style="font:inherit;margin:0">{{ $w('Repair label, number or IMEI') }}</label></h2>@else<label for="r-q">Repair label, number or IMEI</label>@endif<input id="r-q" name="q" autocomplete="off" autofocus required maxlength="200" placeholder="{{ $w('RA-R16') }}" style="font-size:19px;min-height:54px"></div>@if($q !== '')<p role="alert" style="color:#8d2323;margin:0 0 12px">No repair has "{{ $q }}". Check the label and try again.</p>@endif<button class="btn">Open</button></form>
@endsection
