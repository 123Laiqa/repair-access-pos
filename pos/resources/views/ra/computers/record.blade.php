@extends('ra.layout')
@section('title', 'What happened on this computer')
@section('topbar', 'This computer')
@section('content')
@php($C = \Illuminate\Support\Carbon::class)
<style>.tr-f{display:flex;flex-wrap:wrap;gap:12px;align-items:flex-end}.tr-f .field{margin:0}.tr-l{list-style:none;margin:0;padding:0}.tr-l li{display:grid;grid-template-columns:64px minmax(0,1fr);gap:12px;border-top:1px solid #dce8f4;padding:12px 0}.tr-l time{color:#5a6f88}.tr-l small{display:block;color:#5a6f88;overflow-wrap:anywhere}.tr-d{margin:18px 0 6px;font-size:15px}</style>
<div class="pagehead"><div><h1>The record</h1><p class="sub">{{ $d->name }}, {{ $d->branch }}. Kept for {{ config('ra_computer.keep_days') }} days. No pictures, and nothing you typed.</p></div><div class="actions"><a class="btn light" href="{{ route('ra.computer', $d->id) }}">This computer</a></div></div>
<section class="card"><form class="tr-f" method="get"><div class="field"><label for="tr-day">Day</label><input id="tr-day" type="date" name="day" value="{{ $day }}"></div>
<div class="field"><label for="tr-part">Show</label><select id="tr-part" name="part"><option value="">Everything</option>@foreach(\App\Services\Computers\Computers::PARTS as $k => $n)<option value="{{ $k }}" @selected($part === $k)>{{ $n }}</option>@endforeach</select></div>
<button class="btn soft" type="submit">Show</button><button class="btn light" type="submit" name="save" value="1">Save as a file</button></form>
@php($last = null)
@forelse($lines as $l)@php($at = $C::parse($l->happened_at)->tz('Europe/London'))
@if($last !== $at->toDateString())@if($last)</ul>@endif<h2 class="tr-d">{{ $at->isToday() ? 'Today' : $at->format('l j F Y') }}</h2><ul class="tr-l">@php($last = $at->toDateString()) @endif
<li><time datetime="{{ $at->toIso8601String() }}">{{ $at->format('H:i') }}</time><div>{{ $l->words }}@if($l->site)<small>{{ $l->site }}</small>@endif @if($l->who)<small>{{ $l->who }}</small>@endif</div></li>
@empty<p class="empty">Nothing here.</p>@endforelse
@if($last)</ul>@endif
{{ $lines->links() }}</section>
@endsection
