@extends('ra.layout')
@section('title','Warranty claim')
@section('topbar','Sell')
@section('content')
<style>.wc{display:grid;grid-template-columns:minmax(0,1.6fr) minmax(0,1fr) auto;gap:14px;align-items:center;padding:14px 4px;border-top:1px solid var(--stroke)}.wc b{display:block;overflow-wrap:anywhere}@media(max-width:610px){.wc{grid-template-columns:minmax(0,1fr)}}</style>
<div class="pagehead"><div><h1>Warranty claim</h1><p class="sub">Find the finished repair, then start the claim.</p></div><a class="btn soft" href="{{ route('ra.checkout') }}">Back to the till</a></div>
<div class="card"><form method="GET" style="display:flex;gap:12px;flex-wrap:wrap;align-items:end"><div class="field" style="flex:1 1 280px;margin:0"><label for="q">Ticket, IMEI, customer, phone or model</label><input id="q" type="search" name="q" value="{{ $q }}" maxlength="100" autofocus></div><button class="btn">Find</button></form></div>
<div class="card">@forelse($rows as $x)
<div class="wc"><div><b>#RA-R{{ $x->id }}, {{ trim($x->device_brand.' '.$x->device_model) }}</b><span class="tiny">{{ $x->customer ?: 'No customer name' }}, {{ $branches[$x->ra_branch_id] ?? '' }}. {{ \Illuminate\Support\Str::limit($x->fault, 80) }}</span></div>
<div>@if($x->cover->within_warranty === null || !$x->cover->warranty_days)<span class="pill">No warranty recorded</span>@elseif($x->cover->within_warranty)<span class="pill approved">In warranty</span><span class="tiny" style="display:block">Until {{ \Carbon\Carbon::parse($x->cover->warranty_ends_on)->format('j M Y') }}</span>@else<span class="pill">Ended {{ \Carbon\Carbon::parse($x->cover->warranty_ends_on)->format('j M Y') }}</span>@endif</div>
@if($canClaim)<a class="btn small" href="{{ url('/pos/repairs/'.$x->id.'/warranty-claims') }}">Start or see claim</a>@else<span class="tiny">Ask a technician or manager to start it</span>@endif</div>
@empty<p class="empty">{{ mb_strlen($q) >= 2 ? 'No finished repair matches.' : 'Search for the repair they are bringing back.' }}</p>@endforelse</div>
@endsection
