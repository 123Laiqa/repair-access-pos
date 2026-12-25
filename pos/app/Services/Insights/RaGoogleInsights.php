<?php

namespace App\Services\Insights;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * Google Analytics 4 and Search Console for the shop's own website: read-only scopes, the shop's own Google
 * sign-in, tokens encrypted. The "fake" provider returns fixed sample figures that the screen labels as samples.
 */
final class RaGoogleInsights
{
    public const AUTH_URL = 'https://accounts.google.com/o/oauth2/v2/auth';
    public const TOKEN_URL = 'https://oauth2.googleapis.com/token';
    public const SCOPES = 'https://www.googleapis.com/auth/analytics.readonly https://www.googleapis.com/auth/webmasters.readonly';
    public const RANGES = ['today' => 'Today', 'yesterday' => 'Yesterday', 'week' => 'This week', 'last_month' => 'Last month'];

    public static function enabled(): bool
    {
        return (bool) config('ra_google_insights.enabled') && Schema::hasTable('ra_google_insights_connections');
    }

    public static function fake(): bool
    {
        return config('ra_google_insights.provider', 'fake') !== 'google';
    }

    /** @return array{0:string,1:string} its own keys, or the shared Google sign-in app */
    public static function client(): array
    {
        return \App\Services\RaGoogleConnect::client(config('ra_google_insights.client_id'), config('ra_google_insights.client_secret'));
    }

    public static function connection(int $shop): ?object
    {
        return DB::table('ra_google_insights_connections')->where('ra_shop_id', $shop)->where('status', 'active')->first();
    }

    /** [from, to] as Y-m-d in UK time. "This week" runs Monday to today; "Last month" is the previous calendar month. */
    public static function range(string $key, ?CarbonImmutable $now = null): array
    {
        $now = ($now ?? CarbonImmutable::now())->setTimezone('Europe/London');
        return match ($key) {
            'yesterday' => [$now->subDay()->toDateString(), $now->subDay()->toDateString()],
            'week' => [$now->startOfWeek(CarbonImmutable::MONDAY)->toDateString(), $now->toDateString()],
            'last_month' => [$now->subMonthNoOverflow()->startOfMonth()->toDateString(), $now->subMonthNoOverflow()->endOfMonth()->toDateString()],
            default => [$now->toDateString(), $now->toDateString()],
        };
    }

    public function authUrl(string $state, string $redirect): string
    {
        return self::AUTH_URL.'?'.http_build_query(['client_id' => self::client()[0], 'redirect_uri' => $redirect,
            'response_type' => 'code', 'scope' => self::SCOPES, 'access_type' => 'offline', 'prompt' => 'consent', 'include_granted_scopes' => 'false', 'state' => $state]);
    }

    public function connect(int $shop, int $user, ?string $code, string $redirect): void
    {
        $row = ['provider' => self::fake() ? 'fake' : 'google', 'status' => 'active', 'last_error' => null, 'connected_by' => $user, 'updated_at' => now(),
            'ga_property' => null, 'ga_property_name' => null, 'sc_site' => null];
        if (self::fake()) {
            $row += ['token_encrypted' => Crypt::encryptString('sample'), 'refresh_encrypted' => null, 'token_expires_at' => now()->addYear()];
        } else {
            $t = Http::asForm()->timeout(20)->post(self::TOKEN_URL, ['code' => (string) $code, 'client_id' => self::client()[0],
                'client_secret' => self::client()[1], 'redirect_uri' => $redirect, 'grant_type' => 'authorization_code']);
            if (!$t->successful() || !$t->json('access_token')) throw new RuntimeException('Google did not accept the sign-in.');
            if ($t->json('scope') && !array_intersect(explode(' ', self::SCOPES), explode(' ', (string) $t->json('scope')))) throw new RuntimeException('Google did not give access. Tick the boxes on Google\'s screen and try again.');
            $row += ['token_encrypted' => Crypt::encryptString((string) $t->json('access_token')),
                'refresh_encrypted' => $t->json('refresh_token') ? Crypt::encryptString((string) $t->json('refresh_token')) : null,
                'token_expires_at' => now()->addSeconds((int) $t->json('expires_in', 3600))];
        }
        DB::table('ra_google_insights_connections')->updateOrInsert(['ra_shop_id' => $shop], $row + ['created_at' => now()]);
        $this->audit($shop, $user, 'google_insights.connected', []);
    }

