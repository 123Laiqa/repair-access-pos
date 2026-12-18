<?php

namespace App\Services\Marketplaces;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Connects shops' marketplace accounts to the POS:
 *  - listings are linked to POS products by SKU (or by hand) and receive stock (and optionally prices) from the POS;
 *  - orders are imported; accepting reserves POS stock, shipping sends tracking back to the marketplace;
 *  - customer messages come into the POS and replies go back.
 */
final class Marketplaces
{
    /** Platforms in delivery order. Only connectors that exist can be switched on. */
    public const PLATFORMS = [
        'backmarket' => ['Back Market', true],
        'shopify' => ['Shopify', false],
        'ebay' => ['eBay', false],
        'etsy' => ['Etsy', false],
        'amazon' => ['Amazon', false],
    ];

    public static ?\Closure $factory = null;

    /** Back Market keeps its existing behaviour; Shopify, eBay and Amazon each need their own switch (on hold, off). */
    public static function isAvailable(string $platform): bool
    {
        if (!isset(self::PLATFORMS[$platform])) return false;
        return self::PLATFORMS[$platform][1] || (bool) config('ra_marketplaces.'.$platform.'.enabled', false);
    }

    /** [platform => [label, available]] for the pages. */
    public static function platforms(): array
    {
        $out = [];
        foreach (self::PLATFORMS as $k => [$label]) $out[$k] = [$label, self::isAvailable($k)];
        return $out;
    }

    /** How a shop connects: a pasted token (Back Market), store + token (Shopify) or the marketplace's own sign-in page. */
    public static function connectKind(string $platform): string
    {
        return match ($platform) { 'shopify' => 'store_token', 'ebay', 'amazon' => 'oauth', default => 'token' };
    }

    public static function keysReady(string $platform): bool
    {
        return match ($platform) { 'ebay' => EbayConnector::keysReady(), 'amazon' => AmazonConnector::keysReady(), default => true };
    }

    public function connector(object $connection): MarketplaceConnector
    {
        $creds = json_decode(Crypt::decryptString($connection->encrypted_credentials), true, 512, JSON_THROW_ON_ERROR);
        if (self::$factory) return (self::$factory)($connection, $creds);
        return match ($connection->platform) {
            'backmarket' => new BackMarketConnector($creds['token'], $connection->region, 'Shop'.$connection->ra_shop_id),
            'shopify' => new ShopifyConnector($creds['store'], $creds['token']),
            'ebay' => new EbayConnector($creds['refresh_token']),
            'amazon' => new AmazonConnector($creds['refresh_token'], $creds['seller_id']),
            default => throw ValidationException::withMessages(['platform' => 'This marketplace is not available yet.']),
        };
    }

    public function connection(int $shop, string $platform): ?object
    {
        return DB::table('ra_marketplace_connections')->where('ra_shop_id', $shop)->where('platform', $platform)->first();
    }

    public function connect(int $shop, int $actor, string $platform, array $input): object
    {
        if (!self::isAvailable($platform)) throw ValidationException::withMessages(['platform' => 'This marketplace is not available yet.']);
        $token = trim((string) ($input['token'] ?? ''));
        $existing = $this->connection($shop, $platform);
        $kind = self::connectKind($platform);
        // Marketplaces with their own sign-in page only save settings here; the sign-in goes through authorize/callback.
        if ($kind === 'oauth') { $token = ''; if (!$existing) throw ValidationException::withMessages(['token' => 'Use "Connect with '.self::PLATFORMS[$platform][0].'" first.']); }
        if ($token === '' && !$existing) throw ValidationException::withMessages(['token' => 'Paste the API token from your marketplace seller account.']);
        $store = null;
        if ($kind === 'store_token' && $token !== '') {
            $store = ShopifyConnector::normaliseStore((string) ($input['store'] ?? ''));
            if (!$store) throw ValidationException::withMessages(['store' => 'Enter your Shopify address, for example yourshop.myshopify.com.']);
        }
        $region = array_key_exists($input['region'] ?? '', BackMarketConnector::REGIONS) ? $input['region'] : 'uk';
        $row = ['region' => $region, 'enabled' => true, 'updated_at' => now(),
            'stock_branch_id' => $input['stock_branch_id'] ?? null,
            'sync_stock' => !empty($input['sync_stock']), 'sync_prices' => !empty($input['sync_prices']),
            'sync_orders' => !empty($input['sync_orders']), 'sync_messages' => !empty($input['sync_messages']),
            'price_source' => in_array($input['price_source'] ?? null, ['retail', 'web', 'app', 'trade'], true) ? $input['price_source'] : 'web'];
        if ($kind !== 'token') $row['region'] = 'uk';
        if ($token !== '') $row['encrypted_credentials'] = Crypt::encryptString(json_encode(['token' => $token] + ($store ? ['store' => $store] : []), JSON_THROW_ON_ERROR));
        // Verify before saving new credentials.
        $probe = (object) ($row + ['platform' => $platform, 'ra_shop_id' => $shop, 'encrypted_credentials' => $row['encrypted_credentials'] ?? $existing->encrypted_credentials]);
        $this->connector($probe)->verify();
        DB::table('ra_marketplace_connections')->updateOrInsert(['ra_shop_id' => $shop, 'platform' => $platform], $row + ['created_at' => $existing->created_at ?? now(), 'last_error' => null]);
        $this->audit($shop, $actor, 'marketplace.connected', ['platform' => $platform]);
        return $this->connection($shop, $platform);
    }

