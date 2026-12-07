<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/**
 * Admins must pass an authenticator check in every session. Until they have enrolled, only the setup page,
 * the two-step page and sign-out are available. Support identities are checked by RaSupportGrantGuard instead.
 */
class RaRequireMfa
{
    private const OPEN = ['ra.mfa.setup', 'ra.mfa.setup.save', 'ra.mfa.challenge', 'ra.mfa.verify', 'ra.logout'];

    public function handle(Request $request, Closure $next)
    {
        $u = $request->user();
        if (!$u || !method_exists($u, 'mfaRequired') || !$u->mfaRequired()) return $next($request);
        if ($request->session()->get('ra_mfa_passed') === $u->id) return $next($request);
        if (in_array($request->route()?->getName(), self::OPEN, true)) return $next($request);
        if ($request->expectsJson()) return response()->json(['message' => 'Two-step verification required.'], 403);
        return redirect()->route($u->hasMfa() ? 'ra.mfa.challenge' : 'ra.mfa.setup');
    }
}
