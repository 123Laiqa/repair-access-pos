<?php

namespace App\Services\Connections;

use Illuminate\Support\Facades\{Crypt, DB, Http, Schema};
use Illuminate\Validation\ValidationException;

/**
 * Brings tracking numbers from ShipStation back onto the matching web orders (WooCommerce, Shopify, eBay, Amazon)
 * in the POS. Read only: it only lists shipments. It never buys labels, never sends orders or addresses, and never
 * deducts stock: an order that was not yet accepted only gets its tracking number; an accepted one is marked shipped.
 */
final class RaShipStation
{
    public static function available(): bool
    {
        return (bool) config('ra_shipstation.enabled') && Schema::hasTable('ra_shipstation_connections');
    }

    public static function connection(int $shop): ?object
    {
        return DB::table('ra_shipstation_connections')->where('ra_shop_id', $shop)->first();
    }

    private static function http(string $key, string $secret)
    {
        return Http::baseUrl(rtrim((string) config('ra_shipstation.api'), '/'))->timeout((int) config('ra_shipstation.timeout_seconds', 15))
            ->acceptJson()->withBasicAuth($key, $secret);
    }

    private static function client(object $c)
    {
        return self::http(Crypt::decryptString($c->api_key_encrypted), Crypt::decryptString($c->api_secret_encrypted));
    }

    /** Check the key pair with a read-only call, then save it encrypted. */
    public static function save(int $shop, int $actor, ?string $key, ?string $secret): void
    {
        $old = self::connection($shop);
        $key = trim((string) $key); $secret = trim((string) $secret);
        if (($key === '') !== ($secret === '')) throw ValidationException::withMessages(['api_key' => 'Paste both the API key and the API secret.']);
        if ($key === '' && !$old) throw ValidationException::withMessages(['api_key' => 'Paste your ShipStation API key and secret.']);
        if ($key === '') return;
        if (!preg_match('/^[A-Za-z0-9]{16,64}$/', $key) || !preg_match('/^[A-Za-z0-9]{16,64}$/', $secret)) {
            throw ValidationException::withMessages(['api_key' => 'A ShipStation API key and secret are each a long run of letters and numbers.']);
        }
        try { $r = self::http($key, $secret)->get('/carriers'); }
        catch (\Throwable) { throw ValidationException::withMessages(['api_key' => 'Couldn\'t reach ShipStation. Try again in a minute.']); }
        if (in_array($r->status(), [401, 403], true)) throw ValidationException::withMessages(['api_key' => 'ShipStation did not accept the API key and secret.']);
        if (!$r->successful()) throw ValidationException::withMessages(['api_key' => 'ShipStation answered '.$r->status().'.']);
        DB::table('ra_shipstation_connections')->updateOrInsert(['ra_shop_id' => $shop], ['api_key_encrypted' => Crypt::encryptString($key),
            'api_secret_encrypted' => Crypt::encryptString($secret), 'last_error' => null, 'updated_at' => now()]
            + ($old ? [] : ['active' => false, 'created_by' => $actor, 'created_at' => now()]));
        self::audit($shop, $actor, 'shipstation.saved', []);
    }

    public static function setActive(int $shop, int $actor, bool $on): void
    {
        abort_unless(self::connection($shop), 404);
        DB::table('ra_shipstation_connections')->where('ra_shop_id', $shop)->update(['active' => $on, 'updated_at' => now()]);
        self::audit($shop, $actor, $on ? 'shipstation.started' : 'shipstation.paused', []);
    }

    public static function disconnect(int $shop, int $actor): void
    {
        DB::table('ra_shipstation_connections')->where('ra_shop_id', $shop)->delete();
        self::audit($shop, $actor, 'shipstation.disconnected', []);
    }

    private static function norm(string $n): string
    {
        return strtolower(ltrim(trim($n), '#'));
    }

