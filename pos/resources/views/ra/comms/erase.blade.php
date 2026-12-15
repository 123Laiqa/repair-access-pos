@extends('ra.layout')
@section('title','Erase customer')
@section('topbar','Erase customer')
@section('content')
<div class="page-head"><div><div class="eyebrow">UK GDPR REQUEST</div><h1>Erase {{ $customer->erased_at ? 'customer' : $customer->name }}</h1>
<p class="muted">Use this when a customer asks you to delete their personal data. It can’t be undone.</p></div></div>
@if(session('message'))<div class="alert success">{{ session('message') }}</div>@endif
@if($errors->any())<div class="alert danger">{{ $errors->first() }}</div>@endif
<div class="card"><h2>What will be removed</h2><ul>@foreach($erase as $label => $n)<li>{{ $label }} ({{ $n }})</li>@endforeach</ul>
<h2>What is kept</h2><ul>@forelse($keep as $label => $n)<li>{{ $label }} ({{ $n }})</li>@empty<li>Nothing else is linked.</li>@endforelse</ul>
<p class="muted">UK tax law requires sales and invoices to be kept for six years, so they stay without the customer’s contact details.</p></div>
@if($blockers)
<div class="card"><h2>Can’t erase yet</h2><ul>@foreach($blockers as $b)<li>{{ $b }}</li>@endforeach</ul></div>
@else
<div class="card"><h2>Confirm</h2><form method="POST" action="{{ route('ra.customers.erase.do', $customer->id) }}">@csrf
<label>Request reference (email subject, letter or ticket) <input name="request_reference" minlength="3" maxlength="120" required></label>
<label>Date the request arrived <input type="date" name="request_received_on" required></label>
<label>Type ERASE to confirm <input name="confirm" required pattern="ERASE"></label>
<button class="btn danger" type="submit">Erase personal data</button></form></div>
@endif
@endsection
