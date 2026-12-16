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
        abort_unless(D::available() || \App\Services\RaMultibuy::available(), 403);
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
            'limits' => collect(D::ROLES)->mapWithKeys(fn ($role) => [$role => D::limit($shop, $role)]), 'log' => $log,
            'codesOn' => D::available(), 'multibuyOn' => \App\Services\RaMultibuy::available(),
            'offers' => \App\Services\RaMultibuy::available() ? DB::table('ra_multibuy_offers')->where('ra_shop_id', $shop)->orderByDesc('id')->get() : collect(),
            'offerLog' => \App\Services\RaMultibuy::available() ? DB::table('ra_sale_multibuys')->where('ra_shop_id', $shop)->orderByDesc('id')->limit(50)->get() : collect()]);
    }

    public function limits(Request $r)
    {
        $shop = $this->owner($r);
        abort_unless(D::available(), 403);
        $d = $r->validate(['manager' => 'required|integer|min:0|max:100', 'cashier' => 'required|integer|min:0|max:100']);
        D::saveLimits($shop, $d, $r->user()->id);
        return redirect()->route('ra.discounts')->with('message', 'Discount limits saved.');
    }

    public function promo(Request $r)
    {
        $shop = $this->owner($r);
        abort_unless(D::available(), 403);
        $d = $r->validate(['code' => 'required|string|max:30', 'description' => 'nullable|string|max:160', 'kind' => 'required|in:percent,amount',
            'value' => 'required|numeric|min:0.01|max:100000', 'category' => 'nullable|string|max:100', 'min_spend' => 'nullable|numeric|min:0|max:1000000',
            'starts_on' => 'nullable|date', 'ends_on' => 'nullable|date|after_or_equal:starts_on', 'max_uses' => 'nullable|integer|min:1|max:1000000']);
        D::savePromo($shop, $d, $r->user()->id);
        return redirect()->route('ra.discounts')->with('message', 'Promo code added.');
    }

    public function toggle(Request $r, int $promo)
    {
        $shop = $this->owner($r);
        abort_unless(D::available(), 403);
        D::togglePromo($shop, $promo, $r->user()->id);
        return redirect()->route('ra.discounts')->with('message', 'Promo code updated.');
    }

    public function offer(Request $r)
    {
        $shop = $this->owner($r);
        abort_unless(\App\Services\RaMultibuy::available(), 403);
        $d = $r->validate(['name' => 'required|string|max:80', 'kind' => 'required|in:free,bundle', 'buy_qty' => 'required|integer|min:1|max:50',
            'free_qty' => 'nullable|integer|min:1|max:50', 'bundle_price' => 'nullable|numeric|min:0.01|max:100000', 'product_sku' => 'nullable|string|max:100',
            'category' => 'nullable|string|max:100', 'starts_on' => 'nullable|date', 'ends_on' => 'nullable|date|after_or_equal:starts_on', 'stack_with_codes' => 'nullable|boolean']);
        \App\Services\RaMultibuy::save($shop, $d, $r->user()->id);
        return redirect()->route('ra.discounts')->with('message', 'Offer added. It applies at the till straight away.');
    }

    public function toggleOffer(Request $r, int $offer)
    {
        $shop = $this->owner($r);
        abort_unless(\App\Services\RaMultibuy::available(), 403);
        \App\Services\RaMultibuy::toggle($shop, $offer, $r->user()->id);
        return redirect()->route('ra.discounts')->with('message', 'Offer updated.');
    }
}
