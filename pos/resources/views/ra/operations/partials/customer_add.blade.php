@if($canEdit)
@php $creatingCustomer = !old('customer_id') && !old('channel'); @endphp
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
<div class="field"><label for="raNewCustomerSource">How did this customer first find you?</label><select id="raNewCustomerSource" name="customer_source"><option value="">Unknown</option>@foreach(\App\Services\Customers\RaCustomerSources::choices() as $value => $label)<option value="{{ $value }}" @selected(($creatingCustomer ? old('customer_source') : null) === $value)>{{ $label }}</option>@endforeach</select><p class="tiny">Leave Unknown if you are not sure. Website and App are set only when the customer comes through them.</p></div>
@endif</div><p class="tiny">Matching email or telephone details must be reviewed before creating a separate record. Marketing choices start as unknown.</p><div class="actions"><button class="btn">Save customer</button><button class="btn soft" formaction="{{ route('ra.customer-records.review') }}">Review matching contacts</button></div></form></div>
@endif
