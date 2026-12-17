@extends('ra.layout')
@section('title', 'Review customer contacts')
@section('topbar', 'Customer records')
@section('content')
<div class="pagehead"><div><div class="eyebrow">Customer directory</div><h1>Review customer contacts</h1><p class="sub">Check matching records before saving. Existing sales, devices and requests stay with their current customer.</p></div><a class="btn soft" href="{{ route('ra.customers') }}">Back to customers</a></div>
<section class="card"><h2>{{ $customer ? 'Proposed changes to customer #'.$customer->id : 'Proposed customer' }}</h2>
<dl><dt>Name</dt><dd>{{ $proposed['name'] }}</dd><dt>Telephone</dt><dd>{{ $proposed['phone'] ?: 'Not supplied' }}</dd><dt>Email</dt><dd>{{ $proposed['email'] ?: 'Not supplied' }}</dd>
@if($proposed['address'])<dt>Address</dt><dd style="white-space:pre-line">{{ $proposed['address'] }}</dd>@endif
@if($proposed['notes'])<dt>Notes</dt><dd style="white-space:pre-line">{{ $proposed['notes'] }}</dd>@endif</dl>
</section>
<section class="card"><h2>Matching contacts ({{ count($matches) }})</h2>
<p>Email matches ignore letter case and surrounding spaces. Telephone matches ignore spaces, brackets, hyphens and dots. A country code is never guessed.</p>
@if($matches)
<p>These contacts may belong to the same person or may be shared. Open an existing record to use it, or explain why a separate customer is needed.</p>
@if(collect($matches)->contains(fn($match) => in_array('email', $match['fields'], true)))<p>If separate customers share an email, a verified storefront account cannot be uniquely linked to either customer here. Existing online account and request records are retained.</p>@endif
<div class="table-wrap"><table><thead><tr><th>Customer</th><th>Contacts</th><th>Match</th><th>Action</th></tr></thead><tbody>
@foreach($matches as $match)
<tr><td><b>{{ $match['customer']->name }}</b><div class="table-sub">Customer #{{ $match['customer']->id }}</div></td><td>{{ $match['customer']->phone ?: '—' }}<br>{{ $match['customer']->email ?: '—' }}</td><td>{{ implode(' and ', $match['fields']) }}</td><td><a class="btn small soft" href="{{ route('ra.customer-records.show', $match['customer']->id) }}">Use / review existing record</a></td></tr>
@endforeach
</tbody></table></div>
@else
<p>No matching email or telephone was found in this shop. Names alone are not used to decide that two customers are the same person.</p>
@endif
</section>
<section class="card"><h2>{{ $customer ? 'Save reviewed changes' : 'Save customer' }}</h2>
<form method="POST" action="{{ $customer ? route('ra.customers.update', $customer->id) : route('ra.customers.create') }}">@csrf
@if($customer) @method('PATCH') @endif
<input type="hidden" name="customer_id" value="{{ $customer->id ?? '' }}">
<input type="hidden" name="customer_request_key" value="{{ $requestKey }}">
<input type="hidden" name="customer_version" value="{{ $customerVersion }}">
<input type="hidden" name="duplicate_review" value="{{ $review }}">
@foreach($proposed as $field => $value)<input type="hidden" name="{{ $field }}" value="{{ $value }}">@endforeach
@if(!empty($customerSource))<input type="hidden" name="customer_source" value="{{ $customerSource }}">@endif
@if($matches)
<div class="field"><label for="duplicate-reason">Why are these separate customer records?</label><textarea id="duplicate-reason" name="duplicate_reason" required minlength="8" maxlength="1000" rows="3">{{ old('duplicate_reason') }}</textarea></div>
<p><label><input type="checkbox" name="duplicate_confirmed" value="1" required> I reviewed the matching records and confirmed that these details should be kept on a separate customer record.</label></p>
@endif
<button class="btn">{{ $matches && !$customer ? 'Save separate customer' : ($customer ? 'Save reviewed changes' : 'Save customer') }}</button>
@if($customer)<a class="btn soft" href="{{ route('ra.customer-records.show', $customer->id) }}">Keep current record</a>@endif
</form></section>
@endsection
