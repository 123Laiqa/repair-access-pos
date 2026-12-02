@extends('ra.layout')
@section('content')
<div style="max-width:900px;margin:25px auto;padding:22px;background:#fff;border-radius:14px">
<h1>Branch VAT Settings</h1>
<p>These settings are checked against the shop settings when pricing a new Retail sale. Conflicting registration and treatment settings can block checkout. Issued sale and credit-document snapshots retain the details recorded when they were created.</p>
@if(session('message'))<p style="color:green">{{ session('message') }}</p>@endif
@if($errors->any())<div style="color:#b00020">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
<form method="GET" action="{{ route('ra.tax.branch.index') }}"><label>Select branch <select name="branch" onchange="this.form.submit()">@foreach($branches as $b)<option value="{{ $b->id }}" @selected($selected==$b->id)>{{ $b->name }}</option>@endforeach</select></label></form>
@if($selected)
<form method="POST" action="{{ route('ra.tax.branch.save') }}">@csrf
<input type="hidden" name="ra_branch_id" value="{{ $selected }}">
<p><label>VAT registration status <select name="vat_registration_status">@foreach(['pending_review'=>'Pending accountant review','unregistered'=>'Not VAT registered','registered'=>'VAT registered'] as $k=>$v)<option value="{{ $k }}" @selected(old('vat_registration_status',$settings->vat_registration_status??'pending_review')===$k)>{{ $v }}</option>@endforeach</select></label></p>
<p><label>VAT number (optional) <input name="vat_number" maxlength="32" value="{{ old('vat_number',$settings->vat_number??'') }}"></label></p>
<p><label>Default VAT rate (stored preference) <select name="default_vat_rate">@foreach([0,5,20] as $r)<option value="{{ $r }}" @selected((float)old('default_vat_rate',$settings->default_vat_rate??20)==$r)>{{ $r }}%</option>@endforeach</select></label></p>
<p>Standard Retail items use their product VAT rates. This stored default does not replace those rates. Matching shop and branch settings for an unregistered business make new Retail sales use zero VAT.</p>
<p><label>Branch tax treatment <select name="tax_treatment">@foreach(['pending_review'=>'Pending accountant review','standard'=>'Standard VAT','margin_preparation'=>'Second-hand margin scheme (approved items only)','not_registered'=>'Not VAT registered'] as $k=>$v)<option value="{{ $k }}" @selected(old('tax_treatment',$settings->tax_treatment??'pending_review')===$k)>{{ $v }}</option>@endforeach</select></label></p>
<p>Margin calculation also requires the shop margin switch, registered shop and branch settings, an eligible serialized item and approved item-level evidence. Selecting this treatment does not approve an item or change an existing sale.</p>
<p><label>Accountant notes <textarea name="notes" rows="4" maxlength="1000">{{ old('notes',$settings->notes??'') }}</textarea></label></p>
<button type="submit" style="background:#1677e8;color:white;border:0;border-radius:8px;padding:12px 18px">Save branch preferences</button>
</form>
@endif
<p>Record the actual branch details and check them against the shop settings before use. Saving these settings does not verify registration or scheme eligibility and does not submit a VAT return.</p>
<p><a href="{{ route('ra.tax.settings') }}">Shop VAT Settings</a> · <a href="{{ route('ra.tax.review') }}">VAT Review</a></p>
</div>
@endsection
