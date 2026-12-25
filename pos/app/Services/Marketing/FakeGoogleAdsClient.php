<?php

namespace App\Services\Marketing;

use Carbon\CarbonImmutable;

/** Test double. Never contacts Google. Returns steady made-up numbers so screens can be checked on staging. */
final class FakeGoogleAdsClient implements GoogleAdsClient
{
    public function name(): string { return 'fake'; }

    public function authUrl(string $state, string $redirect): string
    {
        return $redirect.'?'.http_build_query(['code' => 'fake-code', 'state' => $state]);
    }

    public function exchange(string $code, string $redirect): array
    {
        return ['access' => 'fake-access', 'refresh' => 'fake-refresh', 'expires_in' => 3600, 'account_id' => '1234567890', 'account_name' => 'Test Ads account'];
    }

    public function accounts(object $connection): array { return ['1234567890']; }

    public function campaigns(object $connection, string $from, string $to): array
    {
        return [['name' => 'Test campaign', 'status' => 'ENABLED', 'budget_micros' => 5000000, 'clicks' => 40, 'cost_micros' => 31000000, 'calls' => 9]];
    }

    public static ?array $detail = null;

    public function detail(object $connection, string $from, string $to): array
    {
        return self::$detail ?? ['hours' => ['SATURDAY:12' => 11, 'MONDAY:10' => 6, 'FRIDAY:17' => 7], 'devices' => ['MOBILE' => 189, 'DESKTOP' => 33, 'TABLET' => 9], 'types' => ['URL_CLICKS' => 94, 'CALLS' => 96, 'GET_DIRECTIONS' => 41], 'towns' => ['Sampleton' => 92, 'Testford' => 38]];
    }

    public static array $calls = [];

    public function calls(object $connection, string $from): array { return self::$calls; }

    /** Changes a test asked for: [check only?, operations]. */
    public static array $changes = [];

    public function account(object $connection): array { return ['currency' => 'GBP', 'manager' => false]; }

    public function findCampaign(object $connection, string $ref): ?array { return null; }

    public static array $words = [];

    public function words(object $connection, string $ref): array
    {
        return self::$words + ['ad' => 'customers/1234567890/ads/1', 'ad_group' => 'customers/1234567890/adGroups/1', 'ad_checks' => [], 'keywords' => [], 'texts' => []];
    }

    public function ideas(object $connection, array $seeds): array { return [['text' => 'phone shop open now', 'searches' => 900]]; }

    public function mutate(object $connection, array $operations, bool $check): array
    {
        self::$changes[] = [$check, $operations];
        return $check ? [] : array_map(fn ($i) => 'customers/1234567890/test/'.$i, array_keys($operations));
    }

    public function daily(object $connection, string $from, string $to): array
    {
        $rows = [];
        for ($d = CarbonImmutable::parse($from); $d->lte(CarbonImmutable::parse($to)); $d = $d->addDay()) {
            $n = (int) $d->format('j');
            $rows[] = ['day' => $d->toDateString(), 'impressions' => 400 + $n * 13, 'clicks' => 20 + $n % 9, 'cost_micros' => (900 + $n * 37) * 10000,
                'conversions' => (float) ($n % 4), 'currency' => 'GBP'];
        }
        return $rows;
    }
}
