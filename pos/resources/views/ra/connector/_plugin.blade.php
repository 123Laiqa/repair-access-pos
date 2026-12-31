{{-- Plugins page: one card for each assistant this shop may connect. --}}
@php($raApps = \App\Services\Connector\Connector::offers(auth()->user()))
@if($raApps)
<section class="pl-group" data-pl-group><h2>AI assistants</h2><div class="pl-grid">
@foreach($raApps as $k)
@php($n = \App\Services\Connector\Connector::name($k)) @php($on = (bool) \App\Services\Connector\Connector::settings((int) auth()->user()->ra_shop_id, $k)->enabled) @php($mine = \App\Services\Connector\Links::of(auth()->user(), auth()->user()->ra_role === 'owner')->where('assistant', $k))
<article class="pl-card" id="pl-connector-{{ $k }}" data-pl="assistant" data-tabs="apps {{ $on ? 'on' : 'off' }}" data-status="{{ $on ? 'on' : 'off' }}" data-name="connect {{ mb_strtolower($n) }}" data-text="connect app ai assistant chat {{ mb_strtolower($n) }}">
<div class="pl-head"><span class="pl-icon" aria-hidden="true">{{ mb_substr($n, 0, 1) }}</span><h3>Connect {{ $n }}</h3><a class="btn small" href="{{ route('ra.connector') }}">{{ $mine->isNotEmpty() ? 'Open' : 'Connect' }}<span class="sr-only"> {{ $n }}</span></a></div>
<p>Run your POS from {{ $n }} by typing or talking. Each person uses their own login.</p>
<p class="pl-note">{{ $mine->isNotEmpty() ? $mine->count().' connected. Last used '.($mine->first()->last_used_at ? \Illuminate\Support\Carbon::parse($mine->first()->last_used_at)->diffForHumans() : 'never').'.' : ($on ? 'On. Nobody is connected yet.' : 'Off for your shop.') }}</p>
</article>
@endforeach
</div></section>
@endif
