{{-- What to do with the ticked phones, for the list of single phones only. With the old POS's words ($old) it stands above the list, where that one has its label buttons: the main button first, then the label size, then what only we have. --}}
@if($old)
@php $size = \App\Services\Phones\PhoneRules::shop((int) auth()->user()->ra_shop_id)['label_size']; @endphp
<div class="card ph-hide" id="ph-chosen">
<form method="post" action="{{ route('ra.phones.labels') }}" target="_blank" class="ph-row ph-hide" id="ph-labels">@csrf
<input type="hidden" name="units" value="">
<button class="btn" type="submit">{{ $S::say($me, 'Print labels', 'stock') }}</button>
<div class="field"><label for="phl-size">{{ $S::say($me, 'Label size', 'stock') }}</label><select id="phl-size" name="layout">@foreach($layouts as $k => $l)<option value="{{ $k }}" @selected((string) $k === $size)>{{ $l['name'] }}</option>@endforeach</select></div>
<div class="field" style="width:90px"><label for="phl-n">Copies</label><input id="phl-n" name="copies" type="number" min="1" max="20" value="1" required></div>
<div class="field" style="width:130px"><label for="phl-skip">Skip used labels</label><input id="phl-skip" name="skip" type="number" min="0" max="64" value="0"></div>
<label class="ph-check"><input type="checkbox" name="price" value="1" checked> Show the price</label>
<label class="ph-check"><input type="checkbox" name="info" value="1"> Show extra info</label>
<button class="btn soft" type="submit" name="as" value="csv">Label file (CSV)</button></form>
<p class="tiny" role="status" style="margin:10px 0 0"><span id="ph-c">0</span> chosen</p>
@if(!$all)<div id="ph-more" hidden><div class="ph-row" style="margin-top:12px"><a class="btn soft" id="ph-cost" href="{{ route('ra.phones.costs') }}">Add an extra cost or info</a> <a class="btn soft" id="ph-move" href="{{ route('ra.phones.move') }}">Move or hold</a> <a class="btn soft" id="ph-back" href="{{ route('ra.phones.return', 'supplier') }}">Return to supplier</a> <button class="btn soft" type="button" id="ph-sell">Sell these</button></div></div>@endif</div>
@else
<div class="card ph-hide" id="ph-chosen" hidden><h2><span id="ph-c">0</span> chosen</h2>
@include('ra.phones._labels', ['units' => ''])
<div class="ph-row" style="margin-top:12px">@if(!$all)<a class="btn soft" id="ph-cost" href="{{ route('ra.phones.costs') }}">Add an extra cost or info</a> <a class="btn soft" id="ph-move" href="{{ route('ra.phones.move') }}">Move or hold</a> <a class="btn soft" id="ph-back" href="{{ route('ra.phones.return', 'supplier') }}">Return to supplier</a> <button class="btn soft" type="button" id="ph-sell">Sell these</button>@endif</div></div>
@endif
