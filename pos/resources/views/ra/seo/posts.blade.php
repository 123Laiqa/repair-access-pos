@extends('ra.layout')
@section('title', 'Offers and posts')
@section('topbar', 'Website settings')
@section('content')
@include('ra.seo.nav', ['active' => 'posts'])
@if(session('message'))<p class="notice" role="status">{{ session('message') }}</p>@endif
@if($errors->any())<p role="alert">{{ $errors->first() }}</p>@endif

<div class="card">
<h2>Offers and Google posts</h2>
<p class="ra-muted">Ideas come from this branch's own sales, repairs and stock, and from the calendar. Nothing goes live without the shop owner's approval.
<strong>Approved posts are not sent to Google yet:</strong> copy them into your Google profile by hand until the Google connection is approved.
<strong>Approved promotions are not applied at the till automatically:</strong> staff take them off by hand.</p>
@if($branches->count() > 1)
<form method="GET" action="{{ route('ra.seo.posts') }}"><label>Branch
<select name="branch" onchange="this.form.submit()">@foreach($branches as $b)<option value="{{ $b->id }}" @selected($b->id === $branch->id)>{{ $b->name }}</option>@endforeach</select></label>
<noscript><button class="btn">Show</button></noscript></form>
@endif
</div>

<div class="card"><h2>Suggested promotions ({{ count($suggestions) }})</h2>
@if(!$suggestions)<p class="ra-muted">No suggestions right now. They appear when trade on one day is low, stock stops selling, or a seasonal moment is 10 to 45 days away.</p>@endif
@foreach($suggestions as $s)
<div style="border-top:1px solid #ddd;padding:8px 0"><strong>{{ $s['title'] }}</strong><div class="ra-muted">{{ $s['why'] }}</div>
<div>{{ $s['applies_to'] }} · {{ $s['starts_on'] }} to {{ $s['ends_on'] }}</div>
@if($taken->has($s['key']))<span class="ra-muted">Already proposed</span>@else<a class="btn" href="{{ route('ra.seo.posts', ['branch' => $branch->id, 'use' => $s['key']]) }}#promotion-form">Use this</a>@endif
</div>
@endforeach
</div>

<form method="POST" action="{{ route('ra.seo.posts.promote') }}" class="card" id="promotion-form">@csrf
<input type="hidden" name="branch_id" value="{{ $branch->id }}"><input type="hidden" name="rec_key" value="{{ old('rec_key', $use['key'] ?? '') }}">
<h2>{{ $use ? 'Check and edit the promotion' : 'New promotion' }}</h2>
<p><label>Title (up to 58 characters)<br><input name="title" maxlength="58" required style="width:100%" value="{{ old('title', $use['title'] ?? '') }}"></label></p>
<p><label>Discount <select name="offer_kind">@foreach($kinds as $k => $l)<option value="{{ $k }}" @selected(old('offer_kind', $use['offer_kind'] ?? 'percent') === $k)>{{ $l }}</option>@endforeach</select></label>
<label>Amount (% or £) <input name="value" type="number" min="1" value="{{ old('value', $use['value'] ?? '') }}"></label></p>
<p><label>Applies to<br><input name="applies_to" maxlength="160" required style="width:100%" value="{{ old('applies_to', $use['applies_to'] ?? '') }}"></label></p>
<p><label>From <input type="date" name="starts_on" required value="{{ old('starts_on', $use['starts_on'] ?? '') }}"></label>
<label>To <input type="date" name="ends_on" required value="{{ old('ends_on', $use['ends_on'] ?? '') }}"></label></p>
<p><label>Terms<br><input name="terms" maxlength="500" style="width:100%" value="{{ old('terms', $use['terms'] ?? '') }}"></label></p>
<p><button class="btn btn-primary">{{ $owner ? 'Approve promotion' : 'Send to owner for approval' }}</button></p>
</form>

<div class="card"><h2>Promotions</h2>
@if($promotions->isEmpty())<p class="ra-muted">None yet.</p>@else
<table class="stack"><thead><tr><th>Promotion</th><th>Dates</th><th>Status</th></tr></thead><tbody>
@foreach($promotions as $p)<tr><td>{{ $p->title }}<div class="ra-muted">{{ $p->applies_to }}@if($p->terms) · {{ $p->terms }}@endif</div></td>
<td>{{ $p->starts_on }} to {{ $p->ends_on }}</td>
<td>@if($p->status === 'pending')
@if($owner)<form method="POST" action="{{ route('ra.seo.posts.decide', ['promotion', $p->id]) }}">@csrf<input name="note" maxlength="255" placeholder="Note (optional)" aria-label="Note">
<button class="btn btn-primary" name="decision" value="approve">Approve</button> <button class="btn" name="decision" value="reject">Reject</button></form>@else Waiting for owner @endif
@else {{ ucfirst($p->status) }}@if($p->status === 'approved')<div class="ra-muted">Staff apply it by hand at the till</div>@endif @endif</td></tr>@endforeach
</tbody></table>@endif
</div>

