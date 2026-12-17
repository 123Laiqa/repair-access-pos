@extends('ra.layout')
@section('title','Business listings')
@section('topbar','Marketing Studio')
@section('content')
<div class="page-head"><div><div class="eyebrow">MARKETING</div><h1>Business listings</h1>
<p class="muted">Get your shop listed where people in {{ $town ?: 'your area' }} look for phone repairs. You sign up on each site yourself; Repair Access doesn't create accounts or post anything for you. Use the same name, address and phone on every listing.</p></div></div>
@include('ra.marketing._tabs')
<div class="card"><h2>Use these details everywhere</h2>
<ul><li>Name: <strong>{{ $details['name'] ?: 'not set' }}</strong></li><li>Town: <strong>{{ $details['town'] ?: 'not set' }}</strong>@if($details['postcode']) ({{ $details['postcode'] }})@endif</li>
<li>Phone: <strong>{{ $details['phone'] ?: 'not set' }}</strong></li><li>Website: <strong>{{ $details['website'] ?: 'not set' }}</strong></li></ul></div>
<div class="card"><h2>Directories</h2>
<table class="table"><thead><tr><th>Directory</th><th>Why</th><th>Status</th></tr></thead><tbody>
@foreach($rows as $key => $d)
<tr><td><strong>{{ $d['name'] }}</strong>@if($d['url'])<br><a href="{{ $d['url'] }}" target="_blank" rel="noopener noreferrer">Open {{ $d['name'] }}</a>@endif
@if($d['listing_url'])<br><a href="{{ $d['listing_url'] }}" target="_blank" rel="noopener noreferrer nofollow">Your listing</a>@endif</td>
<td>{{ $key === 'local' ? 'Your council, high street or chamber of commerce directory for '.($town ?: 'your area').'.' : $d['why'] }}</td>
<td>@if($isOwner)<form method="POST" action="{{ route('ra.marketing.listings') }}">@csrf<input type="hidden" name="directory" value="{{ $key }}">
<select name="status" aria-label="Status for {{ $d['name'] }}">@foreach(\App\Services\RaBusinessListings::STATUSES as $s => $l)<option value="{{ $s }}" @selected($d['status'] === $s)>{{ $l }}</option>@endforeach</select>
<input name="listing_url" type="url" maxlength="255" placeholder="https:// link to your listing" value="{{ $d['listing_url'] }}" aria-label="Link to your {{ $d['name'] }} listing">
<button class="btn light small">Save</button></form>@else{{ \App\Services\RaBusinessListings::STATUSES[$d['status']] }}@endif</td></tr>
@endforeach</tbody></table></div>
@endsection
