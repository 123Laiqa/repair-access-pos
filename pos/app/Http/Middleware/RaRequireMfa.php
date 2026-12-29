<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/**
 * Admins must pass an authenticator check in every session. Until they have enrolled, only the setup page,
 * the two-step page and sign-out are available. Support identities are checked by RaSupportGrantGuard instead.
 * A new shop account that a Super Admin gave the seven-day setup window may choose "Set up later" until
 * its deadline (RaMfaDeferral); sensitive actions still need setup first.
 */
class RaRequireMfa
{
    // ra.trial.welcome: read-only page with the new owner's own plan dates, shown once before two-step setup.
    private const OPEN = ['ra.mfa.setup', 'ra.mfa.setup.save', 'ra.mfa.challenge', 'ra.mfa.verify', 'ra.mfa.later', 'ra.logout', 'ra.trial.welcome'];

    public function handle(Request $request, Closure $next)
    {
        $u = $request->user();
        // Existing handovers survive disabling the arming switch and the global MFA flag.
        if ($u && ($handover = \App\Services\RaCustomerHandover::row($u))) {
            return $this->handover($request, $next, $u, $handover);
        }
        if (!$u || !method_exists($u, 'mfaRequired') || !$u->mfaRequired()) return $next($request);
        $route = $request->route()?->getName();
        $session = $request->session();
        if ($session->get('ra_mfa_passed') === $u->id) {
            // Passed through a trusted device: sensitive actions still need a fresh code in this session.
            if ($session->get(\App\Services\RaSignInMemory::SESSION_TRUSTED) === $u->id && \App\Services\RaMfaDeferral::protectedRoute($route)) {
                $session->forget(['ra_mfa_passed', \App\Services\RaSignInMemory::SESSION_TRUSTED]);
                if ($request->expectsJson()) return response()->json(['message' => 'Enter your authenticator code to do this.'], 403);
                $session->put('url.intended', $request->isMethod('GET') ? $request->fullUrl() : url()->previous());
                return redirect()->route('ra.mfa.challenge')->withErrors(['code' => 'Enter your authenticator code to do this.']);
            }
            return $next($request);
        }
        if (in_array($route, self::OPEN, true)) return $next($request);
        $memory = app(\App\Services\RaSignInMemory::class);
        if ($u->hasMfa() && $memory->trusted($request, $u)) {
            $session->put('ra_mfa_passed', $u->id);
            $session->put(\App\Services\RaSignInMemory::SESSION_TRUSTED, $u->id);
            if (\App\Services\RaMfaDeferral::protectedRoute($route)) return $this->handle($request, $next);
            return $next($request);
        }
        if (\App\Services\RaSignInMemory::stagingExempt($u)) {
            if (!$session->has('ra_mfa_staging_exempt_logged')) {
                $memory->audit($u, 'auth.mfa_staging_exemption_used', ['until' => (string) config('ra_identity.staging_mfa_exempt_until'), 'env' => app()->environment()]);
                $session->put('ra_mfa_staging_exempt_logged', 1);
            }
            return $next($request);
        }
        // Approved seven-day setup window for new shop accounts: everything except sensitive actions until the deadline.
        if (!$u->hasMfa() && ($window = app(\App\Services\RaMfaDeferral::class)->active($u))) {
            if (\App\Services\RaMfaDeferral::protectedRoute($route)) {
                if ($request->expectsJson()) return response()->json(['message' => 'Set up two-step sign-in before doing this.'], 403);
                return redirect()->route('ra.mfa.setup')->withErrors(['code' => 'Set up two-step sign-in before doing this. It only takes a minute.']);
            }
            if ($request->expectsJson() || $request->session()->get('ra_mfa_later') === $u->id) return $next($request);
            return redirect()->route('ra.mfa.setup');
        }
        if ($request->expectsJson()) return response()->json(['message' => 'Two-step verification required.'], 403);
        return redirect()->route($u->hasMfa() ? 'ra.mfa.challenge' : 'ra.mfa.setup');
    }

    private function handover(Request $r, Closure $next, $u, object $row)
    {
        $h = \App\Services\RaCustomerHandover::class;
        $name = $r->route()?->getName();
        if ($name === 'ra.logout') return $next($r);
        $json = $r->expectsJson() || $r->is('api/*');
        if (!$h::validOwner($u,$row) || $row->state === 'cancelled') abort(403);
        if ($row->state === 'enrolled' && $u->hasMfa()) {
            // The actual MFA code (or normal MFA-authenticated native session) is required; no grandfathered window.
            if ($r->session()->get('ra_mfa_passed') === $u->id
                && $r->session()->get(\App\Services\RaSignInMemory::SESSION_TRUSTED) !== $u->id && $h::verified($r,$u)) return $next($r);
            // Phone apps already authenticated with a real TOTP. Their session must still validate against the server.
            if ($r->session()->get('ra_mfa_passed') === $u->id && \App\Services\RaAppWeb::inside()
                && !\App\Services\RaMfaDeferral::protectedRoute($name)) {
                [$phoneUser] = \App\Services\RaAppWeb::phone((int)$r->session()->get(\App\Services\RaAppWeb::SESSION));
                if ($phoneUser && $phoneUser->id === $u->id) return $next($r);
            }
            $r->session()->forget(['ra_mfa_passed',$h::VERIFIED,\App\Services\RaSignInMemory::SESSION_TRUSTED]);
            if (in_array($name,['ra.mfa.challenge','ra.mfa.verify'],true)) return $next($r);
            return $json ? response()->json(['message'=>'Authenticator verification required.'],403) : redirect()->route('ra.mfa.challenge');
        }
        if (!$h::interactive($r,$u,$row) || ($row->state==='armed' && now()->gte(\Illuminate\Support\Carbon::parse($row->expires_at)))) {
            return $json ? response()->json(['message'=>'Fresh password sign-in required.'],403) :
                response()->view('ra.customer_handover.signin',[],403)->header('Cache-Control','private, no-store');
        }
        if ($row->state === 'armed') {
            if (in_array($name,['ra.customer_handover.password','ra.customer_handover.password.save'],true)) return $next($r);
            return $json ? response()->json(['message'=>'Set your own password first.'],403) : redirect()->route('ra.customer_handover.password');
        }
        if (in_array($name,['ra.mfa.setup','ra.mfa.setup.save','ra.mfa.later','ra.customer_handover.later'],true)) return $next($r);
        if (!$u->hasMfa() && $h::admitted($r,$u,$row) && !$r->is('api/*') && $h::ordinaryRoute($name)) return $next($r);
        return $json ? response()->json(['message'=>'Set up your authenticator first.'],403) : redirect()->route('ra.mfa.setup');
    }
}
