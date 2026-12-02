@extends('ra.layout')
@section('title','Wholesale Supplier Application')
@section('content')
<div style="max-width:970px;margin:auto">
 <div class="eyebrow">W26 · WHOLESALE MARKETPLACE / ONBOARDING PILOT</div>
 <h1>Wholesale Supplier Application</h1>
 <p style="color:#64748b">Apply as an existing approved Repair Access shop. Applications require human Superadmin review. Approval here does <strong>not</strong> publish items, enable checkout or activate payments/payouts.</p>
 @if(session('success'))<div class="notice success">{{ session('success') }}</div>@endif
 @if(session('error'))<div class="notice error">{{ session('error') }}</div>@endif
 @if($errors->any())<div class="notice error"><ul>@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif
 <section class="card" style="margin-top:22px">
 @if($application)
 <h2>Application #{{ $application->id }}</h2>
 <p><b>Status:</b> {{ ucfirst($application->status) }}</p>
 <p><b>Business:</b> {{ $application->business_name }}</p>
 <p><b>Products offered:</b> {{ $application->products_offered }}</p>
 @if($application->reviewed_at)<p><b>Reviewed:</b> {{ $application->reviewed_at }}</p>@endif
 @if($application->review_note)<p><b>Review note:</b> {{ $application->review_note }}</p>@endif
 <p style="color:#64748b">One application per shop. For corrections or a new review, contact platform support.</p>
 @else
 <h2>Submit business details</h2>
 <form method="POST" action="{{ route('ra.wholesale.application.submit') }}">@csrf
 <div class="form-grid">
 <label>Legal business name <input name="business_name" maxlength="180" required value="{{ old('business_name') }}"></label>
 <label>Registration number (optional) <input name="business_registration" maxlength="90" value="{{ old('business_registration') }}"></label>
 <label>Business contact email <input name="contact_email" type="email" maxlength="180" required value="{{ old('contact_email') }}"></label>
 <label>Phone (optional) <input name="phone" maxlength="60" value="{{ old('phone') }}"></label>
 </div>
 <label style="display:block;margin:15px 0">Products / categories you plan to supply
 <textarea name="products_offered" maxlength="800" rows="4" required>{{ old('products_offered') }}</textarea></label>
 <button class="btn btn-primary" type="submit">Submit for manual review</button>
 </form>
 @endif
 </section>
</div>
@endsection
