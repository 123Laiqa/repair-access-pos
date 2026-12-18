<?php

namespace App\Services\Connections;

use App\Services\Platform\RaWebhooks;
use Illuminate\Support\Facades\{Crypt, DB, Http, Schema};
use Illuminate\Validation\ValidationException;

/**
 * Pushes POS stock levels (and, if the owner chooses, prices) to a shop's own WooCommerce store, matched by SKU.
 * Uses the WooCommerce REST API v3 with the shop's own read/write key. Paid web orders can be brought in too
 * (RA_WOOCOMMERCE_ORDERS): they wait in the POS until staff accept them, which takes the items out of POS stock.
 */
final class RaWooCommerce
{
    public static function available(): bool
    {
        return (bool) config('ra_connections.woocommerce_enabled') && Schema::hasTable('ra_woocommerce_connections');
    }

    public static function connection(int $shopId): ?object
    {
        return DB::table('ra_woocommerce_connections')->where('ra_shop_id', $shopId)->first();
    }

    public static function save(int $shopId, array $d, int $actor): void
    {
        $url = rtrim(trim($d['store_url']), '/');
        if ($p = RaWebhooks::urlProblem($url)) throw ValidationException::withMessages(['store_url' => $p]);
        if (parse_url($url, PHP_URL_QUERY) !== null || parse_url($url, PHP_URL_FRAGMENT) !== null) throw ValidationException::withMessages(['store_url' => 'Use the shop address only, for example https://www.yourshop.co.uk.']);
        if (!preg_match('/^ck_[a-f0-9]{40}$/', $d['consumer_key'] ?? '') && empty(self::connection($shopId))) throw ValidationException::withMessages(['consumer_key' => 'Paste the Consumer key from WooCommerce (it starts ck_).']);
        if ($d['branch_id'] ?? null) abort_unless(DB::table('ra_branches')->where('id', $d['branch_id'])->where('ra_shop_id', $shopId)->exists(), 422);
        $row = ['store_url' => $url, 'ra_branch_id' => $d['branch_id'] ?? null, 'push_prices' => (bool) ($d['push_prices'] ?? false), 'updated_at' => now()];
        if (self::ordersOn() && array_key_exists('import_orders', $d)) {
            $row['import_orders'] = (bool) $d['import_orders'];
            // Only orders placed after the owner switches this on come in; older orders are never back-filled.
            if ($row['import_orders'] && !(self::connection($shopId)->import_orders ?? false)) $row['orders_after'] = now();
        }
        if (!empty($d['consumer_key'])) {
            if (!preg_match('/^ck_[a-f0-9]{40}$/', $d['consumer_key'])) throw ValidationException::withMessages(['consumer_key' => 'Paste the Consumer key from WooCommerce (it starts ck_).']);
            if (!preg_match('/^cs_[a-f0-9]{40}$/', $d['consumer_secret'] ?? '')) throw ValidationException::withMessages(['consumer_secret' => 'Paste the Consumer secret from WooCommerce (it starts cs_).']);
            $row += ['consumer_key_encrypted' => Crypt::encryptString($d['consumer_key']), 'consumer_secret_encrypted' => Crypt::encryptString($d['consumer_secret'])];
        }
        $old = self::connection($shopId);
        if ($old && $old->store_url !== $url) DB::table('ra_woocommerce_product_links')->where('ra_shop_id', $shopId)->delete(); // a different store: match SKUs again
        DB::table('ra_woocommerce_connections')->updateOrInsert(['ra_shop_id' => $shopId], $row + ($old ? [] : ['active' => false, 'created_by' => $actor, 'created_at' => now()]));
        self::audit($shopId, $actor, 'woocommerce.saved', ['store' => parse_url($url, PHP_URL_HOST), 'push_prices' => $row['push_prices']]);
    }

    public static function setActive(int $shopId, bool $on, int $actor): void
    {
        abort_unless(self::connection($shopId), 404);
        DB::table('ra_woocommerce_connections')->where('ra_shop_id', $shopId)->update(['active' => $on, 'updated_at' => now()]);
        self::audit($shopId, $actor, $on ? 'woocommerce.started' : 'woocommerce.paused', []);
    }

