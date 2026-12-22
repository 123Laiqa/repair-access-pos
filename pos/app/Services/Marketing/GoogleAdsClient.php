<?php

namespace App\Services\Marketing;

interface GoogleAdsClient
{
    public function name(): string;

    public function authUrl(string $state, string $redirect): string;

    /** @return array{access:string, refresh:?string, expires_in:int, account_id:string, account_name:string, accounts?:list<string>} */
    public function exchange(string $code, string $redirect): array;

    /** 10-digit ids of every Ads account the connected Google sign-in can open. @return list<string> */
    public function accounts(object $connection): array;

    /**
     * Campaigns with their daily budget and totals. calls is null when Google does not give call figures.
     * @return list<array{name:string, status:string, budget_micros:?int, clicks:int, cost_micros:int, calls:?int}>
     */
    public function campaigns(object $connection, string $from, string $to): array;

    /** Daily totals for the connected account. @return list<array{day:string, impressions:int, clicks:int, cost_micros:int, conversions:float, currency:string}> */
    public function daily(object $connection, string $from, string $to): array;
}
