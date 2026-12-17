@extends('ra.layout')
@section('title', 'Notification settings')
@section('topbar', 'Notification settings')
@section('content')
<div class="pagehead"><div><div class="eyebrow">Your account</div><h1>Notification settings</h1><p class="sub">Choose what shows in your bell. These settings are yours only and don't change anyone else's.</p></div></div>
<section class="card"><h2>Show in the bell</h2>
<form method="POST" action="{{ route('ra.notifications.settings.save') }}">@csrf
@foreach($kinds as $kind => $def)
<p><input type="hidden" name="in_bell[{{ $kind }}]" value="0"><label><input type="checkbox" name="in_bell[{{ $kind }}]" value="1" @checked($prefs[$kind])> <b>{{ $def['name'] }}</b></label><br><span class="tiny">{{ $def['hint'] }}</span></p>
@endforeach
<p class="tiny">Your welcome message always shows once. The bell never plays a sound by itself.</p>
<button class="btn">Save settings</button></form></section>
<section class="card"><h2>Sounds</h2>
@if($sounds)<p>Sounds are off unless you or your shop owner turn them on for a kind of alert.</p><a class="btn soft" href="{{ route('ra.sounds.mine') }}">Choose which alerts make a sound</a>
@else<p>Sound alerts aren't switched on for your shop, so nothing makes a sound.</p>@endif
</section>
@endsection