    /** Save credentials returned by a marketplace's sign-in page (eBay, Amazon), verify them, then keep the shop's settings. */
    public function connectSignedIn(int $shop, int $actor, string $platform, array $creds): object
    {
        if (!self::isAvailable($platform) || self::connectKind($platform) !== 'oauth') throw ValidationException::withMessages(['platform' => 'This marketplace is not available yet.']);
        $existing = $this->connection($shop, $platform);
        $row = ['encrypted_credentials' => Crypt::encryptString(json_encode($creds, JSON_THROW_ON_ERROR)), 'region' => 'uk', 'enabled' => true, 'updated_at' => now(), 'last_error' => null];
        $this->connector((object) ($row + ['platform' => $platform, 'ra_shop_id' => $shop]))->verify();
        // First connection: orders and stock on, prices and messages off until the owner chooses.
        $defaults = $existing ? [] : ['sync_stock' => true, 'sync_prices' => false, 'sync_orders' => true, 'sync_messages' => false, 'price_source' => 'web', 'created_at' => now()];
        DB::table('ra_marketplace_connections')->updateOrInsert(['ra_shop_id' => $shop, 'platform' => $platform], $row + $defaults);
        $this->audit($shop, $actor, 'marketplace.connected', ['platform' => $platform]);
        return $this->connection($shop, $platform);
    }

    public function disconnect(int $shop, int $actor, string $platform): void
    {
        DB::table('ra_marketplace_connections')->where('ra_shop_id', $shop)->where('platform', $platform)->update(['enabled' => false, 'updated_at' => now()]);
        $this->audit($shop, $actor, 'marketplace.switched_off', ['platform' => $platform]);
    }

    private function audit(int $shop, ?int $actor, string $action, array $details): void
    {
        DB::table('ra_audit_logs')->insert(['actor_id' => $actor, 'ra_shop_id' => $shop, 'action' => $action, 'details' => json_encode($details), 'created_at' => now(), 'updated_at' => now()]);
    }

    /** Stock the marketplace may sell: the chosen branch, or all active branches. */
    public function availableStock(object $connection, int $productId): int
    {
        $q = DB::table('ra_stocks as s')->join('ra_branches as b', 'b.id', '=', 's.ra_branch_id')
            ->where('s.ra_shop_id', $connection->ra_shop_id)->where('s.ra_product_id', $productId)->where('b.is_active', 1);
        if ($connection->stock_branch_id) $q->where('s.ra_branch_id', $connection->stock_branch_id);
        return max(0, (int) $q->sum('s.quantity'));
    }

    private function price(object $connection, object $p): ?int
    {
        return match ($connection->price_source) {
            'retail' => (int) $p->price_pence,
            'trade' => $p->trade_price_pence !== null ? (int) $p->trade_price_pence : null,
            'app' => (int) ($p->app_price_pence ?? $p->website_price_pence ?? $p->price_pence),
            default => (int) ($p->website_price_pence ?? $p->price_pence),
        };
    }

