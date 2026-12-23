@extends('ra.layout')
@section('title','Refurbishment')
@section('topbar','Refurbishment')
@section('content')
<div class="page-head"><div><div class="eyebrow">BOUGHT-IN DEVICES</div><h1>Refurbishment</h1>
<p class="muted">Test, wipe, repair and grade devices before they go on sale. A device in refurbishment cannot be sold at the till.</p></div></div>
@if(session('message'))<div class="alert success">{{ session('message') }}</div>@endif
@if($errors->any())<div class="alert danger">{{ $errors->first() }}</div>@endif
@includeWhen(\App\Services\Stock\RaStockTools::enabled((int) auth()->user()->ra_shop_id), 'ra.stock-tools._tabs')
<div class="card"><h2>Start refurbishing a device</h2><form method="POST" action="{{ route('ra.refurb.store') }}">@csrf
<label>IMEI or serial<input name="serial" data-camera-scan maxlength="120" required autocomplete="off"></label>
<button class="btn" type="submit">Start</button></form></div>
<div class="card"><h2>Devices</h2>
@if($jobs->isEmpty())<p class="muted">No devices in refurbishment.</p>@else
<table class="table"><thead><tr><th>Device</th><th>IMEI / serial</th><th>Stage</th><th>Grade</th><th>Started</th></tr></thead><tbody>
@foreach($jobs as $j)<tr><td><a href="{{ route('ra.refurb.show', $j->id) }}">{{ $j->product_name }}</a></td><td>{{ $j->serial }}</td>
<td>{{ ['testing' => 'Testing', 'wiped' => 'Wiped', 'grading' => 'Awaiting quality check', 'done' => 'Back in stock', 'scrapped' => 'Written off'][$j->status] ?? $j->status }}</td>
<td>{{ $j->grade ?? '—' }}</td><td>{{ \Carbon\Carbon::parse($j->created_at)->format('d M Y') }}</td></tr>@endforeach
</tbody></table>@endif</div>
@endsection
