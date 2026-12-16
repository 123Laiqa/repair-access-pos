@extends('ra.website_widget.widget_layout')
@section('body')
<div class="card" role="status"><h2 style="margin-top:0">Thanks, your booking has been sent</h2>
<p>{{ $shop->name }} will confirm it with you.</p>
<p>Your reference is <strong>{{ $booking->reference }}</strong>. Keep it to check your booking.</p>
@if($booking->appointment_at)<p>Requested time: {{ \Carbon\Carbon::parse($booking->appointment_at, 'UTC')->setTimezone('Europe/London')->format('l j F, H:i') }}</p>@endif
<p class="muted">{{ $booking->branch->name }}, {{ trim($booking->branch->address.' '.$booking->branch->postcode) }}@if($booking->branch->phone) · {{ $booking->branch->phone }}@endif</p>
@if($booking->customer_email)<p class="muted">A copy is on its way to {{ $booking->customer_email }}.</p>@endif
</div>
@endsection
