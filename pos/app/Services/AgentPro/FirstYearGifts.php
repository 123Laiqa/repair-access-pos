<?php

namespace App\Services\AgentPro;

use App\Services\RaCommercialSettings as Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * First-year gifts for shops with a Repair Agent plan: weeks on the next plan up, and weeks with double usage.
 * The first year starts on the day the shop joined, or on launch day when it joined earlier. Nothing starts until
 * a launch date is saved in Super Admin, nothing is charged, and what is used in a gift week never eats into the plan.
 */
final class FirstYearGifts
{
    public const NAMES = ['upgrade' => 'A week on the next plan up', 'double' => 'A week of double usage'];

    /** @return list<array{kind: string, from: CarbonImmutable, to: CarbonImmutable}> in date order, both days included */
    public static function weeks(int $shop): array
    {
        $launch = Money::get('gifts_launch_on');
        $made = $launch ? DB::table('ra_shops')->where('id', $shop)->value('created_at') : null;
        if (!$launch || !$made) return [];
        $launch = CarbonImmutable::parse($launch)->startOfDay();
        $start = CarbonImmutable::parse($made)->startOfDay()->max($launch);
        $when = $start->lt($launch->addMonthsNoOverflow((int) Money::get('gifts_early_months'))) ? 'early' : 'late';
        $out = [];
        $add = function (string $kind, CarbonImmutable $from) use (&$out) { $out[] = ['kind' => $kind, 'from' => $from, 'to' => $from->addDays(6)]; };
        if ($every = (int) Money::get("gifts_{$when}_upgrade_every")) for ($m = $every; $m < 12; $m += $every) $add('upgrade', $start->addMonthsNoOverflow($m));
        // Spread over the year, two weeks into a month, so a double week never falls on an upgrade week.
        $n = min(12, (int) Money::get("gifts_{$when}_double_weeks"));
        for ($i = 0; $i < $n; $i++) $add('double', $start->addMonthsNoOverflow((int) floor(($i + 0.5) * 12 / $n))->addDays(14));
        usort($out, fn ($a, $b) => $a['from'] <=> $b['from']);
        return $out;
    }

    public static function today(int $shop): ?array
    {
        $now = CarbonImmutable::today();
        foreach (self::weeks($shop) as $w) if ($now->betweenIncluded($w['from'], $w['to'])) return $w;
        return null;
    }

    /** The plan as it is today: the next plan up, or twice the plan. The top plan has nothing above it, so its upgrade weeks are double weeks. */
    public static function apply(int $shop, array $tier, array $settings): array
    {
        if (!$w = self::today($shop)) return $tier;
        $keys = array_keys(AgentProSettings::TIERS);
        $next = $w['kind'] === 'upgrade' ? ($keys[array_search($tier['key'], $keys, true) + 1] ?? null) : null;
        foreach (['messages', 'voice', 'ptt'] as $k) $tier[$k] = $next ? max($tier[$k], (int) $settings["{$next}_$k"]) : $tier[$k] * 2;
        if ($next) $tier['strong'] = $tier['strong'] || (bool) $settings["{$next}_strong"];
        return $tier + ['gift' => ($next ? 'Free week on '.AgentProSettings::TIERS[$next] : 'Free week of double usage').', until '.$w['to']->format('j F').'.'];
    }

    /** Gift days this month that are over. Their use is left out of the month's total. @return list<string> */
    public static function daysPast(int $shop): array
    {
        $out = [];
        $month = CarbonImmutable::today()->startOfMonth();
        foreach (self::weeks($shop) as $w) for ($d = $w['from']; $d->lte($w['to']); $d = $d->addDay()) if ($d->gte($month) && $d->lt(CarbonImmutable::today())) $out[] = $d->toDateString();
        return $out;
    }

    /** What a shop is shown: this week's gift and the ones still to come. Only for shops with a plan. */
    public static function show(int $shop): array
    {
        if (!AgentProSettings::ready() || !AgentProSettings::tier($shop)) return [];
        return array_values(array_filter(self::weeks($shop), fn ($w) => $w['to']->gte(CarbonImmutable::today())));
    }
}
