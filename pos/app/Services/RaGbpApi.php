<?php

namespace App\Services;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * SEO part B: thin client for the Google Business Profile APIs, used only when config ra_gbp.api_enabled is on.
 * Tokens are stored encrypted per shop. Every call goes through Laravel's HTTP client so tests fake Google entirely.
 */
final class RaGbpApi
{
    public const AUTH_URL = 'https://accounts.google.com/o/oauth2/v2/auth';
    public const TOKEN_URL = 'https://oauth2.googleapis.com/token';
    public const REVOKE_URL = 'https://oauth2.googleapis.com/revoke';
    public const ACCOUNTS_URL = 'https://mybusinessaccountmanagement.googleapis.com/v1/accounts';
    public const INFO_URL = 'https://mybusinessbusinessinformation.googleapis.com/v1/';
    public const POSTS_URL = 'https://mybusiness.googleapis.com/v4/';

    /** Location names look like "locations/123"; account names like "accounts/123". */
    public const LOCATION_RE = '/^locations\/[0-9]{1,30}$/D';
    public const ACCOUNT_RE = '/^accounts\/[0-9]{1,30}$/D';

    public static function enabled(): bool
    {
        return (bool) config('ra_gbp.api_enabled') && !in_array('', self::client(), true);
    }

    /** @return array{0:string,1:string} its own keys, or the shared Google sign-in app */
    public static function client(): array
    {
        return RaGoogleConnect::client(config('ra_gbp.client_id'), config('ra_gbp.client_secret'));
    }

    public static function redirectUri(): string
    {
        return (string) config('ra_gbp.redirect_uri') ?: route('ra.seo.google.oauth.callback');
    }

    public static function authUrl(string $state, ?string $redirect = null): string
    {
        return self::AUTH_URL.'?'.http_build_query([
            'client_id' => self::client()[0], 'redirect_uri' => $redirect ?? self::redirectUri(), 'response_type' => 'code',
            'scope' => config('ra_gbp.scope'), 'access_type' => 'offline', 'prompt' => 'consent', 'include_granted_scopes' => 'false', 'state' => $state,
        ]);
    }

    public static function connection(int $shop): ?object
    {
        return DB::table('ra_gbp_connections')->where('ra_shop_id', $shop)->first();
    }

    public static function connected(int $shop): bool
    {
        return self::enabled() && DB::table('ra_gbp_connections')->where('ra_shop_id', $shop)->where('status', 'active')->exists();
    }

