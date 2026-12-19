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
 * Super Admin research tools. Official APIs only: no scraping of any site.
 * Meta searches run with the signed-in admin's own Facebook connection; TikTok's ad library uses the TikTok app's
 * research access (client credentials). Results are shown, never stored; only the search terms are logged.
 */
class RaResearch
{
    public const PROVIDERS = ['meta' => 'Meta (Facebook and Instagram)', 'tiktok' => 'TikTok'];

    public static function available(): bool
    {
        return (bool) config('ra_research.enabled') && Schema::hasTable('ra_research_apps');
    }

    public static function app(string $provider): ?object
    {
        return DB::table('ra_research_apps')->where('provider', $provider)->first();
    }

    public function saveApp(User $u, string $provider, string $clientId, ?string $secret): void
    {
        abort_unless(isset(self::PROVIDERS[$provider]), 404);
        $clientId = trim($clientId);
        if (!preg_match('/^[A-Za-z0-9_-]{4,120}$/', $clientId)) throw ValidationException::withMessages(['client_id' => 'Enter the app ID or client key exactly as the platform shows it.']);
        $row = ['client_id' => $clientId, 'updated_by' => $u->id, 'updated_at' => now()];
        if ($secret !== null && trim($secret) !== '') $row['client_secret_encrypted'] = Crypt::encryptString(trim($secret));
        elseif (!self::app($provider)) throw ValidationException::withMessages(['client_secret' => 'Enter the app secret.']);
        DB::table('ra_research_apps')->updateOrInsert(['provider' => $provider], $row + ['created_at' => now()]);
    }

    public function connection(User $u, string $provider): ?object
    {
        $c = DB::table('ra_research_connections')->where('user_id', $u->id)->where('provider', $provider)->first();
        if ($c && $c->expires_at && now()->greaterThan($c->expires_at)) return null;
        return $c;
    }

    public function disconnect(User $u, string $provider): void
    {
        DB::table('ra_research_connections')->where('user_id', $u->id)->where('provider', $provider)->delete();
    }

    // ---------- Meta login (each admin's own account) ----------

    public function metaLoginUrl(string $redirect, string $state): string
    {
        $app = self::app('meta');
        if (!$app) throw ValidationException::withMessages(['meta' => 'Enter the Meta app ID and secret first.']);
        return config('ra_research.facebook_dialog') . '?' . http_build_query(['client_id' => $app->client_id, 'redirect_uri' => $redirect,
            'state' => $state, 'scope' => config('ra_research.meta_scopes'), 'response_type' => 'code']);
    }

    public function metaFinish(User $u, string $code, string $redirect): object
    {
        $app = self::app('meta');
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
        DB::table('ra_research_connections')->updateOrInsert(['user_id' => $u->id, 'provider' => 'meta'], [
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
        $app = self::app('tiktok');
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
        DB::table('ra_research_log')->insert(['user_id' => $u->id, 'tool' => $tool, 'query' => Str::limit($query, 190, ''), 'results' => count($rows), 'created_at' => now()]);
        return $rows;
    }
}
