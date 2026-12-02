@extends('ra.layout')
@section('title','Trade Invoice Issuer Configuration')
@section('topbar','Trade finance · Issuer settings')
@section('content')
<div class="pagehead"><div><div class="eyebrow">T17 / PHASE 4A</div><h1>Invoice Issuer Settings</h1><p class="sub">Superadmin only. Store issuer identities for review. This screen cannot issue invoices, apply VAT, debit anyone or allocate an invoice number.</p></div><a class="btn light" href="{{ route('ra.trade.finance.preview') }}">Invoice previews</a></div>
@if(session('message'))<div class="notice success">{{session('message')}}</div>@endif
@if($errors->any())<div class="notice error"><strong>Please correct:</strong><ul>@foreach($errors->all() as $error)<li>{{$error}}</li>@endforeach</ul></div>@endif
<div class="card"><h2>Issuer identity — draft / unverified</h2><p class="muted">Use the actual invoice issuer: Repair Access legal entity for platform fees, or each provider's legal business for provider-to-shop invoices. Do not invent details. VAT status is factual, not a tax calculation switch.</p>
<form method="POST" action="{{route('ra.trade.finance.issuers.store')}}">@csrf
<div class="form-grid">
<div><label>Issuer type</label><select name="scope" id="t17-issuer-scope"><option value="platform">Repair Access platform</option><option value="provider" {{old('scope')==='provider'?'selected':''}}>Approved trade provider</option></select></div>
<div id="t17-issuer-provider"><label>Provider</label><select name="provider_application_id"><option value="">Choose provider</option>@foreach($providers as $p)<option value="{{$p->id}}" {{(string)old('provider_application_id')===(string)$p->id?'selected':''}}>{{$p->business_name}} (#{{$p->id}})</option>@endforeach</select></div>
<div><label>Registered legal company/business name</label><input name="legal_name" value="{{old('legal_name')}}" maxlength="200" required></div>
<div><label>Trading name (optional)</label><input name="trading_name" value="{{old('trading_name')}}" maxlength="200"></div>
<div class="field full"><label>Registered/business address</label><textarea name="registered_address" maxlength="1000" required>{{old('registered_address')}}</textarea></div>
<div><label>Company registration number (if applicable)</label><input name="company_number" value="{{old('company_number')}}" maxlength="48"></div>
<div><label>VAT registration status</label><select name="vat_status"><option value="unknown">Not yet confirmed</option><option value="registered" {{old('vat_status')==='registered'?'selected':''}}>VAT registered</option><option value="not_registered" {{old('vat_status')==='not_registered'?'selected':''}}>Not VAT registered</option></select></div>
<div><label>VAT number (registered only)</label><input name="vat_number" value="{{old('vat_number')}}" maxlength="32"></div>
<div><label>Reserved invoice prefix (e.g. RA-COM)</label><input name="invoice_prefix" value="{{old('invoice_prefix')}}" maxlength="24" pattern="[A-Z0-9-]+" required></div>
</div>
<p class="muted">Saving these details does <strong>not</strong> verify legal identity, reserve a unique invoice sequence, create an invoice, or change tax treatment. Confirm legal details independently before enabling issuance.</p><button class="btn" type="submit">Save unverified issuer details</button></form></div>
<div class="card"><h2>Saved issuer settings</h2><div class="table-wrap"><table><thead><tr><th>Issuer scope</th><th>Legal name</th><th>VAT</th><th>Prefix</th><th>Issuance</th></tr></thead><tbody>@forelse($settings as $s)<tr><td>{{$s->scope_key}}</td><td>{{$s->legal_name}}</td><td>{{$s->vat_status}}</td><td>{{$s->invoice_prefix}}</td><td><span class="pill pending">Disabled — unverified</span></td></tr>@empty<tr><td colspan="5">No issuer details configured yet.</td></tr>@endforelse</tbody></table></div></div>
<script>(function(){var s=document.getElementById('t17-issuer-scope'),p=document.getElementById('t17-issuer-provider');function sync(){p.style.display=s.value==='provider'?'block':'none';}s.addEventListener('change',sync);sync();})();</script>
@endsection
