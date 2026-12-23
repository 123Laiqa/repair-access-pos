<?php

namespace App\Http\Middleware;

use App\Services\Staff\RaStaffRoles;
use Closure;
use Illuminate\Http\Request;

/** Closes the areas a shop left out of a named staff role. The standard role, branch and tenant guards still apply. */
final class RaStaffRoleGuard
{
    public function handle(Request $request, Closure $next)
    {
        if (!$request->user() || !RaStaffRoles::blocks($request->user(), $request->path())) return $next($request);
        $what = RaStaffRoles::AREAS[RaStaffRoles::area($request->path())][0];
        if ($request->expectsJson()) return response()->json(['message' => $what.' is not part of your role. Ask the shop owner.'], 403);
        return response()->view('ra.account.closed', ['what' => $what], 403);
    }
}
