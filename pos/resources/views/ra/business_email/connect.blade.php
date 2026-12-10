@extends('ra.layout')
@section('title','Connect a mailbox')
@section('topbar','Business Email')
@section('content')
<div class="pagehead"><div><div class="eyebrow">Business Email</div><h1>Connect a mailbox</h1>
<p class="sub">Use the details your email provider gives for mail apps. The POS checks it can log in before saving, and keeps the password encrypted. Only secure (SSL or STARTTLS) connections are accepted.</p></div></div>
<form method="post" action="{{ route('ra.email.connect.store') }}" class="card" autocomplete="off">@csrf
<div class="form-grid" style="display:grid;grid-template-columns:1fr 1fr;gap:14px">
<div><label for="email">Email address</label><input id="email" name="email" type="email" required maxlength="190" value="{{ old('email') }}" placeholder="hello@yourshop.co.uk"></div>
<div><label for="display_name">Name people see (optional)</label><input id="display_name" name="display_name" maxlength="120" value="{{ old('display_name') }}" placeholder="Your Shop"></div>
<div><label for="username">Username</label><input id="username" name="username" required maxlength="190" value="{{ old('username') }}" placeholder="Usually the full email address"></div>
<div><label for="password">Password</label><input id="password" name="password" type="password" required maxlength="300" autocomplete="new-password"></div>
</div>
<hr class="separator"><h2>Incoming mail (IMAP)</h2>
<div style="display:grid;grid-template-columns:2fr 1fr 1fr;gap:14px">
<div><label for="imap_host">Server</label><input id="imap_host" name="imap_host" required maxlength="190" value="{{ old('imap_host') }}" placeholder="mail.yourshop.co.uk"></div>
<div><label for="imap_port">Port</label><input id="imap_port" name="imap_port" type="number" required value="{{ old('imap_port',993) }}"></div>
<div><label for="imap_encryption">Security</label><select id="imap_encryption" name="imap_encryption"><option value="ssl" @selected(old('imap_encryption','ssl')==='ssl')>SSL/TLS (993)</option><option value="starttls" @selected(old('imap_encryption')==='starttls')>STARTTLS (143)</option></select></div>
</div>
<hr class="separator"><h2>Outgoing mail (SMTP)</h2>
<div style="display:grid;grid-template-columns:2fr 1fr 1fr;gap:14px">
<div><label for="smtp_host">Server</label><input id="smtp_host" name="smtp_host" required maxlength="190" value="{{ old('smtp_host') }}" placeholder="mail.yourshop.co.uk"></div>
<div><label for="smtp_port">Port</label><input id="smtp_port" name="smtp_port" type="number" required value="{{ old('smtp_port',465) }}"></div>
<div><label for="smtp_encryption">Security</label><select id="smtp_encryption" name="smtp_encryption"><option value="ssl" @selected(old('smtp_encryption','ssl')==='ssl')>SSL/TLS (465)</option><option value="starttls" @selected(old('smtp_encryption')==='starttls')>STARTTLS (587)</option></select></div>
</div>
<p class="actions" style="margin-top:18px"><button class="btn" type="submit">Check and connect</button> <a class="btn light" href="{{ route('ra.email.index') }}">Cancel</a></p>
</form>
@endsection
