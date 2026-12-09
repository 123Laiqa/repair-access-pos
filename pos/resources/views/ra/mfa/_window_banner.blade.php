@php($raMfaWindow = !auth()->user()->hasMfa() && \App\Services\RaMfaDeferral::installed() ? app(\App\Services\RaMfaDeferral::class)->active(auth()->user()) : null)
@if($raMfaWindow)
<div class="notice ra-mfa-window" role="status" style="background:#fff8e6;color:#7a4b00;border-color:#f2d18b">
    <b>Set up two-step sign-in by {{ \Illuminate\Support\Carbon::parse($raMfaWindow->expires_at, 'UTC')->setTimezone('Europe/London')->format('l j F, H:i') }}.</b>
    After that you will need it to carry on. Adding staff, changing sign-in emails and giving access need it now.
    <a href="{{ route('ra.mfa.setup') }}" style="color:inherit;font-weight:700">Set up now</a>
</div>
@endif
