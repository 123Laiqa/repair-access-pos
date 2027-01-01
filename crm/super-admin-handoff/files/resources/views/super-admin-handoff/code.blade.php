<!doctype html>
<html lang="en">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Open Super Admin</title></head>
<body><main>
<h1>Open {{ $page }}</h1>
<p>Copy the one-time code below. Open Super Admin in a new tab. If prompted, sign in there with your existing account and authenticator, then open the handover page again and paste the code. This code expires within three minutes; if needed, return here to request another. It is not a login credential and cannot replace two-step sign-in.</p>
<label for="handover-code">One-time code</label>
<input id="handover-code" readonly value="{{ $code }}" autocomplete="off" spellcheck="false" aria-label="One-time code">
<p><a href="{{ $operator }}" target="_blank" rel="noopener noreferrer">Open Super Admin handover</a></p>
<a href="{{ route('crm.super-admin') }}">Back to Super Admin menu</a>
</main></body></html>
