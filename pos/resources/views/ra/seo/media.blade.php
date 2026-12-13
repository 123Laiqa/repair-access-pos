@extends('ra.layout')
@section('title', 'Customer photos and videos')
@section('topbar', 'Website settings')
@section('content')
@include('ra.seo.nav', ['active' => 'media'])
@if(session('message'))<p class="notice" role="status">{{ session('message') }}</p>@endif
@if($errors->any())<p role="alert">{{ $errors->first() }}</p>@endif

<form method="POST" action="{{ route('ra.seo.media.upload') }}" enctype="multipart/form-data" class="card">@csrf
<h2>Add a customer photo or video</h2>
<p class="ra-muted">Before/after repair photos and short videos make your Google profile look active. Only upload with the customer's agreement,
and never show faces, names, IMEI numbers or what is on the screen. The shop owner checks every file before it can be used.</p>
<p><label>Branch <select name="branch_id">@foreach($branches as $b)<option value="{{ $b->id }}">{{ $b->name }}</option>@endforeach</select></label></p>
<p><label>Photo (JPG, PNG or WebP, up to 5 MB) or video (MP4, up to 50 MB)<br><input type="file" name="file" accept="image/jpeg,image/png,image/webp,video/mp4" required></label></p>
<p><label>Caption <input name="caption" maxlength="200" style="width:100%" placeholder="e.g. iPhone 13 screen replaced in 45 minutes"></label></p>
<p><label>Customer's first name (optional) <input name="customer_name" maxlength="120"></label></p>
<fieldset><legend>Customer consent ({{ \App\Http\Controllers\RaSeoMediaController::CONSENT_VERSION }})</legend>
<p>“{{ $consent }}”</p>
<label class="ra-check"><input type="checkbox" name="consent" value="1" required> The customer read this and agreed</label>
</fieldset>
<p><button class="btn btn-primary">Upload for checking</button></p>
</form>

<div class="card"><h2>Photos and videos</h2>
@if($media->isEmpty())<p class="ra-muted">None yet.</p>@endif
@foreach($media as $m)
<div style="border-top:1px solid #ddd;padding:8px 0">
<strong>{{ ucfirst($m->kind) }} #{{ $m->id }}</strong> · {{ $branches[$m->ra_branch_id]->name ?? '' }} · {{ ucfirst($m->status) }}
@if($m->caption)<div>{{ $m->caption }}</div>@endif
<div class="ra-muted">Consent {{ $m->consent_version }} recorded {{ \Carbon\Carbon::parse($m->consent_at)->format('j M Y H:i') }}@if($m->customer_name) · {{ $m->customer_name }}@endif @if($m->decision_note) · {{ $m->decision_note }}@endif</div>
@if($m->path)
@if($m->kind === 'photo')<img src="{{ route('ra.seo.media.show', $m->id) }}" alt="{{ $m->caption ?: 'Customer photo' }}" style="max-width:240px;max-height:180px;display:block;margin:6px 0">
@else<video src="{{ route('ra.seo.media.show', $m->id) }}" controls preload="metadata" style="max-width:320px;display:block;margin:6px 0"></video>@endif
@endif
@if($m->status === 'pending' && $owner)
<form method="POST" action="{{ route('ra.seo.media.decide', $m->id) }}">@csrf
<label class="ra-check"><input type="checkbox" name="checked" value="1"> No faces, names, IMEI numbers or screen contents are visible</label>
<input name="note" maxlength="255" placeholder="Note (optional)" aria-label="Note">
<button class="btn btn-primary" name="decision" value="approve">Approve</button> <button class="btn" name="decision" value="reject">Reject and delete</button></form>
@elseif($m->status === 'pending')<span class="ra-muted">Waiting for owner</span>@endif
@if(in_array($m->status, ['pending', 'approved'], true))
<form method="POST" action="{{ route('ra.seo.media.withdraw', $m->id) }}" onsubmit="return confirm('Delete this file because the customer withdrew consent?')">@csrf<button class="btn">Customer withdrew consent</button></form>
@endif
</div>
@endforeach
</div>
@endsection
