@extends('ra.layout')
@section('title', 'Link Google location')
@section('topbar', 'Website settings')
@section('content')
@include('ra.seo.nav', ['active' => 'google'])
<div class="card">
<h2>Link {{ $branch->name }} to a Google location</h2>
@if(!$locations)
<p>No business locations were found in the connected Google account. Check you signed in with the account that manages the profile.</p>
@else
<form method="POST" action="{{ route('ra.seo.google.link') }}">@csrf<input type="hidden" name="branch_id" value="{{ $branch->id }}">
<table class="stack"><thead><tr><th></th><th>Google location</th><th>Address</th></tr></thead><tbody>
@foreach($locations as $l)
@php($other = $linked[$l['name']] ?? null)
<tr><td><input type="radio" name="location" value="{{ $l['name'] }}" aria-label="{{ $l['title'] }}" @disabled($other && (int) $other !== (int) $branch->id) @checked($other && (int) $other === (int) $branch->id)></td>
<td>{{ $l['title'] }}@if($other && (int) $other !== (int) $branch->id)<div class="ra-muted">Linked to {{ $branches[$other]->name ?? 'another branch' }}</div>@endif</td><td>{{ $l['address'] }}</td></tr>
@endforeach
</tbody></table>
<p><button class="btn btn-primary">Link this location</button></p>
</form>
@endif
<form method="POST" action="{{ route('ra.seo.google.link') }}">@csrf<input type="hidden" name="branch_id" value="{{ $branch->id }}"><input type="hidden" name="location" value="">
<p><button class="btn">Unlink this branch</button> <a href="{{ route('ra.seo.google', ['branch' => $branch->id]) }}">Back</a></p></form>
</div>
@endsection
