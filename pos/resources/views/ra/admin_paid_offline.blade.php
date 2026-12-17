@extends('ra.layout')
@section('title','Paid offline customers')
@section('topbar','Paid offline customers')
@section('content')
<div class="pagehead"><div><div class="eyebrow">Super admin · <a href="{{ route('ra.admin.billing') }}">Commissions &amp; billing</a></div><h1>Paid offline customers</h1>
<p class="sub">Customers who pay you outside the system. A listed domain signs up without the online card step, and a shop with Paid offline on is never charged automatically.</p></div></div>
@if(session('message'))<div class="notice success">{{ session('message') }}</div>@endif
@if($errors->any())<div class="notice">{{ $errors->first() }}</div>@endif

<div class="card" id="offline-list"><h2>Listed customers</h2>
@if(!count($rows))<p class="muted">No one is listed yet.</p>@else
<table class="table"><thead><tr><th>Domain</th><th>Email</th><th>Shop</th><th>Paid offline</th><th>Note</th><th></th></tr></thead><tbody>
@foreach($rows as $row)
<tr id="offline-{{ $row->id }}"><td>{{ $row->domain ?? '—' }}</td><td>{{ $row->email ?: 'No email set: not usable at signup' }}</td>
<td>@if($row->ra_shop_id){{ $row->shop_name }}@if($row->used_at) <span class="muted">(signed up {{ \Carbon\Carbon::parse($row->used_at)->timezone('Europe/London')->format('j M Y') }})</span>@endif @else <span class="muted">Not signed up yet</span>@endif</td>
<td>{{ $row->enabled ? 'On' : 'Off' }}</td><td>{{ $row->note }}</td>
<td><form method="POST" action="{{ route('ra.admin.billing.offline.entry', $row->id) }}">@csrf<input type="hidden" name="enabled" value="{{ $row->enabled ? 0 : 1 }}">
<button class="btn light" type="submit">{{ $row->enabled ? 'Turn off' : 'Turn on' }}</button></form></td></tr>
@endforeach
</tbody></table>
<p class="muted">Turning Paid offline off for a shop means the normal billing run collects from the shop's saved card. A shop with no card is asked to add one.</p>
@endif</div>

<div class="card" id="offline-add"><h2>List a customer before they sign up</h2>
<p class="muted">Their signup skips the card step only when both the domain and their verified email match. Each listing lets one shop through. For a shop that is already on Repair Access, turn Paid offline on for that shop instead.</p>
<form method="POST" action="{{ route('ra.admin.billing.offline.add') }}">@csrf
<label>Main domain</label><input name="domain" placeholder="yourshop.co.uk" required>
<label>Owner's email</label><input name="email" type="email" required placeholder="owner@yourshop.co.uk">
<label>Note</label><input name="note" maxlength="255">
<button class="btn" type="submit">List as Paid offline</button></form></div>

@if(count($shops))
<div class="card" id="offline-shop"><h2>Turn on for a shop that already exists</h2>
<form method="POST" action="{{ route('ra.admin.billing.offline.shop') }}">@csrf<input type="hidden" name="enabled" value="1">
<label>Shop</label><select name="shop">@foreach($shops as $s)<option value="{{ $s->id }}">{{ $s->name }}</option>@endforeach</select>
<button class="btn light" type="submit">Turn on Paid offline</button></form></div>
@endif
@endsection
