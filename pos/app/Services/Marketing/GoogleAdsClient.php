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

    /** @return array{currency:string, manager:bool} */
    public function account(object $connection): array;

    /**
     * The campaign whose name ends with our reference, or null.
     * @return array{campaign:string, budget:string, status:string, budget_micros:?int, ad_check:?string}|null
     */
    public function findCampaign(object $connection, string $ref): ?array;

    /**
     * The ad, ad group, searches and Google's verdicts for the campaign with our reference.
     * @return array{ad:?string, ad_group:?string, ad_checks:list<array>, keywords:list<array>, texts:list<array>} rows: text, status, reasons (and resource for keywords)
     */
    public function words(object $connection, string $ref): array;

    /** Keyword Planner ideas for the UK, most searched first. @return list<array{text:string, searches:int}> */
    public function ideas(object $connection, array $seeds): array;

    /** Runs changes as one all-or-nothing request. $check only validates. @return list<string> resource names, in order */
    public function mutate(object $connection, array $operations, bool $check): array;

    /** Daily totals for the connected account. @return list<array{day:string, impressions:int, clicks:int, cost_micros:int, conversions:float, currency:string}> */
    public function daily(object $connection, string $from, string $to): array;

    /** Clicks by hour ("MONDAY:9"), device, kind and town. A part Google won't give is null. */
    public function detail(object $connection, string $from, string $to): array;

    /** Calls counted by Google since a day. @return list<array{id:string, at:\Carbon\CarbonImmutable, seconds:int}> */
    public function calls(object $connection, string $from): array;
}
