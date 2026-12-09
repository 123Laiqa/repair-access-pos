<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\RaMfaDeferral;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Super Admin → Authenticator setup window: let a new shop account set up its authenticator within 7 days. */
class RaMfaDeferralController extends Controller
{
    public function __construct(private RaMfaDeferral $windows) {}

    private function staff(Request $r): User
    {
        $u = $r->user();
        abort_unless($u && $u->ra_role === 'super_admin' && $u->ra_status === 'active' && RaMfaDeferral::installed(), 403);
        return $u;
    }

    public function index(Request $r)
    {
        $this->staff($r);
        $candidates = User::query()->whereNotNull('ra_shop_id')->whereIn('ra_role', config('ra_identity.mfa_roles', ['owner', 'manager']))
            ->whereNull('mfa_enabled_at')->where('created_at', '>', now()->subDays(RaMfaDeferral::DAYS))->orderByDesc('created_at')->limit(100)->get();
        $shops = DB::table('ra_shops')->pluck('name', 'id');
        $open = DB::table('ra_mfa_deferrals')->whereNull('ended_at')->pluck('user_id')->all();
        $eligible = $candidates->map(fn ($u) => ['user' => $u, 'why' => in_array($u->id, $open) ? 'Window already given.' : $this->windows->ineligible($u)]);
        // close windows that reached their deadline or were completed, before listing them
        foreach (DB::table('ra_mfa_deferrals')->whereNull('ended_at')->pluck('user_id') as $uid) {
            if ($u = User::find($uid)) $this->windows->active($u);
        }
        $rows = DB::table('ra_mfa_deferrals as d')->join('users as u', 'u.id', '=', 'd.user_id')->join('ra_shops as s', 's.id', '=', 'd.ra_shop_id')
            ->leftJoin('users as g', 'g.id', '=', 'd.granted_by')->leftJoin('users as e', 'e.id', '=', 'd.ended_by')
            ->orderByDesc('d.id')->limit(50)
            ->get(['d.*', 'u.name as user_name', 'u.email as user_email', 'u.ra_role', 's.name as shop_name', 'g.name as granted_name', 'e.name as ended_name']);
        return view('ra.mfa.deferrals', compact('eligible', 'rows', 'shops'));
    }

    public function grant(Request $r)
    {
        $admin = $this->staff($r);
        $d = $r->validate(['user_id' => 'required|integer', 'reason' => 'nullable|string|max:300']);
        $target = User::find($d['user_id']);
        if (!$target) return back()->withErrors(['user_id' => 'Unknown account.']);
        $row = $this->windows->grant($admin, $target, $d['reason'] ?? null);
        return back()->with('message', $target->name . ' can set up their authenticator until ' . \Illuminate\Support\Carbon::parse($row->expires_at, 'UTC')->setTimezone('Europe/London')->format('j M Y H:i') . ' UK time.');
    }

    public function revoke(Request $r, int $id)
    {
        $admin = $this->staff($r);
        $this->windows->revoke($admin, $id);
        return back()->with('message', 'Setup window ended. The account must set up its authenticator at its next page.');
    }
}
