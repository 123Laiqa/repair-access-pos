@extends('ra.layout')
@php $S = \App\Services\Phones\OldStockPages::class; $me = auth()->user(); $old = $S::on($me); $say = fn (string $w) => $S::say($me, $w, $of); $raTitle = \App\Services\Phones\OldWords::title($me, $of.'s', $say($word.'s'));
// The old POS has its own words for making and changing a place.
$there = $old && $of === 'place'; @endphp
@section('title', $raTitle)
@section('topbar', $raTitle)
@section('content')
<div class="pagehead"><div><h1>{{ $raTitle }}</h1><p class="sub">{{ $of === 'place' ? 'Where a phone can be. Add your own, then scan phones there on Move phones.' : 'These come from the phones you add, and the ones you add here. Tap one to see its phones.' }}</p></div></div>
@include('ra.phones._nav')
@if($mine ?? false)<form class="card ph-hide" method="post" action="{{ route('ra.phones.names.save') }}">@csrf<input type="hidden" name="of" value="{{ $of }}">@if($there)<h2>{{ $S::MORE['create'] }}</h2>@endif<div class="ph-row">
@if($of === 'model')<div class="field"><label for="nm-m">Make</label><input id="nm-m" name="make" maxlength="60" required value="{{ old('make') }}"></div>@endif
<div class="field"><label for="nm-n">{{ $say('New '.mb_strtolower($word)) }}</label><input id="nm-n" @if($there && request('create') === '1') autofocus @endif name="name" maxlength="60" required autocomplete="off" value="{{ old('name') }}"></div>
@if($of === 'place')<div class="field"><label for="nm-s">{{ $say('Phones there') }}</label><select id="nm-s" name="sells"><option value="1">{{ $say('Can be sold') }}</option><option value="0" @selected(old('sells') === '0')>Can't be sold</option></select></div>@endif
<button class="btn">{{ $say('Add') }}</button></div></form>@endif
@include('ra.phones._list')
@if($mine ?? false)<dialog id="nm-d" aria-labelledby="nm-h" style="border:0;border-radius:16px;padding:22px;width:min(440px,94vw);color:var(--ink)"><h2 id="nm-h" style="margin-top:0">{{ $there ? $S::MORE['update'] : 'Rename' }}</h2><form method="post" action="{{ route('ra.phones.names.save') }}">@csrf<input type="hidden" name="of" value="{{ $of }}"><input type="hidden" name="do" value="rename"><input type="hidden" name="name"><input type="hidden" name="make">
<div class="field"><label for="nm-t">{{ $say('New name') }}</label><input id="nm-t" name="to" maxlength="{{ $of === 'place' ? 60 : 80 }}" required autocomplete="off"></div>
<p class="tiny">{{ $of === 'place' ? 'Phones there now show the new name.' : 'Phones you have now show the new name everywhere. Sales, invoices and histories keep the old words.' }}</p>
<div class="ph-row" style="justify-content:flex-end;margin-top:14px"><button class="btn soft" type="button" id="nm-x">Back</button><button class="btn">{{ $say('Rename') }}</button></div></form></dialog>
<script>(function(){var d=document.getElementById('nm-d'),f=d.querySelector('form');document.addEventListener('click',function(e){var b=e.target.closest('[data-rename]');if(!b)return;f.elements.name.value=b.dataset.rename;f.elements.make.value=b.dataset.make||'';f.elements.to.value=b.dataset.rename;if(!@json($there))document.getElementById('nm-h').textContent='Rename '+b.dataset.rename;d.showModal();f.elements.to.select()});document.getElementById('nm-x').onclick=function(){d.close()}})()</script>@endif
@endsection
