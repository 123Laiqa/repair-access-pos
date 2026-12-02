@extends('ra.layout')
@section('title','Trade Coverage & Terms')
@section('topbar','Trade provider coverage and terms')
@section('content')
<div class="pagehead"><div><div class="eyebrow">T04 / T06</div><h1>Trade Coverage & Terms</h1><p class="sub">{{ $application->business_name }} — Configure service-area information and terms for other shops.</p></div><a class="btn light" href="{{ route('ra.trade.services.manage',$application->id) }}">Trade services</a></div>
@if(session('message'))<div class="notice success">{{ session('message') }}</div>@endif
@if($errors->any())<div class="card" style="border-color:#da7070;color:#a32727">{{ $errors->first() }}</div>@endif
<div class="card">
<p class="muted">Coverage is informational until postcode-matching and booking eligibility are separately verified. No current bookings, service prices or delivery methods change here.</p>
<form action="{{ route('ra.trade.coverage.save',$application->id) }}" method="POST">@csrf
<label>Workshop postcode (verified application)</label><p>{{ $application->postcode }} — {{ $application->city }}</p>
<label for="prefixes">UK postcode outward codes served (optional)</label>
<textarea id="prefixes" name="postcode_prefixes" rows="3" maxlength="2000" placeholder="BD1, HX1, TS10">{{ old('postcode_prefixes',$coverage->postcode_prefixes ?? '') }}</textarea>
<p class="muted">Comma-separated outward codes, e.g. BD1, HX1, TS10. Leave blank if no geographic coverage is declared. This does not automatically reject bookings.</p>
<label for="notes">Coverage and collection notes</label>
<textarea id="notes" name="coverage_notes" rows="4" maxlength="2000" placeholder="Collection hours, postal acceptance, exclusions...">{{ old('coverage_notes',$coverage->coverage_notes ?? '') }}</textarea>
<label for="terms">Trade terms and conditions</label>
<textarea id="terms" name="trade_terms" rows="8" maxlength="5000" placeholder="Trade-only terms, turnaround assumptions, returns and dispute contact...">{{ old('trade_terms',$coverage->trade_terms ?? '') }}</textarea>
<p class="muted">Existing warranty policy from verified application remains unchanged. Review legal terms before publishing or accepting jobs.</p>
<button class="btn" type="submit">Save coverage & terms</button>
</form></div>
@endsection
