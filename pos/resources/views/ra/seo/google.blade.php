@extends('ra.layout')
@section('title', 'Google Business Profile')
@section('topbar', 'Website settings')
@section('content')
@include('ra.seo.nav', ['active' => 'google'])
@if(session('message'))<p class="notice" role="status">{{ session('message') }}</p>@endif
@if($errors->any())<p role="alert">{{ $errors->first() }}</p>@endif
@php($branchLink = \Illuminate\Support\Facades\Route::has('ra.website.settings.branches.edit') ? route('ra.website.settings.branches.edit', $branch->id) : null)
@php($fixLink = fn ($where) => match ($where) { 'branch' => $branchLink, 'site' => \Illuminate\Support\Facades\Route::has('ra.website.settings.site') ? route('ra.website.settings.site') : null,
    'repairs' => \Illuminate\Support\Facades\Route::has('ra.website.branch_repairs') ? route('ra.website.branch_repairs') : null, default => $where })

<div class="card">
<h2>Google Business Profile</h2>
<p class="ra-muted">Keep each branch's Google profile details here. The POS checks what is missing, suggests improvements and keeps holiday hours.
@if(!$api['enabled'])<strong>Not connected to Google yet:</strong> copy approved details into your Google profile by hand. Once the Google connection is approved, approved changes will be sent for you.</p>
@else</p>
<div id="gbp-connection">
@if(!$api['connected'])
<p><strong>Not connected to Google yet.</strong>@if($api['revoked']) Google access was removed, so connect again.@endif</p>
@if($owner)<p><a class="btn btn-primary" href="{{ route('ra.seo.google.connect') }}">Connect Google Business Profile</a></p>
<p class="ra-muted">You sign in with Google and allow this POS to manage your business profiles. Nothing is changed on Google until you press “Send to Google”.</p>
@else<p class="ra-muted">The shop owner can connect Google.</p>@endif
@else
<p><strong>Connected to Google.</strong>
@if($p->google_location) This branch is linked to Google location {{ $p->google_location }}.@else This branch is not linked to a Google location yet.@endif</p>
@if($owner)
<p><a class="btn" href="{{ route('ra.seo.google.locations', ['branch' => $branch->id]) }}">{{ $p->google_location ? 'Change Google location' : 'Link Google location' }}</a></p>
@if($p->google_location)
<form method="POST" action="{{ route('ra.seo.google.send') }}">@csrf<input type="hidden" name="branch_id" value="{{ $branch->id }}">
<p>Approved and not yet on Google: {{ $api['pending']['changes'] }} change(s), {{ $api['pending']['posts'] }} post(s).
<button class="btn btn-primary" @disabled(!$api['pending']['changes'] && !$api['pending']['posts'])>Send to Google</button></p>
<p class="ra-muted">Booking link, shop features and photos cannot be sent this way: copy those by hand.</p></form>
@endif
<form method="POST" action="{{ route('ra.seo.google.disconnect') }}" onsubmit="return confirm('Disconnect Google for every branch?')">@csrf<button class="btn">Disconnect Google</button></form>
@endif
@endif
</div>
@endif
@if($branches->count() > 1)
<form method="GET" action="{{ route('ra.seo.google') }}"><label>Branch
<select name="branch" onchange="this.form.submit()">@foreach($branches as $b)<option value="{{ $b->id }}" @selected($b->id === $branch->id)>{{ $b->name }}</option>@endforeach</select></label>
<noscript><button class="btn">Show</button></noscript></form>
@endif
<p style="font-size:1.4em"><strong>{{ $score['score'] }}%</strong> complete · {{ $branch->name }}</p>
<progress max="100" value="{{ $score['score'] }}" style="width:100%" aria-label="Profile completeness">{{ $score['score'] }}%</progress>
@if($pendingOther)<p class="ra-muted">{{ $pendingOther }} change(s) waiting for approval on other branches.</p>@endif
</div>

<div class="card"><h2>Checklist</h2>
<table class="stack"><thead><tr><th>Item</th><th>Points</th><th>Status</th></tr></thead><tbody>
@foreach($score['items'] as $i)<tr>
<td>{{ $i['label'] }}@unless($i['done'])<div class="ra-muted">{{ $i['fix'] }}</div>@endunless</td>
<td>{{ $i['weight'] }}</td>
<td>@if($i['done'])Done@else @php($href = $fixLink($i['where']))@if($href)<a href="{{ $href }}">Fix this</a>@else To do @endif @endif</td></tr>@endforeach
</tbody></table></div>