    /** Pull listings and link them to POS products with the same SKU. */
    public function syncListings(object $connection): int
    {
        $linked = 0;
        foreach ($this->connector($connection)->listings() as $l) {
            if ($l['id'] === '') continue;
            $existing = DB::table('ra_marketplace_listings')->where('ra_shop_id', $connection->ra_shop_id)->where('platform', $connection->platform)
                ->where('external_listing_id', $l['id'])->first();
            $productId = $existing->ra_product_id ?? DB::table('ra_products')->where('ra_shop_id', $connection->ra_shop_id)->where('sku', $l['sku'])->value('id');
            DB::table('ra_marketplace_listings')->updateOrInsert(['ra_shop_id' => $connection->ra_shop_id, 'platform' => $connection->platform, 'external_listing_id' => $l['id']],
                ['external_sku' => $l['sku'], 'title' => mb_substr($l['title'], 0, 255), 'ra_product_id' => $productId, 'remote_quantity' => $l['quantity'],
                    'remote_price_pence' => $l['price_pence'], 'updated_at' => now(), 'created_at' => $existing->created_at ?? now()]);
            if ($productId) $linked++;
        }
        return $linked;
    }

    public function link(int $shop, int $listingRowId, ?int $productId): void
    {
        if ($productId !== null) abort_unless(DB::table('ra_products')->where('ra_shop_id', $shop)->where('id', $productId)->exists(), 422, 'Choose one of your products.');
        $n = DB::table('ra_marketplace_listings')->where('ra_shop_id', $shop)->where('id', $listingRowId)->update(['ra_product_id' => $productId, 'pushed_quantity' => null, 'updated_at' => now()]);
        abort_unless($n === 1, 404);
    }

    /** Push stock (and prices when switched on) for linked listings that changed. */
    public function pushStock(object $connection): int
    {
        if (!$connection->sync_stock && !$connection->sync_prices) return 0;
        $client = $this->connector($connection);
        $pushed = 0;
        $rows = DB::table('ra_marketplace_listings as l')->join('ra_products as p', function ($j) {
            $j->on('p.id', '=', 'l.ra_product_id')->on('p.ra_shop_id', '=', 'l.ra_shop_id');
        })->where('l.ra_shop_id', $connection->ra_shop_id)->where('l.platform', $connection->platform)->get(['l.*', 'p.price_pence', 'p.trade_price_pence', 'p.website_price_pence', 'p.app_price_pence', 'p.is_active']);
        foreach ($rows as $row) {
            $qty = $connection->sync_stock ? ($row->is_active ? $this->availableStock($connection, (int) $row->ra_product_id) : 0) : null;
            $price = $connection->sync_prices ? $this->price($connection, $row) : null;
            $qty = ($qty !== null && $qty === $row->pushed_quantity) ? null : $qty;
            $price = ($price !== null && $price === ($row->pushed_price_pence === null ? null : (int) $row->pushed_price_pence)) ? null : $price;
            if ($qty === null && $price === null) continue;
            $client->updateListing($row->external_listing_id, $qty, $price);
            DB::table('ra_marketplace_listings')->where('id', $row->id)->update(array_filter(['pushed_quantity' => $qty, 'pushed_price_pence' => $price], fn ($v) => $v !== null)
                + ['pushed_at' => now(), 'updated_at' => now()]);
            $pushed++;
        }
        return $pushed;
    }

    /** Import new and to-ship orders. */
    public function syncOrders(object $connection): int
    {
        if (!$connection->sync_orders) return 0;
        $new = 0;
        foreach ($this->connector($connection)->orders() as $o) {
            $existing = DB::table('ra_marketplace_orders')->where('ra_shop_id', $connection->ra_shop_id)->where('platform', $connection->platform)->where('external_order_id', $o['id'])->first();
            $row = ['remote_state' => $o['state'], 'customer_name' => mb_substr($o['customer_name'], 0, 200), 'customer_email' => $o['customer_email'],
                'total_pence' => $o['total_pence'], 'currency' => $o['currency'], 'payload' => json_encode($o), 'ordered_at' => $o['ordered_at'] ? date('Y-m-d H:i:s', strtotime($o['ordered_at'])) : null,
                'updated_at' => now()];
            if ($existing) {
                DB::table('ra_marketplace_orders')->where('id', $existing->id)->update($row);
            } else {
                DB::table('ra_marketplace_orders')->insert($row + ['ra_shop_id' => $connection->ra_shop_id, 'platform' => $connection->platform, 'external_order_id' => $o['id'],
                    'status' => 'new', 'created_at' => now()]);
                $new++;
            }
        }
        return $new;
    }

