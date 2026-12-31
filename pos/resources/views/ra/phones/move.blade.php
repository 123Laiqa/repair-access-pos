@extends('ra.layout')
@php
// A shop that is matched to its old POS sees that page's words and order (OldRepairPages). Everybody else sees ours, as before.
$R = \App\Services\Phones\OldRepairPages::class; $old = $R::on(auth()->user()); $w = fn (string $ours, string $page = 'move') => $R::say(auth()->user(), $ours, $page);
@endphp
@section('title', $w('Move phones', 'move-title'))
@section('topbar', $w('Move phones', 'move-title'))
@section('content')
@php $v = fn ($k, $else = '') => old($k, $else); $h = fn (string $ours) => $R::say(auth()->user(), $ours, 'move-heads'); $m = fn (string $k) => $R::more(auth()->user(), 'move', $k); $tiny = 'margin:-6px 0 10px'; @endphp
<div class="pagehead"><div><h1>{{ $w('Move phones', 'move-title') }}</h1><p class="sub">Only phones in Stock can be sold.</p></div><div class="actions"><a class="btn soft" href="{{ route('ra.phones.moves') }}">Move log</a></div></div>
@include('ra.phones._nav')
<form method="post" action="{{ route('ra.phones.move.save') }}" onsubmit="this.querySelector('.mv-go').disabled=true">@csrf
<style>.mv-4{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:16px;margin-bottom:16px}.mv-4 .card{margin:0;padding:16px}.mv-4 h2{font-size:15px;margin:0 0 10px}.mv-4 .field+.field{margin-top:10px}@media(max-width:1000px){.mv-4{grid-template-columns:repeat(2,minmax(0,1fr))}}@media(max-width:560px){.mv-4{grid-template-columns:1fr}}</style>
<div class="mv-4"><section class="card"><h2>{{ $h('Where to') }}</h2>@if($old)<p class="tiny" style="{{ $tiny }}">{{ $m('to') }}</p>@endif<div class="field"><label for="m-t">{{ $w('Move to') }}</label><select id="m-t" name="to">@if(!$old)<option value="">Leave them where they are</option>@endif @foreach($R::choices(auth()->user(), 'places', \App\Services\Phones\PhoneMoves::PLACES + $own) as $k => $n)<option value="{{ $k }}" @selected($v('to', $to) === $k)>{{ $n }}</option>@endforeach @if($old){{-- Ours, so after the old places. It stays the one chosen when the page opens. --}}<option value="" @selected((string) $v('to', $to) === '')>Leave them where they are</option>@endif</select></div>
<div class="field" id="m-w"><label for="m-s">Technician</label><select id="m-s" name="technician_id"><option value="">Nobody chosen</option>@foreach($staff as $s)<option value="{{ $s->id }}" @selected((int) $v('technician_id') === (int) $s->id)>{{ $s->name }}</option>@endforeach</select></div></section>
<section class="card"><h2>{{ $h('Grade and colour') }}</h2>@if($old)<p class="tiny" style="{{ $tiny }}">{{ $m('changes') }}</p>@endif<div class="field"><label for="m-g">{{ $w('New grade') }}</label><input id="m-g" name="grade" maxlength="80" list="l-g" autocomplete="off" value="{{ $v('grade') }}"></div>
<div class="field"><label for="m-o">{{ $w('New colour') }}</label><input id="m-o" name="colour" maxlength="80" list="l-o" autocomplete="off" value="{{ $v('colour') }}"></div></section>
<section class="card"><h2>{{ $h('Extra cost') }}</h2>@if($old)<p class="tiny" style="{{ $tiny }}">{{ $m('cost') }}</p>@endif<div class="field"><label for="m-h">{{ $w('What for') }}</label><input id="m-h" name="what" maxlength="120" placeholder="Screen" value="{{ $v('what') }}"></div>
<div class="field"><label for="m-p">{{ $w('Extra cost each') }}</label><input id="m-p" name="cost" inputmode="decimal" placeholder="{{ $w('£') }}" value="{{ $v('cost') }}"></div>@if($old)<p class="tiny" style="margin:10px 0 0">{{ $m('both') }}</p>@endif</section>
<section class="card"><h2>{{ $h('Extra info') }}</h2><div class="field"><label for="m-x">{{ $w('Extra info') }}</label><input id="m-x" name="info" maxlength="300" value="{{ $v('info') }}"></div>@if($old)<p class="tiny" style="margin:10px 0 0">{{ $m('info') }}</p>@endif</section></div>
<div class="card"><h2>{{ $h('Scan phones') }}</h2><div class="pw"><div class="field" style="--w:9"><label for="m-i">@if($old){{ $w('IMEI') }} <span class="tiny" style="font-weight:400">up to {{ config('ra_phone_trade.max_costs') }} phones</span>@else{{ 'IMEI, up to '.config('ra_phone_trade.max_costs').' phones' }}@endif</label><textarea id="m-i" name="imeis" rows="9" maxlength="20000" spellcheck="false" required autofocus>{{ $v('imeis', $imeis) }}</textarea></div>
<div class="field" style="--w:5"><label for="m-r">{{ $w('Test result') }}</label><select id="m-r" name="result">@if(!$old)<option value="">None</option>@endif @foreach(\App\Services\Phones\PhoneMoves::RESULTS as $x)<option @selected($v('result') === $x)>{{ $x }}</option>@endforeach @if($old)<option value="" @selected((string) $v('result') === '')>None</option>@endif</select></div>
<div class="field at" style="--a:18;--w:7"><label for="m-n">{{ $w('Note for all of them') }}</label><input id="m-n" name="note" maxlength="250" value="{{ $v('note') }}"@if($old) placeholder="{{ $w('Note') }}"@endif></div></div><div id="m-list"></div>
<datalist id="l-g">@foreach($grades as $x)<option value="{{ $x }}">@endforeach</datalist><datalist id="l-o">@foreach($colours as $x)<option value="{{ $x }}">@endforeach</datalist>
<button class="btn mv-go" style="margin-top:14px" type="submit">{{ $w('Move phones') }}</button></div></form>
@include('ra.phones._scan', ['box' => 'm-i', 'under' => 'm-list', 'notes' => (array) old('notes', [])] + ($old ? ['add' => $w('Add')] : []))
<script>(function(){var t=document.getElementById('m-t'),w=document.getElementById('m-w');function s(){w.hidden=t.value!=='technician'}t.addEventListener('change',s);s()})()</script>
@endsection