    public static function disconnect(int $shopId, int $actor): void
    {
        DB::table('ra_woocommerce_product_links')->where('ra_shop_id', $shopId)->delete();
        DB::table('ra_woocommerce_connections')->where('ra_shop_id', $shopId)->delete();
        self::audit($shopId, $actor, 'woocommerce.disconnected', []);
    }

    private static function client(object $c)
    {
        $host = parse_url($c->store_url, PHP_URL_HOST);
        $ips = RaWebhooks::publicIps($host);
        if (!$ips) throw new \RuntimeException('The store address doesn\'t point to a public server.');
        return Http::timeout((int) config('ra_connections.woocommerce_timeout_seconds', 15))->acceptJson()
            ->withBasicAuth(Crypt::decryptString($c->consumer_key_encrypted), Crypt::decryptString($c->consumer_secret_encrypted))
            ->withOptions(['allow_redirects' => false, 'curl' => [CURLOPT_RESOLVE => [$host.':443:'.$ips[0]]]])
            ->withHeaders(['User-Agent' => 'RepairAccess-WooCommerce/1']);
    }

    /** Read-only call to check the key works. Changes nothing in the store. */
    public static function test(int $shopId): string
    {
        $c = self::connection($shopId);
        abort_unless($c, 404);
        try {
            $res = self::client($c)->get($c->store_url.'/wp-json/wc/v3/system_status');
        } catch (\Throwable $e) {
            return 'Couldn\'t reach the store. Check the address.';
        }
        return match (true) {
            $res->successful() => 'Connected. The key can read the store.',
            in_array($res->status(), [401, 403], true) => 'The store refused the key. Make a new key with Read/Write permission.',
            $res->status() === 404 => 'This address doesn\'t look like a WooCommerce store, or its REST API is switched off.',
            default => 'The store answered with an error ('.$res->status().').',
        };
    }

    /** What the store should show for a product: stock from the chosen branch (or all branches) and the website price. */
    public static function wanted(object $c, object $p): array
    {
        $qty = (int) DB::table('ra_stocks')->where('ra_shop_id', $c->ra_shop_id)->where('ra_product_id', $p->id)
            ->when($c->ra_branch_id, fn ($q) => $q->where('ra_branch_id', $c->ra_branch_id))->sum('quantity');
        $price = (int) (($p->website_price_pence ?? null) ?: $p->price_pence);
        return [max(0, $qty), $price];
    }

