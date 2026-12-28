@extends('ra.layout')
@section('title', 'Move phones')
@section('topbar', 'Move phones')
@section('content')
@php $v = fn ($k, $else = '') => old($k, $else); @endphp
<div class="pagehead"><div><h1>Move phones</h1><p class="sub">Only phones in Stock can be sold.</p></div><div class="actions"><a class="btn soft" href="{{ route('ra.phones.moves') }}">Move log</a></div></div>
@include('ra.phones._nav')
<form method="post" action="{{ route('ra.phones.move.save') }}" onsubmit="this.querySelector('.mv-go').disabled=true">@csrf
<div class="card"><div class="ph-grid" style="margin-bottom:16px">
<div class="field"><label for="m-t">Move to</label><select id="m-t" name="to"><option value="">Leave them where they are</option>@foreach(\App\Services\Phones\PhoneMoves::PLACES as $k => $n)<option value="{{ $k }}" @selected($v('to', $to) === $k)>{{ $n }}</option>@endforeach</select></div>
<div class="field" id="m-w"><label for="m-s">Technician</label><select id="m-s" name="technician_id"><option value="">Nobody chosen</option>@foreach($staff as $s)<option value="{{ $s->id }}" @selected((int) $v('technician_id') === (int) $s->id)>{{ $s->name }}</option>@endforeach</select></div>
<div class="field"><label for="m-g">New grade</label><input id="m-g" name="grade" maxlength="80" list="l-g" autocomplete="off" value="{{ $v('grade') }}"></div>
<div class="field"><label for="m-o">New colour</label><input id="m-o" name="colour" maxlength="80" list="l-o" autocomplete="off" value="{{ $v('colour') }}"></div>
<div class="field"><label for="m-p">Extra cost each</label><input id="m-p" name="cost" inputmode="decimal" placeholder="£" value="{{ $v('cost') }}"></div>
<div class="field"><label for="m-h">What for</label><input id="m-h" name="what" maxlength="120" placeholder="Screen" value="{{ $v('what') }}"></div>
<div class="field"><label for="m-x">Extra info</label><input id="m-x" name="info" maxlength="300" value="{{ $v('info') }}"></div>
<div class="field"><label for="m-n">Note</label><input id="m-n" name="note" maxlength="250" value="{{ $v('note') }}"></div>
<div class="field"><label for="m-r">Test result</label><select id="m-r" name="result"><option value="">None</option>@foreach(['Passed', 'Failed'] as $x)<option @selected($v('result') === $x)>{{ $x }}</option>@endforeach</select></div>
</div>
<div class="field"><label for="m-i">IMEIs, up to {{ config('ra_phone_trade.max_costs') }}</label><textarea id="m-i" name="imeis" rows="9" maxlength="20000" spellcheck="false" required autofocus>{{ $v('imeis', $imeis) }}</textarea></div>
<datalist id="l-g">@foreach($grades as $x)<option value="{{ $x }}">@endforeach</datalist><datalist id="l-o">@foreach($colours as $x)<option value="{{ $x }}">@endforeach</datalist>
<button class="btn mv-go" style="margin-top:14px" type="submit">Save</button></div></form>
@include('ra.phones._scan', ['box' => 'm-i'])
<script>(function(){var t=document.getElementById('m-t'),w=document.getElementById('m-w');function s(){w.hidden=t.value!=='technician'}t.addEventListener('change',s);s()})()</script>
@endsection