<form method="POST" action="{{ route('ra.seo.posts.post') }}" class="card" id="post-form">@csrf<input type="hidden" name="branch_id" value="{{ $branch->id }}">
<h2>Write a Google post</h2>
<p class="ra-muted">Updates are news, tips or photos of recent work. Offers and events need dates. Don't include phone numbers: Google rejects them.</p>
<p><label>Type <select name="type">@foreach($types as $k => $l)<option value="{{ $k }}" @selected(old('type') === $k)>{{ $l }}</option>@endforeach</select></label>
<label>Title (offers and events) <input name="title" maxlength="58" value="{{ old('title') }}"></label></p>
<p><label>Text (up to 1500 characters)<br><textarea name="body" rows="5" maxlength="1500" required style="width:100%">{{ old('body') }}</textarea></label></p>
<p><label>From <input type="date" name="starts_on" value="{{ old('starts_on') }}"></label> <label>To <input type="date" name="ends_on" value="{{ old('ends_on') }}"></label>
<label>Voucher code <input name="coupon" maxlength="40" value="{{ old('coupon') }}"></label></p>
<p><label>Terms <input name="terms" maxlength="500" style="width:60%" value="{{ old('terms') }}"></label></p>
<p><label>Button <select name="cta_type"><option value="">No button</option>@foreach($ctas as $k => $l)<option value="{{ $k }}" @selected(old('cta_type') === $k)>{{ $l }}</option>@endforeach</select></label>
<label>Button link <input type="url" name="cta_url" maxlength="255" value="{{ old('cta_url', $site ? 'https://'.$site.'/' : '') }}" placeholder="https://"></label></p>
@if($media->isNotEmpty())<p><label>Photo or video <select name="media_id"><option value="">None</option>@foreach($media as $m)<option value="{{ $m->id }}" @selected((int) old('media_id') === $m->id)>{{ ucfirst($m->kind) }} #{{ $m->id }}@if($m->caption): {{ $m->caption }}@endif</option>@endforeach</select></label>
@if(\Illuminate\Support\Facades\Route::has('ra.seo.media'))<a href="{{ route('ra.seo.media') }}">Customer photos and videos</a>@endif</p>@endif
<p><button class="btn btn-primary">{{ $owner ? 'Approve post' : 'Send to owner for approval' }}</button></p>
</form>

<div class="card"><h2>Posts</h2>
@if($posts->isEmpty())<p class="ra-muted">None yet.</p>@else
@foreach($posts as $p)<div style="border-top:1px solid #ddd;padding:8px 0">
<strong>{{ $types[$p->type] ?? $p->type }}@if($p->title): {{ $p->title }}@endif</strong>
@if($p->starts_on)<span class="ra-muted"> · {{ $p->starts_on }} to {{ $p->ends_on }}</span>@endif
<p style="white-space:pre-wrap">{{ $p->body }}</p>
@if($p->media_id)<div><a href="{{ route('ra.seo.media.show', $p->media_id) }}" target="_blank" rel="noopener">Attached media #{{ $p->media_id }}</a></div>@endif
@if($p->coupon)<div>Code: {{ $p->coupon }}</div>@endif @if($p->terms)<div class="ra-muted">{{ $p->terms }}</div>@endif
@if($p->status === 'pending')
@if($owner)<form method="POST" action="{{ route('ra.seo.posts.decide', ['post', $p->id]) }}">@csrf<input name="note" maxlength="255" placeholder="Note (optional)" aria-label="Note">
<button class="btn btn-primary" name="decision" value="approve">Approve</button> <button class="btn" name="decision" value="reject">Reject</button></form>@else<span class="ra-muted">Waiting for owner</span>@endif
@else<span class="ra-muted">{{ ucfirst($p->status) }}@if($p->status === 'approved') · Google: {{ $p->google_state === 'not_connected' ? 'copy by hand (not connected)' : str_replace('_', ' ', $p->google_state) }}@endif</span>@endif
</div>@endforeach @endif
</div>
@endsection
