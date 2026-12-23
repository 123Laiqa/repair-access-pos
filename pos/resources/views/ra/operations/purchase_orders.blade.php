@extends('ra.layout')
@section('title','Purchase orders')
@section('topbar','Purchase orders')
@section('content')
<style>
.retail-procurement{min-width:0}.retail-procurement .card,.retail-procurement .table-wrap{min-width:0;max-width:100%}.retail-procurement .table-wrap:focus-visible{outline:3px solid #85b9fb;outline-offset:3px}.retail-procurement td{overflow-wrap:anywhere}.retail-procurement summary{cursor:pointer;font-weight:750;color:var(--dark)}.retail-procurement summary+form{margin-top:18px}.retail-procurement .po-line{display:grid;grid-template-columns:minmax(0,1fr) 100px 150px;gap:12px;align-items:end;padding:14px 0;border-bottom:1px solid var(--stroke)}.retail-procurement .po-line label{min-width:0;margin:0}.retail-procurement .po-line input,.retail-procurement .po-line select{min-width:0;margin-top:5px}.retail-procurement .btn{white-space:normal}.retail-procurement h1,.retail-procurement p{overflow-wrap:anywhere}
@media(max-width:640px){.retail-procurement .po-line{grid-template-columns:minmax(0,1fr) minmax(0,1fr)}.retail-procurement .po-line label:first-child{grid-column:1/-1}}
</style>
<div class="retail-procurement">
@if($buying ?? null)@include('ra.buying._top')@endif
<div class="pagehead"><div><div class="eyebrow">Stock purchasing</div><h1>Purchase orders</h1><p class="sub">Order stock from suppliers, then record the goods when they arrive.</p></div>@if(\App\Services\RaSupplierCatalogue::available())<div><a class="btn soft" href="{{ route('ra.supplier-catalogue.index') }}">Supplier catalogue</a></div>@endif</div>
@if(session('message'))<div class="notice" role="status">{{ session('message') }}</div>@endif
@if($errors->any())<div class="notice error" role="alert">{{ $errors->first() }}</div>@endif
<details class="card" id="add-supplier" @if($suppliers->isEmpty() || $errors->hasAny(['name','email','phone'])) open @endif><summary>Add a supplier</summary>
<form method="post" action="{{ route('ra.po.supplier') }}">@csrf
<div class="form-grid"><label>Supplier name<input name="name" value="{{ old('name') }}" required maxlength="180" autocomplete="organization"></label><label>Email<input name="email" type="email" value="{{ old('email') }}" autocomplete="email"></label><label>Phone<input name="phone" value="{{ old('phone') }}" autocomplete="tel"></label></div>
<button class="btn" type="submit">Save supplier</button></form></details>
<section class="card" aria-labelledby="new-order-heading"><h2 id="new-order-heading">Create a purchase order</h2>
@if($branches->isEmpty() || $suppliers->isEmpty() || $products->isEmpty())
<p>To create an order, you need an assigned branch, a supplier and an active product.</p>
@else
<form method="post" action="{{ route('ra.po.create') }}">@csrf
<div class="form-grid">
<label>Branch<select name="ra_branch_id" required>@foreach($branches as $b)<option value="{{ $b->id }}">{{ $b->name }}</option>@endforeach</select></label>
<label>Supplier<select name="supplier_id" required>@foreach($suppliers as $s)<option value="{{ $s->id }}">{{ $s->name }}</option>@endforeach</select></label>
<label class="field full">Notes (optional)<input name="notes" maxlength="2000"></label>
</div>
<div id="w80-po-lines">
<div data-w80-po-line class="po-line">
<label>Product<select name="lines[0][product_id]" required><option value="">Choose product</option>@foreach($products as $p)<option value="{{ $p->id }}">{{ $p->name }} — {{ $p->sku }} @if($p->serialized)(tracked device)@endif</option>@endforeach</select></label>
<label>Quantity<input name="lines[0][quantity]" type="number" min="1" max="100000" value="1" required></label>
<label>Unit cost (£)<input name="lines[0][unit_cost]" inputmode="decimal" placeholder="0.00" value="0.00" required></label>
</div>
</div>
<div class="quick"><button class="btn soft" type="button" id="w80-add-po-line">+ Add another product</button>@if($buying ?? null)@include('ra.buying._product')@endif<span id="w80-po-line-count" aria-live="polite">1 of 50 lines</span></div>
<p class="tiny">Up to 50 product lines per order. Save the draft, review it, then submit the order. Stock increases when you confirm goods received.</p>
<button class="btn" type="submit">Save draft order</button></form>
<script>
(function(){
  var add=document.getElementById('w80-add-po-line');
  var list=document.getElementById('w80-po-lines');
  var counter=document.getElementById('w80-po-line-count');
  if(!add||!list||!counter)return;
  add.addEventListener('click',function(){
    var existing=list.querySelectorAll('[data-w80-po-line]');
    if(existing.length>=50){add.disabled=true;return;}
    var row=existing[0].cloneNode(true);
    var next=existing.length;
    row.querySelectorAll('[name]').forEach(function(input){
      input.name=input.name.replace(/lines\[\d+\]/g,'lines['+next+']');
      if(input.tagName==='SELECT'){input.selectedIndex=0;input.required=true;}
      else if(input.name.indexOf('[quantity]')>=0)input.value='1';
      else if(input.name.indexOf('[unit_cost]')>=0)input.value='0.00';
    });
    list.appendChild(row);
    counter.textContent=(next+1)+' of 50 lines';
    if(next+1>=50)add.disabled=true;
    row.querySelector('select').focus();
  });
})();
</script>
@endif
</section>
<section class="card" aria-labelledby="order-history-heading"><h2 id="order-history-heading">Purchase orders</h2><p class="tiny">{{ $orders->total() }} orders · Page {{ $orders->currentPage() }} of {{ $orders->lastPage() }}</p>
@if($buying ?? null)@include('ra.buying._filter')@endif
<div class="table-wrap" role="region" aria-label="Purchase order history" tabindex="0"><table><thead><tr><th>Reference</th><th>Branch</th><th>Supplier</th><th>Status</th>@if($buying ?? null)<th>Value</th>@endif<th>Created</th><th>Receiving</th></tr></thead><tbody>
@forelse($orders as $o)<tr><td><a href="{{ route('ra.po.show',$o->id) }}">{{ $o->reference }}</a></td><td>{{ $o->branch_name }}</td><td>{{ $o->supplier_name }}</td><td>{{ ucfirst($o->status) }}@if($o->status==='submitted')<div class="table-sub">{{ $fulfilments[$o->id]['label'] ?? 'Needs review' }}</div>@endif</td>@if($buying ?? null)<td>£{{ number_format($buying['values'][$o->id][0] / 100, 2) }}@if($buying['values'][$o->id][2])<div class="table-sub">£{{ number_format($buying['values'][$o->id][2] / 100, 2) }} to pay</div>@endif</td>@endif<td>{{ $o->created_at }}</td><td><a href="{{ route('ra.grn.show',$o->id) }}">Goods received</a></td></tr>
@empty<tr><td colspan="7">No purchase orders{{ ($buying ?? null) && request()->hasAny(['q','status','supplier']) ? ' match' : ' yet' }}.</td></tr>@endforelse
</tbody></table></div>
<nav class="quick" aria-label="Purchase order pages">@if($orders->previousPageUrl())<a class="btn soft" href="{{ $orders->previousPageUrl() }}">Previous page</a>@endif @if($orders->nextPageUrl())<a class="btn soft" href="{{ $orders->nextPageUrl() }}">Next page</a>@endif</nav></section>
</div>
@endsection
