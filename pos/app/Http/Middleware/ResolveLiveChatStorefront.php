<?php

namespace App\Http\Middleware;

use App\Support\RaDedicatedStorefront;
use App\Support\StorefrontTenant;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Live chat works on both kinds of shop website: a website served through the signed website bridge (the shop
 * was already bound by the storefront customer middleware) and a registered domain that points straight at the
 * POS. Either way the shop and branch come from the website address, never from the request body.
 */
final class ResolveLiveChatStorefront
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->attributes->get(RaDedicatedStorefront::CUSTOMER) === true && StorefrontTenant::bound()) {
            return $next($request);
        }
        return app(ResolveRegisteredStorefrontDomain::class)->handle($request, $next);
    }
}
