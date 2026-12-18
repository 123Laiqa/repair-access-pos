<?php

namespace App\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Q-WEB-3: a failed website renewal gives the shop 14 days to fix payment. After that the
 * public website shows a neutral "Temporarily unavailable" page. The POS is never affected.
 *
 * States: active → past_due (payment failed, grace running) → suspended (grace over).
 * A recorded payment returns any state to active at once. Provider events are idempotent on
 * their event ID. Nothing here charges, emails customers or talks to a payment provider; the
 * provider webhook is wired once the subscription price is set (Q-WEB-2).
 */
class RaWebsiteRenewal
{
    /** @var array<int, ?object> */
    private static array $cache = [];

    public static function installed(): bool
    {
        return Schema::hasTable('ra_website_subscriptions') && Schema::hasTable('ra_website_subscription_events');
    }

    public static function flush(): void
    {
        self::$cache = [];
    }

    public static function graceDays(): int
    {
        return max(1, (int) config('ra_website_renewal.grace_days', 14));
    }

    /** The shop's subscription row, after moving an expired grace period to suspended. */
    public function row(int $shop): ?object
    {
        if (!self::installed()) return null;
        if (array_key_exists($shop, self::$cache)) return self::$cache[$shop];
        $row = DB::table('ra_website_subscriptions')->where('ra_shop_id', $shop)->first();
        if ($row && $row->status === 'past_due' && $row->grace_ends_at && now()->gte(Carbon::parse($row->grace_ends_at))) {
            $n = DB::table('ra_website_subscriptions')->where('id', $row->id)->where('status', 'past_due')
                ->update(['status' => 'suspended', 'suspended_at' => now(), 'updated_at' => now()]);
            if ($n) $this->event($shop, 'past_due', 'suspended', 'system', null, null, 'Grace period ended');
            $row = DB::table('ra_website_subscriptions')->find($row->id);
        }
        return self::$cache[$shop] = $row;
    }

    public function status(int $shop): string
    {
        return $this->row($shop)?->status ?? 'none';
    }

    /** True only when enforcement is on and the grace period is over. Shops without a subscription are never offline. */
    public static function websiteOffline(int $shop): bool
    {
        if (!config('ra_website_renewal.enforce') || !self::installed()) return false;
        if (RaShopDelivery::shopAwaiting($shop)) return false;   // not delivered yet (owner, 18 Dec 2026): never taken offline for payment
        return app(self::class)->status($shop) === 'suspended';
    }

    public function paymentFailed(int $shop, string $source, ?int $actor = null, ?string $eventId = null, ?string $note = null): object
    {
        return $this->transition($shop, $source, $actor, $eventId, $note, function (?object $row) {
            if ($row && in_array($row->status, ['past_due', 'suspended'], true)) return null; // grace is never restarted or extended
            return ['status' => 'past_due', 'failed_at' => now(), 'grace_ends_at' => now()->addDays(self::graceDays()), 'suspended_at' => null];
        });
    }

    public function paymentRecorded(int $shop, string $source, ?int $actor = null, ?string $eventId = null, ?string $paidUntil = null, ?string $note = null): object
    {
        return $this->transition($shop, $source, $actor, $eventId, $note, function (?object $row) use ($paidUntil) {
            return ['status' => 'active', 'failed_at' => null, 'grace_ends_at' => null, 'suspended_at' => null,
                'paid_until' => $paidUntil ?? ($row->paid_until ?? null)];
        });
    }

    private function transition(int $shop, string $source, ?int $actor, ?string $eventId, ?string $note, callable $next): object
    {
        abort_unless(in_array($source, ['provider', 'super_admin'], true), 422);
        if (!DB::table('ra_shops')->where('id', $shop)->exists()) {
            throw ValidationException::withMessages(['shop' => 'Unknown shop.']);
        }
        $result = DB::transaction(function () use ($shop, $source, $actor, $eventId, $note, $next) {
            if ($eventId !== null && DB::table('ra_website_subscription_events')->where('provider_event_id', $eventId)->exists()) {
                return DB::table('ra_website_subscriptions')->where('ra_shop_id', $shop)->first(); // repeated event: no change
            }
            self::flush();
            $row = $this->row($shop);
            $changes = $next($row);
            if ($changes === null) return $row;
            $from = $row->status ?? null;
            if ($row) {
                DB::table('ra_website_subscriptions')->where('id', $row->id)->update($changes + ['updated_at' => now()]);
            } else {
                DB::table('ra_website_subscriptions')->insert($changes + ['ra_shop_id' => $shop, 'created_at' => now(), 'updated_at' => now()]);
            }
            $this->event($shop, $from, $changes['status'], $source, $actor, $eventId, $note);
            return DB::table('ra_website_subscriptions')->where('ra_shop_id', $shop)->first();
        });
        self::flush();
        return $result;
    }

    private function event(int $shop, ?string $from, string $to, string $source, ?int $actor, ?string $eventId, ?string $note): void
    {
        DB::table('ra_website_subscription_events')->insert(['ra_shop_id' => $shop, 'from_status' => $from, 'to_status' => $to,
            'source' => $source, 'provider_event_id' => $eventId, 'actor_id' => $actor,
            'note' => $note !== null && trim($note) !== '' ? mb_substr(trim($note), 0, 500) : null, 'created_at' => now()]);
    }
}