<div class="card" id="gbp-recommendations"><h2>Recommendations ({{ count($recs) }})</h2>
@if(!$recs)<p>Nothing to suggest right now.</p>@endif
@foreach($recs as $r)
<div style="border-top:1px solid #ddd;padding:8px 0"><strong>{{ $r['title'] }}</strong><div class="ra-muted">{{ $r['why'] }}</div>
@if(isset($r['change']))<div>Change: {{ $r['change']['summary'] }}</div>
@if($pendingKeys->has($r['key']))<span class="ra-muted">Waiting for approval</span>
@else<form method="POST" action="{{ route('ra.seo.google.recommendation') }}">@csrf<input type="hidden" name="branch_id" value="{{ $branch->id }}"><input type="hidden" name="key" value="{{ $r['key'] }}">
<button class="btn">{{ $owner ? 'Apply' : 'Ask owner to apply' }}</button></form>@endif
@else @php($href = $fixLink($r['link']))@if($href)<a href="{{ $href }}">Fix this</a>@endif @endif
</div>
@endforeach
</div>

<form method="POST" action="{{ route('ra.seo.google.profile') }}" class="card" id="gbp-profile">@csrf
<input type="hidden" name="branch_id" value="{{ $branch->id }}">
<h2>Profile details</h2>
<p><label>Main category<br><input name="primary_category" list="gbp-categories" value="{{ old('primary_category', $p->primary_category) }}" maxlength="80"></label></p>
<datalist id="gbp-categories">@foreach($categories as $c)<option value="{{ $c }}">@endforeach</datalist>
<fieldset><legend>Extra categories</legend>
@foreach(array_values(array_unique(array_merge($categories, $p->extra_categories))) as $c)
<label class="ra-check"><input type="checkbox" name="extra_categories[]" value="{{ $c }}" @checked(in_array($c, $p->extra_categories, true))> {{ $c }}</label>
@endforeach</fieldset>
<p><label>Business description ({{ \App\Services\RaGbp::DESCRIPTION_MAX }} characters max)<br>
<textarea name="description" rows="5" maxlength="{{ \App\Services\RaGbp::DESCRIPTION_MAX }}" style="width:100%">{{ old('description', $p->description) }}</textarea></label></p>
<details><summary>Suggested description</summary><p>{{ $suggested }}</p><p class="ra-muted">Copy it into the box above and edit it. Google does not allow links, prices or offers in the description.</p></details>
<p><label>Website link<br><input name="website_url" type="url" value="{{ old('website_url', $p->website_url) }}" maxlength="255" style="width:100%" placeholder="https://"></label></p>
<p><label>Repair request (booking) link<br><input name="booking_url" type="url" value="{{ old('booking_url', $p->booking_url) }}" maxlength="255" style="width:100%" placeholder="https://"></label></p>
<p><label>Opening date<br><input name="opening_date" type="date" value="{{ old('opening_date', $p->opening_date) }}"></label></p>
<fieldset><legend>Shop features</legend>
@foreach($attributes as $k => $l)<label class="ra-check"><input type="checkbox" name="attributes[]" value="{{ $k }}" @checked(!empty($p->attributes[$k]))> {{ $l }}</label>@endforeach
</fieldset>
<p><label>Google Place ID<br><input name="place_id" value="{{ old('place_id', $p->place_id) }}" maxlength="200" pattern="[A-Za-z0-9_\-]{10,200}" style="width:100%" placeholder="e.g. ChIJ…"></label>
<br><span class="ra-muted">Find it with Google's Place ID Finder. It gives you a link that takes customers straight to the review box.</span></p>
<p><button class="btn">{{ $owner ? 'Save' : 'Send for approval' }}</button></p>
<p class="ra-muted">Name, address, phone and opening hours come from Website settings → Branches, so the website and Google always match.@if($branchLink) <a href="{{ $branchLink }}">Edit branch details</a>@endif</p>
</form>

<div class="card" id="gbp-reviews"><h2>Ask for Google reviews</h2>
@php($review = \App\Services\RaGbp::reviewLink($p->place_id))
@if($review)<p>Your review link: <input readonly value="{{ $review }}" style="width:100%" aria-label="Google review link" onfocus="this.select()"></p>
<p><a href="{{ $review }}" target="_blank" rel="noopener noreferrer">Open the review page</a></p>
@else<p class="ra-muted">Add your Google Place ID above to get a link that opens the review box directly.</p>@endif
<p class="ra-muted">Share it on receipts, a counter card or in person. Ask every customer, not only happy ones. Don't offer discounts or gifts for reviews,
and don't write or buy reviews: Google removes them and can suspend the profile. The POS doesn't send review requests by email or text.</p>
</div>

