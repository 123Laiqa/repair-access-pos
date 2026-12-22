@extends('ra.layout')
@section('title','Damaged stock')
@section('topbar','Damaged stock')
@section('content')
@php
  use App\Services\RaDamagedStock as DS;
  $money = fn ($p) => '£'.number_format($p / 100, 2);
  $link = fn ($s, $st = 'open') => route('ra.damaged-stock.index', array_filter(['supplier' => $s, 'status' => $st === 'open' ? null : $st], fn ($v) => $v !== null)).'#ds-list';
  $pill = ['with_us' => 'pill warn', 'sent' => 'pill', 'credited' => 'pill ok', 'replaced' => 'pill ok'];
  $current = $supplier === null ? null : ($supplier === 0 ? 'Supplier not set' : ($suppliers->firstWhere('id', $supplier)->name ?? 'Supplier'));
@endphp
<style>
.ds-form{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:4px 18px}.ds-form .wide{grid-column:1/-1}.ds-find{position:relative}
.ds-hits{display:grid;gap:6px;margin-top:6px}.ds-hits button{text-align:left;background:#fff;border:1px solid #c9d6e3;border-radius:10px;padding:10px 12px;font:inherit;cursor:pointer}.ds-hits button:hover,.ds-hits button:focus-visible{border-color:#2583eb;background:#f4f9ff}
.ds-pick{display:flex;gap:8px;flex-wrap:wrap;border:0;padding:0;margin:0 0 12px}.ds-pick legend{font-weight:700;font-size:13px;margin-bottom:6px;padding:0}.ds-pick label{display:flex;align-items:center;gap:8px;border:1px solid #c9d6e3;border-radius:10px;padding:10px 14px;font-weight:700;font-size:14px;cursor:pointer;margin:0}.ds-pick label:has(input:checked){border-color:#2583eb;background:#eaf4ff}.ds-pick input,.ds-tick{width:18px!important;height:18px;min-height:0;margin:0}
.ds-bar{display:flex;gap:10px;flex-wrap:wrap;align-items:flex-end;margin-top:14px}.ds-bar .field{margin:0;min-width:180px}
@media(max-width:700px){.ds-form{grid-template-columns:1fr}}
</style>
<div class="pagehead"><div><h1>Damaged stock</h1><p class="sub">Broken, faulty or expired items, kept on record for the supplier. Nothing here can be sold.</p></div>
<a class="btn" href="#ds-new">Log an item</a></div>

<section class="card" aria-labelledby="ds-sup-h"><h2 id="ds-sup-h">To sort out with suppliers</h2>
@if($summary->isEmpty())<p class="muted" style="margin:0">Nothing waiting.</p>
@else<div class="table-wrap"><table><thead><tr><th>Supplier</th><th>Items</th><th>Already sent</th>@if($manager)<th>Cost</th>@endif<th>Oldest</th><th></th></tr></thead><tbody>
@foreach($summary as $s)<tr><td><b>{{ $s->supplier ?? 'Supplier not set' }}</b>@if($manager && ($s->email || $s->phone))<div class="table-sub">{{ collect([$s->email, $s->phone])->filter()->implode(' · ') }}</div>@endif</td>
<td>{{ (int) $s->units }}</td><td>{{ (int) $s->sent }}</td>@if($manager)<td>{{ $money($s->cost_pence) }}</td>@endif<td>{{ \Carbon\Carbon::parse($s->oldest)->format('j M Y') }}</td>
<td><a class="btn small light" href="{{ $link((int) $s->ra_po_supplier_id) }}">View list</a></td></tr>@endforeach
</tbody></table></div>@endif</section>

<details class="card" id="ds-new" @if($errors->any() && old('request_key')) open @endif><summary style="cursor:pointer;font-weight:800;font-size:17px">Log an item</summary>
<form method="POST" action="{{ route('ra.damaged-stock.store') }}" style="margin-top:16px" id="ds-form">@csrf
<input type="hidden" name="request_key" value="{{ $token }}"><input type="hidden" name="product_id" id="ds-product" value="{{ old('product_id') }}">
<fieldset class="ds-pick"><legend>Where is it from?</legend>
<label><input type="radio" name="source" value="customer" @checked(old('source', 'customer') === 'customer')> Customer brought it back</label>
@if($manager)<label><input type="radio" name="source" value="shelf" @checked(old('source') === 'shelf')> Our own stock</label>@endif</fieldset>
<p class="field-help" id="ds-says" aria-live="polite"></p>
<div class="ds-form">
<div class="field wide ds-find"><label for="ds-q">Product *</label><input id="ds-q" name="product_text" type="search" autocomplete="off" value="{{ old('product_text') }}" placeholder="Name, SKU or barcode" maxlength="120"><div class="ds-hits" id="ds-hits" aria-live="polite"></div></div>
<div class="field" id="ds-serial-f"><label for="ds-serial">IMEI or serial <span class="tiny">(tracked items)</span></label><input id="ds-serial" name="serial" maxlength="120" value="{{ old('serial') }}"></div>
<div class="field"><label for="ds-qty">How many? *</label><input id="ds-qty" name="quantity" type="number" min="1" max="10000" required value="{{ old('quantity', 1) }}" inputmode="numeric"></div>
<div class="field"><label for="ds-kind">Problem *</label><select id="ds-kind" name="kind">@foreach(DS::KINDS as $k => $v)<option value="{{ $k }}" @selected(old('kind') === $k)>{{ $v }}</option>@endforeach</select></div>
<div class="field"><label for="ds-supplier">Supplier</label><select id="ds-supplier" name="supplier_id"><option value="">Not sure yet</option>@foreach($suppliers as $s)<option value="{{ $s->id }}" @selected((string) old('supplier_id') === (string) $s->id)>{{ $s->name }}</option>@endforeach</select></div>
@if($manager)<div class="field"><label for="ds-new-s">Or a new supplier</label><input id="ds-new-s" name="new_supplier" maxlength="180" value="{{ old('new_supplier') }}" placeholder="Supplier name"></div>@endif
@if($branches->count() > 1)<div class="field"><label for="ds-branch">Branch *</label><select id="ds-branch" name="branch_id">@foreach($branches as $b)<option value="{{ $b->id }}" @selected((string) old('branch_id') === (string) $b->id)>{{ $b->name }}</option>@endforeach</select></div>
@else<input type="hidden" name="branch_id" value="{{ $branches->first()->id ?? '' }}">@endif
<div class="field" id="ds-receipt-f"><label for="ds-receipt">Receipt number <span class="tiny">(optional)</span></label><input id="ds-receipt" name="receipt" maxlength="20" value="{{ old('receipt') }}" placeholder="RA-000123"></div>
<div class="field wide"><label for="ds-note">Note <span class="tiny">(optional)</span></label><input id="ds-note" name="note" maxlength="1000" value="{{ old('note') }}" placeholder="For example: lines on the screen"></div>
</div>
<button class="btn" type="submit" @disabled($branches->isEmpty())>Save to damaged stock</button>
@if($branches->isEmpty())<p class="field-help">You're not assigned to a branch yet. Ask the shop owner.</p>@endif
</form></details>

<section class="card" id="ds-list" aria-labelledby="ds-list-h">
<div class="pagehead" style="margin-bottom:12px"><h2 id="ds-list-h" style="margin:0">{{ $current ?? 'All suppliers' }}</h2>
<a class="btn small light" href="{{ route('ra.damaged-stock.export', array_filter(['supplier' => $supplier, 'status' => $status], fn ($v) => $v !== null)) }}">Download list</a></div>
<form method="GET" class="ds-bar" style="margin:0 0 14px" action="{{ route('ra.damaged-stock.index') }}#ds-list">
<div class="field"><label for="ds-fs">Supplier</label><select id="ds-fs" name="supplier"><option value="">All suppliers</option><option value="0" @selected($supplier === 0)>Supplier not set</option>@foreach($suppliers as $s)<option value="{{ $s->id }}" @selected($supplier === (int) $s->id)>{{ $s->name }}</option>@endforeach</select></div>
<div class="field"><label for="ds-ft">Show</label><select id="ds-ft" name="status"><option value="open">Still to sort out</option><option value="all" @selected($status === 'all')>Everything</option>@foreach(DS::STATUSES as $k => $v)<option value="{{ $k }}" @selected($status === $k)>{{ $v }}</option>@endforeach</select></div>
<button class="btn light" type="submit">Show</button></form>
@if($items->isEmpty())<p class="muted" style="margin:0">Nothing to show.</p>
@else<form method="POST" action="{{ route('ra.damaged-stock.update') }}">@csrf
<div class="table-wrap"><table><thead><tr>@if($manager)<th><span class="sr-only">Choose</span></th>@endif<th>Item</th><th>Qty</th><th>Problem</th><th>Supplier</th><th>Status</th><th>Logged</th></tr></thead><tbody>
@foreach($items as $i)<tr>@if($manager)<td><input class="ds-tick" type="checkbox" name="ids[]" value="{{ $i->id }}" aria-label="Choose {{ $i->product_name }}, record {{ $i->id }}"></td>@endif
<td><b>{{ $i->product_name }}</b><div class="table-sub">{{ collect([$i->sku, $i->serial])->filter()->implode(' · ') }}</div>@if($i->note)<div class="table-sub">{{ $i->note }}</div>@endif</td>
<td>{{ $i->quantity }}</td><td>{{ DS::KINDS[$i->kind] ?? $i->kind }}</td><td>{{ $i->supplier ?? 'Not set' }}</td>
<td><span class="{{ $pill[$i->status] ?? 'pill' }}">{{ DS::STATUSES[$i->status] ?? $i->status }}</span></td>
<td>{{ \Carbon\Carbon::parse($i->created_at)->format('j M Y') }}<div class="table-sub">{{ collect([$i->logged_by, $branches->count() > 1 ? $i->branch : null, $i->ra_sale_id ? \App\Support\RaReturnsNavigation::receipt((int) $i->ra_sale_id) : (DS::SOURCES[$i->source] ?? null)])->filter()->implode(' · ') }}</div></td></tr>@endforeach
</tbody></table></div>
@if($manager)<div class="ds-bar"><div class="field"><label for="ds-us">Mark ticked items as</label><select id="ds-us" name="status"><option value="">Leave as it is</option>@foreach(DS::STATUSES as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select></div>
<div class="field"><label for="ds-up">Set supplier</label><select id="ds-up" name="supplier_id"><option value="">Leave as it is</option>@foreach($suppliers as $s)<option value="{{ $s->id }}">{{ $s->name }}</option>@endforeach</select></div>
<button class="btn" type="submit">Update</button></div>
<p class="field-help">Updating never changes your stock. When a replacement arrives, book it in as new stock.</p>@endif
</form>{{ $items->links() }}@endif
</section>
<script>
(()=>{const $=i=>document.getElementById(i),q=$('ds-q'),hits=$('ds-hits'),id=$('ds-product'),form=$('ds-form');let timer,run=0;
 function says(){const shelf=form.querySelector('[name=source]:checked').value==='shelf';$('ds-receipt-f').hidden=shelf;if(shelf)$('ds-receipt').value='';
  $('ds-says').textContent=shelf?'This takes the item out of the stock you can sell.':'The original sale stays as it is and your stock doesn\'t change. To give money back, use Returns.';}
 form.querySelectorAll('[name=source]').forEach(r=>r.addEventListener('change',says));says();
 function choose(p){id.value=p.id;q.value=p.name+' ('+p.sku+')';hits.replaceChildren();$('ds-supplier').value=p.supplier_id||'';if(p.tracked){$('ds-qty').value=1;$('ds-serial').focus();}else $('ds-qty').focus();}
 async function find(){const term=q.value.trim(),mine=++run;if(term.length<2){hits.replaceChildren();return;}
  try{const r=await fetch(@json(route('ra.damaged-stock.products'))+'?q='+encodeURIComponent(term),{headers:{Accept:'application/json'}});if(!r.ok)throw 0;const list=(await r.json()).products;if(mine!==run)return;
   hits.replaceChildren(...list.map(p=>{const b=document.createElement('button');b.type='button';b.textContent=p.name+' · '+p.sku;b.addEventListener('click',()=>choose(p));return b;}));if(!list.length)hits.textContent='No product found.';
  }catch(e){if(mine===run)hits.textContent='Search didn\'t work. Check your connection and try again.';}}
 q.addEventListener('input',()=>{id.value='';clearTimeout(timer);timer=setTimeout(find,250);});
 q.addEventListener('keydown',e=>{if(e.key==='Enter'){e.preventDefault();clearTimeout(timer);find();}});
 form.addEventListener('submit',e=>{if(!id.value){e.preventDefault();hits.textContent='Search for the product, then choose it from the list.';q.focus();}});
 const open=()=>{if(location.hash==='#ds-new')$('ds-new').open=true;};addEventListener('hashchange',open);open();
 document.querySelector('a[href="#ds-new"]').addEventListener('click',()=>{$('ds-new').open=true;});
})();
</script>
@endsection
