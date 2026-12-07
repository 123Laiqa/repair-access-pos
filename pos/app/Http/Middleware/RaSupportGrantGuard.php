<?php

namespace App\Http\Middleware;

use App\Http\Controllers\RaSupportAccessController;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/** Support identities work only while their grant is approved and unexpired, in the session it was opened in. */
class RaSupportGrantGuard
{
    public function handle(Request $request, Closure $next)
    {
        $u = $request->user();
        if (!$u || !$u->ra_support_grant_id) return $next($request);
        $g = DB::table('ra_support_access_grants')->find($u->ra_support_grant_id);
        $ok = $g && RaSupportAccessController::effectiveStatus($g) === 'approved' && (int) $g->support_user_id === (int) $u->id
            && (int) $request->session()->get('ra_support_grant_id') === (int) $g->id && (int) $g->ra_shop_id === (int) $u->ra_shop_id;
        if ($ok) return $next($request);
        if ($g) DB::table('ra_audit_logs')->insert(['actor_id' => $u->id, 'ra_shop_id' => $g->ra_shop_id, 'action' => 'support_access.blocked',
            'details' => json_encode(['grant' => $g->id, 'status' => RaSupportAccessController::effectiveStatus($g), 'path' => $request->path()]), 'created_at' => now(), 'updated_at' => now()]);
        Auth::logout();
        $request->session()->invalidate();
        abort(403, 'Support access has ended or is not active. Ask the shop to approve a new request.');
    }
}