<div class="card" id="gbp-holidays"><h2>Holiday and special hours</h2>
@if($ctx['special']->isNotEmpty())
<table class="stack"><thead><tr><th>Date</th><th>Hours</th><th></th></tr></thead><tbody>
@foreach($ctx['special'] as $s)<tr><td>{{ \Carbon\CarbonImmutable::parse($s->day)->format('D j M Y') }}@if($s->label)<div class="ra-muted">{{ $s->label }}</div>@endif</td>
<td>{{ $s->closed ? 'Closed' : $s->opens.'–'.$s->closes }}</td>
<td><form method="POST" action="{{ route('ra.seo.google.hours.remove') }}">@csrf<input type="hidden" name="branch_id" value="{{ $branch->id }}"><input type="hidden" name="day" value="{{ $s->day }}">
<label class="ra-check"><input type="checkbox" name="open_dispatch" value="1"> Also reopen online dispatch</label> <button class="btn">Remove</button></form></td></tr>@endforeach
</tbody></table>
@else<p class="ra-muted">No special hours set.</p>@endif
<h3>Add special hours</h3>
<form method="POST" action="{{ route('ra.seo.google.hours') }}">@csrf<input type="hidden" name="branch_id" value="{{ $branch->id }}">
<p><label>Date <input type="date" name="day" list="gbp-holiday-dates" value="{{ old('day', array_key_first($score['missing_holidays'])) }}" required></label>
<datalist id="gbp-holiday-dates">@foreach($holidaysAhead as $d => $n)<option value="{{ $d }}">{{ $n }}</option>@endforeach</datalist>
<label>Name <input name="label" maxlength="80" value="{{ old('label') }}" placeholder="e.g. Christmas Day"></label></p>
<p><label class="ra-check"><input type="radio" name="closed" value="1" checked> Closed all day</label>
<label class="ra-check"><input type="radio" name="closed" value="0"> Open <input type="time" name="opens" aria-label="Opens"> to <input type="time" name="closes" aria-label="Closes"></label></p>
<p><label class="ra-check"><input type="checkbox" name="close_dispatch" value="1" checked> When closed all day, don't promise online order dispatch that day</label></p>
<p><button class="btn">{{ $owner ? 'Save' : 'Send for approval' }}</button></p>
</form>
<details><summary>Bank holidays in the next 12 months (England and Wales)</summary><ul>
@foreach($holidaysAhead as $d => $n)<li>{{ \Carbon\CarbonImmutable::parse($d)->format('D j M Y') }}: {{ $n }}@if($ctx['special']->has($d)) · set @endif</li>@endforeach
</ul><p class="ra-muted">Scotland and Northern Ireland have different bank holidays, and one-off holidays are announced separately. Add those by date.</p></details>
</div>

<form method="POST" action="{{ route('ra.seo.google.photos') }}" class="card" id="gbp-photos">@csrf<input type="hidden" name="branch_id" value="{{ $branch->id }}">
<h2>Photos on Google</h2>
<p class="ra-muted">Tick each photo once it is on your Google profile. Add a new photo at least every three months.</p>
@foreach($photoKinds as $k => $l)<label class="ra-check"><input type="checkbox" name="photos[]" value="{{ $k }}" @checked(isset($p->photos[$k]))> {{ $l }}@isset($p->photos[$k]) <span class="ra-muted">(since {{ $p->photos[$k] }})</span>@endisset</label>@endforeach
<p><label class="ra-check"><input type="checkbox" name="refresh" value="1"> I added new photos today</label></p>
<p><button class="btn">{{ $owner ? 'Save' : 'Send for approval' }}</button></p>
</form>

<div class="card" id="gbp-changes"><h2>Changes</h2>
@if($changes->isEmpty())<p class="ra-muted">No changes yet.</p>@else
<table class="stack"><thead><tr><th>Change</th><th>By</th><th>Status</th></tr></thead><tbody>
@foreach($changes as $c)<tr><td>{{ $c->summary }}<div class="ra-muted">{{ \Carbon\Carbon::parse($c->created_at)->format('j M Y H:i') }}</div></td>
<td>{{ $c->requested_name ?? '—' }}</td>
<td>@if($c->status === 'pending')
@if($owner)<form method="POST" action="{{ route('ra.seo.google.decide', $c->id) }}" style="display:inline">@csrf<input type="hidden" name="branch_id" value="{{ $branch->id }}">
<input name="note" maxlength="255" placeholder="Note (optional)" aria-label="Note">
<button class="btn btn-primary" name="decision" value="approve">Approve</button> <button class="btn" name="decision" value="reject">Reject</button></form>
@else Waiting for owner @endif
@else {{ ucfirst($c->status) }}@if($c->decided_name) by {{ $c->decided_name }}@endif @if($c->status === 'approved')<div class="ra-muted">Google: {{ match ($c->google_state) { 'not_connected' => $api['connected'] ? 'not sent yet' : 'copy by hand (not connected)', 'manual' => 'copy by hand', default => str_replace('_', ' ', $c->google_state) } }}@if(!empty($c->google_error)) · {{ $c->google_error }}@endif</div>@endif
@endif</td></tr>@endforeach
</tbody></table>@endif
</div>
@endsection