    /** Push changed products for every active connection. Returns counts. */
    public static function sync(?int $onlyShop = null): array
    {
        $counts = ['updated' => 0, 'unchanged' => 0, 'not_found' => 0, 'failed' => 0];
        if (!self::available()) return $counts;
        $conns = DB::table('ra_woocommerce_connections as c')->join('ra_shops as s', 's.id', '=', 'c.ra_shop_id')->where('s.status', 'approved')
            ->where('c.active', true)->when($onlyShop, fn ($q) => $q->where('c.ra_shop_id', $onlyShop))->get(['c.*']);
        foreach ($conns as $c) {
            try {
                $http = self::client($c);
            } catch (\Throwable $e) {
                DB::table('ra_woocommerce_connections')->where('id', $c->id)->update(['last_error' => mb_substr($e->getMessage(), 0, 255), 'last_run_at' => now()]);
                $counts['failed']++;
                continue;
            }
            $products = DB::table('ra_products')->where('ra_shop_id', $c->ra_shop_id)->where('is_active', true)->whereNotNull('sku')->where('sku', '!=', '')
                ->orderBy('id')->get();
            $links = DB::table('ra_woocommerce_product_links')->where('ra_shop_id', $c->ra_shop_id)->get()->keyBy('ra_product_id');
            $calls = 0;
            $stopped = null;
            foreach ($products as $p) {
                if ($calls >= (int) config('ra_connections.woocommerce_batch', 50)) break;
                [$qty, $price] = self::wanted($c, $p);
                $link = $links[$p->id] ?? null;
                if ($link && $link->state === 'synced' && (int) $link->pushed_quantity === $qty && (!$c->push_prices || (int) $link->pushed_price_pence === $price)) { $counts['unchanged']++; continue; }
                if ($link && $link->state === 'not_found' && $link->synced_at && now()->diffInHours($link->synced_at, true) < 24) { $counts['not_found']++; continue; }
                $save = fn (array $v) => DB::table('ra_woocommerce_product_links')->updateOrInsert(['ra_shop_id' => $c->ra_shop_id, 'ra_product_id' => $p->id], $v + ['updated_at' => now(), 'created_at' => now()]);
                try {
                    $wooId = $link?->woo_product_id;
                    if (!$wooId) {
                        $calls++;
                        $res = $http->get($c->store_url.'/wp-json/wc/v3/products', ['sku' => $p->sku]);
                        if (in_array($res->status(), [401, 403], true)) { $stopped = 'The store refused the key.'; break; }
                        $found = collect($res->successful() ? $res->json() : [])->first(fn ($x) => is_array($x) && ($x['sku'] ?? null) === $p->sku && ($x['type'] ?? 'simple') === 'simple');
                        if (!$found) { $save(['state' => 'not_found', 'woo_product_id' => null, 'synced_at' => now(), 'last_error' => null]); $counts['not_found']++; continue; }
                        $wooId = (int) $found['id'];
                    }
                    $body = ['manage_stock' => true, 'stock_quantity' => $qty];
                    if ($c->push_prices) $body['regular_price'] = number_format($price / 100, 2, '.', '');
                    $calls++;
                    $res = $http->put($c->store_url.'/wp-json/wc/v3/products/'.$wooId, $body);
                    if (in_array($res->status(), [401, 403], true)) { $stopped = 'The store refused the key.'; break; }
                    if ($res->status() === 404) { $save(['state' => 'pending', 'woo_product_id' => null, 'last_error' => 'Product removed from the store; will look it up again.']); $counts['failed']++; continue; }
                    if (!$res->successful()) { $save(['state' => 'failed', 'woo_product_id' => $wooId, 'last_error' => 'Store answered '.$res->status()]); $counts['failed']++; continue; }
                    $save(['state' => 'synced', 'woo_product_id' => $wooId, 'pushed_quantity' => $qty, 'pushed_price_pence' => $c->push_prices ? $price : null, 'synced_at' => now(), 'last_error' => null]);
                    $counts['updated']++;
                } catch (\Throwable $e) {
                    $save(['state' => 'failed', 'last_error' => 'Couldn\'t reach the store.']);
                    $counts['failed']++;
                }
            }
            DB::table('ra_woocommerce_connections')->where('id', $c->id)->update(['last_run_at' => now(), 'last_error' => $stopped,
                'active' => $stopped ? false : $c->active, 'updated_at' => now()]);
            if ($stopped) self::audit((int) $c->ra_shop_id, null, 'woocommerce.paused_by_store', ['reason' => $stopped]);
        }
        return $counts;
    }

    public static function ordersOn(): bool
    {
        return self::available() && (bool) config('ra_connections.woocommerce_orders') && Schema::hasColumn('ra_woocommerce_connections', 'import_orders');
    }

