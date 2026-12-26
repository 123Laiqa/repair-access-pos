@extends('ra.layout')
@section('title','Site settings')
@section('topbar','Website settings')
@section('content')
<div class="ws">
<div class="pagehead"><div><div class="eyebrow">Website management</div><h1>Site settings</h1><p class="sub">Business identity shown on your website. Address, phone and hours come from your main branch.</p></div></div>
@include('ra.website_settings._style')
<form class="card" method="post" action="{{ route('ra.website.settings.site.save') }}" enctype="multipart/form-data">@csrf
<h2>Identity</h2>
<div class="grid">
<div><label for="name">Business name</label><input type="text" id="name" name="name" required maxlength="150" value="{{ old('name',$shop->name) }}"></div>
<div><label for="website_url">Website URL</label><input type="url" id="website_url" name="website_url" placeholder="https://" value="{{ old('website_url',$shop->website_url) }}"></div>
<div><label for="logo">Logo (PNG/JPG/WebP, max 1 MB)</label><input type="file" id="logo" name="logo" accept="image/png,image/jpeg,image/webp">@if($shop->logo_path)<div class="row"><img src="{{ url('/website-media/'.$shop->logo_path) }}" alt="Current logo" style="max-height:40px"><label><input type="checkbox" name="remove_logo" value="1"> Remove</label></div>@endif</div>
<div><label for="favicon">Favicon (PNG/ICO, max 256 KB)</label><input type="file" id="favicon" name="favicon" accept="image/png,image/x-icon">@if($shop->favicon_path)<div class="row"><img src="{{ url('/website-media/'.$shop->favicon_path) }}" alt="Current favicon" style="height:24px"><label><input type="checkbox" name="remove_favicon" value="1"> Remove</label></div>@endif</div>
</div>
<h2>Main branch</h2>
@if($mainBranch)<p>{{ $mainBranch->name }} — {{ collect([$mainBranch->address,$mainBranch->address_line2,$mainBranch->city,$mainBranch->postcode])->filter()->join(', ') ?: 'address not set' }}. <a href="{{ route('ra.website.settings.branches.edit',$mainBranch->id) }}">Edit branch</a></p>
@else<p class="notice">No active main branch. <a href="{{ route('ra.website.settings.branches') }}">Choose one</a>.</p>@endif
<h2>Social links</h2>
<table><thead><tr><th>Channel</th><th>Link</th><th>Show on website</th></tr></thead><tbody>
@foreach(\App\Services\RaWebsiteSettings::SOCIALS as $ch)
<tr><td>{{ ucwords(str_replace('_',' ',$ch)) }}</td><td><input type="url" aria-label="{{ $ch }} link" name="social[{{ $ch }}][url]" value="{{ old("social.$ch.url",$socials[$ch]->url ?? '') }}" placeholder="https://"></td>
<td><input type="checkbox" aria-label="Show {{ $ch }}" name="social[{{ $ch }}][visible]" value="1" @checked(old("social.$ch.visible",$socials[$ch]->visible ?? true))></td></tr>
@endforeach
</tbody></table>
<h2 id="policies" tabindex="-1">Terms and privacy pages</h2>
@unless($shop->terms_url && $shop->privacy_url)<p class="notice">Your website checkout asks customers to agree to your terms and privacy policy. Add the address of each page so they can read them.</p>@endunless
<div class="grid">
<div><label for="terms_url">Terms and conditions page</label><input type="url" maxlength="255" id="terms_url" name="terms_url" placeholder="https://" value="{{ old('terms_url',$shop->terms_url) }}"></div>
<div><label for="privacy_url">Privacy policy page</label><input type="url" maxlength="255" id="privacy_url" name="privacy_url" placeholder="https://" value="{{ old('privacy_url',$shop->privacy_url) }}"></div>
</div>
<h2>Contact & promises</h2>
<div class="grid">
<div><label for="whatsapp_url">WhatsApp link</label><input type="url" id="whatsapp_url" name="whatsapp_url" placeholder="https://wa.me/44…" value="{{ old('whatsapp_url',$shop->whatsapp_url) }}"></div>
<div><label for="repair_time_minutes">Typical repair time (minutes)</label><input type="number" min="1" max="10080" id="repair_time_minutes" name="repair_time_minutes" value="{{ old('repair_time_minutes',$shop->repair_time_minutes) }}"></div>
<div><label for="warranty_text">Warranty</label><input type="text" maxlength="255" id="warranty_text" name="warranty_text" placeholder="e.g. 12-month warranty on parts" value="{{ old('warranty_text',$shop->warranty_text) }}"></div>
</div>
<h2>Reviews banner</h2>
<div class="row"><label><input type="checkbox" name="review_banner_enabled" value="1" @checked(old('review_banner_enabled',$shop->review_banner_enabled))> Show reviews banner</label></div>
<div class="grid">
<div><label for="review_rating">Rating (0–5)</label><input type="number" step="0.1" min="0" max="5" id="review_rating" name="review_rating" value="{{ old('review_rating',$shop->review_rating) }}"></div>
<div><label for="review_count">Number of reviews</label><input type="number" min="0" id="review_count" name="review_count" value="{{ old('review_count',$shop->review_count) }}"></div>
<div><label for="review_url">Reviews link</label><input type="url" id="review_url" name="review_url" value="{{ old('review_url',$shop->review_url) }}" placeholder="https://"></div>
</div>
<p class="muted">Enter figures from your real review profile. Live review sync is not connected yet.</p>
<h2>Booking copy emails</h2>
<label for="recipients">Addresses that receive a copy of each website booking (comma or new line, up to 10)</label>
<textarea id="recipients" name="recipients" rows="3">{{ old('recipients',$recipients->join("\n")) }}</textarea>
<p class="muted">A branch can override this list on its own settings page. The customer’s own address is never added here.</p>
<button class="btn" type="submit">Save site settings</button>
</form></div>
@endsection
