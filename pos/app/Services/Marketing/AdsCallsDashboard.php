<?php

namespace App\Services\Marketing;

use App\Models\User;
use App\Services\Marketing\Screens\Screens;
use App\Services\RaMarketing;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class AdsCallsDashboard
{
    public static function enabled(): bool
    {
        return (bool) config('ra_marketing.google_ads.call_dashboard');
    }

    public static function connection(User $user): ?object
    {
        $shop = (int) $user->ra_shop_id;
        if (!self::enabled() || !RaMarketing::adsOn() || RaMarketing::adsClient()->name() !== 'google'
            || !AdsShopLink::on($shop) || !Screens::on($shop) || !AdsShopLink::canView($user)) {
            return null;
        }

        $link = AdsShopLink::active($shop);
        if (!$link || $link->provider !== 'google' || $link->ads_auth_context !== 'direct'
            || !preg_match('/^[0-9]{10}$/D', (string) $link->account_id)) {
            return null;
        }

        $ambiguous = DB::table('ra_marketing_connections')->where('platform', 'google_ads')
            ->where('status', 'active')->where('account_id', $link->account_id)->count() !== 1;
        return $ambiguous ? null : $link;
    }

    /** The existing POS daily reports use London dates. Call instants are stored in UTC. */
    public static function data(object $link): array
    {
        $end = CarbonImmutable::now('Europe/London')->startOfDay();
        $start = $end->subDays(7);
        $last = $end->subDay();
        $cid = $link->account_id;
        $rows = DB::table('ra_marketing_contacts')->where('ra_shop_id', $link->ra_shop_id)
            ->where('channel', 'google_ads')->where('kind', 'call')
            ->where('external_id', 'like', "customers/$cid/callViews/%")
            ->where('happened_at', '>=', $start->utc())->where('happened_at', '<', $end->utc())
            ->orderByDesc('happened_at')->orderByDesc('id')
            ->paginate(25, ['happened_at', 'seconds']);
        $rows->through(function ($call) {
            $at = CarbonImmutable::parse($call->happened_at, 'UTC')->setTimezone('Europe/London');
            return ['date' => $at->format('j M Y'), 'time' => $at->format('H:i T'),
                'action' => 'call', 'seconds' => $call->seconds];
        });
        $days = DB::table('ra_google_ads_daily')->where('ra_shop_id', $link->ra_shop_id)
            ->where('customer_id', $cid)->whereBetween('day', [$start->toDateString(), $last->toDateString()])
            ->get(['day', 'cost_micros', 'currency']);
        $currency = $days->pluck('currency')->unique();
        $spend = $days->pluck('day')->unique()->count() === 7 && $days->count() === 7
            && $currency->count() === 1 && preg_match('/^[A-Z]{3}$/D', (string) $currency->first())
            ? $currency->first().' '.number_format($days->sum('cost_micros') / 1000000, 2) : null;

        return ['dashboard' => true, 'rows' => $rows, 'calls' => $rows->total(),
            'period' => $start->format('j M').' – '.$last->format('j M Y').' (London)',
            'spend' => $spend, 'lastDay' => $days->max('day'),
            'delayed' => $link->last_error || !$days->contains('day', $last->toDateString())];
    }
}
