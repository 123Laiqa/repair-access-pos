<?php

namespace App\Support;

use Illuminate\Support\Facades\URL;

/** The Windows till app without a certificate. RaDesktopRelease stays for signed builds only, so this is never shown as one. */
final class RaWindowsTill
{
    public static function path(): string
    {
        return storage_path('app/private/desktop/'.basename((string) config('ra_desktop_till.file')));
    }

    /** The build, or null while its file is missing or is not the one that was checked. */
    public static function build(): ?array
    {
        $c = (array) config('ra_desktop_till');
        if (!config('ra_desktop_devices.enabled') || (int) ($c['bytes'] ?? 0) < 1 || !preg_match('/^[0-9a-f]{64}$/', (string) ($c['sha256'] ?? ''))) return null;
        return is_file(self::path()) && filesize(self::path()) === (int) $c['bytes'] ? $c + ['mb' => (int) round($c['bytes'] / 1048576)] : null;
    }

    /** The address to type into the app. A shop's own POS address does not carry the till connection, so it is always the main one. */
    public static function posAddress(): string
    {
        return RaPortalHosts::enabled() ? 'https://'.RaPortalHosts::host(RaPortalHosts::STAFF) : request()->getSchemeAndHttpHost();
    }

    /** A link that works for ten minutes, on the main address: a shop's own address passes pages on and is too small a door for a file this size. */
    public static function link(int $user): string
    {
        return self::posAddress().URL::temporarySignedRoute('ra.devices.windows_file', now()->addMinutes(10), ['u' => $user], false);
    }
}
