@php $size = \App\Services\Phones\PhoneRules::shop((int) auth()->user()->ra_shop_id)['label_size']; @endphp
{{-- needs $layouts; $units = ids, or empty when the page fills them in --}}
<form method="post" action="{{ route('ra.phones.labels') }}" target="_blank" class="ph-row ph-hide" id="ph-labels">@csrf
<input type="hidden" name="units" value="{{ $units ?? '' }}">
<div class="field"><label for="phl-size">Label size</label><select id="phl-size" name="layout">@foreach($layouts as $k => $l)<option value="{{ $k }}" @selected((string) $k === $size)>{{ $l['name'] }}</option>@endforeach</select></div>
<div class="field" style="width:90px"><label for="phl-n">Copies</label><input id="phl-n" name="copies" type="number" min="1" max="20" value="1" required></div>
<div class="field" style="width:130px"><label for="phl-skip">Skip used labels</label><input id="phl-skip" name="skip" type="number" min="0" max="64" value="0"></div>
<label class="ph-check"><input type="checkbox" name="price" value="1" checked> Show the price</label>
<label class="ph-check"><input type="checkbox" name="info" value="1"> Show extra info</label>
<button class="btn" type="submit">Print labels</button> <button class="btn soft" type="submit" name="as" value="csv">Label file (CSV)</button></form>
