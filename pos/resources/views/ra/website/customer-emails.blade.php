@extends('ra.layout')
@section('title','Customer confirmation emails')
@section('topbar','Customer confirmation emails')
@section('content')
<div class="pagehead"><div><h1>Customer confirmation emails</h1>
<p class="sub">Choose which emails customers receive after using your website. Each confirmation includes the shop name, reference and request details.</p></div></div>
<p><a class="btn light" href="{{ route('ra.features.shop') }}">Manage Features</a> <a class="btn light" href="{{ route('ra.storefront.inbox') }}">Website requests</a></p>
@if(session('status'))<p class="notice" role="status">{{ session('status') }}</p>@endif
@if($errors->any())<div class="notice" role="alert">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
<div class="grid two">
@foreach($rows as $kind => $row)
@php($recover = old('kind') === $kind)
<section class="card"><h2>{{ $labels[$kind] }}</h2>
@if($kind==='quote')<p>The owner can send a saved revision from its preview or email a new quotation at issue.</p>@endif
@if($kind==='support')<p>Send a verified account holder a sign-in reminder when staff reply to their ticket. The ticket subject and reply stay in the customer account.</p>@endif
@if($kind==='dispatch')<p>Email the recorded tracking reference when staff dispatch a website delivery order.</p>@endif
@if($kind==='invoice')<p>Send an invoice summary when a website collection order has a linked POS sale and an issued invoice.</p>@endif
@if($kind==='refund')<p>Send the refunded amount after staff record settlement and the linked credit note for a website collection order.</p>@endif
@if($kind==='buy')<p>Applies to device and accessory collection orders.</p>@endif
<form method="POST" action="{{ route('ra.website.customer-emails.update',$kind) }}">
@csrf @method('PUT')
<input type="hidden" name="kind" value="{{ $kind }}"><input type="hidden" name="revision" value="{{ $recover ? old('revision') : $row['revision'] }}">
<label><input type="hidden" name="enabled" value="0"><input type="checkbox" name="enabled" value="1" @checked($recover ? old('enabled') : $row['enabled'])> Send this confirmation</label>
@if($kind==='quote')
<label><input type="hidden" name="issue_on_save" value="0"><input type="checkbox" name="issue_on_save" value="1" @checked($recover ? old('issue_on_save') : ($row['issue_on_save'] ?? false))> Email quotations when issued</label>
@endif
<p><label for="prefix-{{ $kind }}">Subject prefix (optional)</label><br>
<input id="prefix-{{ $kind }}" name="subject_prefix" maxlength="70" value="{{ $recover ? old('subject_prefix') : $row['subject_prefix'] }}"></p>
<p><label for="message-{{ $kind }}">Message from your shop (optional)</label><br>
<textarea id="message-{{ $kind }}" name="message" rows="4" maxlength="700">{{ $recover ? old('message') : $row['message'] }}</textarea></p>
<button class="btn" type="submit">Save {{ strtolower($labels[$kind]) }} email</button>
</form></section>
@endforeach
</div>
@endsection
