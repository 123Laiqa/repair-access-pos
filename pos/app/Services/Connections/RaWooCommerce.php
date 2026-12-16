<?php

namespace App\Services\Connections;

use App\Services\Platform\RaWebhooks;
use Illuminate\Support\Facades\{Crypt, DB, Http, Schema};
use Illuminate\Validation\ValidationException;

/**
 * Pushes POS stock levels (and, if the owner chooses, prices) to a shop's own WooCommerce store, matched by SKU.
 * Uses the WooCommerce REST API v3 with the shop's own read/write key. Orders are not pulled in yet.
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

    private static function audit(int $shopId, ?int $actor, string $action, array $details): void
    {
        DB::table('ra_audit_logs')->insert(['ra_shop_id' => $shopId, 'actor_id' => $actor, 'action' => $action,
            'details' => json_encode($details), 'created_at' => now(), 'updated_at' => now()]);
    }
}
