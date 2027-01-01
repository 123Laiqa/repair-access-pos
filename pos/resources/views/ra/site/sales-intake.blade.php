<!doctype html><html lang="en"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow"><title>Contact Repair Access</title>
<main style="max-width:36rem;margin:2rem auto;padding:1rem;font:1rem system-ui">
<h1>{{ $kind === 'demo' ? 'Request a demo' : 'Send an enquiry' }}</h1>
<p>Tell us what your business needs. This is a request for our team to respond, not a subscription or marketing sign-up.</p>
@if ($errors->any()) <ul role="alert">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>@endif
<form method="POST" action="{{ route('ra.sales.intake.submit') }}">@csrf
<p><label>Business name<br><input name="business" maxlength="160" required value="{{ old('business') }}"></label></p>
<p><label>Your name<br><input name="contact" maxlength="100" required value="{{ old('contact') }}"></label></p>
<p><label>Contact email<br><input type="email" name="email" maxlength="190" required value="{{ old('email') }}"></label></p>
<p><label>Phone (optional)<br><input type="tel" name="phone" maxlength="40" value="{{ old('phone') }}"></label></p>
<p><label>What would you like to discuss?<br><textarea name="message" maxlength="1500" rows="6" required>{{ old('message') }}</textarea></label></p>
<div hidden aria-hidden="true"><label>Leave blank<input name="website" tabindex="-1" autocomplete="off"></label></div>
<p>Please do not include passwords, payment details or customer records. See our <a href="{{ url('/privacy') }}">privacy notice</a>.</p>
<button type="submit">Send request</button></form></main></html>