    /** Pull paid ("processing") orders placed since the last run. Read-only on the store. Returns the number of new orders. */
    public static function importOrders(?int $onlyShop = null): int
    {
        if (!self::ordersOn()) return 0;
        $new = 0;
        $conns = DB::table('ra_woocommerce_connections as c')->join('ra_shops as s', 's.id', '=', 'c.ra_shop_id')->where('s.status', 'approved')
            ->where('c.active', true)->where('c.import_orders', true)->when($onlyShop, fn ($q) => $q->where('c.ra_shop_id', $onlyShop))->get(['c.*']);
        foreach ($conns as $c) {
            $after = $c->orders_after ? \Carbon\Carbon::parse($c->orders_after) : now();
            $latest = $after;
            $error = null;
            try {
                $res = self::client($c)->get($c->store_url.'/wp-json/wc/v3/orders', ['status' => 'processing', 'after' => $after->copy()->utc()->format('Y-m-d\TH:i:s'),
                    'per_page' => 50, 'orderby' => 'date', 'order' => 'asc', 'dates_are_gmt' => 'true']);
                if (in_array($res->status(), [401, 403], true)) $error = 'The store refused the key, so orders weren\'t brought in.';
                elseif (!$res->successful()) $error = 'The store answered '.$res->status().' when asked for orders.';
                else foreach ((array) $res->json() as $o) {
                    if (!is_array($o) || empty($o['id'])) continue;
                    $lines = array_values(array_map(fn ($l) => ['line_id' => (string) ($l['id'] ?? ''), 'sku' => (string) ($l['sku'] ?? ''), 'quantity' => max(1, (int) ($l['quantity'] ?? 1)),
                        'price_pence' => (int) round(((float) ($l['total'] ?? 0)) * 100), 'title' => mb_substr((string) ($l['name'] ?? ''), 0, 200)], (array) ($o['line_items'] ?? [])));
                    $billing = (array) ($o['billing'] ?? []);
                    $new += DB::table('ra_marketplace_orders')->insertOrIgnore(['ra_shop_id' => $c->ra_shop_id, 'platform' => 'woocommerce', 'external_order_id' => (string) $o['id'],
                        'remote_state' => mb_substr((string) ($o['status'] ?? 'processing'), 0, 20), 'status' => 'new',
                        'customer_name' => mb_substr(trim(($billing['first_name'] ?? '').' '.($billing['last_name'] ?? '')), 0, 200) ?: null,
                        'customer_email' => filter_var($billing['email'] ?? '', FILTER_VALIDATE_EMAIL) ?: null,
                        'total_pence' => (int) round(((float) ($o['total'] ?? 0)) * 100), 'currency' => strtoupper(mb_substr((string) ($o['currency'] ?? 'GBP'), 0, 3)),
                        'payload' => json_encode(['id' => (string) $o['id'], 'number' => (string) ($o['number'] ?? $o['id']), 'lines' => $lines], JSON_THROW_ON_ERROR),
                        'ordered_at' => isset($o['date_created_gmt']) ? \Carbon\Carbon::parse($o['date_created_gmt'], 'UTC') : now(),
                        'created_at' => now(), 'updated_at' => now()]);
                    if (isset($o['date_created_gmt'])) $latest = max($latest, \Carbon\Carbon::parse($o['date_created_gmt'], 'UTC'));
                }
            } catch (\Throwable $e) {
                $error = 'Couldn\'t reach the store for orders.';
            }
            DB::table('ra_woocommerce_connections')->where('id', $c->id)->update(['orders_after' => $latest, 'orders_run_at' => now(), 'updated_at' => now()]
                + ($error ? ['last_error' => mb_substr($error, 0, 255)] : []));
        }
        return $new;
    }

    public static function orders(int $shopId, int $limit = 50)
    {
        return DB::table('ra_marketplace_orders')->where('ra_shop_id', $shopId)->where('platform', 'woocommerce')->orderByRaw("case status when 'new' then 0 when 'accepted' then 1 else 2 end")
            ->orderByDesc('ordered_at')->limit($limit)->get();
    }

    private static function order(int $shopId, int $id): object
    {
        $o = DB::table('ra_marketplace_orders')->where('ra_shop_id', $shopId)->where('platform', 'woocommerce')->where('id', $id)->lockForUpdate()->first();
        abort_unless($o, 404);
        return $o;
    }

