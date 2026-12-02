@extends('ra.layout')
@section('content')
<div style="max-width:850px;margin:25px auto;padding:20px;background:#fff;border-radius:14px">
 <h1>VAT Settings</h1>
 <p>Owner-only settings used with the branch settings when pricing a new Retail sale and saving its document. Issued sale and credit-document snapshots retain the details recorded when they were created.</p>
 @if(session('message'))<p style="color:green">{{ session('message') }}</p>@endif
 @if($errors->any())<div style="color:#a00">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
 <form method="POST" action="{{ route('ra.tax.settings.save') }}">@csrf
 <p><label>VAT registration status<br><select name="vat_registration_status" required>
 @foreach(['pending_review'=>'Pending accountant review','unregistered'=>'Not VAT registered','registered'=>'VAT registered'] as $value=>$label)
 <option value="{{ $value }}" @selected(old('vat_registration_status',$settings->vat_registration_status??'pending_review')===$value)>{{ $label }}</option>
 @endforeach</select></label></p>
 <p><label>VAT registration number (optional)<br><input name="vat_number" maxlength="32" value="{{ old('vat_number',$settings->vat_number??'') }}"></label></p>
 <p><label>Default VAT rate (stored preference)<br><select name="default_vat_rate">
 @foreach([0,5,20] as $rate)<option value="{{ $rate }}" @selected((float)old('default_vat_rate',$settings->default_vat_rate??20)==$rate)>{{ $rate }}%</option>@endforeach
 </select></label></p>
 <p>Standard Retail items use their product VAT rates. This stored default does not replace those rates. Matching shop and branch settings for an unregistered business make new Retail sales use zero VAT.</p>
 <p><label><input type="checkbox" name="margin_scheme_enabled" value="1" @checked(old('margin_scheme_enabled',$settings->margin_scheme_enabled??false))> Enable margin-scheme eligibility checks for new Retail sales</label></p>
 <p>Margin calculation also requires registered shop and branch settings, the branch margin treatment, an eligible serialized item and approved item-level evidence. This switch does not approve an item or change an existing sale.</p>
 <p><label>Accountant notes<br><textarea name="notes" rows="4" maxlength="1000">{{ old('notes',$settings->notes??'') }}</textarea></label></p>
 <button type="submit" style="background:#1677e8;color:#fff;padding:10px 18px;border:0;border-radius:8px">Save preferences</button>
 </form>
 <p style="margin-top:22px">Record the actual shop VAT details and review the matching branch settings before using them. Saving these settings does not verify registration or scheme eligibility and does not submit a VAT return.</p>
 <p><a href="{{ route('ra.tax.branch.index') }}">Branch VAT Settings</a> · <a href="{{ route('ra.tax.review') }}">Back to VAT Review</a></p>
</div>
@endsection
