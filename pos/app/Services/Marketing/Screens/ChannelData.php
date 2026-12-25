<?php

namespace App\Services\Marketing\Screens;

use App\Services\{RaGbpApi, RaMarketing};
use App\Services\Insights\RaGoogleInsights;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\{Cache, DB};

/** What each channel tells us about itself. Asked at most a few times a day; null means it hasn't told us, never zero. */
final class ChannelData
{
    /** A good answer is kept for three hours, a refusal for ten minutes, so a slow or closed channel can't hold the page up each time. */
    private static function keep(string $key, callable $ask): mixed
    {
        $k = 'ra-mk-data:'.sha1($key); $was = Cache::get($k);
        if (is_array($was)) return $was['v'];
        try { $v = $ask(); } catch (\Throwable $e) { if (!in_array($e::class, [\RuntimeException::class, \Illuminate\Http\Client\ConnectionException::class], true)) report($e); $v = null; }
        Cache::put($k, ['v' => $v], $v === null ? 600 : 10800);
        return $v;
    }

    /** @return ?array{hours:?array, devices:?array, types:?array, towns:?array} */
    public static function ads(int $shop, string $from, string $to): ?array
    {
        $c = Screens::connection($shop, 'google_ads');
        if (!$c || $c->last_error || !RaMarketing::adsOn() || $c->provider !== RaMarketing::adsClient()->name()) return null;
        return self::keep("ads:$shop:$c->id:$c->account_id:$from:$to", fn () => RaMarketing::adsClient()->detail($c, $from, $to));
    }

    /** Calls Google counted in the last week go on the staff's list to match with a job. Google never gives the caller's number. */
    public static function keepCalls(object $c): void
    {
        if (!Screens::on((int) $c->ra_shop_id)) return;
        try {
            foreach (RaMarketing::adsClient()->calls($c, CarbonImmutable::now('Europe/London')->subDays(7)->toDateString()) as $r)
                DB::table('ra_marketing_contacts')->insertOrIgnore(['ra_shop_id' => $c->ra_shop_id, 'channel' => 'google_ads', 'kind' => 'call', 'external_id' => mb_substr($r['id'], 0, 190), 'happened_at' => $r['at'], 'seconds' => $r['seconds'], 'created_at' => now(), 'updated_at' => now()]);
        } catch (\Throwable $e) {
            if ($e::class !== \RuntimeException::class) report($e); // no call list is not a failed sync
        }
    }

    /** The Google places of these branches: [profile rows]. */
    public static function places(int $shop, array $branches): \Illuminate\Support\Collection
    {
        if (!RaGbpApi::connected($shop)) return collect();
        return DB::table('ra_gbp_profiles')->where('ra_shop_id', $shop)->whereIn('ra_branch_id', $branches)->whereNotNull('google_location')->orderBy('ra_branch_id')->limit(20)->get();
    }

    /** Google's daily counts for these branches together: metric => [day => n]. One missing branch makes the total unknown. */
    public static function profile(int $shop, array $branches, string $from, string $to): ?array
    {
        $all = null;
        foreach (self::places($shop, $branches) as $p) {
            $one = self::keep("gbp:$shop:$p->google_location:$from:$to", fn () => RaGbpApi::results($shop, $p->google_location, $from, $to));
            if ($one === null) return null;
            foreach ($one as $m => $days) foreach ($days as $d => $n) $all[$m][$d] = ($all[$m][$d] ?? 0) + $n;
        }
        return $all;
    }

    public static function typed(int $shop, array $branches, string $month): ?array
    {
        $all = null;
        foreach (self::places($shop, $branches) as $p) foreach (self::keep("typed:$shop:$p->google_location:$month", fn () => RaGbpApi::typed($shop, $p->google_location, $month)) ?? [] as $w => $n) $all[$w] = $n === null && !isset($all[$w]) ? null : ($all[$w] ?? 0) + (int) $n;
        if ($all) arsort($all);
        return $all;
    }

    /** Reviews for the first of these branches that is on Google. */
    public static function reviews(int $shop, array $branches): ?array
    {
        $p = self::places($shop, $branches)->first(fn ($p) => (bool) $p->google_account); if (!$p) return null;
        $r = self::keep(self::reviewKey($shop, $p), fn () => RaGbpApi::reviews($shop, $p->google_account, $p->google_location));
        return $r ? $r + ['place' => $p] : null;
    }

    private static function reviewKey(int $shop, object $p): string { return "reviews:$shop:$p->google_location"; }

    public static function forgetReviews(int $shop, object $p): void { Cache::forget('ra-mk-data:'.sha1(self::reviewKey($shop, $p))); }

    public static function searches(int $shop, string $from, string $to): ?array
    {
        if (!RaGoogleInsights::enabled() || !($c = RaGoogleInsights::connection($shop)) || ($c->provider === 'fake' && !app()->environment('local', 'testing'))) return null;
        return self::keep("sc:$shop:$c->id:$c->sc_site:$from:$to", fn () => (new RaGoogleInsights())->searches($shop, $from, $to));
    }
}
