@extends('ra.layout')
@section('title', $ref)
@section('topbar','My Business Services')
@section('content')
<p class="tiny"><a href="{{ route('ra.business') }}">← My Business Services</a></p>
@if(session('message'))<div class="notice">{{ session('message') }}</div>@endif
@include('ra.business._status', ['res' => $ticket])
@if($ticket['ok'])
@php($t = is_array($ticket['data']) ? $ticket['data'] : [])
@if(isset($t['id'], $t['subject']))
<div class="pagehead"><div><div class="eyebrow">{{ $t['id'] }}</div><h1>{{ $t['subject'] }}</h1>
<p class="sub"><span class="badge">{{ $t['status'] }}</span> · {{ ($t['branch'] ?? null) ?? 'Whole business' }} · raised {{ \Illuminate\Support\Carbon::parse($t['created_at'])->timezone('Europe/London')->format('d M Y H:i') }}</p></div></div>
<div class="card"><h2>Your request</h2><div style="white-space:pre-wrap">{{ $t['description'] ?? '' }}</div></div>
<div class="card"><h2>Updates</h2>
@forelse(($t['updates'] ?? []) as $m)<div style="border-bottom:1px solid #e5e7eb;padding:10px 0"><div class="tiny"><b>{{ $m['author'] }}</b> · {{ \Illuminate\Support\Carbon::parse($m['created_at'])->timezone('Europe/London')->format('d M H:i') }}</div><div style="white-space:pre-wrap">{{ $m['body'] }}</div></div>
@empty<p class="sub">No updates yet. Soft Access will reply here.</p>@endforelse
@unless($ticket['stale'])
@error('crm')<div class="notice" style="background:#fef2f2;border-color:#fecaca;color:#991b1b">{{ $message }}</div>@enderror
<form method="post" action="{{ route('ra.business.reply', $t['id']) }}" style="margin-top:12px">@csrf
<div class="field"><label for="bs-reply">Reply</label><textarea id="bs-reply" name="body" rows="3" required>{{ old('body') }}</textarea></div>
<button class="btn primary">Send reply</button></form>
@endunless
</div>
@endif
@endif
@endsection
