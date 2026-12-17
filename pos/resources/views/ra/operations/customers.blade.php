@extends('ra.layout')
@section('title', 'Customers')
@section('topbar', 'Customer directory')
@section('content')
<div class="pagehead"><div><div class="eyebrow">Store operations</div><h1>Customers</h1><p class="sub">Customer details are private to your shop.</p></div>@if(in_array(auth()->user()->ra_role, ['owner','manager'], true) && \Illuminate\Support\Facades\Route::has('ra.customers.duplicates') && \App\Services\Platform\RaCustomerMerge::available())<div class="actions"><a class="btn light" href="{{ route('ra.customers.duplicates') }}">Find duplicates</a></div>@endif</div>
@if($canEdit)
@php($creatingCustomer = !old('customer_id') && !old('channel'))
<div class="card" id="add-customer"><h2>Add customer</h2>
<form method="POST" action="{{ route('ra.customers.create') }}">@csrf
<input type="hidden" name="customer_id" value="">
<input type="hidden" name="customer_request_key" value="{{ $creatingCustomer ? old('customer_request_key', (string) \Illuminate\Support\Str::uuid()) : (string) \Illuminate\Support\Str::uuid() }}">
<div class="form-grid"><div class="field"><label>Name *</label><input name="name" required maxlength="160" value="{{ $creatingCustomer ? old('name') : '' }}"></div>
<div class="field"><label>Telephone</label><input name="phone" maxlength="40" value="{{ $creatingCustomer ? old('phone') : '' }}"></div>
<div class="field"><label>Email</label><input name="email" type="email" value="{{ $creatingCustomer ? old('email') : '' }}"></div>
<div class="field"><label for="raNewCustomerAddress">Address (optional)</label><textarea id="raNewCustomerAddress" name="address" maxlength="2000" rows="3">{{ $creatingCustomer ? old('address') : '' }}</textarea><p class="tiny">Add the customer's address when it is needed for their receipt.</p></div>
<div class="field"><label>Notes</label><textarea name="notes" maxlength="2000">{{ $creatingCustomer ? old('notes') : '' }}</textarea></div>
@if(\App\Services\RaCustomerRecords::sourcesAvailable())
<div class="field"><label for="raNewCustomerSource">How did this customer first find you?</label><select id="raNewCustomerSource" name="customer_source"><option value="">Unknown</option>@foreach(\App\Services\RaCustomerRecords::STAFF_SOURCES as $value => $label)<option value="{{ $value }}" @selected(($creatingCustomer ? old('customer_source') : null) === $value)>{{ $label }}</option>@endforeach</select><p class="tiny">Leave Unknown if you are not sure. Website and App are set only when the customer comes through them.</p></div>
@endif</div><p class="tiny">Matching email or telephone details must be reviewed before creating a separate record. Marketing choices start as unknown.</p><div class="actions"><button class="btn">Save customer</button><button class="btn soft" formaction="{{ route('ra.customer-records.review') }}">Review matching contacts</button></div></form></div>
@endif
<div class="card"><div class="pagehead"><h2>Customer directory</h2><form method="GET"><div class="actions"><input type="search" name="q" value="{{ $q }}" placeholder="Name, phone or email" aria-label="Search customers"><button class="btn soft">Search</button></div></form></div>
<div class="table-wrap"><table><thead><tr><th>Name</th><th>Telephone</th><th>Email</th><th>Actions</th></tr></thead><tbody>
@forelse($customers as $c)
<tr id="customer-{{ $c->id }}"><td><b>{{ $c->name }}</b><div class="table-sub">Customer #{{ $c->id }}</div>@if(!empty($c->address))<div class="table-sub" style="white-space:pre-line">{{ $c->address }}</div>@endif<div class="table-sub">{{ $c->notes }}</div></td><td>{{ $c->phone ?: '—' }}</td><td>{{ $c->email ?: '—' }}@if($c->has_retail_account ?? false)<div class="table-sub">Verified storefront account</div>@if($canReadStorefront)<a href="{{ request()->fullUrlWithQuery(['storefront_customer'=>$c->id, 'history_page'=>1]) }}#storefront-history">View storefront requests</a>@endif
@endif</td><td>
@if($canEdit)
@php($editingThisCustomer = (int) old('customer_id') === (int) $c->id && !old('channel'))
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
@php($custLists = $custLists ?? \App\Services\RaPriceLists::lists((int) auth()->user()->ra_shop_id))
@if($custLists->isNotEmpty())<form method="POST" action="{{ route('ra.price-lists.assign', $c->id) }}" class="quick" style="margin-top:6px">@csrf<label class="sr-only" for="cpl-{{ $c->id }}">Price list for {{ $c->name }}</label><select id="cpl-{{ $c->id }}" name="price_list_id"><option value="">Counter default</option>@foreach($custLists as $pl)<option value="{{ $pl->id }}" @selected((int) ($c->price_list_id ?? 0) === (int) $pl->id)>{{ $pl->name }}</option>@endforeach</select><button class="btn small soft">Save price list</button></form>@endif
@endif
@else <span class="tiny">View only</span> @endif</td></tr>
@empty <tr><td colspan="4" class="empty">No customers found.</td></tr>@endforelse
</tbody></table></div><div class="pagination">{{ $customers->links() }}</div></div>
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
