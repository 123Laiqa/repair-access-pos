<?php

namespace App\Http\Controllers;

use App\Services\Spt\RaSptDashboard;
use Illuminate\Http\Request;

/** POS > App Management > SPT Manchester app. Read-only: there are no routes here that change anything at SPT. */
class RaSptDashboardController extends Controller
{
    public function __construct(private RaSptDashboard $spt) {}

    private function guard(Request $r): void
    {
        abort_unless(RaSptDashboard::enabled(), 404);
        $u = $r->user();
        abort_unless($u && !$u->trashed() && $u->ra_status === 'active' && in_array($u->ra_role, ['owner', 'manager'], true), 403);
        abort_unless(in_array((int) $u->ra_shop_id, config('ra_spt.shop_ids', []), true), 404);
    }

    public function show(Request $r, string $page = 'dashboard')
    {
        $this->guard($r);
        abort_unless(isset(RaSptDashboard::PAGES[$page]), 404);
        $def = RaSptDashboard::PAGES[$page];
        $search = (string) $r->query('q', '');
        $status = (string) $r->query('status', '');
        $pageNo = max(1, min(10000, (int) $r->query('page', 1)));
        $result = $this->spt->fetch($page, $pageNo, $search, $status);
        $menu = collect(RaSptDashboard::PAGES)->map(fn ($p, $k) => $p + ['key' => $k, 'connected' => RaSptDashboard::connected($k)])->groupBy('group');
        return view('ra.spt.dashboard', ['page' => $page, 'def' => $def, 'result' => $result, 'menu' => $menu, 'search' => $search, 'status' => $status,
            'pageNo' => $pageNo, 'configured' => RaSptDashboard::configured(), 'connected' => RaSptDashboard::connected($page)]);
    }
}
