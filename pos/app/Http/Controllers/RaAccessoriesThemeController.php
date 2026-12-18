<?php

namespace App\Http\Controllers;

use App\Services\RaAccessoriesTheme;
use App\Services\RaPriceLists;
use App\Services\RaTillDiscounts;
use App\Services\RaTradeWebsite;
use App\Services\StorefrontCatalogue;
use App\Services\StorefrontRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Accessories theme (18 Dec 2026). POS: pricing mode per design, top bar, promo banner and website promo codes
 * (owner or manager, own shop only). Website: check a promo code against the basket. Everything 404s while
 * RA_ACCESSORIES_THEME_ENABLED is off.
 */
final class RaAccessoriesThemeController extends Controller
{
    private function shop(Request $request): int
    {
        abort_unless(RaAccessoriesTheme::enabled(), 404);
        $u = $request->user();
        abort_unless($u && !$u->trashed() && $u->ra_status === 'active' && in_array($u->ra_role, RaPriceLists::MANAGERS, true), 403);
        $shop = (int) $u->ra_shop_id;
        abort_unless($shop && DB::table('ra_shops')->where('id', $shop)->where('status', 'approved')->exists(), 403);
        return $shop;
    }

    public function index(Request $request)
    {
        $shop = $this->shop($request);
        return view('ra.accessories-theme.settings', [
            'themes' => RaAccessoriesTheme::pricedThemes(), 'modes' => RaAccessoriesTheme::modes($shop), 'modeNames' => RaAccessoriesTheme::MODE_NAMES,
            'settings' => RaAccessoriesTheme::settings($shop), 'promos' => RaAccessoriesTheme::allCodes($shop),
            'promosReady' => RaAccessoriesTheme::promosReady(), 'tradeAccounts' => RaTradeWebsite::accountsEnabled(),
        ]);
    }

    public function mode(Request $request)
    {
        $shop = $this->shop($request);
        $d = $request->validate(['theme' => 'required|string|max:60', 'mode' => 'required|string|in:public,trade_only']);
        RaAccessoriesTheme::setMode($shop, $d['theme'], $d['mode'], (int) $request->user()->id);
        return redirect()->route('ra.accessories-theme')->with('message', $d['mode'] === 'trade_only'
            ? 'Saved. Visitors now see every product but no prices; approved trade accounts see their trade prices and order on account.'
            : 'Saved. Everyone sees prices and can order.');
    }

    public function settings(Request $request)
    {
        $shop = $this->shop($request);
        $d = $request->validate(['top_message' => 'nullable|string|max:160', 'free_delivery_from' => 'nullable|numeric|min:0|max:100000',
            'promo_banner' => 'nullable|string|max:200', 'promo_banner_code' => 'nullable|string|max:30']);
        RaAccessoriesTheme::saveSettings($shop, $d, (int) $request->user()->id);
        return redirect()->route('ra.accessories-theme')->with('message', 'Website top bar and promotion saved.');
    }

    /** New promo code for the website (an ordinary shop promo code, switched on for the website). */
    public function promo(Request $request)
    {
        $shop = $this->shop($request);
        abort_unless(RaAccessoriesTheme::promosReady(), 404);
        $d = $request->validate(['code' => 'required|string|max:30', 'description' => 'nullable|string|max:160', 'kind' => 'required|in:percent,amount',
            'value' => 'required|numeric|min:0.01|max:100000', 'category' => 'nullable|string|max:100', 'min_spend' => 'nullable|numeric|min:0|max:100000',
            'starts_on' => 'nullable|date', 'ends_on' => 'nullable|date|after_or_equal:starts_on', 'max_uses' => 'nullable|integer|min:1|max:1000000']);
        $id = DB::transaction(function () use ($shop, $d, $request) {
            $id = RaTillDiscounts::savePromo($shop, $d, (int) $request->user()->id);
            RaAccessoriesTheme::setWebsite($shop, $id, true, (int) $request->user()->id);
            return $id;
        });
        return redirect()->route('ra.accessories-theme')->with('message', 'Promo code '.DB::table('ra_promo_codes')->where('id', $id)->value('code').' is ready on your website.');
    }

    public function promoWebsite(Request $request, int $promo)
    {
        $shop = $this->shop($request);
        $on = (bool) $request->validate(['website' => 'required|boolean'])['website'];
        RaAccessoriesTheme::setWebsite($shop, $promo, $on, (int) $request->user()->id);
        return redirect()->route('ra.accessories-theme')->with('message', $on ? 'Code switched on for the website.' : 'Code switched off for the website. It still works at the till.');
    }

    /**
     * Website basket: check a promo code against the basket. Prices are taken from the shop's own catalogue for the
     * website branch, never from the browser. Nothing is reserved or counted; the order re-checks it.
     */
    public function check(Request $request): JsonResponse
    {
        abort_unless(RaAccessoriesTheme::promosReady(), 404);
        $d = $request->validate(['code' => 'required|string|max:30', 'items' => 'required|array|min:1|max:30',
            'items.*.id' => ['required', 'string', 'regex:/^stock-[1-9][0-9]{0,17}$/'], 'items.*.qty' => 'required|integer|min:1|max:5']);
        $shop = StorefrontRequests::shop();
        RaAccessoriesTheme::assertRetailOrdersOpen($shop, $request->getHost());
        $catalogue = collect(StorefrontCatalogue::items(false, StorefrontRequests::branch()))->keyBy('id');
        $lines = [];
        foreach ($d['items'] as $item) {
            $p = $catalogue->get($item['id']);
            if (!$p || !in_array($p['channel'] ?? null, ['buy', 'accessories'], true) || !isset($p['price'])) {
                return $this->reply(['errors' => ['items' => ['An item is no longer available. Please refresh your basket.']]], 422);
            }
            $lines[] = ['product_id' => (int) substr($item['id'], 6), 'qty' => (int) $item['qty'], 'unit_pence' => (int) round($p['price'] * 100)];
        }
        $q = RaAccessoriesTheme::promoQuote($shop, $d['code'], $lines);
        return $this->reply(['code' => $q['promo']->code, 'subtotal' => $q['before'] / 100, 'discount' => $q['discount'] / 100,
            'total' => ($q['before'] - $q['discount']) / 100, 'description' => $q['promo']->description]);
    }

    private function reply(array $body, int $status = 200): JsonResponse
    {
        return response()->json($body, $status)->header('Cache-Control', 'private, no-store');
    }
}
