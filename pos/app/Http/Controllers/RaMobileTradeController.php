<?php

namespace App\Http\Controllers;

use App\Services\Phones\TradeApp;
use App\Services\RaMobileStaff;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** The phone trader's view in the staff app (RA_MOBILE_TRADE_SHOPS). JSON, bearer token; the work is done by the web pages' own code. */
class RaMobileTradeController extends Controller
{
    public function run(Request $r, string $job, ?string $id = null)
    {
        $mobile = app(RaMobileStaff::class);
        abort_unless($mobile->enabled() && config('ra_mobile_staff.full_app'), 404);
        [$u, $s] = $mobile->authenticate($r->bearerToken());
        if (!$u) return response()->json($s[1], $s[0])->header('Cache-Control', 'no-store');
        abort_unless(TradeApp::for($u), 404);
        Auth::setUser($u);
        return TradeApp::run($r, $u, $job, $id)->header('Cache-Control', 'no-store');
    }
}
