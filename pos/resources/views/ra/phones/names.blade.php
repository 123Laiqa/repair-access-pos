@extends('ra.layout')
@section('title', $word.'s')
@section('topbar', $word.'s')
@section('content')
<div class="pagehead"><div><h1>{{ $word }}s</h1><p class="sub">{{ $of === 'place' ? 'Where a phone can be. Add your own, then scan phones there on Move phones.' : 'These come from the phones you add, and the ones you add here. Tap one to see its phones.' }}</p></div></div>
@include('ra.phones._nav')
@if($mine ?? false)<form class="card ph-hide" method="post" action="{{ route('ra.phones.names.save') }}">@csrf<input type="hidden" name="of" value="{{ $of }}"><div class="ph-row">
@if($of === 'model')<div class="field"><label for="nm-m">Make</label><input id="nm-m" name="make" maxlength="60" required value="{{ old('make') }}"></div>@endif
<div class="field"><label for="nm-n">New {{ mb_strtolower($word) }}</label><input id="nm-n" name="name" maxlength="60" required autocomplete="off" value="{{ old('name') }}"></div>
@if($of === 'place')<div class="field"><label for="nm-s">Phones there</label><select id="nm-s" name="sells"><option value="1">Can be sold</option><option value="0" @selected(old('sells') === '0')>Can't be sold</option></select></div>@endif
<button class="btn">Add</button></div></form>@endif
@include('ra.phones._list')
@endsection
