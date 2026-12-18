@extends('ra.layout')
@section('title','Update POS')
@section('topbar','Update POS')
@section('content')
<div class="pagehead"><div><h1>Update POS</h1><p class="sub">See which version your shop is on and update with one button. Your records, staff, branches and settings stay as they are.</p></div></div>
@if(session('message'))<div class="notice success">{{ session('message') }}</div>@endif
@if(session('notice'))<div class="notice">{{ session('notice') }}</div>@endif
@if($errors->any())<div class="notice">{{ $errors->first() }}</div>@endif

<div class="card">
<h2>Your version</h2>
<p>Installed: <strong>{{ $current?->version ?? 'Original release' }}</strong></p>
@if(!$latest)
<p class="muted">No new version has been released yet.</p>
@elseif($current && $current->id === $latest->id)
<p>You're on the latest version.</p>
@else
<p>Available: <strong>{{ $latest->version }}</strong> · {{ $latest->summary }}</p>
<h3>What changes</h3>
<p style="white-space:pre-line">{{ $latest->changes }}</p>
<p>Downtime: {{ $latest->downtime_minutes ? 'about '.$latest->downtime_minutes.' minutes' : 'none, the page reloads once' }}.</p>
@if(!$shared)
<p class="muted">This POS is installed separately. Updating schedules the approved update for this installation's server; you don't run anything yourself.</p>
@endif
@if($pending && in_array($pending->status, ['scheduled'], true))
<p class="notice">{{ $pending->message }}</p>
@else
@if($shared && !$ready)<p class="muted">This version is still being prepared on the server.</p>@endif
@if($busy)<p class="muted">We'll wait for a safe moment: {{ implode(' and ', $busy) }}.</p>@endif
<form method="POST" action="{{ route('ra.pos-update.run') }}" data-update-form>@csrf<input type="hidden" name="release" value="{{ $latest->id }}">
<button class="btn" type="submit" data-update-btn @disabled($shared && (!$ready || $busy))>Update POS to {{ $latest->version }}</button></form>
@endif
@endif
@if($current)
<form method="POST" action="{{ route('ra.pos-update.rollback') }}" style="margin-top:14px" onsubmit="return confirm('Move back to the previous version?')">@csrf<button class="btn light" type="submit">Roll back to the previous version</button></form>
@endif
</div>

@if(count($history))
<div class="card"><h2>Update history</h2>
<table class="table"><thead><tr><th>When</th><th>Version</th><th>From</th><th>Result</th></tr></thead><tbody>
@foreach($history as $h)<tr><td>{{ $h->updated_at }}</td><td>{{ $h->version }}</td><td>{{ $h->from_version ?? 'Original release' }}</td><td>{{ ucfirst(str_replace('_',' ',$h->status)) }}@if($h->message)<div class="muted">{{ $h->message }}</div>@endif</td></tr>@endforeach
</tbody></table></div>
@endif
<script>document.querySelector('[data-update-form]')?.addEventListener('submit',function(){var b=this.querySelector('[data-update-btn]');if(b){b.disabled=true;b.textContent='Updating…';}});</script>
@endsection