    /** Pull recent shipments and copy tracking onto matching open web orders. Returns counts. */
    public static function sync(?int $onlyShop = null): array
    {
        $counts = ['tracked' => 0, 'shipped' => 0, 'unmatched' => 0];
        if (!self::available() || !Schema::hasTable('ra_marketplace_orders')) return $counts;
        $conns = DB::table('ra_shipstation_connections as c')->join('ra_shops as s', 's.id', '=', 'c.ra_shop_id')->where('s.status', 'approved')->where('c.active', true)
            ->when($onlyShop, fn ($q) => $q->where('c.ra_shop_id', $onlyShop))->get(['c.*']);
        foreach ($conns as $c) {
            $error = null; $started = now();
            try {
                // Open web orders, by every number ShipStation may show for them (order id, store number, Shopify name).
                $open = [];
                foreach (DB::table('ra_marketplace_orders')->where('ra_shop_id', $c->ra_shop_id)->whereIn('status', ['new', 'accepted'])->whereNull('tracking_number')
                    ->orderByDesc('id')->limit(2000)->get(['id', 'external_order_id', 'payload', 'status']) as $o) {
                    $p = json_decode((string) $o->payload, true) ?: [];
                    foreach (array_filter([$o->external_order_id, $p['number'] ?? null, $p['name'] ?? null]) as $n) $open[self::norm((string) $n)][$o->id] = $o;
                }
                $since = $c->pulled_until ? \Carbon\Carbon::parse($c->pulled_until)->subDay() : now()->subDays((int) config('ra_shipstation.lookback_days', 14));
                $http = self::client($c);
                for ($page = 1; $page <= 10; $page++) {
                    $r = $http->get('/shipments', ['shipDateStart' => $since->format('Y-m-d'), 'pageSize' => 500, 'page' => $page, 'sortBy' => 'ShipDate']);
                    if (in_array($r->status(), [401, 403], true)) throw new \RuntimeException('ShipStation refused the API key. Tracking import was paused.');
                    if (!$r->successful()) throw new \RuntimeException('ShipStation answered '.$r->status().'.');
                    foreach ((array) $r->json('shipments') as $s) {
                        $tracking = trim((string) ($s['trackingNumber'] ?? ''));
                        if (!empty($s['voided']) || $tracking === '') continue;
                        $matches = $open[self::norm((string) ($s['orderNumber'] ?? ''))] ?? [];
                        if (count($matches) !== 1) { $counts['unmatched']++; continue; } // none, or ambiguous across channels: leave for staff
                        $o = reset($matches);
                        $set = ['tracking_number' => mb_substr($tracking, 0, 64), 'carrier' => mb_substr((string) ($s['carrierCode'] ?? ''), 0, 60) ?: null, 'updated_at' => now()];
                        if ($o->status === 'accepted') $set['status'] = 'shipped';
                        if (DB::table('ra_marketplace_orders')->where('id', $o->id)->whereNull('tracking_number')->update($set)) {
                            $counts['tracked']++;
                            if ($o->status === 'accepted') $counts['shipped']++;
                        }
                        unset($open[self::norm((string) ($s['orderNumber'] ?? ''))]);
                    }
                    if ($page >= (int) $r->json('pages', 1)) break;
                }
            } catch (\Throwable $e) {
                $error = $e instanceof \RuntimeException ? $e->getMessage() : 'Couldn\'t reach ShipStation.';
            }
            DB::table('ra_shipstation_connections')->where('id', $c->id)->update(['last_run_at' => now(), 'last_error' => $error ? mb_substr($error, 0, 255) : null,
                'active' => $error && str_contains($error, 'refused') ? false : $c->active, 'updated_at' => now()] + ($error ? [] : ['pulled_until' => $started]));
        }
        return $counts;
    }

    private static function audit(int $shop, ?int $actor, string $action, array $details): void
    {
        DB::table('ra_audit_logs')->insert(['ra_shop_id' => $shop, 'actor_id' => $actor, 'action' => $action, 'details' => json_encode($details), 'created_at' => now(), 'updated_at' => now()]);
    }
}
