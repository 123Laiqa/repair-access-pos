<?php

namespace App\Http\Controllers;

use App\Services\RaStarterMenus as M;
use Illuminate\Http\Request;

/** Section pages for the starter sidebar, and the owner's switch between starter and full sidebar (17 Dec brief, item 3). */
class RaStarterMenusController extends Controller
{
    public function section(Request $r, string $section)
    {
        abort_unless(M::available(), 404);
        $u = $r->user();
        abort_unless($u && $u->ra_shop_id && $u->ra_status === 'active' && $u->ra_role !== 'super_admin', 403);
        abort_unless(isset(M::SECTIONS[$section]), 404);
        if ($section === 'settings' && \App\Support\RaPlugins::on($u)) return redirect()->route('ra.features.shop', ['tab' => 'pages']);
        $s = M::SECTIONS[$section];
        return view('ra.starter.section', ['section' => $section, 'title' => $s['title'], 'intro' => $s['intro'], 'links' => M::section($u, $section),
            'style' => M::style((int) $u->ra_shop_id),
            // Owner, 22 Dec: the Connect buttons were only inside Marketing Studio; show them on the Marketing page as well.
            'channels' => $section === 'marketing' && in_array($u->ra_role, ['owner', 'manager'], true) && \App\Services\RaMarketingPlans::channelCardsOn()
                ? \App\Services\RaMarketing::connections((int) $u->ra_shop_id) : null]);
    }

    public function style(Request $r)
    {
        abort_unless(M::available(), 404);
        $u = $r->user();
        abort_unless($u && $u->ra_role === 'owner' && $u->ra_status === 'active' && $u->ra_shop_id, 403);
        $starter = $r->boolean('starter');
        M::setStyle((int) $u->ra_shop_id, $starter);
        return $starter
            ? redirect()->route('ra.starter.section', 'settings')->with('message', 'Your shop is back on the starter sidebar.')
            : redirect()->route('ra.pos')->with('message', 'Your shop now uses the full sidebar. You can switch back from the Starter sidebar link at the bottom of the menu.');
    }
}
