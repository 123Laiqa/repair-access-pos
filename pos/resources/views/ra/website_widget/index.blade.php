@extends('ra.layout')
@section('title','Website booking widget')
@section('topbar','Website booking widget')
@section('content')
<div class="page-head"><div><div class="eyebrow">WEBSITE</div><h1>Booking and tracking widget</h1>
<p class="muted">Put a repair booking form and a repair tracker on any website, including WordPress, Wix or Squarespace. Bookings arrive in Online repair requests. {{ $bookings }} booking{{ $bookings === 1 ? '' : 's' }} came through a widget in the last 30 days.</p></div></div>
@if(session('status'))<div class="alert success">{{ session('status') }}</div>@endif
@if($errors->any())<div class="alert error">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
@foreach($widgets as $w)
<div class="card"><h2>{{ $w->name }} @if(!$w->active)<span class="muted">(paused)</span>@endif</h2>
<p class="muted">Shows on: {{ implode(', ', $w->origins) }}</p>
<label for="code-{{ $w->id }}">Paste this where the widget should appear</label>
<textarea id="code-{{ $w->id }}" readonly rows="2" style="width:100%;font-family:monospace">&lt;div data-repair-access-widget&gt;&lt;/div&gt;&lt;script src="{{ route('ra.widget.script', $w->public_key) }}" async&gt;&lt;/script&gt;</textarea>
<details><summary>Change settings</summary>
<form method="POST" action="{{ route('ra.website-widget.update', $w->id) }}">@csrf @include('ra.website_widget._fields', ['w' => $w])<button class="btn primary" type="submit">Save</button></form></details>
<form method="POST" action="{{ route('ra.website-widget.toggle', $w->id) }}" style="margin-top:8px">@csrf<input type="hidden" name="active" value="{{ $w->active ? 0 : 1 }}">
<button class="btn soft" type="submit">{{ $w->active ? 'Pause widget' : 'Switch widget on' }}</button></form>
<p class="muted"><a href="{{ route('ra.widget.page', $w->public_key) }}" target="_blank" rel="noopener">Preview</a></p></div>
@endforeach
<div class="card"><h2>{{ $widgets->isEmpty() ? 'Make your widget' : 'Add another widget' }}</h2>
<form method="POST" action="{{ route('ra.website-widget.save') }}">@csrf @include('ra.website_widget._fields', ['w' => null])<button class="btn primary" type="submit">Make widget</button></form></div>
@endsection
