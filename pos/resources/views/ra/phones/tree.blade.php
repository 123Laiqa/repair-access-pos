@extends('ra.layout')
@section('title', 'Stock list')
@section('topbar', 'Stock list')
@section('content')
<style>.tr-r{display:grid;grid-template-columns:minmax(130px,1fr) 80px 80px 90px 170px;gap:8px;padding:9px 10px;border-bottom:1px solid var(--stroke);align-items:center}.tr-r span:not(.tr-n){text-align:right;white-space:nowrap}summary.tr-r{cursor:pointer;list-style:none}summary.tr-r .tr-n:before{content:'▸ '}details[open]>summary.tr-r .tr-n:before{content:'▾ '}.tr-h{font-size:12px;font-weight:700;color:var(--muted)}@media(max-width:700px){.tr-r{grid-template-columns:minmax(120px,1fr) 44px 44px 48px 120px;font-size:13px}.tr-w{overflow-x:auto}.tr-w>*{min-width:460px}}</style>
<div class="pagehead"><div><h1>Stock list</h1><p class="sub">{{ number_format($have) }} phones, {{ number_format($ready) }} ready to sell.</p></div><div class="actions"><a class="btn soft" href="{{ request()->fullUrlWithQuery(['format' => 'full']) }}">Export</a><button class="btn soft" type="button" onclick="document.querySelectorAll('.tr-w details').forEach(function(d){d.open=true});print()">Print</button><a class="btn soft" href="{{ route('ra.phones.tree') }}">Reset</a><a class="btn" href="{{ request()->fullUrlWithQuery(['format' => 'buyers']) }}">Excel for buyers</a></div></div>
@include('ra.phones._nav')
<div class="card"><form method="get" class="ph-row ph-hide" style="margin-bottom:14px">
@foreach(range(0, 4) as $i)<div class="field"><label for="t-{{ $i }}">{{ $i ? 'Then' : 'Group by' }}</label><select id="t-{{ $i }}" name="by[]"><option value=""></option>@foreach(\App\Services\Phones\PhoneReports::LEVELS + \App\Services\Phones\PhoneReports::MORE_LEVELS as $k => $n)<option value="{{ $k }}" @selected(($order[$i] ?? '') === $k)>{{ $n }}</option>@endforeach</select></div>@endforeach
<div class="field"><label for="t-p">Price</label><select id="t-p" name="price"><option value="own">Sale price</option>@foreach($lists as $l)<option value="{{ $l->id }}" @selected($price === (string) $l->id)>{{ $l->name }}</option>@endforeach<option value="none" @selected($price === 'none')>No price</option></select></div>
@if($branches->count() > 1)<div class="field"><label for="t-b">Branch</label><select id="t-b" name="branch"><option value="">All my branches</option>@foreach($branches as $b)<option value="{{ $b->id }}" @selected($branch === (int) $b->id)>{{ $b->name }}</option>@endforeach</select></div>@endif
<button class="btn soft">Show</button></form>
<div class="tr-w"><div><div class="tr-r tr-h"><span class="tr-n">Phone</span><span>In stock</span><span>Set aside</span><span>Ready</span><span>Price</span></div>
@if($tree)@include('ra.phones._tree', ['nodes' => $tree, 'depth' => 0])@else<p>No phones in stock.</p>@endif</div></div>
<p class="tiny">Set aside means on hold, in QC, with a technician, not processed, or reserved online. The Excel for buyers shows only phones ready to sell, and never your costs.</p></div>
@endsection