    public function disconnect(int $shop, int $user): void
    {
        DB::table('ra_google_insights_connections')->where('ra_shop_id', $shop)->update(['status' => 'disconnected', 'token_encrypted' => null,
            'refresh_encrypted' => null, 'token_expires_at' => null, 'updated_at' => now()]);
        $this->audit($shop, $user, 'google_insights.disconnected', []);
    }

    /** Analytics properties and Search Console sites the signed-in Google account can read. */
    public function choices(object $c): array
    {
        if ($c->provider === 'fake') return ['properties' => [['id' => 'properties/100000001', 'name' => 'Sample website (GA4)']],
            'sites' => [['id' => 'sc-domain:example.co.uk', 'name' => 'sc-domain:example.co.uk']]];
        $token = $this->accessToken($c);
        $props = [];
        $a = Http::withToken($token)->acceptJson()->timeout(20)->get('https://analyticsadmin.googleapis.com/v1beta/accountSummaries', ['pageSize' => 200]);
        foreach ((array) $a->json('accountSummaries') as $acc) foreach ((array) ($acc['propertySummaries'] ?? []) as $p) {
            if (preg_match('~^properties/\d{1,20}$~', (string) ($p['property'] ?? ''))) $props[] = ['id' => $p['property'], 'name' => ($acc['displayName'] ?? '').' · '.($p['displayName'] ?? '')];
        }
        $sites = [];
        $s = Http::withToken($token)->acceptJson()->timeout(20)->get('https://www.googleapis.com/webmasters/v3/sites');
        foreach ((array) $s->json('siteEntry') as $e) {
            if (($e['permissionLevel'] ?? '') !== 'siteUnverifiedUser' && is_string($e['siteUrl'] ?? null)) $sites[] = ['id' => $e['siteUrl'], 'name' => $e['siteUrl']];
        }
        return ['properties' => $props, 'sites' => $sites];
    }

    public function choose(int $shop, int $user, ?string $property, ?string $site): void
    {
        $c = self::connection($shop);
        abort_unless($c, 409, 'Connect Google first.');
        $choices = $this->choices($c);
        $prop = collect($choices['properties'])->firstWhere('id', $property);
        $siteOk = $site === null || $site === '' || collect($choices['sites'])->contains('id', $site);
        abort_unless(($property === null || $property === '' || $prop) && $siteOk, 422, 'Choose a property and site from the lists.');
        DB::table('ra_google_insights_connections')->where('id', $c->id)->update(['ga_property' => $prop['id'] ?? null, 'ga_property_name' => $prop['name'] ?? null,
            'sc_site' => $site ?: null, 'updated_at' => now()]);
        $this->audit($shop, $user, 'google_insights.chosen', ['property' => $prop['id'] ?? null, 'site' => $site ?: null]);
    }

