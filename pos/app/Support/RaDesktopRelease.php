<?php

namespace App\Support;

/**
 * Release metadata for the installable desktop POS. A build counts as available only when it has an HTTPS link,
 * a version, a SHA-256 checksum and is marked as signed. Anything less is reported as "coming soon".
 */
class RaDesktopRelease
{
    public const SYSTEMS = [
        'windows' => 'Windows',
        'macos' => 'macOS',
    ];

    /** @return array<string, array{os:string,label:string,available:bool,version:?string,sha256:?string,released_at:?string}> */
    public static function all(): array
    {
        $out = [];
        foreach (self::SYSTEMS as $os => $label) {
            $build = self::valid($os);
            $out[$os] = [
                'os' => $os,
                'label' => $label,
                'available' => $build !== null,
                'version' => $build['version'] ?? null,
                'sha256' => $build['sha256'] ?? null,
                'released_at' => $build['released_at'] ?? null,
            ];
        }

        return $out;
    }

    public static function anyAvailable(): bool
    {
        foreach (array_keys(self::SYSTEMS) as $os) {
            if (self::valid($os)) {
                return true;
            }
        }

        return false;
    }

    /** The verified build for one system, or null when it is not ready to offer. */
    public static function valid(string $os): ?array
    {
        if (! isset(self::SYSTEMS[$os])) {
            return null;
        }
        $b = (array) config("ra_desktop.builds.$os", []);
        $url = (string) ($b['url'] ?? '');
        $version = trim((string) ($b['version'] ?? ''));
        $sha = strtolower(trim((string) ($b['sha256'] ?? '')));

        if (($b['signed'] ?? false) !== true
            || ! filter_var($url, FILTER_VALIDATE_URL)
            || parse_url($url, PHP_URL_SCHEME) !== 'https'
            || ! preg_match('/^\d+\.\d+\.\d+([.-][0-9A-Za-z.-]+)?$/', $version)
            || ! preg_match('/^[0-9a-f]{64}$/', $sha)) {
            return null;
        }

        return ['url' => $url, 'version' => $version, 'sha256' => $sha, 'released_at' => $b['released_at'] ?? null];
    }
}
