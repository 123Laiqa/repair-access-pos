@extends('ra.layout')
@section('title', 'Customer record')
@section('topbar', 'Customer contacts and choices')
@section('content')
@php $mergedInto = \Illuminate\Support\Facades\Schema::hasColumn('ra_customers', 'merged_into_id') ? \Illuminate\Support\Facades\DB::table('ra_customers')->where('id', $customer->id)->value('merged_into_id') : null; @endphp
@if($mergedInto)<div class="alert">This record was merged into <a href="{{ route('ra.customer-records.show', $mergedInto) }}">customer #{{ $mergedInto }}</a>. Its repairs and sales are there now.</div>@endif
<div class="pagehead"><div><div class="eyebrow">Customer #{{ $customer->id }}</div><h1>{{ $customer->name }}</h1><p class="sub">This customer record is shared within your shop. Select this existing customer when booking or checking out; its sales and devices keep the same identity.</p></div><div class="actions"><a class="btn" href="{{ route('ra.checkout', ['customer_id' => $customer->id]) }}">Start a sale for this customer</a>@if(\App\Services\RaCustomerErasure::available() && auth()->user()?->ra_role === 'owner') <a class="btn light" href="{{ route('ra.customers.erase', $customer->id) }}">Erase personal data</a>@endif @if($hasStorefrontHistoryLink)
<a class="btn soft" href="{{ route('ra.customers', ['storefront_customer' => $customer->id]) }}#storefront-history">View storefront requests</a>
@endif
<a class="btn soft" href="{{ route('ra.customers') }}">Customer directory</a></div></div>
<section class="card"><h2>Customer details</h2>
<form method="POST" action="{{ route('ra.customers.update', $customer->id) }}">@csrf @method('PATCH')
<input type="hidden" name="customer_id" value="{{ $customer->id }}">
<input type="hidden" name="customer_request_key" value="{{ old('channel') ? (string) \Illuminate\Support\Str::uuid() : old('customer_request_key', (string) \Illuminate\Support\Str::uuid()) }}">
<input type="hidden" name="customer_version" value="{{ old('channel') ? $customerVersion : old('customer_version', $customerVersion) }}">
<div class="form-grid">
<div class="field"><label for="customer-name">Name *</label><input id="customer-name" name="name" value="{{ old('name', $customer->name) }}" maxlength="160" required></div>
<div class="field"><label for="customer-phone">Telephone</label><input id="customer-phone" name="phone" value="{{ old('phone', $customer->phone) }}" maxlength="40"></div>
@if(\App\Services\RaCustomerRecords::numbersEnabled())
<div class="field"><label for="customer-mobile">Mobile (for texts)</label><input id="customer-mobile" name="mobile" value="{{ old('mobile', $customer->mobile ?? '') }}" maxlength="40" inputmode="tel"></div>
<div class="field"><label for="customer-whatsapp">WhatsApp number (if different)</label><input id="customer-whatsapp" name="whatsapp" value="{{ old('whatsapp', $customer->whatsapp ?? '') }}" maxlength="40" inputmode="tel"><p class="tiny">Leave blank to use the mobile, or the telephone if there's no mobile.</p></div>
@endif
<div class="field"><label for="customer-email">Email</label><input id="customer-email" name="email" type="email" value="{{ old('email', $customer->email) }}" maxlength="255"></div>
<div class="field"><label for="customer-address">Address (optional)</label><textarea id="customer-address" name="address" maxlength="2000" rows="3">{{ old('address', $customer->address) }}</textarea></div>
<div class="field"><label for="customer-notes">Notes</label><textarea id="customer-notes" name="notes" maxlength="2000" rows="3">{{ old('notes', $customer->notes) }}</textarea></div>
@if(\App\Services\RaCustomerRecords::sourcesAvailable())
<div class="field" id="customer-source"><span class="label">Customer source</span>
@if(!empty($customer->first_source))<p><b>{{ \App\Services\RaCustomerRecords::sourceLabel($customer->first_source) }}</b>@if($customer->first_source_recorded_at)<span class="table-sub"> · recorded {{ \Illuminate\Support\Carbon::parse($customer->first_source_recorded_at)->format('j M Y') }}</span>@endif</p><p class="tiny">This is how the customer first came to the shop. It stays the same on later visits, bookings and sales.</p>
@else<p><b>Unknown</b></p><label for="customer-source-select" class="tiny">If you know how they first found you, choose it once:</label><select id="customer-source-select" name="customer_source"><option value="">Unknown</option>@foreach(\App\Services\Customers\RaCustomerSources::choices() as $value => $label)<option value="{{ $value }}" @selected(old('customer_source') === $value)>{{ $label }}</option>@endforeach</select>
@endif</div>
@endif
</div><div class="actions"><button class="btn">Save changes</button><button class="btn soft" formaction="{{ route('ra.customer-records.review') }}">Review matching contacts</button></div>
</form></section>
@include('ra.customer-tools._customer')
@if($matches->total())
<section class="card" id="customer-matches"><h2>Other records with matching contacts ({{ $matches->total() }})</h2><p>Matching contact details do not prove that two people are the same person. Records are kept separate.</p>
<div class="table-wrap"><table><thead><tr><th>Customer</th><th>Contacts</th><th>Matching field</th></tr></thead><tbody>
@foreach($matches as $match)<tr><td><a href="{{ route('ra.customer-records.show', $match['customer']->id) }}">{{ $match['customer']->name }} · #{{ $match['customer']->id }}</a></td><td>{{ $match['customer']->phone ?: '—' }}<br>{{ $match['customer']->email ?: '—' }}</td><td>{{ implode(' and ', $match['fields']) }}</td></tr>@endforeach
</tbody></table></div>{{ $matches->fragment('customer-matches')->links() }}</section>
@endif
<section class="card" id="marketing-summary"><h2>Marketing at a glance</h2><p>@foreach($choices as $channel => $choice)<span class="badge">{{ str_replace('Marketing ', '', $choice['label']) }}: {{ $choice['decision'] === 'granted' ? 'On' : 'Off' }}</span> @endforeach</p><p class="tiny">To switch a channel on or off, record the customer's choice below. Repair updates, receipts and reminders are not affected.</p></section>
<section class="card"><h2>Optional marketing choices</h2><p>Record only a choice the customer has explicitly made, with how it was received and what they agreed to. Creating a customer never opts them in.</p><p>These choices do not send messages. Receipt/order messages and existing repair-status email choices are managed separately.</p>
@if(in_array(auth()->user()->ra_role, ['owner', 'manager'], true))<a href="{{ route('ra.repair_email.index') }}">Manage existing repair-status email choices</a>@endif
</section>
@foreach($choices as $channel => $choice)
<section class="card" id="{{ $channel }}"><h2>{{ $choice['label'] }}</h2><p><b>{{ $choice['label_status'] }}</b></p><p>Contact: {{ $choice['contact'] ?: 'Not supplied' }}</p>
@if($choice['decision'] === 'unknown')<p>No agreement is recorded for this current contact.</p>@endif
<form method="POST" action="{{ route('ra.customer-records.consent', $customer->id) }}">@csrf
<input type="hidden" name="channel" value="{{ $channel }}">
<input type="hidden" name="customer_request_key" value="{{ old('channel') === $channel ? old('customer_request_key', $choice['request_key']) : $choice['request_key'] }}">
<input type="hidden" name="choice_version" value="{{ $choice['version'] }}">
<div class="form-grid">
<div class="field"><label for="decision-{{ $channel }}">Customer’s stated choice *</label><select id="decision-{{ $channel }}" name="decision" required><option value="">Choose the customer’s response</option>@foreach($decisions as $value => $label)<option value="{{ $value }}" @selected(old('channel') === $channel && old('decision') === $value)>{{ $label }}</option>@endforeach</select></div>
<div class="field"><label for="method-{{ $channel }}">How was this choice received? *</label><select id="method-{{ $channel }}" name="evidence_method" required><option value="">Choose a method</option>@foreach($methods as $value => $label)<option value="{{ $value }}" @selected(old('channel') === $channel && old('evidence_method') === $value)>{{ $label }}</option>@endforeach</select></div>
<div class="field"><label for="purpose-{{ $channel }}">Specific marketing wording / purpose agreed</label><textarea id="purpose-{{ $channel }}" name="purpose_statement" maxlength="2000" rows="3">{{ old('channel') === $channel ? old('purpose_statement') : '' }}</textarea><p class="tiny">Required when recording agreement. Use the wording or purpose the customer actually agreed to.</p></div>
<div class="field"><label for="reason-{{ $channel }}">Evidence or reason *</label><textarea id="reason-{{ $channel }}" name="reason" required minlength="8" maxlength="2000" rows="3">{{ old('channel') === $channel ? old('reason') : '' }}</textarea><p class="tiny">Record the customer’s request or a reference to their written choice.</p></div>
</div><p><label><input type="checkbox" name="customer_attestation" value="1" required> I am recording this customer’s explicit choice for the contact shown above.</label></p><button class="btn">Record customer choice</button>
</form></section>
@endforeach
<section class="card" id="customer-history"><h2>Recorded history</h2><p>Earlier choices and customer changes remain available after a withdrawal or contact change.</p>
<div class="table-wrap"><table><thead><tr><th>Recorded</th><th>Action</th><th>Evidence</th><th>Recorded by</th></tr></thead><tbody>
@forelse($history as $event)
<tr><td>{{ $event->created_at }}</td><td>{{ ['customer.created'=>'Customer created','customer.updated'=>'Customer updated','customer.contact_changed'=>'Contact changed; choice reset to unknown','customer.marketing_choice_recorded'=>'Customer choice recorded'][$event->event] ?? 'Customer record event' }}
@if($event->channel)<div class="table-sub">{{ \App\Services\RaCustomerRecords::CHANNELS[$event->channel]['label'] ?? 'Contact channel' }} · {{ $decisions[$event->decision] ?? 'Not recorded / unknown' }}</div>@endif</td>
<td>@if($event->contact_value)<div>{{ $event->contact_value }}</div>@endif @if($event->purpose_statement)<div style="white-space:pre-line">{{ $event->purpose_statement }}</div>@endif
@if($event->reason)<div style="white-space:pre-line">{{ $event->reason }}</div>@endif @if(isset($methods[$event->evidence_method]))<div class="table-sub">{{ $methods[$event->evidence_method] }}</div>@endif</td><td>{{ $event->actor_name }}</td></tr>
@empty<tr><td colspan="4">No customer review or marketing choice has been recorded. Legacy choices remain unknown.</td></tr>@endforelse
</tbody></table></div>{{ $history->fragment('customer-history')->links() }}</section>
@include('ra.notify._customer_prefs')
@endsection
