<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Which existing shop already uses a domain (17 Dec 2026, release review).
 *
 * A shop that is already on Repair Access (for example by its storefront domain, a frontend site such as
 * pos.<domain>, or a hosting setup) must not be created a second time by a new trial signup for the same domain.
 */
final class RaShopDomains
{
    /** The id of the shop that already uses this root domain, or null. */
    public static function shopFor(?string $domain): ?int
    {
        $d = strtolower(trim((string) $domain));
        if ($d === '') return null;
        $hosts = [$d, 'www.'.$d, 'pos.'.$d, 'testweb.'.$d];

        if (Schema::hasTable('ra_storefront_domains')) {
            $id = DB::table('ra_storefront_domains')->whereIn('domain', $hosts)->value('ra_shop_id');
            if ($id) return (int) $id;
        }
        if (Schema::hasTable('ra_frontend_sites')) {
            $id = DB::table('ra_frontend_sites')->whereIn('host', $hosts)->value('ra_shop_id');
            if ($id) return (int) $id;
        }
        if (Schema::hasTable('ra_hosting_setups')) {
            $q = DB::table('ra_hosting_setups')->where('domain', $d)->where('status', '!=', 'cancelled');
            if (Schema::hasColumn('ra_hosting_setups', 'verification_status')) {
                $q->where(fn ($w) => $w->whereNull('verification_status')->orWhere('verification_status', '!=', 'rejected'));
            }
            $id = $q->value('ra_shop_id');
            if ($id) return (int) $id;
        }
        return null;
    }
}
