<?php

namespace App\Http\Middleware;

use App\Services\{RaAppWeb, RaMobileStaff};
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** A web session opened from the phone app lasts only as long as that phone's sign-in, and saves nothing where the phone is look only. */
final class RaAppWebSession
{
    public function handle(Request $r, Closure $next)
    {
        if (($me = Auth::user()) instanceof \App\Models\User && \App\Services\RaReviewerLogin::mayNot($me, $r)) abort(403, 'Not for the sample login.');
        if ($r->is('api/*') || !$r->hasSession() || !($id = (int) $r->session()->get(RaAppWeb::SESSION)) || $r->routeIs('ra.app.open')) return $next($r);
        [$u, $phone] = RaAppWeb::phone($id);
        if (!$u || Auth::id() !== $u->id || !RaAppWeb::for($u)) {
            Auth::guard()->logoutCurrentDevice();
            $r->session()->invalidate();
            return $r->expectsJson() ? response()->json(['message' => 'Sign in again in the app.'], 401) : response()->view('ra.app_ended', [], 401)->header('Cache-Control', 'no-store');
        }
        RaAppWeb::from($phone);
        if (RaMobileStaff::lookOnly((int) $u->ra_shop_id) && !RaAppWeb::lookOnlyMay($r)) {
            $say = 'Look only: nothing was changed.';
            return $r->expectsJson() ? response()->json(['message' => $say, 'error' => 'look_only'], 403) : response()->view('ra.app_ended', ['say' => $say], 403)->header('Cache-Control', 'no-store');
        }
        if (RaAppWeb::kept($r)) {
            $say = "This page is not in the app.";
            return $r->expectsJson() ? response()->json(['message' => $say, 'error' => 'not_in_app'], 403) : response()->view('ra.app_ended', ['say' => $say, 'title' => 'Not in the app', 'more' => 'Go back to carry on.'], 403)->header('Cache-Control', 'no-store');
        }
        if (!$phone->last_used_at || now()->diffInMinutes($phone->last_used_at, true) >= 5) \Illuminate\Support\Facades\DB::table('ra_mobile_sessions')->where('id', $id)->update(['last_used_at' => now()]);
        return $next($r);
    }
}
