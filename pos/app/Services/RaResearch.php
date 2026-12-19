<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Research tools for Super Admin and for shops. Official APIs only: no scraping of any site.
 * Each shop uses its own Meta/TikTok app keys and its own connected account (no fallback to the platform's); Super Admin
 * keys and connections have no shop. Meta searches run with the connected Facebook account; TikTok's ad library uses the TikTok app's
 * research access (client credentials). Results are shown, never stored; only the search terms are logged.
 */
class RaResearch
{
    public const PROVIDERS = ['meta' => 'Meta (Facebook and Instagram)', 'tiktok' => 'TikTok'];

    public static function available(): bool
    {
        return (bool) config('ra_research.enabled') && Schema::hasTable('ra_research_apps');
    }

    /** Super Admin's own scope is no shop; a shop's staff always work in their shop's scope, with its own keys. */
    public static function shopOf(User $u): ?int
    {
        return $u->ra_role === 'super_admin' ? null : (int) $u->ra_shop_id;
    }

    /** Shops' owners and managers may use research once the platform switch is on; owners manage keys and accounts. */
    public static function canUse(?User $u): bool
    {
        if (!$u || $u->ra_status !== 'active' || !self::available()) return false;
        if ($u->ra_role === 'super_admin') return true;
        return $u->ra_shop_id && in_array($u->ra_role, ['owner', 'manager'], true) && !$u->ra_support_grant_id;
    }

    public static function canManage(?User $u): bool
    {
        return self::canUse($u) && in_array($u->ra_role, ['super_admin', 'owner'], true);
    }

    private static function scoped($q, ?int $shop)
    {
        return $shop === null ? $q->whereNull('ra_shop_id') : $q->where('ra_shop_id', $shop);
    }

    public static function app(string $provider, ?int $shop = null): ?object
    {
        return self::scoped(DB::table('ra_research_apps')->where('provider', $provider), $shop)->first();
    }

    public function saveApp(User $u, string $provider, string $clientId, ?string $secret): void
    {
        abort_unless(isset(self::PROVIDERS[$provider]), 404);
        $clientId = trim($clientId);
        if (!preg_match('/^[A-Za-z0-9_-]{4,120}$/', $clientId)) throw ValidationException::withMessages(['client_id' => 'Enter the app ID or client key exactly as the platform shows it.']);
        $row = ['client_id' => $clientId, 'updated_by' => $u->id, 'updated_at' => now()];
        if ($secret !== null && trim($secret) !== '') $row['client_secret_encrypted'] = Crypt::encryptString(trim($secret));
        elseif (!self::app($provider, self::shopOf($u))) throw ValidationException::withMessages(['client_secret' => 'Enter the app secret.']);
        $shop = self::shopOf($u);
        $existing = self::app($provider, $shop);
        $existing ? DB::table('ra_research_apps')->where('id', $existing->id)->update($row)
            : DB::table('ra_research_apps')->insert($row + ['provider' => $provider, 'ra_shop_id' => $shop, 'created_at' => now()]);
    }

    public function connection(User $u, string $provider): ?object
    {
        $shop = self::shopOf($u);
        $q = DB::table('ra_research_connections')->where('provider', $provider);
        $c = ($shop === null ? $q->whereNull('ra_shop_id')->where('user_id', $u->id) : $q->where('ra_shop_id', $shop))->first();
        if ($c && $c->expires_at && now()->greaterThan($c->expires_at)) return null;
        return $c;
    }

    public function disconnect(User $u, string $provider): void
    {
        $shop = self::shopOf($u);
        $q = DB::table('ra_research_connections')->where('provider', $provider);
        ($shop === null ? $q->whereNull('ra_shop_id')->where('user_id', $u->id) : $q->where('ra_shop_id', $shop))->delete();
    }

    // ---------- Meta login (each admin's own account) ----------

    public function metaLoginUrl(User $u, string $redirect, string $state): string
    {
        $app = self::app('meta', self::shopOf($u));
        if (!$app) throw ValidationException::withMessages(['meta' => 'Enter the Meta app ID and secret first.']);
        return config('ra_research.facebook_dialog') . '?' . http_build_query(['client_id' => $app->client_id, 'redirect_uri' => $redirect,
            'state' => $state, 'scope' => config('ra_research.meta_scopes'), 'response_type' => 'code']);
    }

    public function metaFinish(User $u, string $code, string $redirect): object
    {
        $app = self::app('meta', self::shopOf($u));
        abort_unless($app, 404);
        $secret = Crypt::decryptString($app->client_secret_encrypted);
        $graph = config('ra_research.graph');
        $short = $this->ok(Http::timeout(20)->get("$graph/oauth/access_token", ['client_id' => $app->client_id, 'redirect_uri' => $redirect,
            'client_secret' => $secret, 'code' => $code]), 'Facebook did not accept the sign-in.')->json('access_token');
        $long = $this->ok(Http::timeout(20)->get("$graph/oauth/access_token", ['grant_type' => 'fb_exchange_token', 'client_id' => $app->client_id,
            'client_secret' => $secret, 'fb_exchange_token' => $short]), 'Facebook did not extend the sign-in.')->json();
        $token = (string) ($long['access_token'] ?? $short);
        $me = Http::timeout(20)->get("$graph/me", ['fields' => 'name', 'access_token' => $token])->json();
        $pages = Http::timeout(20)->get("$graph/me/accounts", ['fields' => 'name,instagram_business_account', 'access_token' => $token])->json('data') ?? [];
        $ig = collect($pages)->pluck('instagram_business_account.id')->filter()->first();
        $shop = self::shopOf($u);
        $old = DB::table('ra_research_connections')->where('provider', 'meta')->where(fn ($q) => $shop === null ? $q->whereNull('ra_shop_id')->where('user_id', $u->id) : $q->where('ra_shop_id', $shop))->first();
        DB::table('ra_research_connections')->where('provider', 'meta')->where('user_id', $u->id)->when($old, fn ($q) => $q->where('id', '!=', $old->id))->delete();
        DB::table('ra_research_connections')->updateOrInsert($old ? ['id' => $old->id] : ['user_id' => $u->id, 'provider' => 'meta'], [
            'user_id' => $u->id, 'ra_shop_id' => $shop,
            'account_name' => Str::limit((string) ($me['name'] ?? 'Facebook account'), 110, ''), 'ig_business_id' => $ig ? (string) $ig : null,
            'token_encrypted' => Crypt::encryptString($token), 'expires_at' => isset($long['expires_in']) ? now()->addSeconds((int) $long['expires_in']) : now()->addDays(60),
            'created_at' => now(), 'updated_at' => now()]);
        return $this->connection($u, 'meta');
    }

    // ---------- Searches ----------

    /** Meta Ad Library: ads currently or recently running that match the words, in the chosen country. */
    public function metaAds(User $u, string $terms, string $country): array
    {
        $token = $this->metaToken($u);
        $r = $this->ok(Http::timeout(30)->get(config('ra_research.graph') . '/ads_archive', [
            'search_terms' => $terms, 'ad_reached_countries' => json_encode([$country]), 'ad_active_status' => 'ACTIVE', 'ad_type' => 'ALL',
            'fields' => 'page_name,ad_creative_bodies,ad_creative_link_titles,ad_delivery_start_time,publisher_platforms,ad_snapshot_url',
            'limit' => config('ra_research.max_results'), 'access_token' => $token]), 'The Meta Ad Library did not answer.');
        $rows = collect($r->json('data') ?? [])->map(fn ($a) => ['who' => $a['page_name'] ?? '', 'text' => Str::limit(implode(' ', (array) ($a['ad_creative_bodies'] ?? [])), 300),
            'title' => implode(' / ', (array) ($a['ad_creative_link_titles'] ?? [])), 'since' => substr((string) ($a['ad_delivery_start_time'] ?? ''), 0, 10),
            'where' => implode(', ', (array) ($a['publisher_platforms'] ?? [])), 'link' => $a['ad_snapshot_url'] ?? null])->all();
        return $this->logged($u, 'meta_ads', $terms, $rows);
    }

    /** Instagram hashtag: top public posts for a hashtag (Instagram allows 30 different hashtags per account per 7 days). */
    public function instagramHashtag(User $u, string $tag): array
    {
        [$token, $ig] = $this->instagram($u);
        $tag = ltrim(strtolower(preg_replace('/[^A-Za-z0-9_#]/', '', $tag)), '#');
        if ($tag === '') throw ValidationException::withMessages(['q' => 'Enter a hashtag.']);
        $graph = config('ra_research.graph');
        $id = $this->ok(Http::timeout(20)->get("$graph/ig_hashtag_search", ['user_id' => $ig, 'q' => $tag, 'access_token' => $token]), 'Instagram did not find that hashtag.')->json('data.0.id');
        if (!$id) return $this->logged($u, 'ig_hashtag', $tag, []);
        $r = $this->ok(Http::timeout(30)->get("$graph/$id/top_media", ['user_id' => $ig, 'fields' => 'caption,like_count,comments_count,media_type,permalink,timestamp',
            'limit' => config('ra_research.max_results'), 'access_token' => $token]), 'Instagram did not return posts.');
        $rows = collect($r->json('data') ?? [])->map(fn ($m) => ['who' => '#' . $tag, 'text' => Str::limit((string) ($m['caption'] ?? ''), 300),
            'title' => ($m['media_type'] ?? '') . ' · ' . number_format((int) ($m['like_count'] ?? 0)) . ' likes · ' . number_format((int) ($m['comments_count'] ?? 0)) . ' comments',
            'since' => substr((string) ($m['timestamp'] ?? ''), 0, 10), 'where' => 'instagram', 'link' => $m['permalink'] ?? null])->all();
        return $this->logged($u, 'ig_hashtag', $tag, $rows);
    }

    /** Instagram business discovery: a public business or creator account's figures and recent posts. */
    public function instagramAccount(User $u, string $username): array
    {
        [$token, $ig] = $this->instagram($u);
        $username = ltrim(preg_replace('/[^A-Za-z0-9._@]/', '', $username), '@');
        if ($username === '') throw ValidationException::withMessages(['q' => 'Enter an Instagram username.']);
        $f = 'business_discovery.username(' . $username . '){username,name,followers_count,media_count,media.limit(' . (int) config('ra_research.max_results') . '){caption,like_count,comments_count,permalink,timestamp}}';
        $d = $this->ok(Http::timeout(30)->get(config('ra_research.graph') . "/$ig", ['fields' => $f, 'access_token' => $token]),
            'Instagram could not show that account. Only public business and creator accounts can be looked up.')->json('business_discovery') ?? [];
        $head = ($d['name'] ?? $username) . ' · ' . number_format((int) ($d['followers_count'] ?? 0)) . ' followers · ' . number_format((int) ($d['media_count'] ?? 0)) . ' posts';
        $rows = collect($d['media']['data'] ?? [])->map(fn ($m) => ['who' => $head, 'text' => Str::limit((string) ($m['caption'] ?? ''), 300),
            'title' => number_format((int) ($m['like_count'] ?? 0)) . ' likes · ' . number_format((int) ($m['comments_count'] ?? 0)) . ' comments',
            'since' => substr((string) ($m['timestamp'] ?? ''), 0, 10), 'where' => 'instagram', 'link' => $m['permalink'] ?? null])->all();
        return $this->logged($u, 'ig_account', $username, $rows);
    }

    /** TikTok Commercial Content API: ads shown in the chosen country over the last 30 days. */
    public function tiktokAds(User $u, string $terms, string $country): array
    {
        $app = self::app('tiktok', self::shopOf($u));
        if (!$app) throw ValidationException::withMessages(['tiktok' => 'Enter the TikTok app client key and secret first.']);
        $base = config('ra_research.tiktok_api');
        $token = $this->ok(Http::asForm()->timeout(20)->post("$base/v2/oauth/token/", ['client_key' => $app->client_id,
            'client_secret' => Crypt::decryptString($app->client_secret_encrypted), 'grant_type' => 'client_credentials']), 'TikTok did not accept the app keys.')->json('access_token');
        if (!$token) throw ValidationException::withMessages(['tiktok' => 'TikTok did not accept the app keys.']);
        $r = $this->ok(Http::withToken($token)->timeout(30)->post("$base/v2/research/adlib/ad/query/?fields=ad.id,ad.first_shown_date,ad.last_shown_date,ad.status,advertiser.business_name,ad.videos", [
            'filters' => ['ad_published_date_range' => ['min' => now()->subDays(30)->format('Ymd'), 'max' => now()->format('Ymd')], 'country_code' => $country],
            'search_term' => $terms, 'max_count' => min(50, (int) config('ra_research.max_results'))]),
            'TikTok did not answer. The ad library needs TikTok\'s approval for research access.');
        $rows = collect($r->json('data.ads') ?? [])->map(fn ($a) => ['who' => $a['advertiser']['business_name'] ?? '', 'text' => '',
            'title' => 'Ad ' . ($a['ad']['id'] ?? '') . ' · ' . ($a['ad']['status'] ?? ''), 'since' => (string) ($a['ad']['first_shown_date'] ?? ''),
            'where' => 'tiktok', 'link' => $a['ad']['videos'][0]['url'] ?? null])->all();
        return $this->logged($u, 'tiktok_ads', $terms, $rows);
    }

    // ---------- Helpers ----------

    private function metaToken(User $u): string
    {
        $c = $this->connection($u, 'meta');
        if (!$c) throw ValidationException::withMessages(['meta' => 'Connect your own Facebook account first.']);
        return Crypt::decryptString($c->token_encrypted);
    }

    private function instagram(User $u): array
    {
        $c = $this->connection($u, 'meta');
        if (!$c) throw ValidationException::withMessages(['meta' => 'Connect your own Facebook account first.']);
        if (!$c->ig_business_id) throw ValidationException::withMessages(['meta' => 'Your Facebook account has no Instagram business account linked to a Page.']);
        return [Crypt::decryptString($c->token_encrypted), $c->ig_business_id];
    }

    private function ok(Response $r, string $message): Response
    {
        if ($r->failed()) {
            $why = $r->json('error.message');
            throw ValidationException::withMessages(['research' => $message . ($why ? ' (' . Str::limit((string) $why, 160) . ')' : '')]);
        }
        return $r;
    }

    private function logged(User $u, string $tool, string $query, array $rows): array
    {
        DB::table('ra_research_log')->insert(['user_id' => $u->id, 'ra_shop_id' => self::shopOf($u), 'tool' => $tool, 'query' => Str::limit($query, 190, ''), 'results' => count($rows), 'created_at' => now()]);
        return $rows;
    }
}