    /** Accept a web order: take every line out of POS stock (matched by SKU). Nothing is changed in the store. */
    public static function acceptOrder(int $shopId, int $actor, int $id): void
    {
        DB::transaction(function () use ($shopId, $actor, $id) {
            $o = self::order($shopId, $id);
            if ($o->status !== 'new') throw ValidationException::withMessages(['order' => 'This order was already handled.']);
            $c = self::connection($shopId);
            $data = json_decode($o->payload, true, 512, JSON_THROW_ON_ERROR);
            foreach ($data['lines'] as $line) {
                $productId = $line['sku'] !== '' ? DB::table('ra_products')->where('ra_shop_id', $shopId)->where('sku', $line['sku'])->value('id') : null;
                if (!$productId) throw ValidationException::withMessages(['order' => '"'.$line['title'].'" has no POS product with the same SKU. Add the SKU in the POS, or mark the order as handled in the store.']);
                $branch = $c?->ra_branch_id ?: DB::table('ra_stocks as s')->join('ra_branches as b', 'b.id', '=', 's.ra_branch_id')->where('s.ra_shop_id', $shopId)
                    ->where('s.ra_product_id', $productId)->where('b.is_active', 1)->where('s.quantity', '>=', $line['quantity'])->orderByDesc('s.quantity')->value('s.ra_branch_id');
                $stock = $branch ? DB::table('ra_stocks')->where('ra_shop_id', $shopId)->where('ra_branch_id', $branch)->where('ra_product_id', $productId)->lockForUpdate()->first() : null;
                if (!$stock || (int) $stock->quantity < (int) $line['quantity']) throw ValidationException::withMessages(['order' => 'Not enough POS stock for "'.$line['title'].'".']);
                DB::table('ra_stocks')->where('id', $stock->id)->decrement('quantity', (int) $line['quantity'], ['updated_at' => now()]);
                DB::table('ra_stock_movements')->insert(['ra_shop_id' => $shopId, 'ra_branch_id' => $branch, 'ra_product_id' => $productId, 'user_id' => $actor,
                    'quantity_change' => -(int) $line['quantity'], 'reason' => mb_substr('woocommerce:'.$o->external_order_id, 0, 50), 'created_at' => now(), 'updated_at' => now()]);
            }
            DB::table('ra_marketplace_orders')->where('id', $o->id)->update(['status' => 'accepted', 'stock_deducted' => true, 'handled_by' => $actor, 'updated_at' => now()]);
            self::audit($shopId, $actor, 'woocommerce.order_accepted', ['order' => $o->external_order_id]);
        }, 3);
    }

    /** Mark an accepted order completed in the store (WooCommerce then sends the shop's own "order complete" email). */
    public static function completeOrder(int $shopId, int $actor, int $id, ?string $tracking, ?string $carrier): void
    {
        DB::transaction(function () use ($shopId, $actor, $id, $tracking, $carrier) {
            $o = self::order($shopId, $id);
            if ($o->status !== 'accepted') throw ValidationException::withMessages(['order' => 'Accept the order before completing it.']);
            $c = self::connection($shopId);
            abort_unless($c, 404);
            $http = self::client($c);
            $base = $c->store_url.'/wp-json/wc/v3/orders/'.rawurlencode($o->external_order_id);
            if ($tracking) {
                // A private note for the shop's records; customer_note stays false so the store doesn't email it.
                $http->post($base.'/notes', ['note' => 'Sent'.($carrier ? ' with '.$carrier : '').', tracking '.$tracking.' (from Repair Access POS)', 'customer_note' => false]);
            }
            $res = $http->put($base, ['status' => 'completed']);
            if (!$res->successful()) throw ValidationException::withMessages(['order' => 'The store didn\'t accept the change ('.$res->status().'). Nothing was changed in the POS.']);
            DB::table('ra_marketplace_orders')->where('id', $o->id)->update(['status' => 'shipped', 'remote_state' => 'completed', 'tracking_number' => $tracking ? mb_substr($tracking, 0, 64) : null,
                'carrier' => $carrier ? mb_substr($carrier, 0, 60) : null, 'handled_by' => $actor, 'updated_at' => now()]);
            self::audit($shopId, $actor, 'woocommerce.order_completed', ['order' => $o->external_order_id]);
        });
    }

    /** Leave a web order out of the POS (for example it was handled by hand). Stock is not touched. */
    public static function ignoreOrder(int $shopId, int $actor, int $id): void
    {
        DB::transaction(function () use ($shopId, $actor, $id) {
            $o = self::order($shopId, $id);
            if ($o->status !== 'new') throw ValidationException::withMessages(['order' => 'Only a new order can be left out.']);
            DB::table('ra_marketplace_orders')->where('id', $o->id)->update(['status' => 'ignored', 'handled_by' => $actor, 'updated_at' => now()]);
            self::audit($shopId, $actor, 'woocommerce.order_ignored', ['order' => $o->external_order_id]);
        });
    }

    private static function audit(int $shopId, ?int $actor, string $action, array $details): void
    {
        DB::table('ra_audit_logs')->insert(['ra_shop_id' => $shopId, 'actor_id' => $actor, 'action' => $action,
            'details' => json_encode($details), 'created_at' => now(), 'updated_at' => now()]);
    }
}
