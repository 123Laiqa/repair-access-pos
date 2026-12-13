@extends('ra.layout')
@section('title', 'Listings and links')
@section('topbar', 'Website settings')
@section('content')
@include('ra.seo.nav', ['active' => 'listings'])
@if(session('message'))<p class="notice" role="status">{{ session('message') }}</p>@endif
@if($errors->any())<p role="alert">{{ $errors->first() }}</p>@endif

<div class="card">
<h2>Directory listings</h2>
<p class="ra-muted">Google trusts a shop more when its name, address and phone number are the same everywhere. List each branch on these directories,
then record what each one shows. The POS compares it with the branch details and tells you what to correct. You sign up on each site yourself: the POS never logs in to them.</p>
@if($branches->count() > 1)
<form method="GET" action="{{ route('ra.seo.listings') }}"><label>Branch
<select name="branch" onchange="this.form.submit()">@foreach($branches as $b)<option value="{{ $b->id }}" @selected($b->id === $branch->id)>{{ $b->name }}</option>@endforeach</select></label>
<noscript><button class="btn">Show</button></noscript></form>
@endif
<p><strong>Use exactly:</strong> {{ $nap['shop'] }} · {{ $nap['address'] ?: 'no address set' }} · {{ $nap['postcode'] ?: 'no postcode set' }} · {{ $nap['phone'] ?: 'no phone set' }}</p>
<p>{{ $live }} live listing(s)@if($mismatched) · <strong>{{ $mismatched }} with details that don't match</strong>@endif</p>
</div>

@foreach($directories as $d)
@php($r = $d['row'])
<form method="POST" action="{{ route('ra.seo.listings.save') }}" class="card">@csrf
<input type="hidden" name="kind" value="directory"><input type="hidden" name="branch_id" value="{{ $branch->id }}"><input type="hidden" name="name" value="{{ $d['name'] }}">
@if($r)<input type="hidden" name="id" value="{{ $r->id }}">@endif
<h3>{{ $d['name'] }} <span class="ra-muted">· {{ $statuses[$r->status ?? 'todo'] }}</span></h3>
@if(!$r && $d['signup'])<p><a href="{{ $d['signup'] }}" target="_blank" rel="noopener noreferrer">Sign up on {{ $d['name'] }}</a></p>@endif
@foreach($d['issues'] as $i)<p @if(!str_ends_with($i, 'not recorded.')) role="alert" @else class="ra-muted" @endif>{{ $i }}</p>@endforeach
<details @if($r && $d['issues']) open @endif><summary>{{ $r ? 'Edit' : 'Record this listing' }}</summary>
<p><label>Status <select name="status">@foreach($statuses as $k => $l)<option value="{{ $k }}" @selected(($r->status ?? 'todo') === $k)>{{ $l }}</option>@endforeach</select></label>
<label>Listing link <input type="url" name="url" value="{{ $r->url ?? '' }}" maxlength="255" placeholder="https://"></label></p>
<p class="ra-muted">Copy what the listing shows, exactly as it appears:</p>
<p><label>Name <input name="listed_name" value="{{ $r->listed_name ?? '' }}" maxlength="160"></label>
<label>Address (first line) <input name="listed_address" value="{{ $r->listed_address ?? '' }}" maxlength="255"></label>
<label>Postcode <input name="listed_postcode" value="{{ $r->listed_postcode ?? '' }}" maxlength="12"></label>
<label>Phone <input name="listed_phone" value="{{ $r->listed_phone ?? '' }}" maxlength="30"></label></p>
<p><label>Notes <input name="notes" value="{{ $r->notes ?? '' }}" maxlength="500" style="width:100%"></label></p>
<button class="btn">Save</button>
</details>
</form>
@if($r && $owner)<form method="POST" action="{{ route('ra.seo.listings.remove', $r->id) }}" style="margin:-8px 0 12px">@csrf<button class="btn">Remove {{ $d['name'] }} record</button></form>@endif
@endforeach

<form method="POST" action="{{ route('ra.seo.listings.save') }}" class="card">@csrf
<input type="hidden" name="kind" value="directory"><input type="hidden" name="branch_id" value="{{ $branch->id }}"><input type="hidden" name="status" value="todo">
<h3>Add another directory</h3>
<p><label>Directory name <input name="name" maxlength="120" required></label> <button class="btn">Add</button></p>
</form>

<div class="card" id="backlinks"><h2>Links to your website</h2>
<p class="ra-muted">Links from real local organisations help Google trust your website. Earn them; never buy them. Some ideas:</p>
<ul>@foreach($ideas as $i)<li>{{ $i }}</li>@endforeach</ul>
@if($backlinks->isNotEmpty())
<table class="stack"><thead><tr><th>Site</th><th>Status</th><th>Notes</th><th></th></tr></thead><tbody>
@foreach($backlinks as $b)<tr><td>@if($b->url)<a href="{{ $b->url }}" target="_blank" rel="noopener noreferrer nofollow">{{ $b->name }}</a>@else{{ $b->name }}@endif</td>
<td>{{ $statuses[$b->status] ?? $b->status }}</td><td>{{ $b->notes }}</td>
<td>@if($owner)<form method="POST" action="{{ route('ra.seo.listings.remove', $b->id) }}">@csrf<button class="btn">Remove</button></form>@endif</td></tr>@endforeach
</tbody></table>@endif
<form method="POST" action="{{ route('ra.seo.listings.save') }}">@csrf<input type="hidden" name="kind" value="backlink"><input type="hidden" name="return_branch" value="{{ $branch->id }}">
<h3>Record a link</h3>
<p><label>Who links to you <input name="name" maxlength="120" required></label>
<label>Page link <input type="url" name="url" maxlength="255" placeholder="https://"></label>
<label>Status <select name="status">@foreach($statuses as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></label></p>
<p><label>Notes <input name="notes" maxlength="500" style="width:100%"></label></p>
<button class="btn">Save</button></form>
</div>
@endsection
