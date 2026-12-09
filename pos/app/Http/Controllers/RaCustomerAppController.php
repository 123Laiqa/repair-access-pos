<?php

namespace App\Http\Controllers;

use App\Services\RaCustomerMarket;
use App\Support\StorefrontTenant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** 0125: shop listing in the shared customer app (POS), Soft Access review (Super Admin) and the public link page. */
final class RaCustomerAppController
{
    public function __construct(private RaCustomerMarket $market) {}

    private function owner(Request $r): object
    {
        abort_unless(RaCustomerMarket::enabled(), 404);
        $u = $r->user();
        abort_unless($u && $u->ra_role === 'owner' && $u->ra_shop_id && !$u->ra_support_grant_id, 403);
        return $u;
    }

    private function superAdmin(Request $r): object
    {
        abort_unless(RaCustomerMarket::enabled(), 404);
        $u = $r->user();
        abort_unless($u && $u->ra_role === 'super_admin' && $u->ra_status === 'active', 403);
        return $u;
    }

    public function index(Request $r)
    {
        $u = $this->owner($r);
        $shop = (int) $u->ra_shop_id;
        $listing = $this->market->forShop($shop);
        $products = DB::table('ra_products')->where('ra_shop_id', $shop)->where('publish_website', 1)->where('is_active', 1)
            ->orderBy('name')->get(['id', 'name', 'sku', 'price_pence', 'app_price_pence', 'publish_app']);
        $preview = null;
        if ($listing) {
            try {
                $preview = $this->market->catalogue($listing);
            } catch (\Throwable) {
                $preview = null;
            } finally {
                StorefrontTenant::reset();
            }
        }
        return view('ra.customer-app.index', [
            'listing' => $listing, 'products' => $products, 'preview' => $preview,
            'branches' => DB::table('ra_branches')->where('ra_shop_id', $shop)->where('is_active', 1)->orderBy('id')->get(['id', 'name']),
            'shopName' => DB::table('ra_shops')->where('id', $shop)->value('name'),
            'link' => $listing ? route('ra.customer_app.link', $listing->slug) : null,
        ]);
    }

    public function save(Request $r)
    {
        $u = $this->owner($r);
        $d = $r->validate(['slug' => 'required|string|max:60', 'display_name' => 'required|string|min:2|max:120', 'branch_id' => 'nullable|integer|min:1']);
        $this->market->saveDraft($u, $d);
        return redirect()->route('ra.customer_app.index')->with('message', 'Listing saved. Choose the items to show, check the preview, then send it for approval.');
    }

    public function items(Request $r)
    {
        $u = $this->owner($r);
        $d = $r->validate(['shown' => 'nullable|array|max:5000', 'shown.*' => 'integer|min:1']);
        $n = $this->market->setItems($u, $d['shown'] ?? []);
        return redirect()->route('ra.customer_app.index')->with('message', $n.' '.($n === 1 ? 'item' : 'items').' will show in the app.');
    }

    public function submit(Request $r)
    {
        $u = $this->owner($r);
        $this->market->submit($u);
        return redirect()->route('ra.customer_app.index')->with('message', 'Sent to Soft Access for approval. Nothing is visible to customers until it is approved.');
    }

    public function admin(Request $r)
    {
        $this->superAdmin($r);
        $rows = DB::table('ra_app_sellers as s')->join('ra_shops as shop', 'shop.id', '=', 's.ra_shop_id')
            ->orderByRaw("CASE s.status WHEN 'pending' THEN 0 WHEN 'published' THEN 1 WHEN 'paused' THEN 2 ELSE 3 END")->orderBy('s.updated_at', 'desc')
            ->get(['s.*', 'shop.name as shop_name', 'shop.status as shop_status']);
        $counts = DB::table('ra_app_attributions')->selectRaw('seller_id, COUNT(*) as n')->groupBy('seller_id')->pluck('n', 'seller_id');
        return view('ra.customer-app.admin', ['rows' => $rows, 'counts' => $counts]);
    }

    public function review(Request $r, int $id)
    {
        $u = $this->superAdmin($r);
        $d = $r->validate(['action' => 'required|in:publish,pause,reject', 'note' => 'nullable|string|max:500']);
        $row = $this->market->review($u, $id, $d['action'], $d['note'] ?? null);
        return redirect()->route('ra.admin.customer_app')->with('message', $row->display_name.' is now '.$row->status.'.');
    }

    /** Public landing for a shop's QR code or link. */
    public function link(string $slug)
    {
        abort_unless(RaCustomerMarket::enabled(), 404);
        $seller = $this->market->published($slug);
        if (!$seller) {
            return response()->view('ra.customer-app.link', ['seller' => null, 'card' => null], 404)->header('Cache-Control', 'no-store');
        }
        try {
            $card = $this->market->card($seller);
        } catch (\Throwable) {
            $card = null;
        } finally {
            StorefrontTenant::reset();
        }
        $web = DB::table('ra_storefront_domains')->where('ra_shop_id', $seller->ra_shop_id)->orderBy('id')->value('domain');
        return response()->view('ra.customer-app.link', ['seller' => $seller, 'card' => $card, 'web' => $web,
            'appUrl' => config('ra_customer_market.app_scheme').'://seller/'.$seller->slug], $card ? 200 : 503)->header('Cache-Control', 'no-store');
    }
}
