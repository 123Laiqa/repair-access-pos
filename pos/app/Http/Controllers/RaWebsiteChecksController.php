<?php

namespace App\Http\Controllers;

use App\Services\RaSeo;
use App\Services\RaWebsiteChecks as Checks;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Website speed, and telling search engines about changes. */
final class RaWebsiteChecksController extends Controller
{
    private function shop(Request $r): int
    {
        $u = RaSeoSettingsController::admin($r);
        abort_unless(Checks::on((int) $u->ra_shop_id), 404);
        return (int) $u->ra_shop_id;
    }

    public function index(Request $r)
    {
        $shop = $this->shop($r);
        return response()->view('ra.seo.speed', ['host' => Checks::host($shop), 'real' => Checks::host($shop, true), 'ready' => Checks::ready(), 'last' => Checks::last($shop), 'now' => DB::table('ra_website_speed')->where('ra_shop_id', $shop)->orderByDesc('id')->first(),
            'news' => Checks::news($shop), 'seo' => RaSeo::enabled($shop)])->header('Cache-Control', 'no-store, private');
    }

    public function check(Request $r)
    {
        $no = Checks::ask($this->shop($r));
        return $no ? back()->withErrors(['speed' => $no]) : back()->with('message', 'Google is checking your website. It takes a minute or two.');
    }

    public function news(Request $r)
    {
        $shop = $this->shop($r); $on = (bool) $r->validate(['on' => 'required|boolean'])['on'];
        Checks::setNews($shop, $on);
        DB::table('ra_audit_logs')->insert(['actor_id' => $r->user()->id, 'ra_shop_id' => $shop, 'action' => 'seo.search_news', 'details' => json_encode(['on' => $on]), 'created_at' => now(), 'updated_at' => now()]);
        return back()->with('message', $on ? 'On. New pages and price changes are sent within 15 minutes.' : 'Off. Nothing more is sent.');
    }
}