    public function syncMessages(object $connection): int
    {
        if (!$connection->sync_messages) return 0;
        $new = 0;
        foreach ($this->connector($connection)->messages() as $m) {
            $new += DB::table('ra_marketplace_messages')->insertOrIgnore(['ra_shop_id' => $connection->ra_shop_id, 'platform' => $connection->platform,
                'external_thread_id' => $m['thread_id'], 'external_message_id' => $m['message_id'], 'external_order_id' => $m['order_id'] ?: null,
                'direction' => $m['from_customer'] ? 'in' : 'out', 'author' => mb_substr($m['author'], 0, 120), 'body' => $m['body'],
                'sent_at' => $m['sent_at'] ? date('Y-m-d H:i:s', strtotime($m['sent_at'])) : null, 'created_at' => now(), 'updated_at' => now()]);
        }
        return $new;
    }

    /** Full sync for one connection; errors are stored, not thrown, so one shop never blocks the others. */
    public function sync(object $connection): array
    {
        $result = ['listings' => 0, 'stock' => 0, 'orders' => 0, 'messages' => 0];
        try {
            $result['listings'] = $this->syncListings($connection);
            $result['orders'] = $this->syncOrders($connection);
            $result['stock'] = $this->pushStock($connection);
            $result['messages'] = $this->syncMessages($connection);
            DB::table('ra_marketplace_connections')->where('id', $connection->id)->update(['last_sync_at' => now(), 'last_error' => null]);
        } catch (\Throwable $e) {
            $message = $e instanceof ValidationException ? collect($e->errors())->flatten()->first() : 'Sync failed ('.class_basename($e).').';
            DB::table('ra_marketplace_connections')->where('id', $connection->id)->update(['last_error' => mb_substr((string) $message, 0, 500), 'last_sync_at' => now()]);
            $result['error'] = $message;
        }
        return $result;
    }

    public function syncAll(): int
    {
        $n = 0;
        foreach (DB::table('ra_marketplace_connections')->where('enabled', 1)->get() as $c) {
            if (!self::isAvailable($c->platform)) continue;
            $this->sync($c);
            $n++;
        }
        return $n;
    }

    private function order(int $shop, int $id): object
    {
        $o = DB::table('ra_marketplace_orders')->where('ra_shop_id', $shop)->where('id', $id)->lockForUpdate()->first();
        abort_unless($o, 404);
        return $o;
    }

    /**
     * Accept an order: check and deduct POS stock for every line (linked by listing SKU), then accept on the marketplace.
     * If the marketplace refuses, the stock deduction is rolled back.
     */
    public function accept(int $shop, int $actor, int $orderId): void
    {
        DB::transaction(function () use ($shop, $actor, $orderId) {
            $o = $this->order($shop, $orderId);
            abort_unless($o->status === 'new', 422, 'This order was already handled.');
            $connection = $this->connection($shop, $o->platform);
            $data = json_decode($o->payload, true, 512, JSON_THROW_ON_ERROR);
            foreach ($data['lines'] as $line) {
                $productId = DB::table('ra_marketplace_listings')->where('ra_shop_id', $shop)->where('platform', $o->platform)->where('external_sku', $line['sku'])->whereNotNull('ra_product_id')->value('ra_product_id')
                    ?? DB::table('ra_products')->where('ra_shop_id', $shop)->where('sku', $line['sku'])->value('id');
                if (!$productId) throw ValidationException::withMessages(['order' => 'Link the listing "'.$line['sku'].'" to a POS product first.']);
                $branch = $connection->stock_branch_id ?: DB::table('ra_stocks as s')->join('ra_branches as b', 'b.id', '=', 's.ra_branch_id')
                    ->where('s.ra_shop_id', $shop)->where('s.ra_product_id', $productId)->where('b.is_active', 1)->where('s.quantity', '>=', $line['quantity'])
                    ->orderByDesc('s.quantity')->value('s.ra_branch_id');
                $stock = $branch ? DB::table('ra_stocks')->where('ra_shop_id', $shop)->where('ra_branch_id', $branch)->where('ra_product_id', $productId)->lockForUpdate()->first() : null;
                if (!$stock || (int) $stock->quantity < (int) $line['quantity']) throw ValidationException::withMessages(['order' => 'Not enough POS stock for "'.$line['sku'].'".']);
                DB::table('ra_stocks')->where('id', $stock->id)->decrement('quantity', (int) $line['quantity'], ['updated_at' => now()]);
                DB::table('ra_stock_movements')->insert(['ra_shop_id' => $shop, 'ra_branch_id' => $branch, 'ra_product_id' => $productId, 'user_id' => $actor,
                    'quantity_change' => -(int) $line['quantity'], 'reason' => mb_substr('marketplace:'.$o->platform.':'.$o->external_order_id, 0, 50),
                    'created_at' => now(), 'updated_at' => now()]);
            }
            $this->connector($connection)->acceptOrder($data);
            DB::table('ra_marketplace_orders')->where('id', $o->id)->update(['status' => 'accepted', 'stock_deducted' => true, 'handled_by' => $actor, 'updated_at' => now()]);
            $this->audit($shop, $actor, 'marketplace.order_accepted', ['platform' => $o->platform, 'order' => $o->external_order_id]);
        }, 3);
    }

