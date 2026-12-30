<?php

namespace App\Services\AgentPro;

use Illuminate\Support\Facades\{DB, Schema};

/**
 * Time with Eva a shop has topped up and paid for. It is the owner's, for calls and push to talk together, it is used only after the
 * usual minutes are gone, and it does not run out by date. What was talked is kept here, apart from the usual minutes.
 */
final class EvaTopups
{
    private static function ready(): bool
    {
        return Schema::hasTable('ra_eva_topup_seconds');
    }

    public static function left(int $shop): int
    {
        return self::ready() ? max(0, (int) DB::table('ra_eva_topup_seconds')->where('ra_shop_id', $shop)->sum('seconds')) : 0;
    }

    /** Employees keep to the minutes the owner gave them. */
    public static function forPerson(object $u): int
    {
        return $u->ra_role === 'owner' ? self::left((int) $u->ra_shop_id) : 0;
    }

    /** Once for each payment, however often it is asked. */
    public static function add(int $shop, int $payment, int $seconds): void
    {
        DB::table('ra_eva_topup_seconds')->insertOrIgnore(['ra_shop_id' => $shop, 'payment_id' => $payment, 'seconds' => $seconds, 'created_at' => now(), 'updated_at' => now()]);
    }

    /** Taken when a call starts. The caller holds the shop's row for the day, so two calls can't take the same time. */
    public static function hold(int $shop, string $call, int $seconds): void
    {
        DB::table('ra_eva_topup_seconds')->insert(['ra_shop_id' => $shop, 'call' => $call, 'seconds' => -$seconds, 'created_at' => now(), 'updated_at' => now()]);
    }

    public static function giveBack(string $call, int $seconds): void
    {
        if ($seconds > 0) DB::table('ra_eva_topup_seconds')->where('call', $call)->where('seconds', '<=', -$seconds)->increment('seconds', $seconds, ['updated_at' => now()]);
    }
}
