@extends('ra.layout')
@section('title', 'Seller ID and photos')
@section('topbar', 'Seller ID and photos')
@section('content')
@include('ra.seller-id._style')
<div class="sid"><h1>How long to keep them</h1><p class="sid-sub">When you buy a device you can add the seller's ID and photo. They are deleted by themselves after this time.</p>
<form class="sid-card" method="POST" action="{{ route('ra.seller-id.settings.save') }}">@csrf
@if($ask)
<input type="hidden" name="months" value="{{ $ask['months'] }}"><input type="hidden" name="sure" value="1">
<h2>{{ $ask['gone'] === 1 ? '1 seller' : $ask['gone'].' sellers' }} will be deleted</h2><p>Their ID and photos are older than {{ \App\Services\RaSellerIds::period((int) $ask['months']) }}. They go within the hour, and can't be brought back.</p>
<div class="sid-row"><button class="sid-main">Change to {{ \App\Services\RaSellerIds::period((int) $ask['months']) }}</button><a class="sid-b" href="{{ route('ra.seller-id.settings') }}">Cancel</a></div>
@else
<label for="sid-months" class="sid-l"><b>Keep them for</b></label>
<div class="sid-row" style="margin-top:8px"><select id="sid-months" name="months" style="min-height:48px;min-width:190px;border-radius:14px;border:1px solid #c9d8e8;padding:0 14px;font:inherit">@foreach($periods as $m => $n)<option value="{{ $m }}" @selected($m === $months)>{{ $n }}</option>@endforeach</select><button class="sid-main">Save</button></div>
<p class="sid-sub" style="margin:16px 0 0">A shorter time also applies to the ones you have now. A longer time is for new ones only, because earlier sellers were told a shorter time.</p>
@endif
</form></div>
@endsection