    public function ship(int $shop, int $actor, int $orderId, string $tracking, string $carrier): void
    {
        DB::transaction(function () use ($shop, $actor, $orderId, $tracking, $carrier) {
            $o = $this->order($shop, $orderId);
            abort_unless($o->status === 'accepted', 422, 'Accept the order before shipping it.');
            $this->connector($this->connection($shop, $o->platform))->shipOrder(json_decode($o->payload, true, 512, JSON_THROW_ON_ERROR), $tracking, $carrier);
            DB::table('ra_marketplace_orders')->where('id', $o->id)->update(['status' => 'shipped', 'tracking_number' => $tracking, 'carrier' => $carrier, 'handled_by' => $actor, 'updated_at' => now()]);
            $this->audit($shop, $actor, 'marketplace.order_shipped', ['platform' => $o->platform, 'order' => $o->external_order_id]);
        });
    }

    public function reply(int $shop, int $actor, string $platform, string $threadId, string $body): void
    {
        $connection = $this->connection($shop, $platform);
        abort_unless($connection && DB::table('ra_marketplace_messages')->where('ra_shop_id', $shop)->where('platform', $platform)->where('external_thread_id', $threadId)->exists(), 404);
        $this->connector($connection)->reply($threadId, $body);
        DB::table('ra_marketplace_messages')->insert(['ra_shop_id' => $shop, 'platform' => $platform, 'external_thread_id' => $threadId, 'external_message_id' => null,
            'direction' => 'out', 'author' => 'Shop', 'body' => $body, 'sent_at' => now(), 'sent_by' => $actor, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('ra_marketplace_messages')->where('ra_shop_id', $shop)->where('platform', $platform)->where('external_thread_id', $threadId)->whereNull('read_at')->update(['read_at' => now()]);
    }

    public function createListings(int $shop, int $actor, string $platform, array $rows): string
    {
        $connection = $this->connection($shop, $platform);
        abort_unless($connection && $connection->enabled, 422, 'Connect this marketplace first.');
        $products = DB::table('ra_products')->where('ra_shop_id', $shop)->whereIn('id', array_column($rows, 'ra_product_id'))->get()->keyBy('id');
        $payload = [];
        foreach ($rows as $r) {
            $p = $products->get((int) $r['ra_product_id']);
            abort_unless($p, 422, 'Choose your own products.');
            $payload[] = ['sku' => $p->sku, 'product_id' => $r['marketplace_product_id'], 'quantity' => $this->availableStock($connection, (int) $p->id),
                'price_pence' => $this->price($connection, $p) ?? (int) $p->price_pence, 'grade' => (int) $r['grade']];
        }
        $task = $this->connector($connection)->createListings($payload);
        $this->audit($shop, $actor, 'marketplace.listings_created', ['platform' => $platform, 'count' => count($payload), 'task' => $task]);
        return $task;
    }
}
