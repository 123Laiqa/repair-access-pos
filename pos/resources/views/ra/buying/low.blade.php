@extends('ra.layout')
@section('title','Low stock')
@section('topbar','Purchase orders')
@section('content')
@include('ra.buying._tabs')
<style>.lw{display:grid;grid-template-columns:28px minmax(0,1.6fr) minmax(0,1fr) 100px 120px;gap:14px;align-items:center;padding:12px 4px;border-top:1px solid var(--stroke)}.lw input[type=checkbox]{width:20px;height:20px}.lw b{display:block;overflow-wrap:anywhere;color:#122c49}.lw label.f{margin:0}@media(max-width:700px){.lw{grid-template-columns:28px minmax(0,1fr) minmax(0,1fr);gap:8px 12px}.lw .w:nth-child(3){grid-column:2/-1}.lw .w:nth-child(4){grid-column:2}.lw label.f{grid-column:2/-1}}</style>
<div class="pagehead"><div><h1>Low stock</h1><p class="sub">Products at or under their reorder level in {{ $branches[$branch] }}.</p></div>
@if(count($branches) > 1)<form method="GET"><select name="branch" aria-label="Branch" onchange="this.form.submit()">@foreach($branches as $id => $n)<option value="{{ $id }}" @selected($id === $branch)>{{ $n }}</option>@endforeach</select></form>@endif</div>
<div class="card">
@if($rows->isEmpty())<p class="empty">Nothing is low. <a href="{{ route('ra.stock.index') }}#low-stock-alerts">Set reorder levels</a></p>
@elseif($suppliers->isEmpty())<p class="empty">Add a supplier first. <a href="{{ route('ra.buying.suppliers') }}">Suppliers</a></p>
@else<form method="POST" action="{{ route('ra.buying.order') }}">@csrf<input type="hidden" name="branch" value="{{ $branch }}">
@foreach($rows as $x)@php($o = old('items.'.$x->id))
<div class="lw"><input type="checkbox" id="t{{ $x->id }}" name="items[{{ $x->id }}][on]" value="1" @checked(old('to') ? !empty($o['on']) : $x->suggest > 0)><label class="f" for="t{{ $x->id }}"><b>{{ $x->name }}</b><span class="tiny">{{ $x->sku }}@if($x->supplier), last from {{ $x->supplier }}@endif</span></label>
<div class="w"><b>{{ $x->n }} left</b><span class="tiny">Reorder at {{ $x->least }}{{ $x->coming ? ", ".$x->coming." on order" : "" }}</span></div>
<div class="w"><label for="q{{ $x->id }}">Order</label><input id="q{{ $x->id }}" type="number" min="1" max="100000" name="items[{{ $x->id }}][quantity]" value="{{ $o['quantity'] ?? max(1, $x->suggest) }}"></div><div class="w"><label for="c{{ $x->id }}">Cost each (£)</label><input id="c{{ $x->id }}" inputmode="decimal" name="items[{{ $x->id }}][cost]" value="{{ $o['cost'] ?? number_format($x->cost / 100, 2, '.', '') }}"></div></div>@endforeach
<div style="border-top:1px solid var(--stroke);padding-top:16px;display:flex;gap:12px;flex-wrap:wrap;align-items:end"><div class="field" style="margin:0;flex:1 1 260px;max-width:420px"><label for="to">Put them on</label><select id="to" name="to" required><option value="">Choose</option>
<optgroup label="A new order from">@foreach($suppliers as $id => $n)<option value="supplier-{{ $id }}" @selected(old('to') === 'supplier-'.$id)>{{ $n }}</option>@endforeach</optgroup>
@if($drafts->isNotEmpty())<optgroup label="A draft you have">@foreach($drafts as $d)<option value="draft-{{ $d->id }}" @selected(old('to') === 'draft-'.$d->id)>{{ $d->reference }}, {{ $d->name }}</option>@endforeach</optgroup>@endif</select></div><button class="btn">Add ticked products</button></div>
<p class="tiny">The number tops you up to twice the reorder level, less what is already on order. Costs are before VAT. Nothing is sent to the supplier.</p></form>@endif</div>
@endsection
