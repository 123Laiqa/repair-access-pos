<?php

namespace App\Http\Controllers;

use App\Services\RaMobileStaff;
use Illuminate\Http\Request;

/** Account > Signed-in phones: your own phones; the owner also sees and can sign out every phone in the shop. */
class RaMobileSessionsController extends Controller
{
    public function __construct(private RaMobileStaff $mobile) {}

    private function user(Request $r)
    {
        abort_unless($this->mobile->enabled(), 404);
        $u = $r->user();
        abort_unless($u && $u->ra_shop_id && in_array($u->ra_role, RaMobileStaff::ROLES, true), 403);
        return $u;
    }

    public function index(Request $r)
    {
        $u = $this->user($r);
        $sessions = $this->mobile->list($u, $u->ra_role === 'owner');
        return view('ra.mobile-sessions.index', ['sessions' => $sessions, 'isOwner' => $u->ra_role === 'owner']);
    }

    public function revoke(Request $r, int $id)
    {
        $u = $this->user($r);
        abort_unless($this->mobile->revoke($u, $id, $u->ra_role === 'owner' ? 'signed_out_by_owner' : 'signed_out_from_web'), 404);
        return redirect()->route('ra.mobile_sessions.index')->with('message', 'That phone is signed out. It must sign in again with two-step verification.');
    }
}
