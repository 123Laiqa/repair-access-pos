<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Free website licence for shops that were already on our hosting (owner, 22 Dec 2026). Website licence only: premium
 * designs and everything else are still paid. Each listed address gives one licence, to one shop.
 */
final class RaFreeLicences
{
    public static function available(): bool
    {
        return Schema::hasTable('ra_free_licence_domains');
    }

    public static function modeReady(): bool
    {
        return Schema::hasTable('ra_free_mode_periods');
    }

    /** Super Admin's free mode: is it on now? */
    public static function freeMode(): bool
    {
        return self::modeReady() && DB::table('ra_free_mode_periods')->whereNull('ended_at')->exists();
    }

    /** Returns false when it already was that way. */
    public static function setFreeMode(bool $on, ?int $actor): bool
    {
        return DB::transaction(function () use ($on, $actor) {
            if (DB::table('ra_free_mode_periods')->whereNull('ended_at')->lockForUpdate()->exists() === $on) return false;
            $on ? DB::table('ra_free_mode_periods')->insert(['started_at' => now(), 'started_by' => $actor])
                : DB::table('ra_free_mode_periods')->whereNull('ended_at')->update(['ended_at' => now(), 'ended_by' => $actor]);
            DB::table('ra_audit_logs')->insert(['actor_id' => $actor, 'ra_shop_id' => null, 'action' => 'themes.free_mode',
                'details' => json_encode(['on' => $on]), 'created_at' => now(), 'updated_at' => now()]);
            return true;
        });
    }

    /**
     * Every shop that exists while free mode is on has the licence for good, even if it first opens its website pages after
     * free mode ends. Only shops that join after that pay.
     */
    private static function claimFreeMode(int $shop): bool
    {
        if (!self::modeReady()) return false;
        $joined = DB::table('ra_shops')->where('id', $shop)->value('created_at');
        if (!self::freeMode() && !($joined && DB::table('ra_free_mode_periods')->where('ended_at', '>=', $joined)->exists())) return false;
        $note = 'Free mode in Super Admin.';
        if (!DB::table('ra_website_licences')->insertOrIgnore(['ra_shop_id' => $shop, 'source' => 'grant', 'granted_by' => null, 'note' => $note,
            'amount_pence' => 0, 'created_at' => now(), 'updated_at' => now()])) return false;
        DB::table('ra_audit_logs')->insert(['actor_id' => null, 'ra_shop_id' => $shop, 'action' => 'themes.licence_granted',
            'details' => json_encode(['note' => $note]), 'created_at' => now(), 'updated_at' => now()]);
        return true;
    }

    /** Adds the hosting accounts' addresses. Returns how many were new. */
    public static function remember(array $domains): int
    {
        $n = 0;
        foreach (array_unique(array_map(fn ($d) => strtolower(trim((string) $d)), $domains)) as $d) {
            if (!preg_match('/^([a-z0-9-]+\.)+[a-z]{2,63}$/', $d) || str_ends_with($d, '.test')) continue;
            $n += DB::table('ra_free_licence_domains')->insertOrIgnore(['domain' => $d, 'created_at' => now(), 'updated_at' => now()]);
        }
        return $n;
    }

    /**
     * Automatic: only for an address whose ownership was proved in domain setup. An address an owner merely typed into
     * the website settings is not proof, so it never gives a licence.
     */
    public static function claim(int $shop): bool
    {
        return self::claimAddress($shop) || self::claimFreeMode($shop);
    }

    private static function claimAddress(int $shop): bool
    {
        if (!self::available() || !Schema::hasColumn('ra_hosting_setups', 'verification_status')) return false;
        $domains = DB::table('ra_hosting_setups')->where('ra_shop_id', $shop)->where('verification_status', 'verified')->pluck('domain')->map(fn ($d) => strtolower((string) $d))->all();
        foreach (DB::table('ra_free_licence_domains')->whereNull('ra_shop_id')->whereIn('domain', $domains)->pluck('domain') as $d) {
            if (self::give($shop, $d)) return true;
        }
        return false;
    }

    /** Gives the licence for one listed address. False when the address is not listed or used, or the shop already has a licence. */
    public static function give(int $shop, string $domain): bool
    {
        return DB::transaction(function () use ($shop, $domain) {
            $row = DB::table('ra_free_licence_domains')->where('domain', strtolower($domain))->lockForUpdate()->first();
            if (!$row || $row->ra_shop_id || !DB::table('ra_shops')->where('id', $shop)->exists()) return false;
            $note = 'Already on our hosting ('.$row->domain.'). Owner decision, 22 Dec 2026.';
            if (!DB::table('ra_website_licences')->insertOrIgnore(['ra_shop_id' => $shop, 'source' => 'grant', 'granted_by' => null, 'note' => $note,
                'amount_pence' => 0, 'created_at' => now(), 'updated_at' => now()])) return false;
            DB::table('ra_free_licence_domains')->where('id', $row->id)->update(['ra_shop_id' => $shop, 'used_at' => now(), 'updated_at' => now()]);
            DB::table('ra_audit_logs')->insert(['actor_id' => null, 'ra_shop_id' => $shop, 'action' => 'themes.licence_granted',
                'details' => json_encode(['note' => $note]), 'created_at' => now(), 'updated_at' => now()]);
            return true;
        });
    }
}
