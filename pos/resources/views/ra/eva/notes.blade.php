@extends('ra.layout')
@section('title','What Eva remembers')
@section('topbar','What Eva remembers')
@section('content')
<style>
.en{max-width:760px;display:grid;grid-template-columns:minmax(0,1fr);gap:16px}.en>*{margin:0}.en ul{list-style:none;margin:0;padding:0;display:grid;gap:10px}.en li{display:flex;gap:10px;align-items:center;border:1px solid #dbe4ee;border-radius:12px;padding:10px 14px}.en li span{flex:1;min-width:0;overflow-wrap:anywhere}.en .btn{min-height:44px;flex:none}.en form.new{display:grid;gap:12px}.en label{display:grid;gap:6px;font-weight:700}.en textarea{width:100%;min-height:84px}
</style>
<div class="en">
<div><h1>What Eva remembers</h1><p class="sub">How your shop likes things done. Only your shop's calls use this.</p></div>
<section class="card">@if($notes->isEmpty())<p class="sub" style="margin:0">Nothing yet. Tell Eva "remember that we close at two on Fridays", or add it below.</p>@else<ul>@foreach($notes as $n)<li><span>{{ $n->text }}</span>
<form method="POST" action="{{ route('ra.eva.notes.change') }}">@csrf<input type="hidden" name="id" value="{{ $n->id }}"><button class="btn light" name="do" value="forget" aria-label="Delete: {{ $n->text }}">Delete</button></form></li>@endforeach</ul>@endif</section>
<section class="card"><form method="POST" action="{{ route('ra.eva.notes.change') }}" class="new">@csrf<input type="hidden" name="do" value="add">
<label>Something to remember <textarea name="text" required maxlength="{{ config('ra_eva_shop_notes.letters') }}" placeholder="We call it a display, not a screen">{{ old('text') }}</textarea></label>
<p class="tiny" style="margin:0">Eva's voice runs on Google, so these words go to Google during calls. Leave out names, phone numbers, passwords and prices.</p>
<div><button class="btn">Save</button></div></form></section>
<p class="tiny">@if($folder->saved_at)A copy is in your own website hosting, in a private folder. Last saved {{ \Carbon\Carbon::parse($folder->saved_at, 'UTC')->tz('Europe/London')->format('j F, g:i A') }}.@elseif($folder->problem === 'not_connected')Kept in the POS. A copy goes to your own website hosting once it is connected.@else Kept in the POS. A copy in your own website hosting follows within a few minutes.@endif</p>
@if($chats)<p class="tiny">Your shop's chats with Eva, spoken and typed, are kept there too, in the folder called chats. @if($chats->saved_at)Last saved {{ \Carbon\Carbon::parse($chats->saved_at, 'UTC')->tz('Europe/London')->format('j F, g:i A') }}.@elseif($chats->problem === 'not_connected')They go there once your website hosting is connected.@else The first ones follow after your next chat.@endif</p>@endif
</div>
@endsection
