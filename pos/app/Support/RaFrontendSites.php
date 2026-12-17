<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use RuntimeException;
use ZipArchive;

/**
 * Shop-branded POS addresses. The shop's own cPanel holds only a small forwarder (index.php) and its
 * look (site-assets/). Every request is signed with the site's secret and served by this application,
 * so the database, code and customer records never leave our hosting.
 */
final class RaFrontendSites
{
    public const TABLE = 'ra_frontend_sites';
    public const TOLERANCE = 300; // seconds a forwarded signature stays valid
    public const ORIGIN_URL = 'https://'.RaStaffPortalOrigin::UPSTREAM_HOST;

    private static ?bool $installed = null;

    public static function installed(): bool
    {
        return self::$installed ??= Schema::hasTable(self::TABLE);
    }

    public static function forgetInstalled(): void
    {
        self::$installed = null;
    }

    public static function normalise(string $host): string
    {
        return rtrim(strtolower(trim($host)), '.');
    }

    public static function validHost(string $host): bool
    {
        return (bool) preg_match('/^(?=.{4,190}$)([a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/', $host);
    }

    public static function slug(string $host): string
    {
        return Str::slug(str_replace('.', '-', $host));
    }

    public static function activeByHost(string $host): ?object
    {
        if (!self::installed()) return null;
        return DB::table(self::TABLE)->where('host', self::normalise($host))->where('status', 'active')->first();
    }

    /** Hosts that shops may not register as their customer-website domain. */
    public static function reserved(string $domain): bool
    {
        $d = self::normalise($domain);
        if (in_array($d, [RaStaffPortalOrigin::PUBLIC_HOST, RaStaffPortalOrigin::UPSTREAM_HOST], true)) return true;
        // A released row was a customer-website address added here by mistake: it no longer blocks the shop's website domain.
        return self::installed() && DB::table(self::TABLE)->where('host', $d)->where('status', '!=', 'released')->exists();
    }

    public static function legacyUnsignedAllowed(): bool
    {
        return config('ra_dedicated_storefront.legacy_unsigned', true) === true;
    }

    public static function signatureBase(string $ts, string $host, string $method, string $uri, string $ip): string
    {
        return implode("\n", ['v1', $ts, $host, strtoupper($method), $uri, $ip]);
    }

    /**
     * Null when the request carries no forwarding headers (the legacy single-site path).
     * Aborts when headers are present but wrong, expired, or for a host that is not active.
     */
    public static function fromSignedRequest(Request $request): ?object
    {
        $host = $request->headers->get('x-ra-site');
        $ts = $request->headers->get('x-ra-ts');
        $sig = $request->headers->get('x-ra-sig');
        if ($host === null && $ts === null && $sig === null) return null;

        abort_unless(self::installed() && is_string($host) && is_string($ts) && is_string($sig) && ctype_digit($ts), 403);
        abort_if(abs(time() - (int) $ts) > self::TOLERANCE, 403);
        $site = self::activeByHost($host);
        abort_unless($site, 404);
        $ip = (string) $request->headers->get('x-ra-client-ip', '');
        $uri = (string) ($request->server->get('RA_SIGNED_URI') ?? $request->server->get('REQUEST_URI', ''));
        try {
            $secret = Crypt::decryptString($site->secret);
        } catch (\Throwable) {
            abort(403);
        }
        $expected = hash_hmac('sha256', self::signatureBase($ts, $site->host, $request->getRealMethod(), $uri, $ip), $secret);
        abort_unless(hash_equals($expected, strtolower($sig)), 403);

        if (!$site->last_seen_at || strtotime($site->last_seen_at) < time() - 600) {
            DB::table(self::TABLE)->where('id', $site->id)->update(['last_seen_at' => now()]);
        }
        return $site;
    }

    public static function clientIp(Request $request): ?string
    {
        $ip = trim((string) $request->headers->get('x-ra-client-ip', ''));
        return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : null;
    }

    public static function newSecret(): string
    {
        return bin2hex(random_bytes(32));
    }

    /** Per-site Blade overrides: resources/views/sites/{slug}/... replaces the same view for that site only. */
    public static function overrideDir(object $site): string
    {
        return resource_path('views/sites/'.$site->slug);
    }

    /** The install package's files for the shop's cPanel: [relative path => content]. */
    public static function packageFiles(object $site): array
    {
        $secret = Crypt::decryptString($site->secret);
        $src = resource_path('frontend-package');
        $files = ['ra-config.php' => "<?php\n// Keep this file private. It lets this website connect to the Repair Access POS.\n// Replacing it with an older copy will stop the POS working on this address.\nreturn [\n"
            ."    'host' => ".var_export($site->host, true).",\n"
            ."    'origin' => ".var_export(self::ORIGIN_URL, true).",\n"
            ."    'secret' => ".var_export($secret, true).",\n];\n"];
        foreach (['index.php', '.htaccess', 'README.txt', 'site-assets/custom.css', 'site-assets/README.txt'] as $f) {
            $body = file_get_contents($src.'/'.$f);
            if ($body === false) throw new RuntimeException('Missing package file '.$f);
            $files[$f] = str_replace('__RA_HOST__', $site->host, $body);
        }
        return $files;
    }

    /** Builds the install package for the shop's cPanel. Returns the zip path (caller deletes it). */
    public static function package(object $site): string
    {
        $files = self::packageFiles($site);
        $dir = storage_path('app/private/frontend-packages');
        if (!is_dir($dir) && !mkdir($dir, 0700, true) && !is_dir($dir)) throw new RuntimeException('Cannot create package folder.');
        $path = $dir.'/'.$site->slug.'-'.Str::random(8).'.zip';
        $zip = new ZipArchive();
        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) throw new RuntimeException('Cannot create zip.');
        foreach ($files as $name => $body) $zip->addFromString($name, $body);
        $zip->close();
        return $path;
    }
}
