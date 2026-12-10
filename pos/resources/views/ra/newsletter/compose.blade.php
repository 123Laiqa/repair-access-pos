@extends('ra.layout')
@section('title','Write a marketing email')
@section('topbar','Newsletter')
@section('content')
<div class="pagehead"><div><div class="eyebrow">Marketing</div><h1>Write a marketing email</h1>
<p class="sub">Goes to {{ $count }} subscribed {{ $count===1?'address':'addresses' }}. Every email includes an unsubscribe link.
@if($sender) Sent from your Business Email mailbox <strong>{{ $sender }}</strong>, so replies arrive there.@else Replies go to your shop's contact email.@endif</p></div></div>
@if($errors->any())<ul role="alert">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>@endif
@if(!$sendOn)<p class="notice">Sending marketing emails is switched off for this POS.</p>@else
<form method="post" action="{{ route('ra.newsletter.send') }}" class="card">@csrf
<p><label>Subject <input name="subject" maxlength="150" required value="{{ old('subject') }}"></label></p>
<p><label>Message<br><textarea name="body" rows="12" maxlength="20000" required>{{ old('body') }}</textarea></label><br><small>Plain text. Your shop name and an unsubscribe link are added at the bottom.</small></p>
<p><label><input type="checkbox" name="confirm" value="1" required> I confirm these people agreed to receive marketing emails from this shop.</label></p>
<button class="btn" type="submit">Send to {{ $count }} {{ $count===1?'subscriber':'subscribers' }}</button> <a href="{{ route('ra.newsletter.index') }}">Cancel</a></form>
@endif
@endsection