    /** Totals and countries for one range: ['analytics' => ..., 'search' => ..., 'sample' => bool]. */
    public function report(int $shop, string $range): array
    {
        $c = self::connection($shop);
        abort_unless($c, 409, 'Connect Google first.');
        abort_unless(isset(self::RANGES[$range]), 404);
        [$from, $to] = self::range($range);
        return Cache::remember($this->cacheKey($shop, $range.$from.$to.$c->ga_property.$c->sc_site), now()->addMinutes((int) config('ra_google_insights.cache_minutes', 15)),
            function () use ($c, $from, $to, $range) {
                if ($c->provider === 'fake') return $this->sample($range) + ['from' => $from, 'to' => $to];
                $token = $this->accessToken($c);
                $out = ['analytics' => null, 'search' => null, 'sample' => false, 'from' => $from, 'to' => $to, 'errors' => []];
                if ($c->ga_property) {
                    $r = Http::withToken($token)->acceptJson()->timeout(30)->post('https://analyticsdata.googleapis.com/v1beta/'.$c->ga_property.':runReport', [
                        'dateRanges' => [['startDate' => $from, 'endDate' => $to]], 'dimensions' => [['name' => 'country']],
                        'metrics' => [['name' => 'activeUsers'], ['name' => 'sessions'], ['name' => 'screenPageViews']],
                        'metricAggregations' => ['TOTAL'], 'orderBys' => [['metric' => ['metricName' => 'activeUsers'], 'desc' => true]], 'limit' => 25]);
                    if ($r->successful()) {
                        $tot = $r->json('totals.0.metricValues') ?? [];
                        $out['analytics'] = ['visitors' => (int) ($tot[0]['value'] ?? 0), 'visits' => (int) ($tot[1]['value'] ?? 0), 'pageViews' => (int) ($tot[2]['value'] ?? 0),
                            'countries' => array_map(fn ($row) => ['country' => (string) ($row['dimensionValues'][0]['value'] ?? ''), 'visitors' => (int) ($row['metricValues'][0]['value'] ?? 0),
                                'visits' => (int) ($row['metricValues'][1]['value'] ?? 0)], (array) $r->json('rows'))];
                    } else {
                        $out['errors'][] = 'Google Analytics said '.$r->status().'.';
                    }
                }
                if ($c->sc_site) {
                    $base = 'https://www.googleapis.com/webmasters/v3/sites/'.rawurlencode($c->sc_site).'/searchAnalytics/query';
                    $tot = Http::withToken($token)->acceptJson()->timeout(30)->post($base, ['startDate' => $from, 'endDate' => $to, 'rowLimit' => 1]);
                    $byCountry = Http::withToken($token)->acceptJson()->timeout(30)->post($base, ['startDate' => $from, 'endDate' => $to, 'dimensions' => ['country'], 'rowLimit' => 25]);
                    $queries = Http::withToken($token)->acceptJson()->timeout(30)->post($base, ['startDate' => $from, 'endDate' => $to, 'dimensions' => ['query'], 'rowLimit' => 10]);
                    if ($tot->successful()) {
                        $t = $tot->json('rows.0') ?? [];
                        $out['search'] = ['clicks' => (int) ($t['clicks'] ?? 0), 'impressions' => (int) ($t['impressions'] ?? 0),
                            'ctr' => round(((float) ($t['ctr'] ?? 0)) * 100, 1), 'position' => round((float) ($t['position'] ?? 0), 1),
                            'countries' => array_map(fn ($row) => ['country' => strtoupper((string) ($row['keys'][0] ?? '')), 'clicks' => (int) $row['clicks'], 'impressions' => (int) $row['impressions']],
                                $byCountry->successful() ? (array) $byCountry->json('rows') : []),
                            'queries' => array_map(fn ($row) => ['query' => (string) ($row['keys'][0] ?? ''), 'clicks' => (int) $row['clicks'], 'impressions' => (int) $row['impressions']],
                                $queries->successful() ? (array) $queries->json('rows') : [])];
                    } else {
                        $out['errors'][] = 'Search Console said '.$tot->status().'.';
                    }
                }
                return $out;
            });
    }

    /** Searches for any days, with the place each came up and the same number of days before. Null when Search Console isn't connected. */
    public function searches(int $shop, string $from, string $to): ?array
    {
        $c = self::connection($shop); if (!$c || !$c->sc_site) return null;
        $days = CarbonImmutable::parse($from)->diffInDays(CarbonImmutable::parse($to)) + 1; $b = [CarbonImmutable::parse($from)->subDays($days)->toDateString(), CarbonImmutable::parse($from)->subDay()->toDateString()];
        if ($c->provider === 'fake') return ['sample' => true, 'clicks' => 371, 'impressions' => 6230, 'position' => 14.0, 'days' => [], 'countries' => ['GBR' => 389, 'IRL' => 6], 'queries' => [['phone repair sampleton', 4.0, 7.0, 96], ['ps5 repair sampleton', 21.0, null, 6]]];
        return Cache::remember($this->cacheKey($shop, "searches$from$to".$c->sc_site), now()->addHours(3), function () use ($c, $from, $to, $b) {
            $token = $this->accessToken($c); $url = 'https://www.googleapis.com/webmasters/v3/sites/'.rawurlencode($c->sc_site).'/searchAnalytics/query';
            $ask = function (string $a, string $z, array $dim, int $n) use ($token, $url) {
                $r = Http::withToken($token)->acceptJson()->timeout(20)->post($url, ['startDate' => $a, 'endDate' => $z, 'rowLimit' => $n] + ($dim ? ['dimensions' => $dim] : []));
                if (!$r->successful()) throw new RuntimeException('Search Console said '.$r->status().'.');
                return (array) $r->json('rows');
            };
            $t = $ask($from, $to, [], 1)[0] ?? []; $before = [];
            foreach ($ask($b[0], $b[1], ['query'], 250) as $r) $before[$r['keys'][0] ?? ''] = round((float) $r['position'], 1);
            return ['sample' => false, 'clicks' => (int) ($t['clicks'] ?? 0), 'impressions' => (int) ($t['impressions'] ?? 0), 'position' => isset($t['position']) ? round((float) $t['position'], 1) : null,
                'days' => collect($ask($from, $to, ['date'], 400))->mapWithKeys(fn ($r) => [$r['keys'][0] => (int) $r['clicks']])->all(), 'countries' => collect($ask($from, $to, ['country'], 5))->mapWithKeys(fn ($r) => [strtoupper($r['keys'][0]) => (int) $r['clicks']])->all(),
                'queries' => array_map(fn ($r) => [mb_substr((string) $r['keys'][0], 0, 80), round((float) $r['position'], 1), $before[$r['keys'][0]] ?? null, (int) $r['clicks']], $ask($from, $to, ['query'], 8))];
        });
    }

