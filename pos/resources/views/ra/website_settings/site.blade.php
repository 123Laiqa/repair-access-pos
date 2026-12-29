@extends('ra.layout')
@section('title','Site settings')
@section('topbar','Website settings')
@section('content')
<div class="ws">
<div class="pagehead"><div><div class="eyebrow">Website management</div><h1>Site settings</h1><p class="sub">Business identity shown on your website. Address, phone and hours come from your main branch.</p></div></div>
@include('ra.website_settings._style')
<form class="card" method="post" action="{{ route('ra.website.settings.site.save') }}" enctype="multipart/form-data">@csrf
<p class="muted"><span class="ws-must">*</span> means you have to fill it in. Point at or tap a blue ? for help.</p>
@if(\App\Services\RaLiveChat::enabled())<p><a href="#live-chat">Website chat: switch it on or off</a></p>@endif
<h2>Identity</h2>
<div class="grid">
<div>@include('ra.website_settings._label', ['for' => 'name', 'label' => 'Business name', 'help' => 'The name customers know you by. It shows on your website.', 'must' => true])<input type="text" id="name" name="name" required maxlength="150" value="{{ old('name',$shop->name) }}"></div>
<div>@include('ra.website_settings._label', ['for' => 'website_url', 'label' => 'Website URL', 'help' => 'Optional. Your website address, starting https://. Leave it empty if you do not have one yet.'])<input type="url" id="website_url" name="website_url" placeholder="https://" value="{{ old('website_url',$shop->website_url) }}"></div>
<div>@include('ra.website_settings._label', ['for' => 'logo', 'label' => 'Logo (PNG/JPG/WebP, max 1 MB)', 'help' => 'Your shop logo. A wide picture with a see-through background looks best.'])<input type="file" id="logo" name="logo" accept="image/png,image/jpeg,image/webp">@if($shop->logo_path)<div class="row"><img src="{{ url('/website-media/'.$shop->logo_path) }}" alt="Current logo" style="max-height:40px"><label><input type="checkbox" name="remove_logo" value="1"> Remove</label></div>@endif</div>
<div>@include('ra.website_settings._label', ['for' => 'favicon', 'label' => 'Favicon (PNG/ICO, max 256 KB)', 'help' => 'The small picture on the browser tab, next to your shop name. Use a square picture, like the first letter of your logo.', 'pic' => 'favicon'])<input type="file" id="favicon" name="favicon" accept="image/png,image/x-icon">@if($shop->favicon_path)<div class="row"><img src="{{ url('/website-media/'.$shop->favicon_path) }}" alt="Current favicon" style="height:24px"><label><input type="checkbox" name="remove_favicon" value="1"> Remove</label></div>@endif</div>
</div>
<h2>Main branch</h2>
@if($mainBranch)<p>{{ $mainBranch->name }} — {{ collect([$mainBranch->address,$mainBranch->address_line2,$mainBranch->city,$mainBranch->postcode])->filter()->join(', ') ?: 'address not set' }}. <a href="{{ route('ra.website.settings.branches.edit',$mainBranch->id) }}">Edit branch</a></p>
@else<p class="notice">No active main branch. <a href="{{ route('ra.website.settings.branches') }}">Choose one</a>.</p>@endif
@include('ra.website_settings._label', ['for' => 'social-facebook', 'label' => 'Social links', 'help' => "Your own pages, like your shop's Facebook page. They will appear on your website and mobile apps, where the design has a place for them. Untick Show to hide one."])
<table><thead><tr><th>Channel</th><th>Link</th><th>Show on website</th></tr></thead><tbody>
@foreach(\App\Services\RaWebsiteSettings::SOCIALS as $ch)
<tr><td>{{ ucwords(str_replace('_',' ',$ch)) }}</td><td><input type="url" id="social-{{ $ch }}" aria-label="{{ $ch }} link" name="social[{{ $ch }}][url]" value="{{ old("social.$ch.url",$socials[$ch]->url ?? '') }}" placeholder="https://"></td>
<td><input type="checkbox" aria-label="Show {{ $ch }}" name="social[{{ $ch }}][visible]" value="1" @checked(old("social.$ch.visible",$socials[$ch]->visible ?? true))></td></tr>
@endforeach
</tbody></table>
<h2 id="policies" tabindex="-1">Terms and privacy pages</h2>
@unless($shop->terms_url && $shop->privacy_url)<p class="notice">Your website checkout asks customers to agree to your terms and privacy policy. Add the address of each page so they can read them.</p>@endunless
<div class="grid">
<div>@include('ra.website_settings._label', ['for' => 'terms_url', 'label' => 'Terms and conditions page', 'help' => 'The address of the page with your terms. Customers agree to it when they order.'])<input type="url" maxlength="255" id="terms_url" name="terms_url" placeholder="https://" value="{{ old('terms_url',$shop->terms_url) }}"></div>
<div>@include('ra.website_settings._label', ['for' => 'privacy_url', 'label' => 'Privacy policy page', 'help' => 'The address of the page that says how you look after customers\' details.'])<input type="url" maxlength="255" id="privacy_url" name="privacy_url" placeholder="https://" value="{{ old('privacy_url',$shop->privacy_url) }}"></div>
</div>
<h2>Contact & promises</h2>
<div class="grid">
<div>@include('ra.website_settings._label', ['for' => 'whatsapp_number', 'label' => 'WhatsApp number', 'help' => 'Type the number customers can message, like 07700 900123. We make the WhatsApp link for you. For a number outside the UK, start with + and the country code.'])
<input type="tel" id="whatsapp_number" name="whatsapp_number" maxlength="40" placeholder="07700 900123" value="{{ old('whatsapp_number', $waNumber) }}">
<p class="muted" id="whatsapp-link">@if($shop->whatsapp_url)Your link: {{ $shop->whatsapp_url }}@else Your link shows here.@endif</p>
@if($shop->whatsapp_url && $waNumber === '')<label class="row"><input type="checkbox" name="remove_whatsapp" value="1"> Remove this link</label>@endif</div>
<div>@include('ra.website_settings._label', ['for' => 'repair_time_minutes', 'label' => 'Typical repair time (minutes)', 'help' => 'How long most repairs take while the customer waits. For example 45.'])<input type="number" min="1" max="10080" id="repair_time_minutes" name="repair_time_minutes" value="{{ old('repair_time_minutes',$shop->repair_time_minutes) }}"></div>
<div>@include('ra.website_settings._label', ['for' => 'warranty_text', 'label' => 'Warranty', 'help' => 'What you promise after a repair. For example: 12-month warranty on parts.'])<input type="text" maxlength="255" id="warranty_text" name="warranty_text" placeholder="e.g. 12-month warranty on parts" value="{{ old('warranty_text',$shop->warranty_text) }}"></div>
</div>
<h2>Reviews banner</h2>
<div class="row"><label><input type="checkbox" name="review_banner_enabled" value="1" @checked(old('review_banner_enabled',$shop->review_banner_enabled))> Show reviews banner</label></div>
<div class="grid">
<div>@include('ra.website_settings._label', ['for' => 'review_rating', 'label' => 'Rating (0–5)', 'help' => 'Your score on your real review page, for example 4.8 on Google.'])<input type="number" step="0.1" min="0" max="5" id="review_rating" name="review_rating" value="{{ old('review_rating',$shop->review_rating) }}"></div>
<div>@include('ra.website_settings._label', ['for' => 'review_count', 'label' => 'Number of reviews', 'help' => 'How many reviews that score comes from.'])<input type="number" min="0" id="review_count" name="review_count" value="{{ old('review_count',$shop->review_count) }}"></div>
<div>@include('ra.website_settings._label', ['for' => 'review_url', 'label' => 'Reviews link', 'help' => 'The link to your review page, so customers can read the reviews.'])<input type="url" id="review_url" name="review_url" value="{{ old('review_url',$shop->review_url) }}" placeholder="https://"></div>
</div>
<p class="muted">Enter figures from your real review profile. Live review sync is not connected yet.</p>
<h2>Booking copy emails</h2>
@include('ra.website_settings._label', ['for' => 'recipients', 'label' => 'Addresses that receive a copy of each website booking', 'help' => 'Type an address, then a comma or Enter. Each one becomes a small box, like the To line in Gmail. Up to 10 addresses.'])
<textarea id="recipients" name="recipients" rows="3" data-email-chips="10">{{ old('recipients',$recipients->join("\n")) }}</textarea>
<p class="muted">A branch can override this list on its own settings page. The customer’s own address is never added here.</p>
<button class="btn" type="submit">Save site settings</button>
</form>
@if(\App\Services\RaLiveChat::enabled() && \App\Services\RaLiveChat::staff(auth()->user()))
<form class="card" id="live-chat" method="post" action="{{ route('ra.live_chat.settings.save') }}" style="margin-top:16px">@csrf<input type="hidden" name="short" value="1">
<h2>Website chat</h2>
@include('ra.live_chat._switch', ['s' => \App\Services\RaLiveChat::settings((int) auth()->user()->ra_shop_id), 'eva' => \App\Services\RaLiveChatEva::settings((int) auth()->user()->ra_shop_id)])
<div class="actions"><button class="btn" type="submit">Save website chat</button><a class="btn light" href="{{ route('ra.live_chat.index') }}">See website chats</a></div>
</form>
@endif
</div>
@endsection
