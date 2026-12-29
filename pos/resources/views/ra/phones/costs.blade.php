@extends('ra.layout')
@section('title', 'Extra costs')
@section('topbar', 'Extra costs')
@section('content')
<div class="pagehead"><div><h1>Extra costs</h1><p class="sub">Screens, batteries, postage. Each cost is counted in that phone's profit.</p></div>@if($only)<div class="actions"><a class="btn" href="{{ route('ra.phones.costs') }}">Add costs</a></div>@endif</div>
@include('ra.phones._nav')
@if(!$only)<form class="ph-hide" method="post" action="{{ route('ra.phones.costs.save') }}">@csrf<div class="ph-half" style="margin-bottom:16px"><section class="card"><h2>Extra cost</h2><div class="pw"><div class="field" style="--w:15"><label for="c-w">What for</label><input id="c-w" name="what" maxlength="120" placeholder="Screen" value="{{ old('what') }}"></div><div class="field" style="--w:9"><label for="c-c">Cost for each phone</label><input id="c-c" name="cost" inputmode="decimal" placeholder="£" value="{{ old('cost') }}"></div></div></section>
<section class="card"><h2>Extra info</h2><div class="field"><label for="c-n">Extra info on the phone</label><input id="c-n" name="info" maxlength="300" placeholder="Leave empty to keep it" value="{{ old('info') }}"></div></section></div>
<div class="card"><div class="pw"><div class="field" style="--w:10"><label for="c-i">IMEI, up to {{ config('ra_phone_trade.max_costs') }} phones</label><textarea id="c-i" name="imeis" rows="4" required maxlength="20000" spellcheck="false">{{ old('imeis', $imeis) }}</textarea></div></div><div id="c-list"></div>
<button class="btn" style="margin-top:14px">Save</button></div></form>@include('ra.phones._scan', ['box' => 'c-i', 'under' => 'c-list'])@endif
@include('ra.phones._list')
@endsection
