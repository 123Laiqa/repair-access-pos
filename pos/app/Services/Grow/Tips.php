<?php

namespace App\Services\Grow;

use App\Http\Controllers\{RaSeoReportController, RaSeoSettingsController};
use App\Services\{RaCommercialSettings as Money, RaGbp, RaKeepFree};
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** Our own tip for each day, and a monthly look at each branch's Google profile. */
final class Tips
{
    /** Six days of advice, then one day about something we offer. @return array{title: string, body: string, link: ?string} */
    public static function daily(?CarbonImmutable $day = null): array
    {
        $day ??= CarbonImmutable::now('Europe/London');
        $n = (int) CarbonImmutable::parse('2026-01-05')->diffInDays(CarbonImmutable::parse($day->toDateString())); // a Monday
        $ours = \App\Services\RaAppWeb::inside() ? [] : self::services(); // what we offer is on the web, not in the phone app
        if ($n % 7 === 6 && $ours) return $ours[intdiv($n, 7) % count($ours)];
        $tips = array_values(array_filter(require resource_path('grow/tips.php'), fn ($t) => !\App\Services\RaAppWeb::webOnly("$t[0] $t[1]")));
        [$title, $body] = $tips[($ours ? $n - intdiv($n, 7) : $n) % count($tips)];
        return ['title' => $title, 'body' => $body, 'link' => null];
    }

    /** What we offer, from Super Admin: Growth Centre services with a published price, and the discounts that are set. */
    public static function services(): array
    {
        $free = RaKeepFree::on(); $out = [];
        $link = \Illuminate\Support\Facades\Route::has('ra.growth') ? route('ra.growth', [], false) : null;
        foreach (DB::table('ra_growth_services')->where('enabled', 1)->where('key', '!=', 'seo')->orderBy('sort')->get(['key', 'name', 'description']) as $s) {
            $p = $free ? null : DB::table('ra_growth_offers')->where('service_key', $s->key)->whereNull('ra_shop_id')->where('published', 1)->whereNotNull('price_pence')
                ->whereDate('effective_from', '<=', now('Europe/London')->toDateString())->min('price_pence');
            $out[] = ['title' => 'We can do this for you: '.$s->name, 'body' => trim($s->description).($p ? ' From £'.number_format($p / 100, 2).' a month.' : ''), 'link' => $link];
        }
        if ($free) return $out;
        if ($d = (int) Money::get('marketing_annual_discount_bps')) $out[] = ['title' => 'Save on marketing plans', 'body' => 'Pay for a year and get '.($d / 100).'% off your marketing plan.', 'link' => $link];
        if ($d = (int) Money::get('dd_monthly_discount_pence')) $out[] = ['title' => 'Save by paying by Direct Debit', 'body' => 'Shops that pay by Direct Debit get £'.number_format($d / 100, 2).' off each month.', 'link' => null];
        return $out;
    }

    /** One card for each branch the person looks after: the profile's score, what was done, and what to do next. */
    public static function google(object $u): array
    {
        $shop = (int) $u->ra_shop_id; $now = CarbonImmutable::now('Europe/London'); $out = [];
        if (!RaGbp::installed()) return [];
        $hosts = RaSeoSettingsController::hosts($shop);
        foreach (\App\Http\Controllers\RaGbpController::branchesFor($u, $shop) as $b) {
            $ctx = RaGbp::context($shop, $b, $hosts); $p = RaGbp::profile($shop, (int) $b->id); $score = RaGbp::completeness($b, $p, $ctx);
            $did = RaSeoReportController::activity($shop, $b, $now->format('Y-m'));
            DB::table('ra_gbp_monthly')->updateOrInsert(['ra_branch_id' => $b->id, 'month' => $now->format('Y-m')], ['ra_shop_id' => $shop, 'score' => $score['score'], 'metrics' => json_encode($did), 'updated_at' => now()]);
            $was = DB::table('ra_gbp_monthly')->where('ra_branch_id', $b->id)->where('month', $now->subMonthNoOverflow()->format('Y-m'))->value('score');
            $out[] = ['branch' => $b->name, 'id' => (int) $b->id, 'score' => $score['score'], 'was' => $was === null ? null : (int) $was, 'posts' => $did['posts'], 'photos' => $did['media'],
                'next' => array_map(fn ($r) => $r['title'], array_slice(RaGbp::recommendations($b, $p, $ctx, $score), 0, 3))];
        }
        return $out;
    }
}
