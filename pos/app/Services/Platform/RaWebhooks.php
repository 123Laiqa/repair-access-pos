<?php

namespace App\Services\Platform;

use App\Support\RaRepairSlug;
use Illuminate\Support\Facades\{Crypt, DB, Http, Schema};
use Illuminate\Support\Str;

/**
 * Outbound webhooks. The shop owner adds an https address; new customers, repairs, repair status changes and
 * completed sales are picked up by `php artisan ra:webhooks-run` and posted there, signed with the endpoint's secret.
 * Nothing in the till or repair screens waits for a webhook.
 */
final class RaWebhooks
{
    public const EVENTS = [
        'customer.created' => 'A customer is added',
        'repair.created' => 'A repair is booked in',
        'repair.status_changed' => 'A repair changes status',
        'sale.completed' => 'A sale is completed',
        'buyback.completed' => 'A device bought from a customer is completed',
    ];
    private const SOURCES = ['customers', 'repairs', 'repair_events', 'sales', 'buybacks'];

    /** A buyback held for ID or payout checks is waited for this long before the cursor moves past it. */
    private const BUYBACK_HOLD_DAYS = 14;

    /** Tests replace this so no real DNS lookup happens. Returns the host's IP addresses. */
    public static $resolver = null;

    public static function available(): bool
    {
        return (bool) config('ra_platform_tools.webhooks_enabled') && Schema::hasTable('ra_webhook_endpoints');
    }

    public static function newSecret(): string
    {
        return 'whsec_'.rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    }

    /** Address rules checked when saving: https, a host name, the normal port, no user name or password. */
    public static function urlProblem(string $url): ?string
    {
        $p = parse_url($url);
        if (!$p || ($p['scheme'] ?? '') !== 'https' || empty($p['host'])) return 'The address must start with https://.';
        if (isset($p['user']) || isset($p['pass'])) return 'The address must not contain a user name or password.';
        if (isset($p['port']) && (int) $p['port'] !== 443) return 'Use the normal https port (443).';
        $host = strtolower(trim($p['host'], '[]'));
        if (filter_var($host, FILTER_VALIDATE_IP)) return 'Use a host name, not an IP address.';
        if ($host === 'localhost' || str_ends_with($host, '.localhost') || str_ends_with($host, '.local') || str_ends_with($host, '.internal') || !str_contains($host, '.')) {
            return 'The address must be a public internet address.';
        }
        return null;
    }

