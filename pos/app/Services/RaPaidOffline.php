<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * "Paid offline" customers (owner's request, 17 Dec 2026), controlled from Super Admin.
 *
 * - Before signup, Super Admin lists a customer by domain AND the owner's email (17 Dec review: never a domain-only
 *   exception). A signup whose domain and verified email both match skips the online card step. Each entry is used by
 *   one shop, and never for a domain that an existing shop already uses (that shop is switched on directly instead).
 * - For a shop that exists, Super Admin can turn Paid offline on or off. While it is on, the plan is never charged
 *   automatically; Repair Access collects payment outside the system.
 */
class RaPaidOffline
{
    public const TABLE = 'ra_paid_offline_customers';

    public static function available(): bool
    {
        return Schema::hasTable(self::TABLE);
    }

    public static function planIsOffline(?object $plan): bool
    {
        return $plan !== null && (bool) ($plan->paid_offline ?? false);
    }

    /** The enabled, unused entry this signup matches, or null. The entry's email must match the verified email. */
    public static function matchFor(object $signup): ?object
    {
        if (!self::available() || $signup->status === 'pending_verification' || !$signup->email_verified_at) return null;
        $domain = RaHostingAutoSetup::normaliseDomain($signup->domain ?? null);
        if (!$domain) return null;
        $row = DB::table(self::TABLE)->where('domain', $domain)->where('enabled', true)->whereNull('ra_shop_id')->first();
        if (!$row) return null;
        if ($row->email === null || trim($row->email) === '') return null;
        if (Str::lower(trim($row->email)) !== Str::lower(trim((string) $signup->email))) return null;
        if (\App\Support\RaShopDomains::shopFor($domain) !== null) return null;
        return $row;
    }

    /** Super Admin: list a customer before signup. */
    public function add(string $domain, ?string $email, ?string $note, int $actor): object
    {
        $d = RaHostingAutoSetup::normaliseDomain($domain);
        if (!$d || !RaHostingAutoSetup::isRootDomain($d)) throw ValidationException::withMessages(['domain' => 'Enter a main domain like yourshop.co.uk.']);
        if (DB::table(self::TABLE)->where('domain', $d)->exists()) throw ValidationException::withMessages(['domain' => 'That domain is already listed.']);
        $email = $email !== null && trim($email) !== '' ? Str::lower(trim($email)) : null;
        if ($email === null) throw ValidationException::withMessages(['email' => "Enter the owner's email. Only that person can use the listing."]);
        $shop = \App\Support\RaShopDomains::shopFor($d);
        if ($shop !== null) throw ValidationException::withMessages(['domain' => "That domain already belongs to shop #{$shop}. Turn on Paid offline for that shop below instead."]);
        $id = DB::table(self::TABLE)->insertGetId(['domain' => $d, 'email' => $email, 'enabled' => true, 'note' => $note ? trim($note) : null,
            'changed_by' => $actor, 'created_at' => now(), 'updated_at' => now()]);
        $this->audit($actor, null, 'paid_offline.listed', ['domain' => $d, 'email_set' => true]);
        return DB::table(self::TABLE)->find($id);
    }

    /** Super Admin: switch a listed customer on or off. Turning a shop's entry off also turns off its plan's Paid offline. */
    public function setEntry(int $id, bool $on, int $actor): void
    {
        $row = DB::table(self::TABLE)->find($id);
        abort_unless($row, 404);
        if ($row->ra_shop_id) { $this->setShop((int) $row->ra_shop_id, $on, $actor); return; }
        DB::table(self::TABLE)->where('id', $id)->update(['enabled' => $on, 'changed_by' => $actor, 'updated_at' => now()]);
        $this->audit($actor, null, $on ? 'paid_offline.on' : 'paid_offline.off', ['domain' => $row->domain]);
    }

    /** Super Admin: turn Paid offline on or off for a shop that exists. */
    public function setShop(int $shopId, bool $on, int $actor): void
    {
        abort_unless(DB::table('ra_shops')->where('id', $shopId)->exists(), 404);
        DB::transaction(function () use ($shopId, $on, $actor) {
            $row = DB::table(self::TABLE)->where('ra_shop_id', $shopId)->first();
            if ($row) DB::table(self::TABLE)->where('id', $row->id)->update(['enabled' => $on, 'changed_by' => $actor, 'updated_at' => now()]);
            else DB::table(self::TABLE)->insert(['ra_shop_id' => $shopId, 'enabled' => $on, 'changed_by' => $actor, 'note' => 'Set for an existing shop',
                'created_at' => now(), 'updated_at' => now()]);
            if (Schema::hasColumn('ra_shop_plans', 'paid_offline')) {
                DB::table('ra_shop_plans')->where('ra_shop_id', $shopId)->update(['paid_offline' => $on, 'updated_at' => now()]);
            }
        });
        $this->audit($actor, $shopId, $on ? 'paid_offline.on' : 'paid_offline.off', ['shop' => $shopId]);
    }

    /** Marks the entry as used by this shop, so it cannot let a second signup through. */
    public static function claim(object $entry, int $shopId): void
    {
        DB::table(self::TABLE)->where('id', $entry->id)->whereNull('ra_shop_id')->update(['ra_shop_id' => $shopId, 'used_at' => now(), 'updated_at' => now()]);
    }

    public function rows(): array
    {
        if (!self::available()) return [];
        return DB::table(self::TABLE.' as o')->leftJoin('ra_shops as s', 's.id', '=', 'o.ra_shop_id')
            ->leftJoin('ra_shop_plans as p', 'p.ra_shop_id', '=', 'o.ra_shop_id')
            ->select('o.*', 's.name as shop_name', 's.slug as shop_slug', 'p.status as plan_status')->orderBy('o.id')->get()->all();
    }

    private function audit(?int $actor, ?int $shop, string $action, array $details): void
    {
        if (!Schema::hasTable('ra_audit_logs')) return;
        DB::table('ra_audit_logs')->insert(['actor_id' => $actor, 'ra_shop_id' => $shop, 'action' => $action,
            'details' => json_encode($details), 'created_at' => now(), 'updated_at' => now()]);
    }
}
