@extends('ra.layout')
@section('title','Page help')
@section('topbar','Page help')
@section('content')
<div class="page-head"><div><div class="eyebrow">SUPER ADMIN</div><h1>Page help</h1>
<p class="muted">Work on a shop's Facebook, Instagram, TikTok or Google profile. The owner says Yes first. Never ask for a password.</p></div></div>
@if($errors->any())<div class="alert danger">{{ $errors->first() }}</div>@endif
<div class="card"><h2>1. Choose a shop</h2>
@if($shops->isEmpty())<p>No shop has connected a page yet. They do this in their POS under Marketing.</p>
@else<form method="GET" class="actions"><label>Shop<br><select name="shop" required><option value="">Choose</option>@foreach($shops as $s)<option value="{{ $s->id }}" @selected($shop && $shop->id === $s->id)>{{ $s->name }}</option>@endforeach</select></label>
<button class="btn light" type="submit">Open</button></form>@endif</div>
@if($shop)
<div class="card"><h2>2. Ask {{ $shop->name }}</h2>
<form method="POST" action="{{ route('ra.admin.page_help.ask') }}">@csrf<input type="hidden" name="shop_id" value="{{ $shop->id }}"><input type="hidden" name="request_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
<label>Page<br><select name="place" required>@foreach($shop->pages as $k => $p)<option value="{{ $k }}" @selected(old('place') === $k)>{{ \App\Services\RaPageHelp::PLACES[$k] }}: {{ $p['name'] }}{{ isset($always[$k]) ? ' (routine work always allowed)' : '' }}</option>@endforeach</select></label>
<label>Job<br><select name="job" required>@foreach(config('ra_page_help.jobs') as $k => $j)<option value="{{ $k }}" @selected(old('job') === $k)>{{ $j['name'] }}{{ $j['routine'] ? '' : ' (always needs a Yes)' }}</option>@endforeach</select></label>
<label>The exact post, or what you will do<br><textarea name="words" rows="4" maxlength="2200" required style="width:100%">{{ old('words') }}</textarea></label>
<label>Picture or video (posts)<br><select name="design_id"><option value="">None</option>@foreach($designs as $d)<option value="{{ $d->id }}" @selected((int) old('design_id') === $d->id)>{{ $d->kind === 'video' ? 'Video' : 'Banner' }} {{ $d->id }}: {{ \Illuminate\Support\Str::limit($d->headline ?: $d->prompt, 50) }}</option>@endforeach</select></label>
<label>Branch (Google posts)<br><select name="branch_id"><option value="">Choose</option>@foreach($branches as $b)<option value="{{ $b->id }}" @selected((int) old('branch_id') === $b->id)>{{ $b->name }}</option>@endforeach</select></label>
<p><button class="btn primary" type="submit">Ask the owner</button></p></form></div>
@endif
<div class="card"><h2>{{ $shop ? $shop->name : 'All shops' }}</h2>
<div class="table-wrap"><table class="table"><thead><tr><th>Asked</th><th>Shop</th><th>Page</th><th>Job</th><th>Where it is</th><th></th></tr></thead><tbody>
@forelse($rows as $q)<tr><td>{{ \Carbon\Carbon::parse($q->created_at)->timezone('Europe/London')->format('j M, H:i') }}</td><td>{{ $q->shop_name }}</td><td>{{ $q->place_name }}</td>
<td>{{ $q->job_name }}<br><span class="muted">{{ \Illuminate\Support\Str::limit($q->words, 140) }}</span></td>
<td>{{ $q->state_name }}@if($q->decided_via === 'always') <span class="muted">(always allowed)</span>@endif @if($q->done_note)<br><span class="muted">{{ $q->done_name }}: {{ $q->done_note }}</span>@endif @if($q->error)<br><span class="muted">{{ $q->error }}</span>@endif</td>
<td>@if($q->state === 'pending')<form method="POST" action="{{ route('ra.admin.page_help.withdraw', $q->id) }}">@csrf<button class="btn light small" type="submit">Take back</button></form>
@elseif($q->state === 'approved')<form method="POST" action="{{ route('ra.admin.page_help.finish', $q->id) }}">@csrf<label>What did you change?<br><textarea name="note" rows="2" maxlength="2000" required></textarea></label><button class="btn primary small" type="submit">Done</button></form>@endif</td></tr>
@empty<tr><td colspan="6">Nothing yet.</td></tr>@endforelse</tbody></table></div></div>
@endsection
