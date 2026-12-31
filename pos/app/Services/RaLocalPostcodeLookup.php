<?php

namespace App\Services;

use App\Support\RaDedicatedStorefront;
use App\Support\RaStaffPortalOrigin;
use App\Support\StorefrontTenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/** Local postcode/address service. Fixed upstream host; only explicit tenant opt-ins use it. */
final class RaLocalPostcodeLookup
{
    private const BASE = 'https://lookup.xyzmart.shop/';
    private const SOURCES = ['local_index', 'local_index+existing_cache'];

    /** Exact approved testweb batch; shop/branch IDs cannot be provided by a browser. */
    public const TESTWEB_BATCH = '3,19,20,21,22,26,27,31,39,42,43';
    public const TESTWEB_EXPANDED_BATCH = self::TESTWEB_BATCH.',44,45';
    public const TESTWEB_RIPON_BATCH = self::TESTWEB_EXPANDED_BATCH.',50';
    // Additional audited aliases: each host must resolve to its own exact shop and public branch.
    private const EXPANDED_TESTWEB_HOSTS = [
        'testweb.houseofrepairs.co.uk' => [44,49],
        'testweb.houseofrepairs.uk' => [44,49],
        'testweb.westendrepairs.co.uk' => [45,50],
        // The independently provisioned Ripon site must never resolve to Halifax shop18/branch58.
        'testweb.phonefixripon.co.uk' => [50,56],
    ];
    private const TESTWEB_PAIRS = [
        3 => ['testweb.phonelabs.co.uk',4],
        19 => ['testweb.5gconnect.co.uk',23],
        20 => ['testweb.hexhalifax.co.uk',24],
        21 => ['testweb.ifixrepairs.co.uk',25],
        22 => ['testweb.mobilewhiz.co.uk',26],
        26 => ['testweb.topmobilerepair.co.uk',30],
        27 => ['testweb.mobileboothsheffield.co.uk',31],
        31 => ['testweb.fonehutoldham.com',35],
        39 => ['testweb.icanfix.co.uk',44],
        42 => ['testweb.ifixscreens.uk',47],
        43 => ['testweb.werepairanyphone.co.uk',48],
    ];

    private const NULL_DEFAULTS=['testweb.5gconnect.co.uk','testweb.ifixrepairs.co.uk'];

    /** Ordered, verified prefixes only. Selecting a wider profile does not change any shop's service settings. */
    public static function testwebProfile(string $raw): ?array
    {
        if (in_array($raw,[self::TESTWEB_EXPANDED_BATCH,self::TESTWEB_RIPON_BATCH],true)) return array_map('intval',explode(',',$raw));
        $expected=array_map('strval',array_keys(self::TESTWEB_PAIRS));
        $requested=explode(',',$raw);
        if (count($requested)<2 || count($requested)>count($expected)
            || $requested!==array_slice($expected,0,count($requested))) return null;
        return array_map('intval',$requested);
    }

    private static function approvedTestweb(int $shop): bool
    {
        if (!StorefrontTenant::bound() || StorefrontTenant::shop()!==$shop) return false;
        $host=(string)StorefrontTenant::domain();
        $pair=self::TESTWEB_PAIRS[$shop]??null;
        $expanded=self::EXPANDED_TESTWEB_HOSTS[$host]??null;
        if ($pair===null && $expanded!==null && $expanded[0]===$shop) $pair=[$host,$expanded[1]];
        if (!$pair || $host!==$pair[0]) return false;
        [$host,$branch]=$pair;
        $site=RaStaffPortalOrigin::site();
        $default=in_array($host,self::NULL_DEFAULTS,true)?null:$branch;
        $matches=static fn($v)=>($v===null?null:(int)$v)===$default;
        if (!$site || (string)$site->host!==$host || (int)$site->ra_shop_id!==$shop
            || !$matches($site->default_branch_id) || StorefrontTenant::branch()!==$branch
            || !request()->isSecure() || request()->getHost()!==$host
            || request()->attributes->get(RaDedicatedStorefront::ORIGIN)!==true
            || request()->attributes->get(RaDedicatedStorefront::CUSTOMER)!==true) return false;
        if (!Schema::hasTable('ra_frontend_sites') || !Schema::hasColumn('ra_frontend_sites','preview_only')) return false;
        $rows=DB::table('ra_frontend_sites')->where('host',$host)->get(['id','ra_shop_id','default_branch_id','status','preview_only','storefront_enabled']);
        $row=$rows->first();
        return $rows->count()===1 && (int)$row->id===(int)$site->id && (int)$row->ra_shop_id===$shop
            && $matches($row->default_branch_id) && $row->status==='active' && (bool)$row->storefront_enabled && !(bool)$row->preview_only
            && !DB::table('ra_storefront_domains')->where('domain',$host)->where('ra_shop_id','<>',$shop)->exists()
            && DB::table('ra_shops')->where('id',$shop)->where('status','approved')->exists()
            && \App\Support\RaPublicBranches::only(DB::table('ra_branches')->where('id',$branch)
                ->where('ra_shop_id',$shop)->where('is_active',true)->whereNull('deleted_at'))->exists();
    }

    public static function enabledFor(?int $shopId): bool
    {
        if (!$shopId || !config('ra_postcode.local_enabled', false)) return false;
        $raw=(string)config('ra_postcode.local_shops','');
        // The only previously released profile was exact '3'. Expanded prefixes
        // must pass the signed scope; malformed, reordered or unapproved lists are off.
        if ($raw==='3') return $shopId===3;
        $profile=self::testwebProfile($raw);
        // Preserve legacy extra-site behaviour on the original batch only. The new explicit
        // expanded batch uses approvedTestweb() for every named host without checkout enrollment.
        // Unlisted extra previews and main domains are outside the expanded profile.
        if ($raw===self::TESTWEB_BATCH && (in_array($shopId,[44,45],true) || in_array($shopId,array_column(RaQuickModels::extraSites(),0),true))) return RaQuickModels::eligible($shopId);
        return $profile!==null && in_array($shopId,$profile,true) && self::approvedTestweb($shopId);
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
