@extends('ra.layout')
@section('title','Shop sound defaults')
@section('topbar','Shop sound defaults')
@section('content')
@php $events = \App\Support\RaSoundAlerts::EVENTS; @endphp
<div class="pagehead"><div><div class="eyebrow">Settings</div><h1>Shop sound defaults</h1><p class="sub">Choose which alerts make a sound in your shop, and change it for a branch where needed. Each person can still mute or change their own sounds. On-screen alerts are not affected.</p></div>
<div class="actions"><a class="btn soft" href="{{ route('ra.sounds.mine') }}">My sound settings</a></div></div>
<form class="card" id="snd-shop" method="POST" action="{{ route('ra.sounds.shop.save') }}">@csrf
<table class="table"><thead><tr><th scope="col">Alert</th><th scope="col">Whole shop</th>@foreach($branches as $b)<th scope="col">{{ $b->name }}</th>@endforeach</tr></thead><tbody>
@foreach($events as $k => $ev)@php $shopOn = $defaults[0][$k] ?? $ev['default']; @endphp
<tr><td><b>{{ $ev['name'] }}</b><br><span class="tiny">{{ $ev['hint'] }}</span></td>
<td><input type="hidden" name="shop[{{ $k }}]" value="0"><label class="check-row"><input type="checkbox" name="shop[{{ $k }}]" value="1" @checked($shopOn)> Sound on</label></td>
@foreach($branches as $b)@php $v = array_key_exists($k, $defaults[$b->id] ?? []) ? ($defaults[$b->id][$k] ? 'on' : 'off') : 'shop'; @endphp
<td><label class="sr-only" for="snd-{{ $b->id }}-{{ $k }}">{{ $ev['name'] }} at {{ $b->name }}</label><select id="snd-{{ $b->id }}-{{ $k }}" name="branch[{{ $b->id }}][{{ $k }}]">
<option value="shop" @selected($v === 'shop')>Same as shop</option><option value="on" @selected($v === 'on')>On</option><option value="off" @selected($v === 'off')>Off</option></select></td>
@endforeach</tr>
@endforeach
</tbody></table>
<p class="tiny">New website orders, repair bookings, stock requests for your branches and complaint updates make a sound unless you change it. Repair status changes and trade job notifications are silent until you turn them on.</p>
<button class="btn" type="submit">Save shop defaults</button>
</form>
@endsection
