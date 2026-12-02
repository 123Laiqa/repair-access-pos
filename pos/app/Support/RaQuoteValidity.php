<?php

namespace App\Support;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class RaQuoteValidity
{
    public const STATUS_SQL = "CASE WHEN quote.status = 'awaiting_decision' AND quote.valid_until < ? THEN 'expired' ELSE quote.status END";

    public static function today(): string
    {
        return now('Europe/London')->toDateString();
    }

    public static function versions(array $columns = ['quote.*']): Builder
    {
        return DB::table('ra_repair_quote_versions as quote')->select($columns)
            ->selectRaw(self::STATUS_SQL.' AS decision_status', [self::today()]);
    }
}
