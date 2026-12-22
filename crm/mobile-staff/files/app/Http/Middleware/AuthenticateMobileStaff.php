<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/** Bearer token for the CRM staff app. Suspended staff and revoked or expired sessions are refused on every request. */
class AuthenticateMobileStaff
{
    public function handle(Request $request, Closure $next)
    {
        $raw = (string) $request->bearerToken();
        $row = $raw === '' ? null : DB::table('crm_mobile_tokens')->where('token_hash', hash('sha256', $raw))->where('kind', 'session')
            ->whereNull('revoked_at')->where('expires_at', '>', now())->first();
        $user = $row ? User::find($row->user_id) : null;
        if (!$user || !$user->isActive() || !hash_equals((string) $row->stamp, \App\Http\Controllers\Api\MobileStaffController::stamp($user))) return response()->json(['error' => 'signed_out', 'message' => 'Sign in again.'], 401);
        if (!$user->hasMfa()) return response()->json(['error' => 'mfa_setup_required', 'message' => 'Set up two-step sign-in in the CRM on the web first.'], 403);
        if (!$row->last_used_at || now()->diffInMinutes($row->last_used_at, true) >= 5) {
            DB::table('crm_mobile_tokens')->where('id', $row->id)->update(['last_used_at' => now()]);
        }
        Auth::setUser($user);
        $request->setUserResolver(fn () => $user);
        $request->attributes->set('crm_mobile_token_id', $row->id);
        return $next($request);
    }
}
