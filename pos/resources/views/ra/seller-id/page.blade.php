@extends('ra.layout')
@section('title', 'Seller ID and photo')
@section('topbar', 'Seller ID and photo')
@section('content')
@include('ra.seller-id._style')
@php
    $when = fn ($t) => \Illuminate\Support\Carbon::parse($t, 'UTC')->timezone('Europe/London')->format('j M Y, H:i');
    $kinds = $b->to === 'ra.seller-phones' ? ['id' => 'Front of the ID', 'back' => 'Back of the ID', 'person' => 'Photo of the seller'] : ['id' => 'ID', 'person' => 'Photo of the seller'];
    $has = $row && $row->notice_at; $any = $has && ($row->id_at || $row->back_at || $row->person_at || $row->notice_how === 'signed');
@endphp
<div class="sid">
<h1>Seller ID and photo</h1>
<p class="sid-sub">{{ $b->product }}{{ $b->seller ? ', sold by '.$b->seller : '' }}. Every picture is optional.</p>
@if($row?->deleted_at)<p class="sid-sub">The pictures kept here were deleted on {{ $when($row->deleted_at) }}. {{ $row->deleted_why }}.</p>@endif
@include('ra.seller-id._box')
@if($any)
<div class="sid-card sid-see"><h2>Kept with this purchase</h2>
<p class="sid-sub">The seller {{ $row->notice_how === 'signed' ? 'signed' : 'was told' }} on {{ $when($row->notice_at) }}. Everything here is deleted by itself on {{ \Illuminate\Support\Carbon::parse($row->keep_until)->format('j F Y') }}.</p>
<div class="sid-row">@foreach(['id' => 'See the ID', 'back' => 'See the back', 'person' => 'See the photo', 'signature' => 'See the signature'] as $k => $n) @if($row->{$k.'_file'}) <button type="button" data-see="{{ route($b->to.'.open', [$b->id, $k]) }}" data-alt="{{ $n }}">{{ $n }}</button> @endif @endforeach</div>
<div id="sid-shown"></div>
@if($openings->isNotEmpty())<p class="sid-sub" style="margin-top:14px">Opened by: {{ $openings->map(fn ($o) => ($o->name ?: 'Someone').' ('.$when($o->created_at).')')->implode(', ') }}</p>@endif
<form method="POST" action="{{ route($b->to.'.delete', $b->id) }}" onsubmit="return confirm('Delete the ID, the photo and the signature now? This cannot be undone.')">@csrf @method('DELETE')<button class="sid-link" style="color:#a32020">Delete them now</button></form></div>
@endif
<div class="sid-row end"><a class="sid-b" href="{{ $b->done }}">Done</a><span class="sid-sub">Kept for {{ \App\Services\RaSellerIds::period($months) }}, then deleted. @if($owner) <a href="{{ route('ra.seller-id.settings') }}">Change</a>@endif</span></div>
</div>
@includeWhen($b->to === 'ra.seller-phones' && session('print_units'), 'ra.phones._print')
<script>
(() => {
  const $ = i => document.getElementById(i), S = RaSellerBox;
  document.querySelectorAll('[data-see]').forEach(b => { b.onclick = async () => { b.disabled = true; try { const r = await fetch(b.dataset.see, {credentials: 'same-origin'}); if (!r.ok) throw 0; const i = new Image(), u = URL.createObjectURL(await r.blob()); i.onload = () => URL.revokeObjectURL(u); i.alt = b.dataset.alt.replace('See the ', 'The seller\'s '); i.src = u; $('sid-shown').replaceChildren(i); } catch (e) { S.says('It could not be opened. Try again.', true); } b.disabled = false; }; });
})();
</script>
@endsection
