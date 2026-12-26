<?php

namespace App\Services;

use App\Http\Controllers\RaSeoSettingsController;
use App\Services\AgentPro\EvaVoice;
use App\Support\RaFrontendSites;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;

/** Google's speed check for a shop's website, and telling Bing and other search engines which pages changed. */
final class RaWebsiteChecks
{
    public const PROBLEMS = ['limit' => 'Google\'s free checks are used up for today. Try again tomorrow.', 'unreachable' => 'Google could not open your website. Check that it opens on your phone, then try again.', 'no_answer' => 'Google did not answer. Try again in a few minutes.'];
    public const NEWS_PROBLEMS = ['key' => 'The search engines could not read the key on your website yet. We keep trying.', 'limit' => 'The search engines asked us to slow down. We try again later.', 'no_answer' => 'The search engines did not answer. We keep trying.'];
    /** Google's name for a finding => what it means for a shop. Any other finding keeps Google's own title. */
    private const PLAIN = [
        'image-delivery-insight' => 'Make your pictures smaller', 'uses-optimized-images' => 'Make your pictures smaller', 'modern-image-formats' => 'Make your pictures smaller', 'uses-responsive-images' => 'Make your pictures smaller', 'offscreen-images' => 'Load pictures only when people scroll to them',
        'render-blocking-insight' => 'Some files hold up the first view of the page', 'render-blocking-resources' => 'Some files hold up the first view of the page',
        'unused-javascript' => 'The page loads program code it does not use', 'unused-css-rules' => 'The page loads design code it does not use', 'document-latency-insight' => 'The website is slow to start answering', 'server-response-time' => 'The website is slow to start answering',
        'cache-insight' => 'Returning visitors download the same files again', 'uses-long-cache-ttl' => 'Returning visitors download the same files again', 'font-display-insight' => 'Words appear late because the lettering loads first', 'font-display' => 'Words appear late because the lettering loads first',
        'cls-culprits-insight' => 'Things jump about while the page loads', 'unsized-images' => 'Things jump about while the page loads', 'third-parties-insight' => 'Add-ons from other companies slow the page', 'third-party-summary' => 'Add-ons from other companies slow the page',
        'total-byte-weight' => 'The page is heavy to download', 'bootup-time' => 'The phone has a lot of work to do to show the page', 'mainthread-work-breakdown' => 'The phone has a lot of work to do to show the page', 'legacy-javascript-insight' => 'The page loads code for very old browsers', 'legacy-javascript' => 'The page loads code for very old browsers',
        'lcp-discovery-insight' => 'The main picture starts loading late', 'lcp-breakdown-insight' => 'The main picture starts loading late',
    ];

    public static function live(): bool
    {
        return !in_array(trim((string) config('ra_website_checks.shops')), ['', '0'], true) && Schema::hasTable('ra_website_news');
    }

    public static function on(int $shop): bool
    {
        return $shop > 0 && self::live() && EvaVoice::named((string) config('ra_website_checks.shops'), $shop);
    }

    /** The website customers use, or else a test address, which can be measured but is never told to search engines. */
    public static function host(int $shop, bool $real = false): ?string
    {
        $sites = trim((string) config('ra_storefront_themes.sites_domain'), '.');
        $test = fn ($s) => !empty($s->preview_only) || str_starts_with($s->host, config('ra_hosting_setup.testweb_prefix', 'testweb').'.') || ($sites !== '' && str_ends_with($s->host, '.'.$sites));
        $all = DB::table(RaFrontendSites::TABLE)->where('ra_shop_id', $shop)->where('status', 'active')->where('storefront_enabled', true)->orderBy('host')->get();
        return ($all->first(fn ($s) => !$test($s)) ?? ($real ? null : $all->first()))?->host;
    }

    /* ---- Speed ---- */

    public static function ready(): bool
    {
        return (string) RaPlatformAccounts::get('pagespeed', 'api_key') !== '';
    }

