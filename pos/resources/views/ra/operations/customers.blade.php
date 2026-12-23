@extends('ra.layout')
@section('title', 'Customers')
@section('topbar', 'Customer directory')
@section('content')
<div class="pagehead"><div><div class="eyebrow">Store operations</div><h1>Customers</h1><p class="sub">Customer details are private to your shop.</p></div>@if(in_array(auth()->user()->ra_role, ['owner','manager'], true) && \Illuminate\Support\Facades\Route::has('ra.customers.duplicates') && \App\Services\Platform\RaCustomerMerge::available())<div class="actions"><a class="btn light" href="{{ route('ra.customers.duplicates') }}">Find duplicates</a></div>@endif</div>
@php $simpler = \App\Support\RaSimpler::on(); @endphp
@if($simpler)
<div class="card"><form method="GET" role="search"><label for="cu-q">Find a customer</label><div class="actions" style="align-items:stretch"><input id="cu-q" type="search" name="q" value="{{ $q }}" placeholder="Name, phone or email" style="flex:1;min-width:180px;max-width:520px" @if(!$errors->any()) autofocus @endif><button class="btn">Search</button>@if($canEdit)<button class="btn light" type="button" id="cu-add" aria-expanded="false" aria-controls="cu-form">Add customer</button>@endif</div></form>
@if($q !== '')<p role="status" style="margin:12px 0 0">{{ $customers->total() }} {{ $customers->total() === 1 ? 'customer' : 'customers' }} found for “{{ $q }}”. <a href="{{ route('ra.customers') }}">Show everyone</a></p>@endif</div>
@if($canEdit)<div id="cu-form" @if(!($errors->any() && old('customer_request_key') && !old('customer_id'))) hidden @endif>@include('ra.operations.partials.customer_add')</div>@endif
@else
@include('ra.operations.partials.customer_add')
@endif
<div class="card"><div class="pagehead"><h2>{{ $simpler && $q !== '' ? 'Matches' : 'Customer directory' }}</h2>@unless($simpler)<form method="GET"><div class="actions"><input type="search" name="q" value="{{ $q }}" placeholder="Name, phone or email" aria-label="Search customers"><button class="btn soft">Search</button></div></form>@endunless</div>
@if($groups !== null)@include('ra.customer-tools._filters')@endif
<div class="table-wrap" style="position:relative"><table><thead><tr><th>Name</th><th>Telephone</th><th>Email</th><th>Actions</th></tr></thead><tbody>
@forelse($customers as $c)
<tr id="customer-{{ $c->id }}"><td><b>{{ $c->name }}</b><div class="table-sub">Customer #{{ $c->id }}</div>@if($groups !== null && $c->ra_customer_group_id && ($g = $groups->firstWhere('id', $c->ra_customer_group_id)))<span class="badge">{{ $g->name }}</span>@endif
@if(!empty($c->address))<div class="table-sub" style="white-space:pre-line">{{ $c->address }}</div>@endif<div class="table-sub">{{ $c->notes }}</div></td><td>{{ $c->phone ?: '—' }}</td><td>{{ $c->email ?: '—' }}@if($c->has_retail_account ?? false)<div class="table-sub">Verified storefront account</div>@if($canReadStorefront)<a href="{{ request()->fullUrlWithQuery(['storefront_customer'=>$c->id, 'history_page'=>1]) }}#storefront-history">View storefront requests</a>@endif
@endif</td><td>
@if($canEdit)
@php $editingThisCustomer = (int) old('customer_id') === (int) $c->id && !old('channel'); @endphp
<a href="{{ route('ra.customer-records.show', $c->id) }}">Review contacts &amp; choices</a>
<details class="details"><summary>Edit</summary><form action="{{ route('ra.customers.update', $c->id) }}" method="POST">@csrf @method('PATCH')
<input type="hidden" name="customer_id" value="{{ $c->id }}">
<input type="hidden" name="customer_request_key" value="{{ $editingThisCustomer ? old('customer_request_key', (string) \Illuminate\Support\Str::uuid()) : (string) \Illuminate\Support\Str::uuid() }}">
<input type="hidden" name="customer_version" value="{{ $editingThisCustomer ? old('customer_version', app(\App\Services\RaCustomerRecords::class)->customerVersion($c)) : app(\App\Services\RaCustomerRecords::class)->customerVersion($c) }}">
<div class="field"><label>Name</label><input name="name" value="{{ $editingThisCustomer ? old('name', $c->name) : $c->name }}" required></div>
<div class="field"><label>Phone</label><input name="phone" value="{{ $editingThisCustomer ? old('phone', $c->phone) : $c->phone }}"></div>
<div class="field"><label>Email</label><input name="email" type="email" value="{{ $editingThisCustomer ? old('email', $c->email) : $c->email }}"></div>
<div class="field"><label for="raCustomerAddress{{ $c->id }}">Address (optional)</label><textarea id="raCustomerAddress{{ $c->id }}" name="address" maxlength="2000" rows="3">{{ $editingThisCustomer ? old('address', $c->address) : ($c->address ?? '') }}</textarea></div>
<div class="field"><label>Notes</label><textarea name="notes">{{ $editingThisCustomer ? old('notes', $c->notes) : $c->notes }}</textarea></div>
<div class="actions"><button class="btn small">Save changes</button><button class="btn small soft" formaction="{{ route('ra.customer-records.review') }}">Review matching contacts</button></div></form></details>
@if(\App\Services\RaPriceLists::available() && in_array(auth()->user()->ra_role, \App\Services\RaPriceLists::MANAGERS, true))
@php $custLists = $custLists ?? \App\Services\RaPriceLists::lists((int) auth()->user()->ra_shop_id); @endphp
@if($custLists->isNotEmpty())<form method="POST" action="{{ route('ra.price-lists.assign', $c->id) }}" class="quick" style="margin-top:6px">@csrf<label class="sr-only" for="cpl-{{ $c->id }}">Price list for {{ $c->name }}</label><select id="cpl-{{ $c->id }}" name="price_list_id"><option value="">Counter default</option>@foreach($custLists as $pl)<option value="{{ $pl->id }}" @selected((int) ($c->price_list_id ?? 0) === (int) $pl->id)>{{ $pl->name }}</option>@endforeach</select><button class="btn small soft">Save price list</button></form>@endif
@endif
@else <span class="tiny">View only</span> @endif</td></tr>
@empty <tr><td colspan="4" class="empty">No customers found.@if($simpler && $canEdit && $q !== '') <button class="btn small" type="button" id="cu-add-none">Add “{{ $q }}”</button>@endif</td></tr>@endforelse
</tbody></table></div><div class="pagination">{{ $customers->links() }}</div></div>
@if($simpler && $canEdit)
<script>(()=>{const add=document.getElementById('cu-add'),box=document.getElementById('cu-form'),extra=[...box.querySelectorAll('textarea,select[name=customer_source]')].map(e=>e.closest('.field'));
 // Name, phone and email first. Address, notes and how they found the shop stay one press away.
 if(extra.length&&!extra.some(f=>[...f.querySelectorAll('textarea,select')].some(e=>e.value))){const more=document.createElement('details');more.className='details field full';more.innerHTML='<summary>Address, notes and more</summary>';extra[0].before(more);extra.forEach(f=>more.append(f));}
 const cancel=document.createElement('button');cancel.type='button';cancel.className='btn light';cancel.textContent='Cancel';box.querySelector('form .actions').append(cancel);
 const show=on=>{box.hidden=!on;add.setAttribute('aria-expanded',on);};let from=add;
 const open=e=>{from=e.currentTarget;show(true);const n=box.querySelector('[name=name]'),t=document.getElementById('cu-q').value.trim();
  if(t&&!n.value&&!box.querySelector('[name=phone]').value&&!box.querySelector('[name=email]').value)(t.includes('@')?box.querySelector('[name=email]'):/^[+\d\s()-]{6,}$/.test(t)?box.querySelector('[name=phone]'):n).value=t;n.focus();};
 add.addEventListener('click',open);document.getElementById('cu-add-none')?.addEventListener('click',open);cancel.addEventListener('click',()=>{show(false);from.focus();});
 show(!box.hidden);if(location.hash==='#add-customer'&&box.hidden){show(true);box.querySelector('[name=name]').focus();}
})();</script>
@endif
@if($timeline)
<section class="card" id="storefront-history">
<h2>Storefront requests for {{ $timelineCustomer->name }}</h2>
<div class="table-wrap"><table><thead><tr><th>Date</th><th>Reference</th><th>Request</th><th>Status</th><th>Amount</th></tr></thead><tbody>
@forelse($timeline as $entry)
<tr><td>{{ $entry->created_at }}</td><td>{{ $entry->reference }}</td>
<td>{{ ['buy'=>'Collection order','sell'=>'Trade-in','repair'=>'Repair'][$entry->kind] ?? 'Request' }}</td>
<td>{{ ucfirst(str_replace('_', ' ', $entry->repair_status ?? $entry->status)) }}</td>
<td>£{{ number_format($entry->total_pence / 100, 2) }}</td></tr>
@empty <tr><td colspan="5">No linked storefront requests are visible to you.</td></tr>@endforelse
</tbody></table></div>
{{ $timeline->fragment('storefront-history')->links() }}
</section>
@endif
@endsection
