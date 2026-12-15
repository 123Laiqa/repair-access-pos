<?php

namespace App\Http\Controllers;

use App\Services\RaTillDiscounts as D;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Owner screen for promo codes, discount limits per role and the discount log (competitor gaps batch 4). */
class RaTillDiscountsController extends Controller
{
    private function owner(Request $r): int
    {
        abort_unless(D::available(), 403);
        $u = $r->user();
        abort_unless($u && $u->ra_role === 'owner' && $u->ra_status === 'active' && $u->ra_shop_id, 403);
        abort_unless(DB::table('ra_shops')->where('id', $u->ra_shop_id)->where('status', 'approved')->exists(), 403);
        return (int) $u->ra_shop_id;
    }

    public function index(Request $r)
    {
        $shop = $this->owner($r);
        $log = DB::table('ra_sale_discounts as d')->leftJoin('users as u', 'u.id', '=', 'd.given_by')->where('d.ra_shop_id', $shop)
            ->orderByDesc('d.id')->limit(100)->get(['d.*', 'u.name as staff_name']);
        return view('ra.discounts.index', ['shop' => $shop, 'promos' => DB::table('ra_promo_codes')->where('ra_shop_id', $shop)->orderByDesc('id')->get(),
            'limits' => collect(D::ROLES)->mapWithKeys(fn ($role) => [$role => D::limit($shop, $role)]), 'log' => $log]);
    }

    public function limits(Request $r)
    {
        $shop = $this->owner($r);
        $d = $r->validate(['manager' => 'required|integer|min:0|max:100', 'cashier' => 'required|integer|min:0|max:100']);
        D::saveLimits($shop, $d, $r->user()->id);
        return redirect()->route('ra.discounts')->with('message', 'Discount limits saved.');
    }

    public function promo(Request $r)
    {
        $shop = $this->owner($r);
        $d = $r->validate(['code' => 'required|string|max:30', 'description' => 'nullable|string|max:160', 'kind' => 'required|in:percent,amount',
            'value' => 'required|numeric|min:0.01|max:100000', 'category' => 'nullable|string|max:100', 'min_spend' => 'nullable|numeric|min:0|max:1000000',
            'starts_on' => 'nullable|date', 'ends_on' => 'nullable|date|after_or_equal:starts_on', 'max_uses' => 'nullable|integer|min:1|max:1000000']);
        D::savePromo($shop, $d, $r->user()->id);
        return redirect()->route('ra.discounts')->with('message', 'Promo code added.');
    }

    public function toggle(Request $r, int $promo)
    {
        D::togglePromo($this->owner($r), $promo, $r->user()->id);
        return redirect()->route('ra.discounts')->with('message', 'Promo code updated.');
    }
}
