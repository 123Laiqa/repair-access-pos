<?php

namespace App\Http\Middleware;

use App\Services\Till\RaTillCare as T;
use Closure;
use Illuminate\Http\Request;

/** While the screen is locked, this session can do nothing but unlock, change person or sign out. */
class RaScreenLock
{
    private const OPEN = ['ra.lock', 'ra.lock.on', 'ra.lock.open', 'ra.lock.switch', 'ra.logout', 'ra.login'];

    public function handle(Request $r, Closure $next)
    {
        if (!$r->hasSession() || !$r->session()->has(T::LOCKED) || $r->routeIs(...self::OPEN)) return $next($r);
        $u = $r->user();
        // A new sign-in, or the owner switching the feature off, ends the lock.
        if (!$u || (int) $r->session()->get(T::LOCKED) !== (int) $u->id || !T::canLock($u)) {
            $r->session()->forget(T::LOCKED);
            return $next($r);
        }
        if ($r->expectsJson() || $r->ajax()) return response()->json(['message' => 'The screen is locked.', 'locked' => true], 423)->header('Cache-Control', 'no-store');
        return redirect()->route('ra.lock');
    }
}
