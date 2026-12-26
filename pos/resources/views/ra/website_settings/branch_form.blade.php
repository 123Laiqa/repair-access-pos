@extends('ra.layout')
@section('title', $branch ? 'Edit branch' : 'Create branch')
@section('topbar','Website settings')
@section('content')
<div class="ws">
<div class="pagehead"><div><div class="eyebrow">Website management</div><h1>{{ $branch ? 'Edit '.$branch->name : 'Create branch' }}</h1></div></div>
@include('ra.website_settings._style')
<form class="card" method="post" enctype="multipart/form-data" action="{{ $branch ? route('ra.website.settings.branches.update',$branch->id) : route('ra.website.settings.branches.store') }}">@csrf
@php $v = fn($k,$d=null) => old($k, $branch->$k ?? $d); @endphp
<h2>Details</h2>
<div class="grid">
<div><label for="name">Branch name</label><input type="text" id="name" name="name" required maxlength="150" value="{{ $v('name') }}"></div>
<div><label for="email">Email</label><input type="email" id="email" name="email" value="{{ $v('email') }}"></div>
<div><label for="mobile">Mobile</label><input type="text" id="mobile" name="mobile" value="{{ $v('mobile') }}"></div>
<div><label for="landline">Landline</label><input type="text" id="landline" name="landline" value="{{ $v('landline') }}"></div>
<div><label for="address">Address line 1</label><input type="text" id="address" name="address" value="{{ $v('address') }}"></div>
<div><label for="address_line2">Address line 2</label><input type="text" id="address_line2" name="address_line2" value="{{ $v('address_line2') }}"></div>
<div><label for="city">Town / city</label><input type="text" id="city" name="city" value="{{ $v('city') }}"></div>
<div><label for="postcode">Postcode</label><input type="text" id="postcode" name="postcode" value="{{ $v('postcode') }}"></div>
<div><label for="latitude">Latitude</label><input type="text" inputmode="decimal" id="latitude" name="latitude" value="{{ $v('latitude') }}"></div>
<div><label for="longitude">Longitude</label><input type="text" inputmode="decimal" id="longitude" name="longitude" value="{{ $v('longitude') }}"></div>
</div>
<label for="about_html">About this branch</label><textarea id="about_html" name="about_html" rows="5">{{ $v('about_html') }}</textarea>
<p class="muted">Paragraphs, bold, italic, lists and https links are kept; anything else is removed.</p>
<div class="grid">
<div><label for="map_embed_src">Google Maps embed (link or iframe)</label><input type="text" id="map_embed_src" name="map_embed_src" value="{{ $v('map_embed_src') }}"></div>
<div><label for="map_profile_url">Google Maps profile link</label><input type="url" id="map_profile_url" name="map_profile_url" value="{{ $v('map_profile_url') }}"></div>
<div><label for="image">Branch photo (PNG/JPG/WebP, max 2 MB)</label><input type="file" id="image" name="image" accept="image/png,image/jpeg,image/webp"></div>
</div>
<h2 id="opening-hours" tabindex="-1">Opening hours</h2>
<p>Customers can only book a website visit inside these hours.@if($branch && !$branch->hours_structured) <strong>No hours are saved yet, so your website offers no visit times.</strong>@endif</p>
@if($branch && !$branch->hours_structured && $branch->opening_hours)<p class="notice">Current free-text hours: “{{ $branch->opening_hours }}”. Set the weekly hours below to replace them.</p>@endif
<table><thead><tr><th>Day</th><th>Closed</th><th>Opens</th><th>Closes</th></tr></thead><tbody>
@foreach($hours as $d=>$h)
<tr><td>{{ $h['day'] }}</td><td><input type="checkbox" aria-label="{{ $h['day'] }} closed" name="hours[{{ $d }}][closed]" value="1" @checked(old("hours.$d.closed",$h['closed']))></td>
<td><input type="time" aria-label="{{ $h['day'] }} opens" name="hours[{{ $d }}][opens]" value="{{ old("hours.$d.opens",$h['opens'] ?? '09:00') }}"></td>
<td><input type="time" aria-label="{{ $h['day'] }} closes" name="hours[{{ $d }}][closes]" value="{{ old("hours.$d.closes",$h['closes'] ?? '17:30') }}"></td></tr>
@endforeach
</tbody></table>
<h2>Booking slots</h2>
<div class="grid">
<div><label for="slot_minutes">Slot length</label><select id="slot_minutes" name="slot_minutes">@foreach([15,20,30,45,60,90,120] as $m)<option value="{{ $m }}" @selected((int)$v('slot_minutes',30)===$m)>{{ $m }} minutes</option>@endforeach</select></div>
<div><label for="slot_capacity">Bookings per slot</label><input type="number" min="1" max="50" id="slot_capacity" name="slot_capacity" value="{{ $v('slot_capacity',1) }}"></div>
</div>
<h2>Booking copy emails for this branch</h2>
<textarea name="recipients" rows="2" aria-label="Branch booking copy emails">{{ old('recipients',$recipients->join("\n")) }}</textarea>
<p class="muted">Leave empty to use the shop list from Site settings.</p>
<div class="row"><label><input type="checkbox" name="is_main" value="1" @checked($branch && $branch->id===$main)> Main branch</label></div>
<button class="btn" type="submit">{{ $branch ? 'Save branch' : 'Create branch' }}</button>
</form></div>
@endsection
