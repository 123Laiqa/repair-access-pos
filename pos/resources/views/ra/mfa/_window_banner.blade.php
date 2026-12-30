@php($raMfaWindow = !auth()->user()->hasMfa() && \App\Services\RaMfaDeferral::installed() ? app(\App\Services\RaMfaDeferral::class)->active(auth()->user()) : null)
@php($raMfaSkips = app(\App\Services\RaMfaSkips::class))
@if($raMfaWindow)
<div class="notice ra-mfa-window" role="status" style="background:#fff8e6;color:#7a4b00;border-color:#f2d18b">
    <b>Set up two-step sign-in by {{ \Illuminate\Support\Carbon::parse($raMfaWindow->expires_at, 'UTC')->setTimezone('Europe/London')->format('l j F, H:i') }}.</b>
    @unless($raMfaSkips->left(auth()->user()))After that you will need it to carry on.@endunless Adding staff, changing sign-in emails and giving access need it now.
    <a href="{{ route('ra.mfa.setup') }}" style="color:inherit;font-weight:700">Set up now</a>
</div>
@elseif($raMfaSkips->skipped(auth()->user(), session(\App\Services\RaMfaSkips::SESSION)))
@php($raSkipsLeft = $raMfaSkips->left(auth()->user()))
<div class="notice ra-mfa-window" role="status" style="background:#fff8e6;color:#7a4b00;border-color:#f2d18b">
    <b>Two-step sign-in is not set up.</b>
    {{ $raSkipsLeft ? 'You have '.$raSkipsLeft.' '.\Illuminate\Support\Str::plural('skip', $raSkipsLeft).' left.' : 'You will need to set it up next time you sign in.' }} Adding staff, changing sign-in emails and giving access need it now.
    <a href="{{ route('ra.mfa.setup') }}" style="color:inherit;font-weight:700">Set up now</a>
</div>
@endif
