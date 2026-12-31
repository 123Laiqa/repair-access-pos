<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/**
 * Admins must pass an authenticator check in every session. Until they have enrolled, only the setup page,
 * the two-step page and sign-out are available. Support identities are checked by RaSupportGrantGuard instead.
 * A new shop account that a Super Admin gave the seven-day setup window may choose "Set up later" until
 * its deadline (RaMfaDeferral); sensitive actions still need setup first. Shop admins may also skip setup at
 * three sign-ins (RaMfaSkips), with the same sensitive actions held back.
 */
class RaRequireMfa
{
    // ra.trial.welcome: read-only page with the new owner's own plan dates, shown once before two-step setup.
    private const OPEN = ['ra.mfa.setup', 'ra.mfa.setup.save', 'ra.mfa.challenge', 'ra.mfa.verify', 'ra.mfa.later', 'ra.logout', 'ra.trial.welcome'];

    public function handle(Request $request, Closure $next)
    {
        $u = $request->user();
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
        // Connecting an assistant, or opening its Yes card, carries on by itself after the code.
        if (in_array($route, ['ra.connector.authorize', 'ra.connector.card'], true) && $request->isMethod('GET')) $session->put('url.intended', $request->fullUrl());
        // Approved seven-day setup window for new shop accounts: everything except sensitive actions until the deadline.
        if (!$u->hasMfa() && ($window = app(\App\Services\RaMfaDeferral::class)->active($u))) {
            if (\App\Services\RaMfaDeferral::protectedRoute($route)) return $this->setupFirst($request);
            if ($request->expectsJson() || $request->session()->get('ra_mfa_later') === $u->id) return $next($request);
            return redirect()->route('ra.mfa.setup');
        }
        // One of the three skips was used at this sign-in: everything except sensitive actions.
        if (!$u->hasMfa() && app(\App\Services\RaMfaSkips::class)->skipped($u, $session->get(\App\Services\RaMfaSkips::SESSION))) {
            return \App\Services\RaMfaDeferral::protectedRoute($route) ? $this->setupFirst($request) : $next($request);
        }
        if ($request->expectsJson()) return response()->json(['message' => 'Two-step verification required.'], 403);
        return redirect()->route($u->hasMfa() ? 'ra.mfa.challenge' : 'ra.mfa.setup');
    }

    /** A sensitive action, asked for before the authenticator is set up. */
    private function setupFirst(Request $request)
    {
        if ($request->expectsJson()) return response()->json(['message' => 'Set up two-step sign-in before doing this.'], 403);
        return redirect()->route('ra.mfa.setup')->withErrors(['code' => 'Set up two-step sign-in before doing this. It only takes a minute.']);
    }
}
