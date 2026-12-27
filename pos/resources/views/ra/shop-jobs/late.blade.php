@extends('ra.layout')
@section('title','Late repair messages')
@section('topbar','Late repair messages')
@section('content')
@include('ra.shop-jobs._style')
<div class="sj">
<div><h1>Late repair messages</h1><p>These repairs are past the date you promised. Read the message, change it if you like, then tap Send.</p></div>
@if(($own = \App\Services\ShopJobs\ShopJobs::ownAddress((int) auth()->user()->ra_shop_id)) !== null)<div class="notice" role="note">You are trying these out. Every message goes to {{ $own ?: 'nobody, because this shop has no email address' }}, never to a customer.</div>@endif
@forelse($drafts as $d)
<section class="card"><div><h2>{{ trim($d->repair->device_brand.' '.$d->repair->device_model) ?: 'Repair' }} <small class="muted">RA-R{{ $d->repair->id }}</small></h2>
<p>{{ $d->customer->name ?? 'No customer' }}. Promised for {{ \Carbon\Carbon::parse($d->repair->due_date)->format('l j F') }}.</p></div>
<form method="POST" action="{{ route('ra.shop_jobs.answer', $d->id) }}" style="display:grid;gap:14px">@csrf
@if($d->customer && filter_var($own ?? (string) $d->customer->email, FILTER_VALIDATE_EMAIL))
<label class="f">Message to {{ $own ?? $d->customer->email }}<textarea name="text" maxlength="3000" required>{{ $d->text }}</textarea></label>
<label class="f">New date (optional)<small>We add it to the message and save it on the repair.</small><input type="date" name="date" min="{{ now('Europe/London')->toDateString() }}"></label>
<div class="acts"><button class="btn primary" name="do" value="send">Send</button><button class="btn light" name="do" value="skip" formnovalidate>Not needed</button></div>
@else
<p class="off">No email address for this customer.@if($d->customer?->phone) Call them on <a href="tel:{{ preg_replace('/[^0-9+]/', '', $d->customer->phone) }}">{{ $d->customer->phone }}</a>.@endif</p>
<div class="acts"><button class="btn light" name="do" value="skip">Done</button></div>
@endif
</form></section>
@empty<section class="card"><p>No late repairs. Nothing to send.</p></section>
@endforelse
</div>
@endsection
