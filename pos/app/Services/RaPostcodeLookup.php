<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Postcode → location using api.postcodes.io (free, no key). Called server-side only, so the customer's browser never
 * talks to a third party and Cloudflare/CORS on the shop domain cannot break it. Results are cached for 30 days;
 * "not found" for 1 day; provider errors are not cached.
 */
class RaPostcodeLookup
{
    public const BASE = 'https://api.postcodes.io';

    /** @return array{postcode:string,latitude:float,longitude:float,town:?string,district:?string,parish:?string,ward:?string,county:?string,region:?string,country:?string}|null|false  null = not a real postcode, false = provider unavailable */
    public function lookup(?string $raw, ?int $shopId = null): array|null|false
    {
        if (RaLocalPostcodeLookup::enabledFor($shopId)) {
            return app(RaLocalPostcodeLookup::class)->address($raw, $shopId)['geo'];
        }
        $pc = RaPostcode::format($raw);
        if (!$pc) return null;
        $key = 'ra_pc:'.str_replace(' ', '', $pc);
        $hit = Cache::get($key);
        if ($hit !== null) return $hit === 'none' ? null : $hit;
        try {
            $res = Http::acceptJson()->connectTimeout(3)->timeout(5)->withoutRedirecting()
                ->get(self::BASE.'/postcodes/'.rawurlencode(str_replace(' ', '', $pc)));
        } catch (\Throwable $e) {
            Log::warning('postcodes.io unavailable', ['error' => class_basename($e)]);
            return false;
        }
        if ($res->status() === 404) { Cache::put($key, 'none', now()->addDay()); return null; }
        $r = $res->json('result');
        if (!$res->ok() || !is_array($r) || !isset($r['latitude'], $r['longitude'])) return false;
        $out = [
            'postcode' => (string) $r['postcode'], 'latitude' => (float) $r['latitude'], 'longitude' => (float) $r['longitude'],
            // postcodes.io has no post town; the best town candidates are parish (where parished) then admin district.
            'town' => self::clean($r['parish'] ?? null, true) ?? self::clean($r['admin_district'] ?? null),
            'district' => self::clean($r['admin_district'] ?? null), 'parish' => self::clean($r['parish'] ?? null, true),
            'ward' => self::clean($r['admin_ward'] ?? null), 'county' => self::clean($r['admin_county'] ?? null),
            'region' => self::clean($r['region'] ?? null), 'country' => self::clean($r['country'] ?? null),
        ];
        Cache::put($key, $out, now()->addDays(30));
        return $out;
    }

    /** Postcode suggestions while typing (outward code or partial). */
    public function autocomplete(string $partial, ?int $shopId = null): array
    {
        if (RaLocalPostcodeLookup::enabledFor($shopId)) {
            return app(RaLocalPostcodeLookup::class)->suggestions($partial, $shopId);
        }
        $p = strtoupper(preg_replace('/[^A-Za-z0-9 ]/', '', $partial));
        if (strlen(str_replace(' ', '', $p)) < 2) return [];
        return Cache::remember('ra_pc_ac:'.str_replace(' ', '', $p), now()->addDay(), function () use ($p) {
            try {
                $res = Http::acceptJson()->connectTimeout(3)->timeout(5)->get(self::BASE.'/postcodes/'.rawurlencode($p).'/autocomplete', ['limit' => 10]);
                return $res->ok() ? array_values(array_filter((array) $res->json('result'), 'is_string')) : [];
            } catch (\Throwable) { return []; }
        });
    }

    private static function clean(?string $v, bool $parish = false): ?string
    {
        $v = trim((string) $v);
        if ($v === '' || ($parish && str_contains(strtolower($v), 'unparished'))) return null;
        return $parish ? preg_replace('/,\s*unparished area$/i', '', $v) : $v;
    }

    /** Normalised key for comparing town names: "St. Annes-on-Sea" → "st annes on sea". */
    public static function townKey(?string $town): string
    {
        $t = strtolower(trim((string) $town));
        $t = preg_replace('/\bsaint\b/', 'st', $t);
        return trim(preg_replace('/[^a-z0-9]+/', ' ', $t));
    }
}