    /** Exchanges the OAuth code and stores the shop's tokens. Google must return a refresh token (prompt=consent). */
    public static function connect(int $shop, int $user, string $code, ?string $redirect = null): void
    {
        $r = self::http()->asForm()->post(self::TOKEN_URL, [
            'code' => $code, 'client_id' => self::client()[0], 'client_secret' => self::client()[1],
            'redirect_uri' => $redirect ?? self::redirectUri(), 'grant_type' => 'authorization_code',
        ]);
        $t = $r->json();
        if (!$r->successful() || empty($t['refresh_token']) || empty($t['access_token'])) {
            throw new RuntimeException('Google did not complete the connection. Try again.');
        }
        if (!empty($t['scope']) && !in_array((string) config('ra_gbp.scope'), explode(' ', (string) $t['scope']), true)) {
            throw new RuntimeException('Google did not give access. Tick the Business Profile box on Google\'s screen and try again.');
        }
        DB::table('ra_gbp_connections')->updateOrInsert(['ra_shop_id' => $shop], [
            'refresh_token' => Crypt::encryptString($t['refresh_token']), 'access_token' => Crypt::encryptString($t['access_token']),
            'access_expires_at' => now()->addSeconds(max(60, (int) ($t['expires_in'] ?? 3600)) - 60), 'status' => 'active',
            'connected_by' => $user, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** Revokes at Google (best effort) and always forgets the tokens and branch links. */
    public static function disconnect(int $shop): void
    {
        $c = self::connection($shop);
        if (!$c) return;
        try {
            if (RaGoogleConnect::mayRevoke($shop, 'business')) self::http()->asForm()->post(self::REVOKE_URL, ['token' => Crypt::decryptString($c->refresh_token)]);
        } catch (\Throwable) {
            // Tokens are deleted below either way; the owner can also remove access in their Google account.
        }
        DB::table('ra_gbp_connections')->where('ra_shop_id', $shop)->delete();
        DB::table('ra_gbp_profiles')->where('ra_shop_id', $shop)->update(['google_location' => null, 'google_account' => null]);
    }

    /** A valid access token, refreshed when expired. Marks the connection revoked if Google refuses the refresh. */
    public static function accessToken(int $shop): string
    {
        $c = self::connection($shop);
        if (!$c || $c->status !== 'active') throw new RuntimeException('Not connected to Google.');
        if ($c->access_token && $c->access_expires_at && now()->lt($c->access_expires_at)) return Crypt::decryptString($c->access_token);
        $r = self::http()->asForm()->post(self::TOKEN_URL, [
            'client_id' => self::client()[0], 'client_secret' => self::client()[1],
            'refresh_token' => Crypt::decryptString($c->refresh_token), 'grant_type' => 'refresh_token',
        ]);
        if (in_array($r->status(), [400, 401], true) && ($r->json('error') === 'invalid_grant')) {
            DB::table('ra_gbp_connections')->where('id', $c->id)->update(['status' => 'revoked', 'access_token' => null, 'updated_at' => now()]);
            throw new RuntimeException('Google access was removed. Connect again.');
        }
        if (!$r->successful() || !$r->json('access_token')) throw new RuntimeException('Google sign-in could not be refreshed. Try again later.');
        DB::table('ra_gbp_connections')->where('id', $c->id)->update(['access_token' => Crypt::encryptString($r->json('access_token')),
            'access_expires_at' => now()->addSeconds(max(60, (int) $r->json('expires_in', 3600)) - 60), 'updated_at' => now()]);
        return (string) $r->json('access_token');
    }

    /** [['name' => 'locations/1', 'title' => ..., 'address' => ..., 'account' => 'accounts/1'], ...] across the user's accounts. */
    public static function locations(int $shop): array
    {
        $out = [];
        foreach (self::pages($shop, self::ACCOUNTS_URL, [], 'accounts', 5) as $a) {
            $account = (string) ($a['name'] ?? '');
            if (!preg_match(self::ACCOUNT_RE, $account)) continue;
            $locs = self::pages($shop, self::INFO_URL.$account.'/locations', ['readMask' => 'name,title,storefrontAddress', 'pageSize' => 100], 'locations', 5);
            foreach ($locs as $l) {
                if (!preg_match(self::LOCATION_RE, (string) ($l['name'] ?? ''))) continue;
                $addr = $l['storefrontAddress'] ?? [];
                $out[$l['name']] = ['name' => $l['name'], 'account' => $account, 'title' => (string) ($l['title'] ?? ''),
                    'address' => trim(implode(', ', array_filter([implode(' ', $addr['addressLines'] ?? []), $addr['locality'] ?? null, $addr['postalCode'] ?? null])))];
            }
        }
        return $out;
    }

    /** PATCH a location with an explicit update mask. Returns null on success, or a short error. */
    public static function patchLocation(int $shop, string $location, array $body, array $mask): ?string
    {
        if (!preg_match(self::LOCATION_RE, $location) || !$mask) return 'Invalid location.';
        $r = self::authed($shop)->patch(self::INFO_URL.$location.'?'.http_build_query(['updateMask' => implode(',', $mask)]), $body);
        return $r->successful() ? null : self::error($r);
    }

    /** Creates a local post. Returns [google post name or null, error or null]. */
    public static function createPost(int $shop, string $account, string $location, array $body): array
    {
        if (!preg_match(self::ACCOUNT_RE, $account) || !preg_match(self::LOCATION_RE, $location)) return [null, 'Invalid location.'];
        $r = self::authed($shop)->post(self::POSTS_URL.$account.'/'.$location.'/localPosts', $body);
        return $r->successful() ? [(string) $r->json('name'), null] : [null, self::error($r)];
    }

    public const RESULTS_URL = 'https://businessprofileperformance.googleapis.com/v1/';
    public const RESULTS = ['BUSINESS_IMPRESSIONS_MOBILE_SEARCH', 'BUSINESS_IMPRESSIONS_MOBILE_MAPS', 'BUSINESS_IMPRESSIONS_DESKTOP_SEARCH', 'BUSINESS_IMPRESSIONS_DESKTOP_MAPS', 'CALL_CLICKS', 'BUSINESS_DIRECTION_REQUESTS', 'WEBSITE_CLICKS'];

    /** Google's own daily counts for one place: metric => [Y-m-d => n]. */
    public static function results(int $shop, string $location, string $from, string $to): array
    {
        if (!preg_match(self::LOCATION_RE, $location)) throw new RuntimeException('Invalid location.');
        $q = implode('&', array_map(fn ($m) => 'dailyMetrics='.$m, self::RESULTS));
        foreach (['startDate' => $from, 'endDate' => $to] as $k => $d) { [$y, $m, $day] = array_map('intval', explode('-', $d)); $q .= "&dailyRange.$k.year=$y&dailyRange.$k.month=$m&dailyRange.$k.day=$day"; }
        $r = self::authed($shop)->get(self::RESULTS_URL.$location.':fetchMultiDailyMetricsTimeSeries?'.$q);
        if (!$r->successful()) throw new RuntimeException(self::error($r));
        $out = array_fill_keys(self::RESULTS, []);
        foreach ((array) $r->json('multiDailyMetricTimeSeries') as $a) foreach ((array) ($a['dailyMetricTimeSeries'] ?? []) as $s) foreach ((array) ($s['timeSeries']['datedValues'] ?? []) as $v)
            $out[$s['dailyMetric'] ?? ''][sprintf('%04d-%02d-%02d', $v['date']['year'] ?? 0, $v['date']['month'] ?? 0, $v['date']['day'] ?? 0)] = (int) ($v['value'] ?? 0);
        return $out;
    }

    /** What people typed, for one month: [word => times, or null when Google only says "a few"]. */
    public static function typed(int $shop, string $location, string $month): array
    {
        if (!preg_match(self::LOCATION_RE, $location)) throw new RuntimeException('Invalid location.');
        [$y, $m] = array_map('intval', explode('-', $month)); $q = [];
        foreach (['startMonth', 'endMonth'] as $k) $q += ["monthlyRange.$k.year" => $y, "monthlyRange.$k.month" => $m];
        $r = self::authed($shop)->get(self::RESULTS_URL.$location.'/searchkeywords/impressions/monthly', $q + ['pageSize' => 100]);
        if (!$r->successful()) throw new RuntimeException(self::error($r));
        $out = []; foreach ((array) $r->json('searchKeywordsCounts') as $k) $out[(string) ($k['searchKeyword'] ?? '')] = isset($k['insightsValue']['value']) ? (int) $k['insightsValue']['value'] : null;
        arsort($out);
        return $out;
    }

    /** The newest reviews. @return array{average:?float, total:int, reviews:list<array>} */
    public static function reviews(int $shop, string $account, string $location): array
    {
        if (!preg_match(self::ACCOUNT_RE, $account) || !preg_match(self::LOCATION_RE, $location)) throw new RuntimeException('Invalid location.');
        $r = self::authed($shop)->get(self::POSTS_URL.$account.'/'.$location.'/reviews', ['pageSize' => 50, 'orderBy' => 'updateTime desc']);
        if (!$r->successful()) throw new RuntimeException(self::error($r));
        $stars = ['ONE' => 1, 'TWO' => 2, 'THREE' => 3, 'FOUR' => 4, 'FIVE' => 5];
        return ['average' => $r->json('averageRating') !== null ? round((float) $r->json('averageRating'), 1) : null, 'total' => (int) $r->json('totalReviewCount'),
            'reviews' => array_map(fn ($v) => ['id' => (string) ($v['reviewId'] ?? ''), 'who' => mb_substr((string) ($v['reviewer']['displayName'] ?? 'A customer'), 0, 60), 'stars' => $stars[$v['starRating'] ?? ''] ?? 0,
                'text' => mb_substr((string) ($v['comment'] ?? ''), 0, 1000), 'day' => substr((string) ($v['createTime'] ?? ''), 0, 10), 'answered' => !empty($v['reviewReply'])], (array) $r->json('reviews'))];
    }

    /** Puts the shop's answer under a review, for everyone to see. Null when it worked. */
    public static function answerReview(int $shop, string $account, string $location, string $review, string $text): ?string
    {
        if (!preg_match(self::ACCOUNT_RE, $account) || !preg_match(self::LOCATION_RE, $location) || !preg_match('/^[A-Za-z0-9_-]{5,200}$/D', $review)) return 'Invalid review.';
        $r = self::authed($shop)->put(self::POSTS_URL.$account.'/'.$location.'/reviews/'.$review.'/reply', ['comment' => $text]);
        return $r->successful() ? null : self::error($r);
    }

    private static function pages(int $shop, string $url, array $query, string $key, int $max): array
    {
        $items = [];
        $token = null;
        for ($i = 0; $i < $max; $i++) {
            $r = self::authed($shop)->get($url, $query + ($token ? ['pageToken' => $token] : []));
            if (!$r->successful()) throw new RuntimeException(self::error($r));
            array_push($items, ...($r->json($key) ?? []));
            $token = $r->json('nextPageToken');
            if (!$token) break;
        }
        return $items;
    }

    private static function authed(int $shop): PendingRequest
    {
        return self::http()->withToken(self::accessToken($shop))->acceptJson();
    }

    private static function http(): PendingRequest
    {
        return Http::timeout((int) config('ra_gbp.timeout', 15));
    }

    /** Google's message, shortened. Never includes tokens (they are not echoed in error bodies). */
    private static function error(Response $r): string
    {
        $msg = (string) ($r->json('error.message') ?? $r->json('error_description') ?? '');
        return mb_substr('Google said '.$r->status().($msg !== '' ? ': '.$msg : ''), 0, 255);
    }
}
