<?php

namespace App\Services;

use App\Services\Hosting\RaHostingDriver;
use App\Support\RaFrontendSites;
use App\Support\RaPortalHosts;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Signup auto-setup. A trial shop that gives a domain already in our reseller account gets its POS queued
 * for pos.<domain>: a Shop POS address (switched off until the hosting is done) and a setup record that the
 * hosting driver works through. Nothing here buys a domain or stores hosting passwords.
 */
final class RaHostingAutoSetup
{
    public static function enabled(): bool
    {
        return config('ra_hosting_setup.enabled') === true && self::installed();
    }

    public static function installed(): bool
    {
        return Schema::hasTable('ra_hosting_setups') && Schema::hasTable('ra_reseller_domains') && RaFrontendSites::installed();
    }

    public function driver(): RaHostingDriver
    {
        if (app()->bound(RaHostingDriver::class)) return app(RaHostingDriver::class);
        $name = (string) config('ra_hosting_setup.driver', 'manual');
        $class = config('ra_hosting_setup.drivers.'.$name);
        abort_unless(is_string($class) && is_subclass_of($class, RaHostingDriver::class), 500, 'Unknown hosting driver.');
        return app($class);
    }

    /** "https://www.Shop.co.uk/x" becomes "shop.co.uk"; null when it is not a usable domain. */
    public static function normaliseDomain(?string $value): ?string
    {
        $d = strtolower(trim((string) $value));
        if ($d === '') return null;
        $d = preg_replace('~^[a-z]+://~', '', $d);
        $d = rtrim(explode('/', explode('?', $d)[0])[0], '.');
        $d = preg_replace('~^www\.~', '', $d);
        return RaFrontendSites::validHost($d) ? $d : null;
    }

    /**
     * True for a registrable root domain (shop.co.uk, shop.com), false for any subdomain (demo.shop.co.uk, pos.shop.com).
     * Signup takes root domains only, because the system makes its own subdomains on them.
     */
    public static function isRootDomain(?string $domain): bool
    {
        if ($domain === null || !RaFrontendSites::validHost($domain)) return false;
        $labels = explode('.', $domain);
        $n = count($labels);
        if ($n < 2) return false;
        $suffix2 = $labels[$n - 2].'.'.$labels[$n - 1];
        $twoLevel = in_array($suffix2, (array) config('ra_hosting_setup.two_level_suffixes', []), true);
        return $n === ($twoLevel ? 3 : 2);
    }

    public static function posHost(string $domain): string
    {
        return config('ra_hosting_setup.pos_prefix', 'pos').'.'.$domain;
    }

    public static function ours(string $domain): bool
    {
        foreach ((array) config('ra_hosting_setup.own_domains', []) as $own) {
            $own = strtolower($own);
            if ($own !== '' && ($domain === $own || str_ends_with($domain, '.'.$own))) return true;
        }
        return false;
    }

    /** True when the domain is listed in the reseller account (operator list or the driver's own list). */
    public static function recognised(?string $domain): bool
    {
        return $domain !== null && self::installed() && DB::table('ra_reseller_domains')->where('domain', $domain)->exists();
    }

    /** Copies the driver's list of reseller domains in. Never removes a domain an operator added. */
    public function syncDomains(): int
    {
        $list = $this->driver()->domains();
        if ($list === null) return 0;
        $n = 0;
        foreach ($list as $raw) {
            $d = self::normaliseDomain((string) $raw);
            if (!$d || self::ours($d) || !self::isRootDomain($d)) continue;
            $n += DB::table('ra_reseller_domains')->insertOrIgnore(['domain' => $d, 'source' => 'reseller', 'created_at' => now(), 'updated_at' => now()]);
        }
        return $n;
    }

    /** Why this domain cannot be set up automatically, or null when it can. $requireListed: must be in the reseller list. */
    public static function problem(?string $domain, int $shopId, bool $requireListed = true): ?string
    {
        if ($domain === null) return 'That is not a domain name.';
        if (self::ours($domain)) return 'That domain belongs to our own hosting.';
        if (!self::isRootDomain($domain)) return 'Use your main domain, like yourshop.co.uk, not a subdomain.';
        if ($requireListed && !self::recognised($domain)) return 'That domain is not in our hosting account.';
        $host = self::posHost($domain);
        if (RaPortalHosts::reservedForPortal($host)) {
            $mine = DB::table(RaFrontendSites::TABLE)->where('host', $host)->where('ra_shop_id', $shopId)->exists();
            if (!$mine) return 'That POS address is already in use.';
        }
        if (Schema::hasTable('ra_storefront_domains')
            && DB::table('ra_storefront_domains')->whereIn('domain', [$domain, $host])->where('ra_shop_id', '!=', $shopId)->exists()) {
            return 'Another shop already uses that domain.';
        }
        if (Schema::hasColumn('ra_hosting_setups', 'verification_status')
            && DB::table('ra_hosting_setups')->where('domain', $domain)->where('ra_shop_id', '!=', $shopId)
                ->whereNotIn('status', ['cancelled'])->where(fn ($q) => $q->whereNull('verification_status')->orWhere('verification_status', '!=', 'rejected'))->exists()) {
            return 'Another shop already uses that domain.';
        }
        return null;
    }

