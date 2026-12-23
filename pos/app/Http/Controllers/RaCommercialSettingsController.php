<?php

namespace App\Http\Controllers;

use App\Services\RaCommercialSettings as C;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Super Admin → Commercial settings: every figure, commission, fee, split, minimum, perk and notice period. */
class RaCommercialSettingsController extends Controller
{
    private function admin(Request $r)
    {
        $u = $r->user();
        abort_unless($u && $u->ra_role === 'super_admin' && $u->ra_status === 'active', 403);
        abort_unless(C::installed(), 404);
        return $u;
    }

    public function show(Request $r)
    {
        $this->admin($r);
        $groups = [];
        foreach (C::DEFINITIONS as $key => [$group, $label, $type, , $help]) $groups[$group][$key] = compact('label', 'type', 'help');
        $audit = DB::table('ra_commercial_settings_audit as a')->leftJoin('users as u', 'u.id', '=', 'a.user_id')
            ->select('a.*', 'u.name')->orderByDesc('a.id')->limit(30)->get();
        return view('ra.admin.commercial-settings', ['groups' => $groups, 'audit' => $audit, 'website' => C::websiteOptions()]);
    }

    public function save(Request $r)
    {
        $u = $this->admin($r);
        $n = C::save($r->except('_token'), $u->id);
        \App\Services\RaSalesSite::sync();
        return back()->with('status', $n ? "Saved. $n figure" . ($n > 1 ? 's' : '') . ' changed.' : 'Nothing changed.');
    }
}
