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
        if (!$u || !method_exists($u, 'mfaRequired') || !$u->mfaRequired()) return $next($request);
        if ($request->session()->get('ra_mfa_passed') === $u->id) return $next($request);
        $route = $request->route()?->getName();
        if (in_array($route, self::OPEN, true)) return $next($request);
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
}
