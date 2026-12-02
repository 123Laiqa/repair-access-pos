@extends('ra.layout')
@section('title','Trade Provider Application')
@section('topbar','Trade repair provider')
@section('content')
<div class="pagehead"><div><div class="eyebrow">Verified business network</div><h1>Offer Trade Repairs</h1><p class="sub">Apply to list your verified repair shop as a trade provider.</p></div><a class="btn light" href="{{ route('ra.trade.directory') }}">Find trade providers</a></div>
@if($application)
 <div class="card"><h2>Latest application</h2><p><span class="pill {{ $application->status }}">{{ ucfirst($application->status) }}</span></p><p>{{ $application->business_name }} — {{ $application->city }}</p><p class="muted">{{ $application->review_note ?: 'Awaiting manual Super Admin review.' }}</p>
 @if($application->status === 'approved' && Route::has('ra.trade.coverage.index'))
<div class="actions" style="margin:16px 0">
<a class="btn" href="{{ route('ra.trade.coverage.index', $application->id) }}">Manage Coverage & Trade Terms</a>
<a class="btn light" href="{{ route('ra.trade.services.manage', $application->id) }}">Manage Services & Prices</a>
</div>
@endif
@if(in_array($application->status,['pending','approved']))<p class="tiny">This shop has an active or pending application. Please contact platform support if changes are required.</p>@endif</div>
@endif
@if(!$application || in_array($application->status,['rejected','suspended']))
<div class="card" style="max-width:880px"><h2>Submit workshop details</h2><p class="muted">Existing POS shops also need separate trade-provider approval. A physical repair workshop is required. No at-address freelance callouts in Trade Repairs.</p>
<form method="POST" action="{{ route('ra.trade.mine.submit') }}">@csrf @include('ra.trade.fields',['defaults'=>['business_name'=>$store->name,'contact_email'=>$store->contact_email,'contact_phone'=>$store->phone,'contact_name'=>auth()->user()->name]])<button class="btn">Apply for trade approval</button></form></div>
@endif
@endsection