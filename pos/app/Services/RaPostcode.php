<?php

namespace App\Services;

/** UK postcode parsing: format, area (BB), district (BB11), sector (BB11 1). */
class RaPostcode
{
    private const RE = '/^([A-Z]{1,2})([0-9][A-Z0-9]?) ?([0-9])([A-Z]{2})$/';

    public static function format(?string $raw): ?string
    {
        $p = strtoupper(preg_replace('/\s+/', '', (string) $raw));
        if (!preg_match(self::RE, $p, $m)) return null;
        return $m[1].$m[2].' '.$m[3].$m[4];
    }

    /** Most specific first: ['BB11 1', 'BB11', 'BB']. */
    public static function prefixes(?string $raw): array
    {
        $f = self::format($raw);
        if (!$f) return [];
        [$outward, $inward] = explode(' ', $f);
        preg_match('/^[A-Z]{1,2}/', $outward, $area);
        return [$outward.' '.$inward[0], $outward, $area[0]];
    }

    /** Normalises an admin-entered tariff prefix (area, district or sector); null when invalid. */
    public static function prefix(?string $raw): ?string
    {
        $p = strtoupper(trim(preg_replace('/\s+/', ' ', (string) $raw)));
        if (preg_match('/^[A-Z]{1,2}$/', $p)) return $p;
        if (preg_match('/^[A-Z]{1,2}[0-9][A-Z0-9]?$/', $p)) return $p;
        if (preg_match('/^([A-Z]{1,2}[0-9][A-Z0-9]?) ?([0-9])$/', $p, $m)) return $m[1].' '.$m[2];
        return null;
    }
}
