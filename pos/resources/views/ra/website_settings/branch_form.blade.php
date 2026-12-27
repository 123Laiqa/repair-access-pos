@extends('ra.layout')
@section('title', $branch ? 'Edit branch' : 'Create branch')
@section('topbar','Website settings')
@section('content')
<div class="ws">
<div class="pagehead"><div><div class="eyebrow">Website management</div><h1>{{ $branch ? 'Edit '.$branch->name : 'Create branch' }}</h1></div></div>
@include('ra.website_settings._style')
<form class="card" method="post" enctype="multipart/form-data" action="{{ $branch ? route('ra.website.settings.branches.update',$branch->id) : route('ra.website.settings.branches.store') }}">@csrf
@php $v = fn($k,$d=null) => old($k, $branch->$k ?? $d); @endphp
<p class="muted"><span class="ws-must">*</span> means you have to fill it in. Point at or tap a blue ? for help.</p>
<h2>Details</h2>
<div class="grid">
<div>@include('ra.website_settings._label', ['for' => 'name', 'label' => 'Branch name', 'help' => 'What you call this branch, for example High Street. Customers see it when they choose where to go.', 'must' => true])<input type="text" id="name" name="name" required maxlength="150" value="{{ $v('name') }}"></div>
<div>@include('ra.website_settings._label', ['for' => 'email', 'label' => 'Email', 'help' => 'The address customers can write to at this branch.'])<input type="email" id="email" name="email" value="{{ $v('email') }}"></div>
<div>@include('ra.website_settings._label', ['for' => 'mobile', 'label' => 'Mobile', 'help' => 'A mobile number customers can call for this branch.'])<input type="text" id="mobile" name="mobile" value="{{ $v('mobile') }}"></div>
<div>@include('ra.website_settings._label', ['for' => 'landline', 'label' => 'Landline', 'help' => 'The shop phone. If you fill in both numbers, this one is shown first.'])<input type="text" id="landline" name="landline" value="{{ $v('landline') }}"></div>
<div>@include('ra.website_settings._label', ['for' => 'address', 'label' => 'Address line 1', 'help' => 'Shop number and street, so customers can find you.'])<input type="text" id="address" name="address" value="{{ $v('address') }}"></div>
<div>@include('ra.website_settings._label', ['for' => 'address_line2', 'label' => 'Address line 2', 'help' => 'A unit, floor or building name, if you have one.'])<input type="text" id="address_line2" name="address_line2" value="{{ $v('address_line2') }}"></div>
<div>@include('ra.website_settings._label', ['for' => 'city', 'label' => 'Town / city', 'help' => 'The town customers search for, like Burnley.'])<input type="text" id="city" name="city" value="{{ $v('city') }}"></div>
<div>@include('ra.website_settings._label', ['for' => 'postcode', 'label' => 'Postcode', 'help' => 'Used on your address and to place this branch on the map.'])<input type="text" id="postcode" name="postcode" value="{{ $v('postcode') }}"></div>
<div>@include('ra.website_settings._label', ['for' => 'latitude', 'label' => 'Latitude', 'help' => 'Leave this empty. We work out the place on the map from your postcode. Fill it in only if the pin is wrong.'])<input type="text" inputmode="decimal" id="latitude" name="latitude" value="{{ $v('latitude') }}"></div>
<div>@include('ra.website_settings._label', ['for' => 'longitude', 'label' => 'Longitude', 'help' => 'Leave this empty. It goes together with Latitude.'])<input type="text" inputmode="decimal" id="longitude" name="longitude" value="{{ $v('longitude') }}"></div>
</div>
@include('ra.website_settings._label', ['for' => 'about_html', 'label' => 'About this branch', 'help' => "Appears with this branch's details on your website, where the design has a place for it.\n\nIdeas:\n• How to find you: in front of the subway station\n• Services: screens, batteries, unlocking\n• What you are best at: same-day iPhone repairs"])<textarea id="about_html" name="about_html" rows="5">{{ $v('about_html') }}</textarea>
<p class="muted">Paragraphs, bold, italic, lists and https links are kept; anything else is removed.</p>
<div class="grid">
<div>@include('ra.website_settings._label', ['for' => 'map_embed_src', 'label' => 'Google Maps embed (link or iframe)', 'help' => 'In Google Maps, open your shop, choose Share, then Embed a map, and copy the text here.'])<input type="text" id="map_embed_src" name="map_embed_src" value="{{ $v('map_embed_src') }}"></div>
<div>@include('ra.website_settings._label', ['for' => 'map_profile_url', 'label' => 'Google Maps profile link', 'help' => 'In Google Maps, open your shop, choose Share, and copy the link. Customers use it for directions.'])<input type="url" id="map_profile_url" name="map_profile_url" value="{{ $v('map_profile_url') }}"></div>
<div>@include('ra.website_settings._label', ['for' => 'image', 'label' => 'Branch photo (PNG/JPG/WebP, max 2 MB)', 'help' => 'A clear photo of your shop front helps customers find you.'])<input type="file" id="image" name="image" accept="image/png,image/jpeg,image/webp"></div>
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
<div>@include('ra.website_settings._label', ['for' => 'slot_minutes', 'label' => 'Slot length', 'help' => 'How long each booked visit is. 30 minutes gives times like 9:00, 9:30 and 10:00.'])<select id="slot_minutes" name="slot_minutes">@foreach([15,20,30,45,60,90,120] as $m)<option value="{{ $m }}" @selected((int)$v('slot_minutes',30)===$m)>{{ $m }} minutes</option>@endforeach</select></div>
<div>@include('ra.website_settings._label', ['for' => 'slot_capacity', 'label' => 'Bookings per slot', 'help' => 'How many customers can book the same time. One person at the counter usually means 1.'])<input type="number" min="1" max="50" id="slot_capacity" name="slot_capacity" value="{{ $v('slot_capacity',1) }}"></div>
</div>
<h2>Booking copy emails</h2>
@include('ra.website_settings._label', ['for' => 'recipients', 'label' => 'Booking copy emails for this branch', 'help' => 'Who gets a copy of each booking at this branch. Type an address, then a comma or Enter. Each one becomes a small box, like the To line in Gmail.'])
<textarea id="recipients" name="recipients" rows="2" data-email-chips="10" aria-label="Branch booking copy emails">{{ old('recipients',$recipients->join("\n")) }}</textarea>
<p class="muted">Leave empty to use the shop list from Site settings.</p>
<div class="row"><label><input type="checkbox" name="is_main" value="1" @checked($branch && $branch->id===$main)> Main branch</label></div>
<button class="btn" type="submit">{{ $branch ? 'Save branch' : 'Create branch' }}</button>
</form></div>
@endsection
