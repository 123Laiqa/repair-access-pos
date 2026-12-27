@extends('ra.layout')
@section('title',$run->subject ?: 'Repair Agent')
@section('topbar','Repair Agent jobs')
@section('content')
@include('ra.shop-jobs._style')
<div class="sj"><p><a href="{{ route('ra.shop_jobs') }}">Back to Repair Agent jobs</a></p>
<section class="card"><h1>{{ $run->subject ?: \App\Services\ShopJobs\ShopJobs::JOBS[$run->job][0] }}</h1><p class="muted">{{ \App\Services\RaStaffHours::local((string) $run->sent_at)->format('l j F, g:ia') }}</p><div class="body">{{ $run->body }}</div>
@if($run->job === 'stock' && \App\Services\RaBuying::enabled((int) $run->ra_shop_id))<p><a class="btn light" href="{{ route('ra.buying.low') }}">Open the reorder page</a></p>@endif</section></div>
@endsection
