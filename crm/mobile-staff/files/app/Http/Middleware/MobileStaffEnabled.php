<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class MobileStaffEnabled
{
    public function handle(Request $request, Closure $next)
    {
        abort_unless(config('crm_mobile.enabled'), 404);
        return $next($request);
    }
}