    public static function ask(int $shop): ?string
    {
        if (!self::ready()) return 'Speed checks are not open yet.';
        if (!$host = self::host($shop)) return 'Connect your website first.';
        return DB::transaction(function () use ($shop, $host) {
            DB::table('ra_shops')->where('id', $shop)->lockForUpdate()->first();
            $mine = fn () => DB::table('ra_website_speed')->where('ra_shop_id', $shop);
            if ($mine()->whereIn('status', ['asked', 'running'])->exists()) return null;
            if ($mine()->where('created_at', '>=', now()->subDay())->count() >= (int) config('ra_website_checks.day_most')) return 'That is enough checks for today. Try again tomorrow.';
            DB::table('ra_website_speed')->insert(['ra_shop_id' => $shop, 'host' => $host, 'created_at' => now(), 'updated_at' => now()]);
            return null;
        });
    }

    /** Runs in the background: Google takes up to a minute for each check. */
    public static function measure(): int
    {
        if (!self::live() || !self::ready()) return 0;
        DB::table('ra_website_speed')->where('status', 'running')->where('updated_at', '<', now()->subMinutes(10))->update(['status' => 'failed', 'problem' => 'no_answer', 'updated_at' => now()]);
        $n = 0;
        foreach (DB::table('ra_website_speed')->where('status', 'asked')->orderBy('id')->limit(1)->get() as $r) {
            if (!self::on((int) $r->ra_shop_id) || !DB::table('ra_website_speed')->where('id', $r->id)->where('status', 'asked')->update(['status' => 'running', 'updated_at' => now()])) continue;
            $phone = self::one($r->host, 'mobile'); $pc = is_array($phone) ? self::one($r->host, 'desktop') : $phone;
            $bad = is_string($phone) ? $phone : (is_string($pc) ? $pc : null);
            DB::table('ra_website_speed')->where('id', $r->id)->update(($bad ? ['status' => 'failed', 'problem' => $bad]
                : ['status' => 'done', 'phone' => $phone['score'], 'computer' => $pc['score'], 'details' => json_encode(['seconds' => $phone['seconds'], 'fix' => $phone['fix']])]) + ['updated_at' => now()]);
            $n++;
        }
        return $n;
    }

    /** @return array{score: int, seconds: ?float, fix: array<int, string>}|string the result, or what went wrong */
    private static function one(string $host, string $on): array|string
    {
        try {
            // The key goes in a header, so it is never part of an address that could be logged.
            $r = Http::withHeaders(['X-goog-api-key' => (string) RaPlatformAccounts::get('pagespeed', 'api_key')])->acceptJson()->timeout(60)
                ->get(config('ra_website_checks.speed_url'), ['url' => "https://$host/", 'strategy' => $on, 'category' => 'performance']);
        } catch (\Throwable) {
            return 'no_answer';
        }
        if ($r->status() === 429) return 'limit';
        $l = (array) $r->json('lighthouseResult'); $score = $l['categories']['performance']['score'] ?? null;
        if (!$r->successful() || !is_numeric($score)) return $r->status() === 400 || !empty($l['runtimeError']) ? 'unreachable' : 'no_answer';
        $audits = collect((array) ($l['audits'] ?? []))->filter(fn ($a) => is_numeric($a['score'] ?? null) && $a['score'] < 0.9)->map(fn ($a, $k) => ['say' => self::PLAIN[$k] ?? null,
            'gain' => (float) ($a['details']['overallSavingsMs'] ?? 0) + array_sum(array_filter((array) ($a['metricSavings'] ?? []), 'is_numeric'))])->filter(fn ($a) => $a['say']);
        $lcp = $l['audits']['largest-contentful-paint']['numericValue'] ?? null;
        return ['score' => (int) round($score * 100), 'seconds' => is_numeric($lcp) ? round($lcp / 1000, 1) : null, 'fix' => $audits->sortByDesc('gain')->pluck('say')->unique()->take(4)->values()->all()];
    }

    public static function last(int $shop): ?object
    {
        $r = DB::table('ra_website_speed')->where('ra_shop_id', $shop)->where('status', 'done')->orderByDesc('id')->first();
        if ($r) $r->details = (array) json_decode((string) $r->details, true);
        return $r;
    }

    /** @return array{0: string, 1: string} the word and its colour, by Google's own bands */
    public static function word(int $score): array
    {
        return $score >= 90 ? ['Fast', 'ok'] : ($score >= 50 ? ['Could be faster', 'mid'] : ['Slow', 'bad']);
    }

