@extends('ra.layout')
@section('title', 'Places')
@section('topbar', 'Stock')
@section('content')
<div class="pagehead"><div><h1>Places</h1><p class="sub">The boxes and rows where stock is kept.</p></div></div>
@include('ra.stock-tools._tabs')
@if(count($branches) > 1)<form method="GET" class="ct-f" style="margin:0 0 16px"><div class="field"><label for="pl-br">Branch</label><select id="pl-br" name="branch" onchange="this.form.submit()">@foreach($branches as $id => $n)<option value="{{ $id }}" @selected($id === $branch)>{{ $n }}</option>@endforeach</select></div><noscript><button class="btn soft">Show</button></noscript></form>@endif
<form class="card" method="POST" action="{{ route('ra.stock-tools.places.add') }}"><h2>Add a place</h2>@csrf<input type="hidden" name="branch" value="{{ $branch }}"><div class="ct-f"><div class="field"><label for="pl-b">Box</label><input id="pl-b" name="box" maxlength="40" value="{{ old('box') }}"></div><div class="field"><label for="pl-r">Row</label><input id="pl-r" name="row" maxlength="40" value="{{ old('row') }}"></div><div class="field"><label for="pl-n">Where is it? (optional)</label><input id="pl-n" name="note" maxlength="120" value="{{ old('note') }}" placeholder="For example: back room, top shelf"></div><button class="btn">Add</button></div></form>
<div class="card">@forelse($places as $i => $p)@php $name = trim(($p->box !== '' ? 'Box '.$p->box : '').' '.($p->row !== '' ? 'Row '.$p->row : '')); @endphp
<details class="retail-details"><summary>{{ $name }}@if($p->note), {{ $p->note }}@endif <span class="tiny">({{ $p->products ? $p->products.($p->products === 1 ? ' product, ' : ' products, ').$p->units.' in stock' : 'empty' }})</span></summary>
@foreach(array_slice($p->names, 0, 40, true) as $n => $u)<div class="ct-row" style="grid-template-columns:minmax(0,1fr) auto"><span>{{ $n }}</span><span class="ct-num">{{ $u }}</span></div>@endforeach @if(count($p->names) > 40)<p class="tiny">And {{ count($p->names) - 40 }} more.</p>@endif
<form method="POST" action="{{ route('ra.stock-tools.places.move') }}" class="ct-f" style="margin:12px 0">@csrf<input type="hidden" name="branch" value="{{ $branch }}"><input type="hidden" name="from_box" value="{{ $p->box }}"><input type="hidden" name="from_row" value="{{ $p->row }}">
<div class="field"><label for="pb{{ $i }}">New box</label><input id="pb{{ $i }}" name="box" maxlength="40" value="{{ $p->box }}"></div><div class="field"><label for="pr{{ $i }}">New row</label><input id="pr{{ $i }}" name="row" maxlength="40" value="{{ $p->row }}"></div><button class="btn soft" aria-label="Change {{ $name }}">{{ $p->products ? 'Change and move everything' : 'Change' }}</button></form>
@if($p->id && !$p->products)<form method="POST" action="{{ route('ra.stock-tools.places.delete', $p->id) }}">@csrf<button class="btn light small" aria-label="Remove {{ $name }}">Remove</button></form>@endif</details>
@empty<p>No places yet.</p>@endforelse</div>
@endsection