    private function sample(string $range): array
    {
        $m = ['today' => 1, 'yesterday' => 1, 'week' => 5, 'last_month' => 28][$range];
        return ['sample' => true, 'errors' => [],
            'analytics' => ['visitors' => 42 * $m, 'visits' => 55 * $m, 'pageViews' => 130 * $m, 'countries' => [
                ['country' => 'United Kingdom', 'visitors' => 38 * $m, 'visits' => 50 * $m], ['country' => 'Ireland', 'visitors' => 2 * $m, 'visits' => 3 * $m],
                ['country' => 'United States', 'visitors' => 2 * $m, 'visits' => 2 * $m]]],
            'search' => ['clicks' => 12 * $m, 'impressions' => 400 * $m, 'ctr' => 3.0, 'position' => 8.4,
                'countries' => [['country' => 'GBR', 'clicks' => 11 * $m, 'impressions' => 370 * $m], ['country' => 'IRL', 'clicks' => 1 * $m, 'impressions' => 30 * $m]],
                'queries' => [['query' => 'phone repair near me', 'clicks' => 5 * $m, 'impressions' => 150 * $m], ['query' => 'iphone screen repair', 'clicks' => 4 * $m, 'impressions' => 120 * $m]]]];
    }

    private function accessToken(object $c): string
    {
        if ($c->token_encrypted && $c->token_expires_at && now()->addMinute()->lt($c->token_expires_at)) return Crypt::decryptString($c->token_encrypted);
        if (!$c->refresh_encrypted) throw new RuntimeException('Connect Google again.');
        $t = Http::asForm()->timeout(20)->post(self::TOKEN_URL, ['client_id' => self::client()[0], 'client_secret' => self::client()[1],
            'refresh_token' => Crypt::decryptString($c->refresh_encrypted), 'grant_type' => 'refresh_token']);
        if (!$t->successful() || !$t->json('access_token')) {
            DB::table('ra_google_insights_connections')->where('id', $c->id)->update(['last_error' => 'Google sign-in expired.', 'updated_at' => now()]);
            throw new RuntimeException('Your Google sign-in has expired. Connect Google again.');
        }
        DB::table('ra_google_insights_connections')->where('id', $c->id)->update(['token_encrypted' => Crypt::encryptString((string) $t->json('access_token')),
            'token_expires_at' => now()->addSeconds((int) $t->json('expires_in', 3600)), 'last_error' => null, 'updated_at' => now()]);
        return (string) $t->json('access_token');
    }

    private function cacheKey(int $shop, string $suffix): string
    {
        return 'ra-google-insights:'.$shop.':'.md5($suffix).':v'.(int) Cache::get('ra-google-insights-gen:'.$shop, 0);
    }

    private function audit(int $shop, int $user, string $action, array $details): void
    {
        Cache::increment('ra-google-insights-gen:'.$shop);
        if (Schema::hasTable('ra_audit_logs')) DB::table('ra_audit_logs')->insert(['actor_id' => $user, 'ra_shop_id' => $shop, 'action' => $action,
            'details' => json_encode($details), 'created_at' => now(), 'updated_at' => now()]);
    }
}
