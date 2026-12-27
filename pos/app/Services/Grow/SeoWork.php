<?php

namespace App\Services\Grow;

use App\Http\Controllers\{RaSeoReportController, RaSeoSettingsController};
use App\Services\{RaGbp, RaPrivacyLock, RaSeo, RaWebsiteChecks, RaWebsiteSettings};
use Illuminate\Support\Facades\{DB, Http};

/**
 * The SEO work our two plans promise, done each night for shops Super Admin gives a level to. It only uses free things: the shop's own
 * published pages, Google's free speed check and the free notice to Bing and others. Google posts are drafts until the owner approves them.
 */
final class SeoWork
{
    public const LEVELS = ['basic' => 'SEO Basic', 'plus' => 'SEO Plus'];

    public static function level(int $shop): ?string
    {
        return Grow::shop('seo', $shop) ? DB::table('ra_seo_work')->where('ra_shop_id', $shop)->value('level') : null;
    }

    public static function set(int $shop, ?string $level, int $user): void
    {
        if (!$level) DB::table('ra_seo_work')->where('ra_shop_id', $shop)->delete(); // the log stays, so everything can still be undone
        else DB::table('ra_seo_work')->updateOrInsert(['ra_shop_id' => $shop], ['level' => $level, 'set_by' => $user, 'created_at' => now(), 'updated_at' => now()]);
    }

    /** Every night. Returns how many shops were worked on. */
    public static function run(): int
    {
        $n = 0; $shut = RaPrivacyLock::lockedShops();
        foreach (DB::table('ra_seo_work')->orderBy('ra_shop_id')->pluck('ra_shop_id') as $shop) {
            if (in_array((int) $shop, $shut, true) || !self::level((int) $shop)) continue;
            try { self::shop((int) $shop); $n++; } catch (\Throwable $e) { report($e); }
        }
        return $n;
    }

    public static function shop(int $shop): void
    {
        $level = self::level($shop); $need = [];
        if (!$level) return;
        $site = app(RaWebsiteSettings::class)->publicSite($shop); $items = RaSeoSettingsController::catalogue($shop, $site); $pages = [];
        if (!RaSeo::enabled($shop)) $need[] = ['Switch on your search pages, so Google can read a page for each repair.', 'ra.seo.index'];
        elseif ($items === null) $need[] = ['Finish setting up your website, then the search pages can be made.', 'ra.seo.index'];
        else {
            $pages = RaSeo::pages($shop, $site, $items);
            self::titles($shop, $pages, $site);
            $names = array_column($pages, 'h1', 'path');
            foreach (RaSeo::issues(RaSeo::pages($shop, $site, $items), $site) as $i) $need[] = [(isset($names[$i['page']]) ? $names[$i['page']].': ' : '').$i['issue'], 'ra.seo.index'];
            if (RaWebsiteChecks::on($shop) && !RaWebsiteChecks::news($shop)) { RaWebsiteChecks::setNews($shop, true); self::log($shop, 'news', null, 'Switched on telling Bing and others when a page changes'); }
        }
        if ($host = RaWebsiteChecks::host($shop)) {
            foreach (['/' => 'Your website did not open when we checked it.'] + ($pages ? ['/sitemap.xml' => 'The list of pages for Google did not open.'] : []) as $path => $say) {
                try { $ok = Http::timeout(20)->withOptions(['allow_redirects' => false])->get("https://$host$path")->status() < 400; } catch (\Throwable) { $ok = false; }
                if (!$ok) $need[] = [$say, 'ra.seo.index'];
            }
            if (RaWebsiteChecks::on($shop) && RaWebsiteChecks::ready() && !DB::table('ra_website_speed')->where('ra_shop_id', $shop)->where('created_at', '>', now()->subDays(7))->exists() && RaWebsiteChecks::ask($shop) === null) self::log($shop, 'speed', null, 'Asked Google for this week\'s speed check');
        } else $need[] = ['Connect your website, so we can check it.', 'ra.seo.index'];
        if ($level === 'plus') $need = array_merge($need, self::plus($shop, $pages));
        DB::table('ra_seo_work')->where('ra_shop_id', $shop)->update(['ran_at' => now(), 'needs' => json_encode(array_slice($need, 0, 30)), 'updated_at' => now()]);
    }

