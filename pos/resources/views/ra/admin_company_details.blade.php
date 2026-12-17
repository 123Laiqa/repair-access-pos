@extends('ra.layout')
@section('title','Company & legal details')
@section('topbar','Company & legal details')
@section('content')
<div class="pagehead"><div><div class="eyebrow">Super admin</div><h1>Company &amp; legal details</h1>
<p class="sub">The business behind Repair Access. The <a href="{{ route('ra.legal.terms') }}" target="_blank" rel="noopener">Terms of service</a> and <a href="{{ route('ra.legal.privacy') }}" target="_blank" rel="noopener">Privacy policy</a> show these details. Anything left empty shows “To be added”.</p></div></div>
@if(session('message'))<div class="notice success">{{ session('message') }}</div>@endif
@if($errors->any())<div class="notice">{{ $errors->first() }}</div>@endif
@if(!\App\Services\RaCompanyDetails::complete())<div class="notice" id="company-incomplete">The legal pages still show “To be added” for the company name, address or contact email.</div>@endif

<form method="POST" action="{{ route('ra.admin.company.update') }}">@csrf
<div class="card" id="company-legal"><h2>Company</h2>
<label for="legal_name">Company legal name</label><input id="legal_name" name="legal_name" maxlength="190" value="{{ old('legal_name', $d['legal_name']) }}" placeholder="Example Ltd">
<label for="registered_address">Registered address</label><textarea id="registered_address" name="registered_address" maxlength="500" rows="3">{{ old('registered_address', $d['registered_address']) }}</textarea>
<label for="company_number">Company number</label><input id="company_number" name="company_number" maxlength="20" value="{{ old('company_number', $d['company_number']) }}" placeholder="01234567">
<label for="ico_number">ICO registration number</label><input id="ico_number" name="ico_number" maxlength="20" value="{{ old('ico_number', $d['ico_number']) }}" placeholder="ZA123456">
</div>
<div class="card" id="company-contact"><h2>Public contact details</h2>
<p class="muted">Shown on the legal pages as the way to reach you about accounts and data.</p>
<label for="contact_email">Email</label><input id="contact_email" name="contact_email" type="email" maxlength="190" value="{{ old('contact_email', $d['contact_email']) }}">
<label for="contact_phone">Phone</label><input id="contact_phone" name="contact_phone" maxlength="40" value="{{ old('contact_phone', $d['contact_phone']) }}">
</div>
<div class="card" id="company-site"><h2>Sales website address</h2>
<p class="muted">Where the Features, Pricing and Demo links on the sign-up pages go, when the sales website is on a different address from the POS. Leave empty to keep those links on the POS address.</p>
<label for="sales_site_host">Sales website address</label><input id="sales_site_host" name="sales_site_host" maxlength="190" value="{{ old('sales_site_host', $d['sales_site_host']) }}" placeholder="example.co.uk">
</div>
<button class="btn" type="submit">Save details</button>
</form>
@endsection