    /* ---- Telling search engines ---- */

    public static function news(int $shop): ?object
    {
        return DB::table('ra_website_news')->where('ra_shop_id', $shop)->first();
    }

    public static function setNews(int $shop, bool $on): void
    {
        DB::table('ra_website_news')->insertOrIgnore(['ra_shop_id' => $shop, 'site_key' => bin2hex(random_bytes(16)), 'created_at' => now(), 'updated_at' => now()]);
        DB::table('ra_website_news')->where('ra_shop_id', $shop)->update(['on' => $on, 'problem' => null, 'updated_at' => now()]);
    }

    /** The small file search engines read to see that the website agrees. It is meant to be public. */
    public static function key(int $shop, string $asked): ?string
    {
        $n = self::on($shop) ? self::news($shop) : null;
        return $n && $n->on && hash_equals($n->site_key, $asked) ? $n->site_key : null;
    }

    /** Path => a mark that changes when the page's words, price or stock line change. Null when the pages can't be built now. */
    private static function pages(int $shop, string $host): ?array
    {
        $site = app(RaWebsiteSettings::class)->publicSite($shop, $host);
        $items = RaSeoSettingsController::catalogue($shop, $site);
        if ($items === null) return null;
        // Prices kept for trade accounts are not on public pages, so they are not news either.
        if (RaAccessoriesTheme::enabled() && RaAccessoriesTheme::effectiveMode($shop, $host) === 'trade_only') {
            $kept = (array) config('ra_accessories_theme.gated_channels', ['buy', 'accessories', 'parts']);
            $items = array_values(array_filter($items, fn ($i) => !in_array($i['channel'] ?? null, $kept, true)));
        }
        $out = [];
        foreach (RaSeo::pages($shop, $site, $items) as $path => $p) $out[$path] = substr(hash('sha256', json_encode([$p['title'], $p['description'], $p['item']['price'] ?? null, $p['item']['services'] ?? null, $p['branch'] ?? null])), 0, 16);
        return $out;
    }

    /** Every fifteen minutes. Returns how many pages were told. */
    public static function tell(): int
    {
        if (!self::live()) return 0;
        $n = 0; $shut = RaPrivacyLock::lockedShops();
        foreach (DB::table('ra_website_news')->where('on', true)->orderBy('ra_shop_id')->get() as $r) {
            $shop = (int) $r->ra_shop_id;
            if (!self::on($shop) || in_array($shop, $shut, true) || !RaSeo::enabled($shop) || !($host = self::host($shop, true))) continue;
            if ($r->problem === 'limit' && $r->tried_at > now()->subHours(6)->toDateTimeString()) continue;
            if (($now = self::pages($shop, $host)) === null) continue;
            $was = $r->host === $host ? (array) json_decode((string) $r->pages, true) : [];
            $new = array_keys(array_diff_assoc($now, $was) + array_diff_key($was, $now)); // changed, added and gone
            if (!$new) continue;
            $new = array_slice($new, 0, 10000); // the most one message may hold; the rest go next time
            try { $code = Http::acceptJson()->timeout(20)->post(config('ra_website_checks.news_url'), ['host' => $host, 'key' => $r->site_key, 'keyLocation' => "https://$host/$r->site_key.txt", 'urlList' => array_map(fn ($p) => "https://$host/$p", $new)])->status(); }
            catch (\Throwable) { $code = 0; }
            $set = ['tried_at' => now(), 'updated_at' => now()];
            if (in_array($code, [200, 202], true)) {
                foreach ($new as $p) { if (isset($now[$p])) $was[$p] = $now[$p]; else unset($was[$p]); }
                $set += ['host' => $host, 'pages' => json_encode($was), 'told' => count($new), 'told_at' => now(), 'problem' => null]; $n += count($new);
            } else $set += ['problem' => $code === 429 ? 'limit' : (in_array($code, [403, 422], true) ? 'key' : 'no_answer')];
            DB::table('ra_website_news')->where('ra_shop_id', $shop)->update($set);
        }
        return $n;
    }
}
