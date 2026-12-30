<?php

namespace App\Http\Middleware;

class CanCrm
{
    public function handle($r, $next, ...$any)
    {
        abort_unless(collect($any)->contains(fn ($c) => $r->user()->can_($c)), 403);
        return $next($r);
    }
}
