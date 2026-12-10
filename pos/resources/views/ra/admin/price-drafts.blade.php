@extends('ra.layout')
@section('title', 'Price drafts')
@section('topbar', 'Master catalogue · Price drafts')
@section('content')
<div class="pagehead"><div><h1>Price drafts</h1><p class="sub">Drafts hold repair, sale and buyback prices matched to the catalogue. Saving a draft changes nothing. You choose one shop, check old → new prices, then apply.</p></div><a class="btn soft" href="{{ route('ra.master.manage') }}">Back to catalogue</a></div>
@if(session('message'))<div class="notice">{{ session('message') }}</div>@endif
@if($errors->any())<div class="notice error" role="alert">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
<div class="card"><h2>Drafts</h2>
@if($drafts->isEmpty())<p class="tiny">No drafts yet. The catalogue agent hands its checked rows over here.</p>@else
<table class="table" id="draft-list"><thead><tr><th>#</th><th>Name</th><th>From</th><th>Rows</th><th>Saved</th><th></th></tr></thead><tbody>
@foreach($drafts as $d)<tr><td>{{ $d->id }}</td><td>{{ $d->label ?: 'Untitled' }}</td><td>{{ $d->source }}</td><td>{{ $d->row_count }}@if($d->stock_rows_ignored) <span class="tiny">({{ $d->stock_rows_ignored }} with stock columns: stock ignored here)</span>@endif</td><td>{{ \Carbon\Carbon::parse($d->created_at)->format('j M H:i') }} · {{ $d->by }}</td><td><a href="{{ route('ra.price-drafts.show', $d->id) }}">Review</a></td></tr>@endforeach
</tbody></table>@endif</div>
<details class="card" id="draft-intake"><summary><strong>Add a draft from checked rows (JSON)</strong></summary>
<p class="tiny">For the catalogue agent's hand-over and for testing. Each row: <code>{"type":"repair","brand":"…","model":"…","repair":"…","price_pence":8999}</code>, <code>{"type":"sale","sku":"…","price":"retail|trade|web|app","price_pence":1999}</code> or <code>{"type":"buyback","model":"…","storage_gb":128,"grade":"Good","price_pence":25000}</code>. Stock quantities are never used here.</p>
<form method="POST" action="{{ route('ra.price-drafts.store') }}">@csrf
<div class="field"><label for="draft_json">Draft</label><textarea id="draft_json" name="draft_json" rows="8" required>{{ old('draft_json') }}</textarea></div>
<button class="btn">Save draft</button></form></details>
@endsection
