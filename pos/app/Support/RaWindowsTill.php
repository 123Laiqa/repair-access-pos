<?php

namespace App\Support;

use App\Services\Computers\Computers;
use Illuminate\Support\Facades\URL;

/** The Windows till app without a certificate. RaDesktopRelease stays for signed builds only, so this is never shown as one. */
final class RaWindowsTill
{
    /** The build named for every shop, or the newer one being tried by the shops in RA_COMPUTER_SHOPS. */
    public static function named(int $shop = 0): array
    {
        $c = (array) config('ra_desktop_till');
        $next = (array) ($c['next'] ?? []); unset($c['next']);
        return $next && Computers::on($shop) ? $next : $c;
    }

    public static function path(?array $build = null): string
    {
        return storage_path('app/private/desktop/'.basename((string) ($build ?? self::named())['file']));
    }

    /** The build, or null while its file is missing or is not the one that was checked. */
    public static function build(int $shop = 0): ?array
    {
        $c = self::named($shop);
        if (!config('ra_desktop_devices.enabled') || (int) ($c['bytes'] ?? 0) < 1 || !preg_match('/^[0-9a-f]{64}$/', (string) ($c['sha256'] ?? ''))) return null;
        return is_file(self::path($c)) && filesize(self::path($c)) === (int) $c['bytes'] ? $c + ['mb' => (int) round($c['bytes'] / 1048576)] : null;
    }

    /** The address to type into the app. A shop's own POS address does not carry the till connection, so it is always the main one. */
    public static function posAddress(): string
    {
        return RaPortalHosts::enabled() ? 'https://'.RaPortalHosts::host(RaPortalHosts::STAFF) : request()->getSchemeAndHttpHost();
    }

    /** A link that works for ten minutes, on the main address: a shop's own address passes pages on and is too small a door for a file this size. */
    public static function link(int $user, int $shop = 0): string
    {
        return self::posAddress().URL::temporarySignedRoute('ra.devices.windows_file', now()->addMinutes(10), ['u' => $user] + ($shop ? ['s' => $shop] : []), false);
    }
}