    /**
     * Queues pos.<domain> for the shop and runs the driver once. Safe to repeat: one setup per signup and per host.
     * Returns the setup row, or null when the domain is not eligible.
     */
    public function queue(int $shopId, string $domain, ?int $signupId = null, ?int $actorId = null): ?object
    {
        if (!self::enabled()) return null;
        // Pilot: while a pilot list is set, only those domains are set up automatically. Other shops keep the central POS.
        if (!self::inPilot($domain)) return null;
        // A WHM connection: check the shop owns the domain, then set up pos. and testweb. step by step.
        $existing = app(RaExistingDomainSetup::class);
        if ($existing->applies()) return $existing->start($shopId, $domain, $signupId, $actorId);
        if (self::problem($domain, $shopId) !== null) return null;
        $host = self::posHost($domain);
        $id = DB::transaction(function () use ($shopId, $domain, $host, $signupId, $actorId) {
            $existing = DB::table('ra_hosting_setups')->where('pos_host', $host)
                ->orWhere(fn ($q) => $q->whereNotNull('ra_trial_signup_id')->where('ra_trial_signup_id', $signupId))->lockForUpdate()->first();
            if ($existing) return (int) $existing->ra_shop_id === $shopId ? $existing->id : null;
            $site = DB::table(RaFrontendSites::TABLE)->where('host', $host)->first();
            $siteId = $site?->id ?? DB::table(RaFrontendSites::TABLE)->insertGetId([
                'host' => $host, 'slug' => RaFrontendSites::slug($host), 'ra_shop_id' => $shopId,
                'default_branch_id' => DB::table('ra_branches')->where('ra_shop_id', $shopId)->orderBy('id')->value('id'),
                'secret' => Crypt::encryptString(RaFrontendSites::newSecret()),
                // Off until the hosting steps are done, so the address cannot serve anything half set up.
                'status' => 'disabled', 'storefront_enabled' => false, 'notes' => 'Signup auto-setup: waiting for hosting',
                'created_by' => $actorId, 'created_at' => now(), 'updated_at' => now(),
            ]);
            RaFrontendSites::forgetInstalled();
            $id = DB::table('ra_hosting_setups')->insertGetId(['ra_shop_id' => $shopId, 'ra_trial_signup_id' => $signupId,
                'ra_frontend_site_id' => $siteId, 'domain' => $domain, 'pos_host' => $host, 'status' => 'queued',
                'driver' => $this->driver()->name(), 'created_at' => now(), 'updated_at' => now()]);
            self::audit($actorId, $shopId, 'hosting_setup.queued', ['host' => $host, 'setup' => $id]);
            return $id;
        });
        if (!$id) return null;
        return $this->run($id);
    }

    /** True when no pilot list is set, or the domain is on it. */
    public static function inPilot(string $domain): bool
    {
        $pilot = (array) config('ra_hosting_setup.pilot_domains', []);
        return $pilot === [] || in_array(strtolower(trim($domain)), $pilot, true);
    }

    /** Hands one setup to the driver. A finished setup is never run again. */
    public function run(int $setupId): object
    {
        $setup = DB::table('ra_hosting_setups')->find($setupId);
        if (($setup->verification_status ?? null) !== null) return app(RaExistingDomainSetup::class)->advance($setupId);
        if (!in_array($setup->status, ['queued', 'waiting_for_operator', 'failed'], true)) return $setup;
        $site = DB::table(RaFrontendSites::TABLE)->find($setup->ra_frontend_site_id);
        $driver = $this->driver();
        try {
            $result = $driver->setUpPos($setup, $site);
            if (($result['done'] ?? false) === true) {
                $this->finish($setup, null, (string) ($result['message'] ?? 'Done'));
            } else {
                DB::table('ra_hosting_setups')->where('id', $setupId)->update(['status' => 'waiting_for_operator', 'driver' => $driver->name(),
                    'last_message' => mb_substr((string) ($result['message'] ?? ''), 0, 500), 'attempts' => $setup->attempts + 1, 'updated_at' => now()]);
            }
        } catch (Throwable $e) {
            Log::warning('Hosting auto-setup failed', ['setup' => $setupId, 'error' => $e->getMessage()]);
            DB::table('ra_hosting_setups')->where('id', $setupId)->update(['status' => 'failed', 'driver' => $driver->name(),
                'last_message' => mb_substr('Setup failed: '.$e->getMessage(), 0, 500), 'attempts' => $setup->attempts + 1, 'updated_at' => now()]);
            self::audit(null, (int) $setup->ra_shop_id, 'hosting_setup.failed', ['setup' => $setupId]);
        }
        return DB::table('ra_hosting_setups')->find($setupId);
    }

    /** Marks the hosting done and switches the shop's POS address on. */
    public function finish(object $setup, ?int $actorId, string $message = 'Done'): void
    {
        DB::transaction(function () use ($setup, $actorId, $message) {
            DB::table(RaFrontendSites::TABLE)->where('id', $setup->ra_frontend_site_id)->where('ra_shop_id', $setup->ra_shop_id)
                ->update(['status' => 'active', 'notes' => 'Signup auto-setup', 'updated_at' => now()]);
            DB::table('ra_hosting_setups')->where('id', $setup->id)->update(['status' => 'done', 'last_message' => mb_substr($message, 0, 500),
                'completed_at' => now(), 'completed_by' => $actorId, 'updated_at' => now()]);
            self::audit($actorId, (int) $setup->ra_shop_id, 'hosting_setup.done', ['setup' => $setup->id, 'host' => $setup->pos_host]);
        });
    }

    public static function audit(?int $actorId, ?int $shopId, string $action, array $details): void
    {
        if (Schema::hasTable('ra_audit_logs')) {
            DB::table('ra_audit_logs')->insert(['actor_id' => $actorId, 'ra_shop_id' => $shopId, 'action' => $action,
                'details' => json_encode($details), 'created_at' => now(), 'updated_at' => now()]);
        }
    }
}
