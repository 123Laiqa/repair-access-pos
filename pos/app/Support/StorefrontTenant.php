<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * Which shop a public storefront request belongs to.
 *
 * The website resolves the shop from its domain (ra_storefront_domains, entered by the shop owner in the POS).
 * Requests that do not come through a registered domain — the customer app API and the original pilot site —
 * fall back to the configured default shop and branch.
 */
final class StorefrontTenant
{
    private static ?int $shop = null;
    private static ?int $branch = null;
    private static ?string $domain = null;
    private static ?string $displayName = null;

    public static function fallbackShop(): int
    {
        return (int) config('ra_storefront.fallback_shop', 3);
    }

    public static function fallbackBranch(): int
    {
        return (int) config('ra_storefront.fallback_branch', 4);
    }

    /** Normalise a host name: lower case, no port, no leading "www.". */
    public static function normalise(string $host): string
    {
        $host = strtolower(trim($host));
        $host = preg_replace('/:\d+$/', '', $host) ?? $host;
        return str_starts_with($host, 'www.') ? substr($host, 4) : $host;
    }

    /** Resolve the shop for a host. Unknown hosts use the fallback shop. Returns false when the host is not allowed. */
    public static function resolveHost(?string $host): bool
    {
        $host = self::normalise((string) $host);
        if (RaPortalHosts::reservedForPortal($host)) {
            self::reset();
            return false;
        }
        $row = null;
        if ($host !== '' && Schema::hasTable('ra_storefront_domains')) {
            $row = DB::table('ra_storefront_domains')->where('domain', $host)->first();
        }
        if ($row) {
            self::use((int) $row->ra_shop_id, $row->default_branch_id ? (int) $row->default_branch_id : null, $host);
            self::$displayName = isset($row->display_name) && trim((string) $row->display_name) !== '' ? trim($row->display_name) : null;
            return true;
        }
        $fallbackHosts = array_map([self::class, 'normalise'], (array) config('ra_storefront.fallback_hosts', []));
        if ($host === '' || in_array($host, $fallbackHosts, true)) {
            self::use(self::fallbackShop(), self::fallbackBranch(), $host ?: null);
            return true;
        }
        return false;
    }

    /** Use a shop for the rest of this request; picks its first active branch when none is given. */
    public static function use(int $shop, ?int $branch = null, ?string $domain = null): void
    {
        // Q-LCK-2: the owner chose to take the website offline with their Privacy Lock.
        // Q-WEB-3: the website renewal grace period ended. Same neutral page; the POS is not affected.
        if (\App\Services\RaPrivacyLock::websiteOffline($shop) || \App\Services\RaWebsiteRenewal::websiteOffline($shop)) {
            throw new \Illuminate\Http\Exceptions\HttpResponseException(request()->expectsJson()
                ? response()->json(['message' => 'Service unavailable.'], 503)->header('Cache-Control', 'no-store')
                : response()->view('ra.privacy-lock.website', [], 503)->header('Cache-Control', 'no-store'));
        }
        // Shut down with "pause new transactions": people can look, sign in and write to support, nothing else.
        if (!request()->isMethodSafe() && \App\Services\RaPrivacyLock::websitePaused($shop) && !\App\Http\Middleware\RaPrivacyLockWebsiteGuard::accountRequest(request())) {
            throw new \Illuminate\Http\Exceptions\HttpResponseException(\App\Http\Middleware\RaPrivacyLockWebsiteGuard::paused());
        }
        self::$shop = $shop;
        self::$domain = $domain;
        self::$displayName = null;
        $branch ??= (int) \App\Support\RaPublicBranches::only(DB::table('ra_branches')->where('ra_shop_id', $shop)->where('is_active', 1))
            ->when(Schema::hasColumn('ra_branches', 'deleted_at'), fn ($q) => $q->whereNull('deleted_at'))
            ->orderBy('id')->value('id');
        self::$branch = $branch ?: null;
    }

    /** A shop has been chosen for this request (not the fallback). */
    public static function bound(): bool
    {
        return self::$shop !== null;
    }

    public static function reset(): void
    {
        self::$shop = self::$branch = null;
        self::$domain = self::$displayName = null;
    }

    public static function shop(): int
    {
        return self::$shop ?? self::fallbackShop();
    }

    /** The website's main branch: online-shop stock and collection orders use this branch. */
    public static function branch(): int
    {
        if (self::$shop === null) {
            return self::fallbackBranch();
        }
        if (self::$branch === null) {
            throw new RuntimeException('Shop has no active branch');
        }
        return self::$branch;
    }

    public static function domain(): ?string
    {
        return self::$domain;
    }

    /** Active branches customers can choose for repair and trade-in visits. */
    public static function branches(): \Illuminate\Support\Collection
    {
        return \App\Support\RaPublicBranches::only(DB::table('ra_branches')->where('ra_shop_id', self::shop())->where('is_active', 1))
            ->when(Schema::hasColumn('ra_branches', 'deleted_at'), fn ($q) => $q->whereNull('deleted_at'))
            ->orderByRaw('id = ? desc', [self::branch()])->orderBy('id')
            ->get(['id', 'name', 'address', 'city', 'postcode', 'phone']);
    }

    /** Public shop details for the storefront page. */
    public static function publicProfile(): array
    {
        $shop = DB::table('ra_shops')->where('id', self::shop())->where('status', 'approved')->first(['id', 'name']);
        if (!$shop) {
            throw new RuntimeException('Shop unavailable');
        }
        return [
            'name' => self::$displayName ?? $shop->name,
            'mainBranchId' => self::branch(),
            'branches' => self::branches()->map(fn ($b) => [
                'id' => (int) $b->id,
                'name' => $b->name,
                'address' => implode(', ', array_filter([$b->address, $b->city, $b->postcode], fn ($p) => trim((string) $p) !== '')),
                'phone' => $b->phone,
            ])->values()->all(),
        ];
    }

    public static function statusPage(): ?string
    {
        $host = self::$domain;
        return $host ? 'https://'.$host.'/#/status' : null;
    }
}
