@extends('ra.layout')
@section('title','Application status')
@section('topbar','Application status')
@section('content')
    <div class="pagehead"><div><div class="eyebrow">Shop onboarding</div><h1>{{ $shop->name }}</h1><p class="sub">Your account has been received and reviewed by the platform team.</p></div></div>
    <div class="card" style="max-width:680px"><h2>Application status <span class="pill {{ $shop->status }}">{{ ucfirst($shop->status) }}</span></h2>
        @if($shop->review_note)<p><b>Review note:</b> {{ $shop->review_note }}</p>@endif
        @php($ver = \App\Services\RaShopVerification::latest($shop->id))
        @if($ver)<p id="verify-status"><b>Business verification:</b> {{ ['verified' => 'Passed', 'failed' => 'Did not pass', 'needs_review' => 'Waiting for review'][$ver->status] ?? $ver->status }}</p>
        @endif
        <p class="muted">Approved shops can enter the POS dashboard. Please contact the platform team if you need assistance.</p>
    </div>
@endsection
