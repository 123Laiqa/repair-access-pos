@extends('ra.layout')
@php $pageName = \App\Services\Phones\OldWords::for(auth()->user()) ? ($only ? 'Items with extra costs' : 'Add costs or notes in bulk') : 'Extra costs'; @endphp
@section('title', $pageName)
@section('topbar', $pageName)
@section('content')
@php $S = \App\Services\Phones\OldStockPages::class; $me = auth()->user(); $old = $S::on($me); $say = fn (string $w) => $S::say($me, $w, 'costs'); @endphp
<div class="pagehead"><div><h1>{{ $pageName }}</h1><p class="sub">Screens, batteries, postage. Each cost is counted in that phone's profit.</p></div>@if($only)<div class="actions"><a class="btn" href="{{ route('ra.phones.costs') }}">Add costs</a></div>@endif</div>
@include('ra.phones._nav')
@if(!$only)<form class="ph-hide" method="post" action="{{ route('ra.phones.costs.save') }}">@csrf<div class="ph-half" style="margin-bottom:16px"><section class="card">@if($old)<h2>Extra cost <small class="tiny" style="font-weight:400">{{ $S::MORE['cost'] }}</small></h2>@else<h2>Extra cost</h2>@endif<div class="pw"><div class="field" style="--w:15"><label for="c-w">{{ $say('What for') }}</label><input id="c-w" name="what" maxlength="120" placeholder="{{ $say('Screen') }}" value="{{ old('what') }}"></div><div class="field" style="--w:9"><label for="c-c">{{ $say('Cost for each phone') }}</label><input id="c-c" name="cost" inputmode="decimal" placeholder="{{ $say('£') }}" value="{{ old('cost') }}"></div></div>@if($old)<p class="tiny" style="margin:10px 0 0">{{ $S::MORE['both'] }}</p>@endif</section>
<section class="card">@if($old)<h2>Extra info <small class="tiny" style="font-weight:400">{{ $S::MORE['label'] }}</small></h2>@else<h2>Extra info</h2>@endif<div class="field"><label for="c-n">{{ $say('Extra info on the phone') }}</label><input id="c-n" name="info" maxlength="300" placeholder="{{ $say('Leave empty to keep it') }}" value="{{ old('info') }}"></div>@if($old)<p class="tiny" style="margin:10px 0 0">{{ $S::MORE['replaces'] }} {{ $S::MORE['keep'] }}</p>@endif</section></div>
<div class="card"><div class="pw"><div class="field" style="--w:10"><label for="c-i">{{ $old ? $say('IMEI') : 'IMEI, up to '.config('ra_phone_trade.max_costs').' phones' }}</label><textarea id="c-i" name="imeis" rows="4" required maxlength="20000" spellcheck="false">{{ old('imeis', $imeis) }}</textarea></div></div>@if($old)<p class="tiny" id="c-sum" role="status" style="margin:10px 0 0"></p>@endif<div id="c-list"></div>
<button class="btn" style="margin-top:14px">Save</button></div></form>@include('ra.phones._scan', ['box' => 'c-i', 'under' => 'c-list'])
@if($old){{-- The old POS's line over its list: how many rows of how many, what the costs add up to, how many phones get the extra info. --}}
@php $w = ['rows' => $S::MORE['rows'], 'total' => $S::MORE['total'], 'devices' => $S::MORE['devices'], 'max' => (int) config('ra_phone_trade.max_costs')]; @endphp
<script>(function(){var w=@json($w),t=document.getElementById('c-i'),c=document.getElementById('c-c'),n=document.getElementById('c-n'),out=document.getElementById('c-sum');
function draw(){var rows=t.value.split(/\s+/).filter(Boolean).length,each=parseFloat(c.value.replace(/[£,\s]/g,''));if(!(each>0))each=0;out.textContent=w.rows+' '+rows+' / '+w.max+' | '+w.total+' £'+(rows*each).toFixed(2)+' | '+w.devices+' '+(n.value.trim()?rows:0)}
[t,c,n].forEach(function(x){x.addEventListener('input',draw)});draw()})()</script>@endif @endif
@include('ra.phones._list')
@endsection