    /** Public IPs for the host, or null if any address is private, reserved or missing. */
    public static function publicIps(string $host): ?array
    {
        $ips = self::$resolver ? (self::$resolver)($host) : (gethostbynamel($host) ?: []);
        if (!$ips) return null;
        foreach ($ips as $ip) {
            if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) return null;
        }
        return array_values($ips);
    }

    public static function saveEndpoint(int $shop, array $d, ?int $actor): array
    {
        abort_if($p = self::urlProblem($d['url']), 422, $p);
        $secret = self::newSecret();
        $id = DB::transaction(function () use ($shop, $d, $actor, $secret) {
            foreach (self::SOURCES as $s) self::cursor($shop, $s); // start from now, never send old records
            $id = DB::table('ra_webhook_endpoints')->insertGetId(['ra_shop_id' => $shop, 'url' => $d['url'], 'description' => $d['description'] ?? null,
                'events' => json_encode(array_values(array_intersect(array_keys(self::EVENTS), $d['events']))), 'secret_encrypted' => Crypt::encryptString($secret),
                'include_customer_details' => (bool) ($d['include_customer_details'] ?? false), 'active' => true, 'created_by' => $actor,
                'created_at' => now(), 'updated_at' => now()]);
            self::audit($shop, $actor, 'webhook.endpoint_added', ['endpoint' => $id, 'events' => $d['events']]);
            return $id;
        });
        return ['id' => $id, 'secret' => $secret];
    }

    public static function rotateSecret(int $shop, int $id, int $actor): string
    {
        $secret = self::newSecret();
        $n = DB::table('ra_webhook_endpoints')->where('ra_shop_id', $shop)->where('id', $id)->update(['secret_encrypted' => Crypt::encryptString($secret), 'updated_at' => now()]);
        abort_unless($n, 404);
        self::audit($shop, $actor, 'webhook.secret_rotated', ['endpoint' => $id]);
        return $secret;
    }

    public static function setActive(int $shop, int $id, bool $on, int $actor): void
    {
        $n = DB::table('ra_webhook_endpoints')->where('ra_shop_id', $shop)->where('id', $id)
            ->update(['active' => $on, 'failure_streak' => 0, 'disabled_reason' => null, 'updated_at' => now()]);
        abort_unless($n, 404);
        if (!$on) DB::table('ra_webhook_deliveries')->where('endpoint_id', $id)->where('status', 'pending')->update(['status' => 'failed', 'last_error' => 'Endpoint switched off', 'updated_at' => now()]);
        self::audit($shop, $actor, $on ? 'webhook.endpoint_on' : 'webhook.endpoint_off', ['endpoint' => $id]);
    }

    public static function delete(int $shop, int $id, int $actor): void
    {
        DB::transaction(function () use ($shop, $id, $actor) {
            abort_unless(DB::table('ra_webhook_endpoints')->where('ra_shop_id', $shop)->where('id', $id)->delete(), 404);
            DB::table('ra_webhook_deliveries')->where('endpoint_id', $id)->delete();
            self::audit($shop, $actor, 'webhook.endpoint_deleted', ['endpoint' => $id]);
        });
    }

    private static function cursor(int $shop, string $source): int
    {
        $row = DB::table('ra_webhook_cursors')->where('ra_shop_id', $shop)->where('source', $source)->first();
        if ($row) return (int) $row->last_id;
        $max = (int) match ($source) {
            'customers' => DB::table('ra_customers')->where('ra_shop_id', $shop)->max('id'),
            'repairs' => DB::table('ra_repairs')->where('ra_shop_id', $shop)->max('id'),
            'repair_events' => DB::table('ra_repair_events')->max('id'),
            'sales' => DB::table('ra_sales')->where('ra_shop_id', $shop)->max('id'),
            'buybacks' => Schema::hasTable('ra_catalog_buy_intakes') ? DB::table('ra_catalog_buy_intakes')->where('ra_shop_id', $shop)->max('id') : 0,
        };
        DB::table('ra_webhook_cursors')->insertOrIgnore(['ra_shop_id' => $shop, 'source' => $source, 'last_id' => $max, 'created_at' => now(), 'updated_at' => now()]);
        return (int) DB::table('ra_webhook_cursors')->where('ra_shop_id', $shop)->where('source', $source)->value('last_id');
    }

    private static function customerBlock(?object $c, bool $details): array
    {
        if (!$c) return ['id' => null];
        $out = ['id' => (int) $c->id];
        if ($details && empty($c->erased_at) && empty($c->merged_into_id)) $out += ['name' => $c->name, 'phone' => $c->phone, 'email' => $c->email];
        return $out;
    }

    /** Turn new records into queued deliveries for every active endpoint that wants them. Returns how many were queued. */
    public static function collect(): int
    {
        if (!self::available()) return 0;
        $batch = (int) config('ra_platform_tools.webhook_batch', 200);
        $queued = 0;
        $shops = DB::table('ra_webhook_endpoints')->where('active', true)->distinct()->pluck('ra_shop_id');
        foreach ($shops as $shop) {
            $shop = (int) $shop;
            $endpoints = DB::table('ra_webhook_endpoints')->where('ra_shop_id', $shop)->where('active', true)->get();
            foreach (self::SOURCES as $source) {
                DB::transaction(function () use ($shop, $source, $endpoints, $batch, &$queued) {
                    $from = self::cursor($shop, $source);
                    DB::table('ra_webhook_cursors')->where('ra_shop_id', $shop)->where('source', $source)->lockForUpdate()->first();
                    $from = (int) DB::table('ra_webhook_cursors')->where('ra_shop_id', $shop)->where('source', $source)->value('last_id');
                    [$events, $last] = self::read($shop, $source, $from, $batch);
                    foreach ($events as [$event, $key, $data, $customer]) {
                        foreach ($endpoints as $e) {
                            if (!in_array($event, json_decode($e->events, true) ?: [], true)) continue;
                            $payload = $data;
                            if ($customer !== false) $payload['customer'] = self::customerBlock($customer, (bool) $e->include_customer_details);
                            $queued += self::queue($shop, (int) $e->id, $event, $key, $payload);
                        }
                    }
                    if ($last > $from) DB::table('ra_webhook_cursors')->where('ra_shop_id', $shop)->where('source', $source)->update(['last_id' => $last, 'updated_at' => now()]);
                });
            }
        }
        return $queued;
    }

    /** @return array{0: array<int, array{0:string,1:string,2:array,3:object|null|false}>, 1:int} */
    private static function read(int $shop, string $source, int $from, int $batch): array
    {
        $events = []; $last = $from;
        $customers = fn ($ids) => DB::table('ra_customers')->whereIn('id', array_filter(array_unique($ids)))->get()->keyBy('id');
        if ($source === 'customers') {
            $rows = DB::table('ra_customers')->where('ra_shop_id', $shop)->where('id', '>', $from)->orderBy('id')->limit($batch)->get();
            foreach ($rows as $c) {
                $last = (int) $c->id;
                if (!empty($c->merged_into_id)) continue;
                $events[] = ['customer.created', 'customer.created:'.$c->id, ['created_at' => self::iso($c->created_at)], $c];
            }
        } elseif ($source === 'repairs') {
            $rows = DB::table('ra_repairs')->where('ra_shop_id', $shop)->where('id', '>', $from)->orderBy('id')->limit($batch)->get();
            $cs = $customers($rows->pluck('ra_customer_id')->all());
            foreach ($rows as $r) {
                $last = (int) $r->id;
                $events[] = ['repair.created', 'repair.created:'.$r->id, ['repair' => self::repair($r)], $cs[$r->ra_customer_id] ?? null];
            }
        } elseif ($source === 'repair_events') {
            $rows = DB::table('ra_repair_events as e')->join('ra_repairs as r', 'r.id', '=', 'e.ra_repair_id')->where('r.ra_shop_id', $shop)
                ->where('e.id', '>', $from)->orderBy('e.id')->limit($batch)->get(['e.id as event_id', 'e.old_status', 'e.new_status', 'e.created_at as changed_at', 'r.*']);
            $cs = $customers($rows->pluck('ra_customer_id')->all());
            foreach ($rows as $r) {
                $last = (int) $r->event_id;
                if ($r->old_status === null || $r->old_status === $r->new_status) continue;
                $events[] = ['repair.status_changed', 'repair.status_changed:'.$r->event_id, ['repair' => self::repair($r),
                    'from_status' => $r->old_status, 'to_status' => $r->new_status, 'changed_at' => self::iso($r->changed_at)], $cs[$r->ra_customer_id] ?? null];
            }
        } elseif ($source === 'buybacks') {
            // Only committed buybacks ("recorded"). One held for verification keeps the cursor just before it until it is
            // released (then it is sent) or is older than BUYBACK_HOLD_DAYS. Rows read again are not sent twice: each
            // delivery is unique per endpoint and event key. No IMEI, and customer contact details only if the endpoint opted in.
            if (!Schema::hasTable('ra_catalog_buy_intakes')) return [[], $from];
            $rows = DB::table('ra_catalog_buy_intakes as b')->leftJoin('ra_products as p', 'p.id', '=', 'b.product_id')
                ->where('b.ra_shop_id', $shop)->where('b.id', '>', $from)->orderBy('b.id')->limit($batch)
                ->get(['b.id', 'b.ra_branch_id', 'b.customer_id', 'b.acquisition_pence', 'b.payment_method', 'b.status', 'b.created_at', 'b.updated_at', 'p.name as product_name']);
            $cs = $customers($rows->pluck('customer_id')->all());
            $hold = null; $cutoff = now()->subDays(self::BUYBACK_HOLD_DAYS);
            foreach ($rows as $b) {
                $last = (int) $b->id;
                if ($b->status === 'pending_verification') {
                    if ($hold === null && $b->created_at > $cutoff) $hold = (int) $b->id - 1;
                    continue;
                }
                if ($b->status !== 'recorded') continue;
                $events[] = ['buyback.completed', 'buyback.completed:'.$b->id, ['buyback' => ['id' => (int) $b->id, 'branch_id' => (int) $b->ra_branch_id,
                    'device' => $b->product_name, 'paid_pence' => (int) $b->acquisition_pence, 'payment_method' => $b->payment_method,
                    'created_at' => self::iso($b->created_at), 'completed_at' => self::iso($b->updated_at)]], $cs[$b->customer_id] ?? null];
            }
            if ($hold !== null) $last = max($from, $hold);
        } else {
            $rows = DB::table('ra_sales')->where('ra_shop_id', $shop)->where('id', '>', $from)->orderBy('id')->limit($batch)->get();
            $cs = $customers($rows->pluck('ra_customer_id')->all());
            foreach ($rows as $s) {
                $last = (int) $s->id;
                if ($s->status !== 'completed') continue;
                $lines = DB::table('ra_sale_lines')->where('ra_sale_id', $s->id)->orderBy('id')->get(['sku', 'product_name', 'quantity', 'unit_pence', 'line_pence', 'vat_pence']);
                $events[] = ['sale.completed', 'sale.completed:'.$s->id, ['sale' => ['id' => (int) $s->id, 'branch_id' => (int) $s->ra_branch_id,
                    'total_pence' => (int) $s->total_pence, 'vat_pence' => (int) $s->vat_pence, 'payment_method' => $s->payment_method,
                    'created_at' => self::iso($s->created_at), 'lines' => $lines->map(fn ($l) => (array) $l)->all()]],
                    $s->ra_customer_id ? ($cs[$s->ra_customer_id] ?? null) : null];
            }
        }
        return [$events, $last];
    }

    /**
     * The latest few events of one kind, shaped exactly like a delivered webhook body, for Zapier's sample data and
     * polling fallback. Reads only; never moves a cursor or queues a delivery.
     */
    public static function samples(int $shop, string $event, bool $details, int $limit = 3): array
    {
        $source = ['customer.created' => 'customers', 'repair.created' => 'repairs', 'repair.status_changed' => 'repair_events', 'sale.completed' => 'sales', 'buyback.completed' => 'buybacks'][$event] ?? null;
        if (!$source) return [];
        $max = (int) match ($source) {
            'customers' => DB::table('ra_customers')->where('ra_shop_id', $shop)->max('id'),
            'repairs' => DB::table('ra_repairs')->where('ra_shop_id', $shop)->max('id'),
            'repair_events' => DB::table('ra_repair_events as e')->join('ra_repairs as r', 'r.id', '=', 'e.ra_repair_id')->where('r.ra_shop_id', $shop)->max('e.id'),
            'sales' => DB::table('ra_sales')->where('ra_shop_id', $shop)->max('id'),
            'buybacks' => Schema::hasTable('ra_catalog_buy_intakes') ? DB::table('ra_catalog_buy_intakes')->where('ra_shop_id', $shop)->max('id') : 0,
        };
        [$events] = self::read($shop, $source, max(0, $max - 200), 200); // look back over the last 200 records only
        $out = [];
        foreach (array_reverse($events) as [$name, $key, $data, $customer]) {
            if ($name !== $event) continue;
            if ($customer !== false) $data['customer'] = self::customerBlock($customer, $details);
            $out[] = ['id' => $key, 'event' => $name, 'shop_id' => $shop, 'sent_at' => now()->toIso8601String(), 'data' => $data];
            if (count($out) >= $limit) break;
        }

        return array_slice($out, 0, $limit);
    }

    private static function repair(object $r): array
    {
        return ['id' => (int) $r->id, 'reference' => RaRepairSlug::key($r->id), 'branch_id' => (int) $r->ra_branch_id, 'status' => $r->status,
            'device' => trim($r->device_brand.' '.$r->device_model), 'quote_pence' => (int) $r->quote_pence,
            'due_date' => $r->due_date, 'created_at' => self::iso($r->created_at)];
    }

    private static function iso($t): ?string
    {
        return $t ? \Illuminate\Support\Carbon::parse($t)->toIso8601String() : null;
    }

    private static function queue(int $shop, int $endpoint, string $event, string $key, array $data): int
    {
        return DB::table('ra_webhook_deliveries')->insertOrIgnore(['ra_shop_id' => $shop, 'endpoint_id' => $endpoint, 'event' => $event, 'event_key' => $key,
            'payload' => json_encode($data), 'status' => 'pending', 'next_attempt_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
    }

    public static function sendTest(int $shop, int $endpoint, int $actor): object
    {
        abort_unless(DB::table('ra_webhook_endpoints')->where('ra_shop_id', $shop)->where('id', $endpoint)->exists(), 404);
        self::queue($shop, $endpoint, 'ping', 'ping:'.Str::uuid(), ['message' => 'Test event from Repair Access']);
        $id = (int) DB::table('ra_webhook_deliveries')->where('endpoint_id', $endpoint)->where('event', 'ping')->max('id');
        self::audit($shop, $actor, 'webhook.test_sent', ['endpoint' => $endpoint]);
        return self::deliver($id);
    }

    /** Send every delivery that is due. Returns [delivered, failed attempts]. */
    public static function deliverDue(int $limit = 100): array
    {
        if (!self::available()) return [0, 0];
        $ok = 0; $bad = 0;
        $ids = DB::table('ra_webhook_deliveries')->where('status', 'pending')->where('next_attempt_at', '<=', now())->orderBy('id')->limit($limit)->pluck('id');
        foreach ($ids as $id) {
            $d = self::deliver((int) $id);
            $d->status === 'delivered' ? $ok++ : $bad++;
        }
        return [$ok, $bad];
    }

    public static function deliver(int $id): object
    {
        // Claim the row so two runs never send the same delivery.
        $claimed = DB::table('ra_webhook_deliveries')->where('id', $id)->where('status', 'pending')->update(['status' => 'sending', 'updated_at' => now()]);
        $d = DB::table('ra_webhook_deliveries')->where('id', $id)->first();
        if (!$claimed) return $d;
        $e = DB::table('ra_webhook_endpoints')->where('id', $d->endpoint_id)->first();
        if (!$e || !$e->active) {
            DB::table('ra_webhook_deliveries')->where('id', $id)->update(['status' => 'failed', 'last_error' => 'Endpoint switched off or removed', 'updated_at' => now()]);
            return DB::table('ra_webhook_deliveries')->where('id', $id)->first();
        }
        $body = json_encode(['id' => $d->event_key, 'delivery' => (int) $d->id, 'event' => $d->event, 'shop_id' => (int) $d->ra_shop_id,
            'sent_at' => now()->toIso8601String(), 'data' => json_decode($d->payload, true)], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $ts = (string) now()->timestamp;
        $sig = hash_hmac('sha256', $ts.'.'.$body, Crypt::decryptString($e->secret_encrypted));
        $code = null; $error = null;
        $host = parse_url($e->url, PHP_URL_HOST);
        $ips = $host ? self::publicIps($host) : null;
        if (self::urlProblem($e->url) || !$ips) {
            $error = 'The address does not point to a public internet server.';
        } else {
            try {
                $res = Http::timeout((int) config('ra_platform_tools.webhook_timeout_seconds', 10))
                    ->withOptions(['allow_redirects' => false, 'curl' => [CURLOPT_RESOLVE => [$host.':443:'.$ips[0]]]])
                    ->withHeaders(['X-RepairAccess-Event' => $d->event, 'X-RepairAccess-Delivery' => (string) $d->id,
                        'X-RepairAccess-Signature' => 't='.$ts.',v1='.$sig, 'User-Agent' => 'RepairAccess-Webhooks/1'])
                    ->withBody($body, 'application/json')->post($e->url);
                $code = $res->status();
                if (!$res->successful()) $error = 'The server answered '.$code.'.';
            } catch (\Throwable $ex) {
                $error = 'Could not reach the server: '.mb_substr($ex->getMessage(), 0, 180);
            }
        }
        $attempts = (int) $d->attempts + 1;
        if ($error === null) {
            DB::table('ra_webhook_deliveries')->where('id', $id)->update(['status' => 'delivered', 'attempts' => $attempts, 'last_status_code' => $code,
                'last_error' => null, 'delivered_at' => now(), 'updated_at' => now()]);
            DB::table('ra_webhook_endpoints')->where('id', $e->id)->update(['failure_streak' => 0, 'updated_at' => now()]);
        } else {
            $backoff = config('ra_platform_tools.webhook_backoff_minutes', [1, 5, 30, 120, 360]);
            $final = $d->event === 'ping' || $attempts > count($backoff);
            DB::table('ra_webhook_deliveries')->where('id', $id)->update(['status' => $final ? 'failed' : 'pending', 'attempts' => $attempts,
                'last_status_code' => $code, 'last_error' => $error, 'next_attempt_at' => $final ? null : now()->addMinutes($backoff[$attempts - 1]), 'updated_at' => now()]);
            $streak = (int) $e->failure_streak + 1;
            $off = $streak >= (int) config('ra_platform_tools.webhook_disable_after', 50);
            DB::table('ra_webhook_endpoints')->where('id', $e->id)->update(['failure_streak' => $streak, 'updated_at' => now()]
                + ($off ? ['active' => false, 'disabled_reason' => 'Switched off after '.$streak.' failed attempts in a row.'] : []));
            if ($off) {
                DB::table('ra_webhook_deliveries')->where('endpoint_id', $e->id)->where('status', 'pending')->update(['status' => 'failed', 'last_error' => 'Endpoint switched off', 'updated_at' => now()]);
                self::audit((int) $e->ra_shop_id, null, 'webhook.endpoint_auto_off', ['endpoint' => (int) $e->id, 'streak' => $streak]);
            }
        }
        return DB::table('ra_webhook_deliveries')->where('id', $id)->first();
    }

    public static function retry(int $shop, int $delivery, int $actor): void
    {
        $n = DB::table('ra_webhook_deliveries')->where('ra_shop_id', $shop)->where('id', $delivery)->where('status', 'failed')
            ->update(['status' => 'pending', 'attempts' => 0, 'next_attempt_at' => now(), 'updated_at' => now()]);
        abort_unless($n, 404);
        self::audit($shop, $actor, 'webhook.delivery_retried', ['delivery' => $delivery]);
    }

    private static function audit(int $shop, ?int $actor, string $action, array $details): void
    {
        if (Schema::hasTable('ra_audit_logs')) DB::table('ra_audit_logs')->insert(['ra_shop_id' => $shop, 'actor_id' => $actor, 'action' => $action,
            'details' => json_encode($details), 'created_at' => now(), 'updated_at' => now()]);
    }
}
