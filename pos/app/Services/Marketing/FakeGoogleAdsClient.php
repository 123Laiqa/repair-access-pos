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
