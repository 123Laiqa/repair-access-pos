@extends('ra.layout')
@section('title','Preview: '.$t['name'])
@section('topbar','Email Management')
@section('content')
<div class="pagehead"><div><div class="eyebrow">Template preview</div><h1>{{ $t['name'] }}</h1><p class="sub">Shown with sample details. Real emails use the customer's and your shop's details.</p></div>
<div class="actions"><a class="btn light" href="{{ route('ra.email.templates') }}">All templates</a>
@if($t['source']==='shop')<a class="btn light" href="{{ route('ra.email.templates.edit', $t['id']) }}">Edit</a>@endif</div></div>
@include('ra.business_email._hub', ['hub' => 'templates'])
<div class="card"><p><b>Subject:</b> {{ $out['subject'] ?: '(you write the subject)' }}</p>
@if(!empty($designsOn))
<p class="tiny">Shown in the {{ $designs[$design] ?? 'Classic' }} design.
@if($design !== $savedDesign)
You're only looking: your emails use {{ $designs[$savedDesign] ?? 'Classic' }}.
@endif
<a href="{{ route('ra.email.templates.frame', ['ref'=>$t['ref'], 'design'=>$design]) }}" target="_blank" rel="noopener">Open full page</a></p>
<iframe title="Email preview" sandbox src="{{ route('ra.email.templates.frame',['ref'=>$t['ref'], 'design'=>$design]) }}" style="width:100%;max-width:640px;height:1100px;border:1px solid #e5e7eb;border-radius:8px;background:#fff"></iframe>
@else
<iframe title="Email preview" sandbox src="{{ route('ra.email.templates.frame',['ref'=>$t['ref']]) }}" style="width:100%;max-width:640px;height:520px;border:1px solid #e5e7eb;border-radius:8px;background:#fff"></iframe>
@endif
<details><summary>Plain-text version</summary><pre style="white-space:pre-wrap">{{ $out['text'] }}</pre></details></div>
<div class="card"><h2>Use this version as a default</h2><p class="sub">You have previewed this version, so you can choose where it is used. If it changes, preview it again first.</p>
<form method="post" action="{{ route('ra.email.templates.default') }}" style="display:flex;gap:8px;align-items:end;flex-wrap:wrap">@csrf
<input type="hidden" name="ref" value="{{ $t['ref'] }}"><input type="hidden" name="preview_token" value="{{ $token }}">
<div style="flex:1;min-width:220px"><label for="target">Use for</label><select id="target" name="target">
@foreach($events as $k => $label)<option value="event:{{ $k }}">{{ $label }}</option>@endforeach
@foreach($boxes as $b)<option value="mailbox:{{ $b->id }}">New emails from {{ $b->email }}</option>@endforeach</select></div>
<button class="btn" type="submit">Set as default</button></form></div>
@endsection
