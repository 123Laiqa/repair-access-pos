<?php

namespace App\Http\Controllers;

use App\Services\RaShopVerification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class RaShopVerificationController extends Controller
{
    private function admin(Request $r): void
    {
        abort_unless($r->user()?->ra_role === 'super_admin' && $r->user()?->ra_status === 'active' && !$r->user()?->trashed(), 403);
    }

    public function index(Request $r)
    {
        $this->admin($r);
        $rows = DB::table('ra_shop_verifications as v')->join('ra_shops as s', 's.id', '=', 'v.ra_shop_id')
            ->select('v.*', 's.name as shop_name', 's.status as shop_status', 's.business_mode')
            ->orderByDesc('v.id')->limit(200)->get();
        return view('ra.admin_verification.index', ['rows' => $rows, 'enabled' => RaShopVerification::enabled(),
            'provider' => config('ra_verification.provider')]);
    }

    public function recheck(Request $r, int $shop)
    {
        $this->admin($r);
        abort_unless(RaShopVerification::enabled(), 404);
        $last = RaShopVerification::latest($shop);
        abort_unless($last, 404);
        $v = app(RaShopVerification::class)->check($shop, $last->company_number, $last->postcode, 'recheck', $r->user()->id);
        return back()->with('message', 'Check run again: '.str_replace('_', ' ', $v->status).'.');
    }
}
