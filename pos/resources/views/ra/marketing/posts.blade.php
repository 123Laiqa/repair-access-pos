@extends('ra.layout')
@section('title','Social posts')
@section('topbar','Marketing Studio')
@section('content')
<div class="page-head"><div><div class="eyebrow">MARKETING</div><h1>Posts</h1>
<p class="muted">Write once and post to Facebook, Instagram, TikTok and Google Business Profile. Nothing is posted until the shop owner approves it.</p></div></div>
@include('ra.marketing._tabs')
<div class="card"><h2>New post</h2>
<form method="POST" action="{{ route('ra.marketing.posts') }}">@csrf
<label>Text<br><textarea name="caption" required maxlength="2200" rows="4" style="width:100%">{{ old('caption') }}</textarea></label>
<label>Picture or video<br><select name="design_id"><option value="">None (text only)</option>
@foreach($designs as $d)<option value="{{ $d->id }}" @selected((int) old('design_id', $use) === $d->id)>{{ $d->kind === 'video' ? 'Video' : 'Banner' }} {{ $d->id }}: {{ \Illuminate\Support\Str::limit($d->headline ?: $d->prompt, 50) }}</option>@endforeach</select></label>
<p>Post to:
@foreach(\App\Services\RaMarketing::POST_TARGETS as $k => $label)
@php $ok = $k === 'gbp' || $connections->has($k); @endphp
<label style="margin-right:12px"><input type="checkbox" name="targets[]" value="{{ $k }}" @disabled(!$ok) @checked(in_array($k, old('targets', [])))> {{ $label }}@if(!$ok) <span class="muted">(not connected)</span>@endif</label>
@endforeach</p>
<label>Branch (for Google Business Profile)<br><select name="branch_id"><option value="">Choose</option>@foreach($branches as $b)<option value="{{ $b->id }}" @selected((int) old('branch_id') === $b->id)>{{ $b->name }}</option>@endforeach</select></label>
<label>Post after (optional, UK time)<br><input type="datetime-local" name="publish_after" value="{{ old('publish_after') }}"></label>
<p><button class="btn primary" type="submit">{{ $isOwner ? 'Save post' : 'Send to owner for approval' }}</button></p></form>
<p class="muted">TikTok posts stay private on your TikTok account until TikTok approves the Repair Access app for public posting.</p></div>
<div class="card"><h2>Recent posts</h2>
<table class="table"><thead><tr><th>Created</th><th>Text</th><th>Where</th><th>Status</th><th></th></tr></thead><tbody>
@forelse($posts as $p)<tr><td>{{ \Carbon\Carbon::parse($p->created_at)->format('j M H:i') }}@if($p->publish_after)<br><span class="muted">from {{ \Carbon\Carbon::parse($p->publish_after)->timezone('Europe/London')->format('j M H:i') }}</span>@endif</td>
<td>{{ \Illuminate\Support\Str::limit($p->caption, 90) }}</td>
<td>@foreach($targets[$p->id] ?? [] as $t){{ \App\Services\RaMarketing::POST_TARGETS[$t->platform] ?? $t->platform }}: {{ ['waiting'=>'waiting','published'=>'posted','failed'=>'failed','handed_to_gbp'=>'sent to Google queue'][$t->status] ?? $t->status }}@if($t->error) <span class="muted">({{ $t->error }})</span>@endif<br>@endforeach</td>
<td>{{ ['pending'=>'Waiting for owner','approved'=>'Approved','rejected'=>'Turned down','publishing'=>'Posting','done'=>'Posted','partly'=>'Partly posted','failed'=>'Failed'][$p->status] ?? $p->status }}</td>
<td>@if($isOwner && $p->status==='pending')<form method="POST" action="{{ route('ra.marketing.posts.decide',$p->id) }}">@csrf
<button class="btn primary" name="decision" value="approve" type="submit">Approve</button> <button class="btn light" name="decision" value="reject" type="submit">Turn down</button></form>@endif</td></tr>
@empty<tr><td colspan="5">No posts yet.</td></tr>@endforelse</tbody></table></div>
@endsection
