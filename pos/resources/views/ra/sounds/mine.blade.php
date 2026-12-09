@extends('ra.layout')
@section('title','Sound settings')
@section('topbar','Sound settings')
@section('content')
<div class="pagehead"><div><div class="eyebrow">Your account</div><h1>Sound settings</h1><p class="sub">Choose which alerts make a sound for you. These settings follow you to every device you sign in on. On-screen alerts and counts work the same whatever you choose here.</p></div>
@if($isOwner)<div class="actions"><a class="btn soft" href="{{ route('ra.sounds.shop') }}">Shop and branch defaults</a></div>@endif</div>
<div class="card" style="margin-bottom:18px">
<h2>This browser</h2>
<p class="tiny" data-ra-sound-status role="status" aria-live="polite"></p>
<p><button type="button" class="btn" data-ra-sound-enable aria-pressed="false">Enable sound</button>
<button type="button" class="btn light" data-ra-sound-test="order">Test sound</button></p>
<p class="tiny">Browsers only play sound after you have clicked or pressed a key on the page, so the first alert after opening a page can be silent.</p>
</div>
<form class="card" id="snd-mine" method="POST" action="{{ route('ra.sounds.mine.save') }}">@csrf
<h2>Your alerts</h2>
<input type="hidden" name="muted" value="0">
<label class="check-row"><input type="checkbox" id="snd-muted" name="muted" value="1" @checked($prefs['muted'])> Mute all sounds for me</label>
<fieldset style="border:0;padding:0;margin:14px 0"><legend class="tiny">Volume</legend>
<div class="quick">@foreach(\App\Support\RaSoundAlerts::VOLUMES as $v)<label class="check-row"><input type="radio" name="volume" value="{{ $v }}" @checked($prefs['volume'] === $v)> {{ ucfirst($v) }}</label>@endforeach</div></fieldset>
@if(!$kinds)<p class="tiny">You don't have any alerts that can make a sound.</p>@endif
<table class="table"><thead><tr><th scope="col">Alert</th><th scope="col">Sound for me</th><th scope="col"><span class="sr-only">Test</span></th></tr></thead><tbody>
@foreach($kinds as $k)@php $ev = \App\Support\RaSoundAlerts::EVENTS[$k]; $mine = $prefs['events'][$k] ?? null; @endphp
<tr><td><b>{{ $ev['name'] }}</b><br><span class="tiny">{{ $ev['hint'] }}</span></td>
<td><label class="sr-only" for="snd-{{ $k }}">Sound for {{ $ev['name'] }}</label><select id="snd-{{ $k }}" name="events[{{ $k }}]">
<option value="default" @selected($mine === null)>Shop default ({{ $shopSays[$k] ? 'on' : 'off' }})</option>
<option value="on" @selected($mine === true)>On</option><option value="off" @selected($mine === false)>Off</option></select></td>
<td><button type="button" class="btn light small" data-ra-sound-test="{{ $ev['tone'] }}">Play</button></td></tr>
@endforeach
</tbody></table>
<button class="btn" type="submit">Save my sound settings</button>
</form>
@endsection
