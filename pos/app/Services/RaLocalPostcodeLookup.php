<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/** Local postcode/address service. Fixed upstream host; only explicit tenant opt-ins use it. */
final class RaLocalPostcodeLookup
{
    private const BASE = 'https://lookup.xyzmart.shop/';
    private const SOURCES = ['local_index', 'local_index+existing_cache'];

    public static function enabledFor(?int $shopId): bool
    {
        if (!$shopId || !config('ra_postcode.local_enabled', false)) return false;
        $ids = array_filter(array_map('trim', explode(',', (string) config('ra_postcode.local_shops', ''))),
            fn ($id) => ctype_digit($id) && (int) $id > 0);
        return in_array((string) $shopId, $ids, true);
    }

    public static function format(?string $raw): ?string
    {
        $compact = strtoupper(preg_replace('/\s+/', '', (string) $raw));
        if (!preg_match('/^(?:GIR0AA|[A-PR-UWYZ][A-HK-Y]?[0-9][0-9A-Z]?[0-9][ABD-HJLNP-UW-Z]{2})$/D', $compact)) return null;
        return substr($compact, 0, -3).' '.substr($compact, -3);
    }

    public static function prefix(?string $raw): ?string
    {
        $p = strtoupper(preg_replace('/\s+/', '', (string) $raw));
        if (!preg_match('/^[A-Z][A-Z0-9]{1,6}$/D', $p)) return null;
        return $p;
    }

    private function key(int $shopId, string $scope, string $normalized): string
    {
        // Explicit dataset epoch invalidates old provider cache; no customer data or legacy cache reuse.
        return 'ra_pc_local:'.hash('sha256', $shopId.'|'.(string) config('ra_postcode.dataset_epoch', '2026-12-28')."|$scope|$normalized");
    }

    private function get(int $shopId, string $path, array $query): array
    {
        try {
            $client = Http::acceptJson()->connectTimeout(3)->timeout(5)->withoutRedirecting();
            $token = (string) config('ra_postcode.server_token', '');
            if ($token !== '') $client = $client->withToken($token)->withHeaders(['X-RA-Shop-ID' => (string) $shopId]);
            $res = $client->get(self::BASE.$path, $query);
            // Do not accept malformed or unexpected oversized responses; protect shared service.
            $raw = $res->body();
            if (strlen($raw) > 524288) return [503, null];
            $body = json_decode($raw, true);
            return [$res->status(), is_array($body) ? $body : null];
        } catch (\Throwable $e) {
            Log::warning('Local postcode provider unavailable', ['error' => class_basename($e)]);
            return [503, null];
        }
    }

    /** Address suggestions and location remain separate: missing map address is not invalid. */
    public function address(?string $raw, int $shopId): array
    {
        $empty = ['kind' => 'unavailable', 'addresses' => [], 'geo' => false, 'manual_entry' => true,
            'postcode_verified' => false, 'postcode' => null, 'dataset_version' => null];
        if (!self::enabledFor($shopId)) return $empty;
        $pc = self::format($raw);
        if (!$pc) return array_replace($empty, ['kind' => 'invalid', 'geo' => null]);
        $empty['postcode'] = $pc;
        $key = $this->key($shopId, 'address', $pc);
        if (is_array($hit = Cache::get($key))) return $hit;
        [$http, $body] = $this->get($shopId, '', ['postcode' => str_replace(' ', '', $pc)]);
        if ($http === 400 && ($body['status'] ?? null) === 'invalid') {
            // Locally shape-valid but provider rejected: manual confirmation rather than false validity.
            return array_replace($empty, ['kind' => 'invalid', 'geo' => null]);
        }
        if ($http !== 200 || !is_array($body) || !in_array($body['source'] ?? null, self::SOURCES, true)
            || !in_array($body['status'] ?? null, ['ok', 'no_matches'], true)
            || !is_string($body['postcode'] ?? null) || self::format($body['postcode']) !== $pc
            || !is_array($body['addresses'] ?? null) || count($body['addresses']) > 250) return $empty;
        $rows = []; $towns = []; $missingTown = false;
        foreach ($body['addresses'] as $row) {
            if (!is_array($row) || !is_string($row['postcode'] ?? null) || self::format($row['postcode']) !== $pc
                || !is_string($row['line1'] ?? null) || trim($row['line1']) === '' || !is_string($row['town'] ?? null)
                || strlen($row['line1']) > 300 || strlen($row['town']) > 200) return $empty;
            $line = trim($row['line1']); $town = trim($row['town']);
            $rows[] = ['line1' => $line, 'town' => $town, 'postcode' => $pc, 'label' => implode(', ', array_filter([$line, $town, $pc], fn ($v) => $v !== ''))];
            if ($town === '') $missingTown = true; else $towns[strtolower($town)] = $town;
        }
        $point = $body['postcode_location'] ?? null; $geo = false;
        if (($body['postcode_unverified'] ?? false) !== true && is_array($point)
            && is_numeric($point['latitude'] ?? null) && is_numeric($point['longitude'] ?? null)
            && is_finite((float) $point['latitude']) && is_finite((float) $point['longitude'])
            && abs((float) $point['latitude']) <= 90 && abs((float) $point['longitude']) <= 180
            && ($point['approximate'] ?? false) === true
            && in_array($point['source'] ?? null, ['ONSPD_NOV_2026_GB', 'OSM_MAPPED_ADDRESS_MEAN'], true)) {
            $geo = ['postcode' => $pc, 'latitude' => (float) $point['latitude'], 'longitude' => (float) $point['longitude'],
                'town' => !$missingTown && count($towns) === 1 ? array_values($towns)[0] : null,
                'district' => null, 'parish' => null, 'ward' => null, 'county' => null, 'region' => null, 'country' => null,
                'approximate' => true, 'location_source' => $point['source']];
        }
        $result = ['kind' => $body['status'], 'postcode' => $pc, 'addresses' => $rows, 'geo' => $geo, 'manual_entry' => true,
            'postcode_verified' => ($body['postcode_unverified'] ?? false) !== true && ($rows !== [] || is_array($geo)),
            'dataset_version' => is_string($body['dataset_version'] ?? null) ? $body['dataset_version'] : null];
        // Unknown/failed lookups may become mapped; never negatively cache as invalid.
        if ($result['postcode_verified']) Cache::put($key, $result, now()->addHours(24));
        return $result;
    }

    /** Local autocomplete uses its own endpoint and never calls Postcodes.io on failure. */
    public function suggestions(string $partial, int $shopId): array
    {
        $p = self::prefix($partial);
        if (!self::enabledFor($shopId) || !$p) return [];
        $key = $this->key($shopId, 'prefix', $p);
        if (is_array($hit = Cache::get($key))) return $hit;
        [$http, $body] = $this->get($shopId, 'autocomplete.php', ['prefix' => $p]);
        if ($http !== 200 || ($body['source'] ?? null) !== 'local_index' || !is_array($body['postcodes'] ?? null) || count($body['postcodes']) > 10) return [];
        $out = [];
        foreach ($body['postcodes'] as $c) {
            if (!is_string($c) || !($pc = self::format($c)) || !str_starts_with(str_replace(' ', '', $pc), $p)) return [];
            $out[] = $pc;
        }
        $out = array_values(array_unique($out));
        if ($out) Cache::put($key, $out, now()->addHours(24));
        return $out;
    }
}
