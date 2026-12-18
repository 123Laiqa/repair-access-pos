<?php

namespace App\Http\Controllers;

use App\Services\Marketplaces\BackMarketConnector;
use App\Services\Marketplaces\Marketplaces;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final class RaMarketplaceController extends RaOperationsController
{
    private function platform(string $platform): string
    {
        abort_unless(isset(Marketplaces::PLATFORMS[$platform]), 404);
        return $platform;
    }

    public function index(Request $request, Marketplaces $m)
    {
        $shop = $this->member($request, ['owner', 'manager']);
        $connections = DB::table('ra_marketplace_connections')->where('ra_shop_id', $shop)->get()->keyBy('platform');
        $counts = DB::table('ra_marketplace_orders')->where('ra_shop_id', $shop)->whereIn('status', ['new', 'accepted'])->selectRaw('platform, count(*) n')->groupBy('platform')->pluck('n', 'platform');
        $unread = DB::table('ra_marketplace_messages')->where('ra_shop_id', $shop)->where('direction', 'in')->whereNull('read_at')->selectRaw('platform, count(*) n')->groupBy('platform')->pluck('n', 'platform');
        return view('ra.marketplaces.index', ['platforms' => Marketplaces::platforms(), 'connections' => $connections, 'counts' => $counts, 'unread' => $unread]);
    }

    public function show(Request $request, string $platform, Marketplaces $m)
    {
        $shop = $this->member($request, ['owner', 'manager']);
        $platform = $this->platform($platform);
        $connection = $m->connection($shop, $platform);
        $branches = DB::table('ra_branches')->where('ra_shop_id', $shop)->where('is_active', 1)->whereNull('deleted_at')->orderBy('name')->get(['id', 'name']);
        $listings = DB::table('ra_marketplace_listings as l')->leftJoin('ra_products as p', 'p.id', '=', 'l.ra_product_id')->where('l.ra_shop_id', $shop)->where('l.platform', $platform)
            ->orderBy('l.external_sku')->limit(500)->get(['l.*', 'p.name as product_name']);
        $orders = DB::table('ra_marketplace_orders')->where('ra_shop_id', $shop)->where('platform', $platform)->orderByRaw("status = 'new' desc")->orderByDesc('ordered_at')->limit(200)->get();
        $threads = DB::table('ra_marketplace_messages')->where('ra_shop_id', $shop)->where('platform', $platform)->orderBy('sent_at')->get()->groupBy('external_thread_id');
        $products = DB::table('ra_products')->where('ra_shop_id', $shop)->where('sku', '!=', 'RA-REPAIR-SERVICE')->orderBy('name')->limit(2000)->get(['id', 'name', 'sku']);
        return view('ra.marketplaces.show', ['platform' => $platform, 'label' => Marketplaces::PLATFORMS[$platform][0], 'available' => Marketplaces::isAvailable($platform),
            'kind' => Marketplaces::connectKind($platform), 'keysReady' => Marketplaces::keysReady($platform),
            'connection' => $connection, 'branches' => $branches, 'listings' => $listings, 'orders' => $orders, 'threads' => $threads, 'products' => $products,
            'regions' => array_keys(BackMarketConnector::REGIONS)]);
    }

    public function connect(Request $request, string $platform, Marketplaces $m)
    {
        $shop = $this->member($request, ['owner']);
        $data = $request->validate(['token' => 'nullable|string|max:500', 'store' => 'nullable|string|max:120', 'region' => 'nullable|in:uk,eu,us',
            'stock_branch_id' => ['nullable', 'integer', Rule::exists('ra_branches', 'id')->where('ra_shop_id', $shop)],
            'sync_stock' => 'nullable|boolean', 'sync_prices' => 'nullable|boolean', 'sync_orders' => 'nullable|boolean', 'sync_messages' => 'nullable|boolean',
            'price_source' => 'nullable|in:retail,web,app,trade']);
        $m->connect($shop, (int) $request->user()->id, $this->platform($platform), $data);
        return back()->with('message', 'Connected. Use "Sync now" to load listings, orders and messages.');
    }

    /** Send the owner to eBay's or Amazon's own sign-in page. The state is kept in the session and checked on return. */
    public function authorize(Request $request, string $platform)
    {
        $this->member($request, ['owner']);
        $platform = $this->platform($platform);
        abort_unless(Marketplaces::isAvailable($platform) && Marketplaces::connectKind($platform) === 'oauth', 404);
        if (!Marketplaces::keysReady($platform)) return back()->withErrors(['marketplace' => Marketplaces::PLATFORMS[$platform][0].' needs Repair Access\'s developer keys before shops can connect.']);
        $state = \Illuminate\Support\Str::random(40);
        $request->session()->put('ra_mkt_oauth', ['platform' => $platform, 'state' => $state, 'at' => now()->timestamp]);
        return redirect()->away($platform === 'ebay' ? \App\Services\Marketplaces\EbayConnector::consentUrl($state) : \App\Services\Marketplaces\AmazonConnector::consentUrl($state));
    }

    public function callback(Request $request, string $platform, Marketplaces $m)
    {
        $shop = $this->member($request, ['owner']);
        $platform = $this->platform($platform);
        abort_unless(Marketplaces::isAvailable($platform) && Marketplaces::connectKind($platform) === 'oauth', 404);
        $saved = $request->session()->pull('ra_mkt_oauth');
        $state = (string) $request->query('state', '');
        if (!$saved || $saved['platform'] !== $platform || $state === '' || !hash_equals($saved['state'], $state) || now()->timestamp - $saved['at'] > 900) {
            return redirect()->route('ra.marketplaces.show', $platform)->withErrors(['marketplace' => 'That sign-in link expired or didn\'t come from this page. Try again.']);
        }
        $code = (string) ($platform === 'ebay' ? $request->query('code', '') : $request->query('spapi_oauth_code', ''));
        if ($code === '') return redirect()->route('ra.marketplaces.show', $platform)->withErrors(['marketplace' => 'The sign-in was cancelled.']);
        $creds = $platform === 'ebay' ? \App\Services\Marketplaces\EbayConnector::exchange($code)
            : \App\Services\Marketplaces\AmazonConnector::exchange($code, (string) $request->query('selling_partner_id', ''));
        $m->connectSignedIn($shop, (int) $request->user()->id, $platform, $creds);
        return redirect()->route('ra.marketplaces.show', $platform)->with('message', 'Connected. Check the settings, then use "Sync now".');
    }

    public function disconnect(Request $request, string $platform, Marketplaces $m)
    {
        $shop = $this->member($request, ['owner']);
        $m->disconnect($shop, (int) $request->user()->id, $this->platform($platform));
        return back()->with('message', 'Switched off. Nothing is deleted; switch it on again any time.');
    }

    public function sync(Request $request, string $platform, Marketplaces $m)
    {
        $shop = $this->member($request, ['owner', 'manager']);
        $connection = $m->connection($shop, $this->platform($platform));
        abort_unless($connection && $connection->enabled, 422, 'Connect this marketplace first.');
        $r = $m->sync($connection);
        return back()->with('message', isset($r['error']) ? 'Sync problem: '.$r['error']
            : "Synced: {$r['listings']} linked listing(s), {$r['orders']} new order(s), {$r['stock']} stock update(s), {$r['messages']} new message(s).");
    }

    public function link(Request $request, string $platform, int $id, Marketplaces $m)
    {
        $shop = $this->member($request, ['owner', 'manager']);
        $this->platform($platform);
        $productId = $request->validate(['ra_product_id' => 'nullable|integer'])['ra_product_id'] ?? null;
        $m->link($shop, $id, $productId ? (int) $productId : null);
        return back()->with('message', 'Listing link saved.');
    }

    public function accept(Request $request, string $platform, int $id, Marketplaces $m)
    {
        $shop = $this->member($request, ['owner', 'manager', 'cashier']);
        $this->platform($platform);
        $m->accept($shop, (int) $request->user()->id, $id);
        return back()->with('message', 'Order accepted and stock deducted.');
    }

    public function ship(Request $request, string $platform, int $id, Marketplaces $m)
    {
        $shop = $this->member($request, ['owner', 'manager', 'cashier']);
        $this->platform($platform);
        $data = $request->validate(['tracking_number' => 'required|string|max:64', 'carrier' => 'required|string|max:60']);
        $m->ship($shop, (int) $request->user()->id, $id, trim($data['tracking_number']), trim($data['carrier']));
        return back()->with('message', 'Marked as shipped. Tracking sent to the marketplace.');
    }

    public function reply(Request $request, string $platform, Marketplaces $m)
    {
        $shop = $this->member($request, ['owner', 'manager', 'cashier']);
        $data = $request->validate(['thread_id' => 'required|string|max:64', 'body' => 'required|string|min:2|max:5000']);
        $m->reply($shop, (int) $request->user()->id, $this->platform($platform), $data['thread_id'], trim($data['body']));
        return back()->with('message', 'Reply sent.');
    }

    public function createListings(Request $request, string $platform, Marketplaces $m)
    {
        $shop = $this->member($request, ['owner', 'manager']);
        $data = $request->validate(['ra_product_id' => 'required|integer', 'marketplace_product_id' => 'required|string|max:64', 'grade' => 'required|integer|min:0|max:12']);
        $task = $m->createListings($shop, (int) $request->user()->id, $this->platform($platform), [$data]);
        return back()->with('message', 'Listing sent to the marketplace (reference '.$task.'). It appears after the marketplace processes it.');
    }
}
