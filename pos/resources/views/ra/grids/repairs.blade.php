@extends('ra.layout')
@section('title', 'Repair prices')
@section('topbar', 'Repair prices')
@section('content')
@include('ra.grids._style')
<div class="pg">
@if(\App\Support\RaSimpler::on())@include('ra.simpler.prices')@endif
<div class="pg-head"><div><h1>Repair prices</h1><p>Pick a brand, then a device. Models are down the left, repairs across the top. Click a cell, type a price, press Enter to save. Tab moves to the next cell.</p></div>
<div style="display:flex;gap:6px;flex-wrap:wrap"><a class="btn soft small" href="{{ route('ra.catalog2.repairs') }}">Repair prices list</a>
@if(config('ra_pos_tools.repair_price_grid') && \Illuminate\Support\Facades\Route::has('ra.repair-grid'))<a class="btn soft small" href="{{ route('ra.repair-grid', ['classic' => 1]) }}">"Ask for quote" settings</a>@endif</div></div>

<form method="GET" class="pg-bar" action="{{ route('ra.grid.repairs') }}">
@if(request()->boolean('grid'))<input type="hidden" name="grid" value="1">@endif
@include('ra.grids._filter')
<label>Add a repair column<input name="add[]" placeholder="e.g. Back glass" maxlength="160"></label>
@foreach((array) request('add', []) as $a)@if(trim((string) $a) !== '')<input type="hidden" name="add[]" value="{{ $a }}">@endif @endforeach
<button>Show</button>
</form>

@if($brands->isEmpty())
<p class="pg-note">No brands yet. Add devices in Catalogue Management to fill the grid.</p>
@elseif(empty($models->items()))
<p class="pg-note">No models for this choice.</p>
@elseif(!$names)
<p class="pg-note">No repairs for these models yet. Type a repair name in "Add a repair column" and press Show.</p>
@else
<div class="pg-wrap"><table>
<thead><tr><th>Model</th>@foreach($names as $name)<th>{{ $name }}</th>@endforeach</tr></thead>
<tbody>
@foreach($models->items() as $m)
<tr><th>{{ $m->model }}</th>
@foreach($names as $k => $name)
@php $v = $grid[$m->id][$k] ?? null; @endphp
@if($v === 'junk')<td class="none" title="In Junk. Restore it in the repair prices list."></td>
@else
@php $shown = $v === null ? '' : number_format($v / 100, 2, '.', ''); @endphp
<td><input class="pg-cell" inputmode="decimal" placeholder="—" aria-label="{{ $m->model }} {{ $name }}" value="{{ $shown }}" data-was="{{ $shown }}" data-p-device-id="{{ $m->id }}" data-p-repair="{{ $name }}"></td>
@endif
@endforeach
</tr>
@endforeach
</tbody></table></div>
@include('ra.grids._columns', ['gridKey' => 'repairs'])
<div style="margin-top:10px">{{ $models->links() }}</div>
<p class="pg-note">An empty cell means no price yet: type one to add that repair for the model. Prices here are the ones Book a Repair and the till use.</p>
@endif
</div>
@include('ra.grids._script', ['cellUrl' => route('ra.grid.repairs.cell')])
@endsection
