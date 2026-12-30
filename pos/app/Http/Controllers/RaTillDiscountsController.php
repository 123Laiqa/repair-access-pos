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
        abort_unless(D::available() || \App\Services\RaMultibuy::available() || \App\Services\RaGiveaways::available(), 403);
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

    /**
     * Amount due before the sale is recorded (16 Dec 2026). The till's running total did not include multibuy
     * offers or promo / manual discounts, so a card terminal was asked for the full price and the sale then
     * refused the terminal payment as the wrong amount. This works the cart out the same way completeSale does
     * (price list, then multibuy, then any discount) inside a transaction that is always rolled back.
     */
    public function quote(Request $r)
    {
        $u = $r->user();
        abort_unless($u && $u->ra_status === 'active' && $u->ra_shop_id && in_array($u->ra_role, ['owner', 'manager', 'cashier'], true), 403);
        $shop = (int) $u->ra_shop_id;
        abort_unless(DB::table('ra_shops')->where('id', $shop)->where('status', 'approved')->exists(), 403);
        $d = $r->validate(['items' => 'required|array|min:1|max:500', 'items.*.product_id' => 'required|integer|not_in:0', 'items.*.quantity' => 'required|integer|min:1|max:10000', 'items.*.serial' => 'nullable|string|max:120',
            'customer_id' => 'nullable|integer|min:1', 'price_list_id' => 'nullable|integer|min:1',
            'promo_code' => 'nullable|string|max:30', 'discount_percent' => 'nullable|integer|min:0|max:100', 'discount_reason' => 'nullable|string|max:200']);
        $items = array_map(fn ($i) => ['product_id' => (int) $i['product_id'], 'quantity' => (int) $i['quantity'], 'serial' => (string) ($i['serial'] ?? '')], array_values($d['items']));
        // Till extras are added on top: offers and discounts never touch them.
        $extraItems = array_values(array_filter($items, fn ($i) => $i['product_id'] < 0));
        $extraRows = \App\Services\Till\RaTillExtras::products($shop, DB::table('ra_branches')->where('ra_shop_id', $shop)->pluck('id')->all(), array_column($extraItems, 'product_id'));
        $extras = 0;
        foreach ($extraItems as $i) $extras += (int) ($extraRows->get($i['product_id'])->price_pence ?? 0) * $i['quantity'];
        $items = array_values(array_filter($items, fn ($i) => $i['product_id'] > 0));
        $ids = array_values(array_unique(array_column($items, 'product_id')));
        $customer = !empty($d['customer_id']) ? (int) $d['customer_id'] : null;
        if ($customer && !DB::table('ra_customers')->where('ra_shop_id', $shop)->where('id', $customer)->exists()) abort(404);
        $override = !empty($d['price_list_id']) ? (int) $d['price_list_id'] : null;
        if ($override && !in_array($u->ra_role, \App\Services\RaPriceLists::MANAGERS, true)) abort(403, 'Only an owner or manager can choose a price list for a sale.');
        $products = DB::table('ra_products')->where('ra_shop_id', $shop)->whereIn('id', $ids)->where('is_active', true)->orderBy('id')->get()->keyBy('id');
        if ($products->count() !== count($ids)) return response()->json(['message' => 'One or more products are not available.'], 422);
        $sum = function () use (&$items, &$products) { $t = 0; foreach ($items as $i) $t += (int) $products[$i['product_id']]->price_pence * $i['quantity']; return $t; };
        $input = ['promo_code' => D::normaliseCode($d['promo_code'] ?? ''), 'discount_percent' => isset($d['discount_percent']) && (int) $d['discount_percent'] > 0 ? (int) $d['discount_percent'] : null,
            'discount_reason' => trim((string) ($d['discount_reason'] ?? ''))];
        $wantsDiscount = $input['promo_code'] !== '' || $input['discount_percent'] !== null;
        DB::beginTransaction();
        try {
            if (\App\Services\RaPriceLists::available()) {
                $list = \App\Services\RaPriceLists::resolve($shop, $customer, $override)['list'];
                if ($list) foreach (\App\Services\RaPriceLists::prices($shop, $list, $products) as $id => $unit) $products[$id]->price_pence = $unit;
            }
            // A phone with its own price beside the IMEI costs that, as in a bulk sale.
            if ($units = \App\Services\Phones\PhoneTill::own($shop, $items)) [$items, $products] = \App\Services\Phones\PhoneTill::split($items, $products, $units);
            $base = $sum();
            $applied = \App\Services\RaMultibuy::apply($shop, $products, $items);
            $afterOffers = $sum();
            $discountError = null;
            if ($wantsDiscount) {
                if ($applied && $input['promo_code'] !== '' && ($blocked = \App\Services\RaMultibuy::blocksCodes($applied)) !== null) {
                    $discountError = "Promo codes can't be used with the {$blocked} offer.";
                } elseif (!D::available()) {
                    $discountError = 'Discounts are switched off.';
                } else {
                    try {
                        D::apply($shop, $u, $products, $items, $input);
                    } catch (\Illuminate\Validation\ValidationException $e) {
                        $discountError = collect($e->errors())->flatten()->first();
                    }
                }
            }
            $total = $sum();
        } finally {
            DB::rollBack();
        }
        return response()->json([
            'base_pence' => $base + $extras,
            'offers' => array_map(fn ($a) => ['name' => (string) $a['offer']->name, 'saving_pence' => (int) $a['discount_pence']], $applied),
            'offer_saving_pence' => $base - $afterOffers,
            'discount_pence' => $discountError === null ? $afterOffers - $total : 0,
            'discount_error' => $discountError,
            'total_pence' => ($discountError === null ? $total : $afterOffers) + $extras,
        ]);
    }
}