    /** Titles and descriptions too long for Google get shorter ones, with no price in them so they can't go out of date. The shop's own words are never touched. */
    private static function titles(int $shop, array $pages, array $site): void
    {
        $skip = DB::table('ra_seo_work_log')->where('ra_shop_id', $shop)->where('kind', 'page')->where('undone', true)->pluck('ref')->flip();
        $taken = array_count_values(array_map(fn ($p) => mb_strtolower($p['title']), $pages));
        foreach ($pages as $p) {
            if ($p['overridden'] || $skip->has($p['key'])) continue;
            $set = [];
            if (mb_strlen($p['title']) > RaSeo::TITLE_MAX) {
                $in = RaSeo::in($p['area']); $h = (string) $p['h1'];
                $t = RaSeo::fit([$h.' | '.$site['name'], $h.($p['type'] === 'product' ? $in : ''), str_replace($in, '', $h), $h], RaSeo::TITLE_MAX);
                if (!isset($taken[mb_strtolower($t)])) { $set['title'] = $t; $taken[mb_strtolower($t)] = 1; }
            }
            if (mb_strlen($p['description']) > RaSeo::DESCRIPTION_MAX) {
                $where = $site['name'].RaSeo::in($p['area']);
                $set['description'] = RaSeo::fit($p['type'] === 'product' ? [$p['h1'].' from '.$where.'. See the price and stock, then collect and pay in store.', $p['h1'].' from '.$where.'.']
                    : ($p['type'] === 'branch' ? [$p['h1'].'. Repairs, devices and accessories. Opening hours, directions and contact details.', $p['h1'].'.']
                    : [$p['h1'].' at '.$site['name'].'. See prices and request a repair online, or visit us.', $p['h1'].'. See prices and book online.']), RaSeo::DESCRIPTION_MAX);
            }
            if (!$set) continue;
            if (DB::table('ra_seo_overrides')->insertOrIgnore($set + ['ra_shop_id' => $shop, 'page_key' => $p['key'], 'created_at' => now(), 'updated_at' => now()]))
                self::log($shop, 'page', $p['key'], mb_substr('Made the '.implode(' and ', array_keys($set)).' shorter for '.$p['h1'], 0, 255), $set);
        }
    }

    /** SEO Plus also looks after the Google profile and the listings, and drafts a post each week. */
    private static function plus(int $shop, array $pages): array
    {
        $need = []; if (!RaGbp::installed()) return [];
        $hosts = RaSeoSettingsController::hosts($shop); $main = null;
        foreach (DB::table('ra_branches')->where('ra_shop_id', $shop)->where('is_active', 1)->whereNull('deleted_at')->orderBy('id')->get() as $b) {
            $main ??= $b; $ctx = RaGbp::context($shop, $b, $hosts); $p = RaGbp::profile($shop, (int) $b->id);
            foreach (array_slice(RaGbp::recommendations($b, $p, $ctx, RaGbp::completeness($b, $p, $ctx)), 0, 3) as $r) $need[] = [$b->name.': '.$r['title'], 'ra.seo.google'];
            if ($bad = RaSeoReportController::activity($shop, $b, now('Europe/London')->format('Y-m'))['listings_mismatched']) $need[] = [$b->name.': '.$bad.($bad === 1 ? ' listing has' : ' listings have').' a different name, address or phone number.', 'ra.seo.listings'];
        }
        $repairs = array_values(array_filter($pages, fn ($p) => $p['type'] === 'repair'));
        $recent = DB::table('ra_seo_work_log')->where('ra_shop_id', $shop)->where('kind', 'post')->orderByDesc('id')->first();
        if ($main && $repairs && (!$recent || ($recent->created_at < now()->subDays(6)->toDateTimeString() && !DB::table('ra_gbp_posts')->where('id', $recent->ref)->where('status', 'pending')->exists()))) {
            $p = $repairs[DB::table('ra_seo_work_log')->where('ra_shop_id', $shop)->where('kind', 'post')->count() % count($repairs)];
            $names = array_slice(array_values(array_unique(array_map(fn ($s) => mb_strtolower((string) $s[0]), $p['item']['services']))), 0, 3);
            $text = 'Problem with your '.$p['item']['name'].'? We do '.implode(', ', $names).' at '.$main->name.RaSeo::in($p['area']).'. See the price on our website, or bring it in and we will take a look.';
            $id = DB::table('ra_gbp_posts')->insertGetId(['ra_shop_id' => $shop, 'ra_branch_id' => $main->id, 'type' => 'update', 'body' => $text, 'cta_type' => $hosts ? 'LEARN_MORE' : null, 'cta_url' => $hosts ? 'https://'.$hosts[0].'/'.$p['path'] : null, 'status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);
            self::log($shop, 'post', (string) $id, 'Wrote a Google post about '.$p['item']['name'].' for you to approve');
        }
        return $need;
    }

    private static function log(int $shop, string $kind, ?string $ref, string $what, array $data = []): void
    {
        DB::table('ra_seo_work_log')->insert(['ra_shop_id' => $shop, 'kind' => $kind, 'ref' => $ref, 'what' => mb_substr($what, 0, 255), 'data' => $data ? json_encode($data) : null, 'created_at' => now(), 'updated_at' => now()]);
    }

    /** Puts a page's words back. Words the shop has changed since then stay. That page is left alone from now on. */
    public static function undo(int $shop, int $id): void
    {
        $l = DB::table('ra_seo_work_log')->where('ra_shop_id', $shop)->where('id', $id)->where('kind', 'page')->first();
        abort_unless($l, 404);
        $set = (array) json_decode((string) $l->data, true); $now = DB::table('ra_seo_overrides')->where('ra_shop_id', $shop)->where('page_key', $l->ref)->first();
        if ($now && $now->title === ($set['title'] ?? null) && $now->description === ($set['description'] ?? null)) DB::table('ra_seo_overrides')->where('id', $now->id)->delete();
        DB::table('ra_seo_work_log')->where('ra_shop_id', $shop)->where('kind', 'page')->where('ref', $l->ref)->update(['undone' => true, 'updated_at' => now()]);
    }
}
