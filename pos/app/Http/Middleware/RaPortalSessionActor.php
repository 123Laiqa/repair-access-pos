<?php

namespace App\Http\Middleware;

use App\Support\RaPortalHosts;
use App\Support\RaDedicatedStorefront;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class RaPortalSessionActor
{
    public function handle(Request $request, Closure $next): Response
    {
        $portal = $request->attributes->get(RaPortalHosts::REQUEST_KEY);
        if ($portal !== null && $request->user() !== null) {
            abort_unless(RaPortalHosts::allowsActor($portal, $request->user())
                && RaDedicatedStorefront::staffMaySignIn($request, $request->user()), 403);
        }
        return $next($request);
    }
}
