<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * "Keep it free" (owner, 18 Dec 2026). While on, nothing Repair Access sells charges anything: subscription
 * collections skip, signup needs no card, statements can't be paid, and store products, themes and marketing work
 * at no cost. Paid features stay usable. The owner switches it off in Super Admin when deliveries to real customers
 * start; from then on the normal prices apply.
 */
final class RaKeepFree
{
    public const KEY = 'keep_free';
    public const LABEL = 'Free while testing';

    public static function on(): bool
    {
        if (Schema::hasTable('ra_platform_flags')) {
            $v = DB::table('ra_platform_flags')->where('key', self::KEY)->value('value');
            if ($v !== null) return $v === '1';
        }
        return (bool) config('ra_keep_free.default', false);
    }

    /** Super Admin only (checked by the caller). Audited. */
    public static function set(bool $on, int $actor): void
    {
        $was = self::on();
        DB::table('ra_platform_flags')->updateOrInsert(['key' => self::KEY], ['value' => $on ? '1' : '0', 'updated_by' => $actor, 'updated_at' => now(), 'created_at' => now()]);
        DB::table('ra_audit_logs')->insert(['actor_id' => $actor, 'ra_shop_id' => null, 'action' => $on ? 'platform.keep_free_on' : 'platform.keep_free_off',
            'details' => json_encode(['keep_free' => $on]), 'created_at' => now(), 'updated_at' => now()]);
        if ($on || $was) RaFreeLicences::recordFreeMode($on, $actor);
        RaSalesSite::sync();
    }

    /** Things given free while it was on (for the Super Admin page). */
    public static function given(): array
    {
        $q = fn ($a) => DB::table('ra_audit_logs')->where('action', $a)->count();
        return ['Shops signed up without a card' => $q('trial.keep_free'), 'Store products' => $q('platform.free_while_testing'),
            'Website licences' => Schema::hasTable('ra_website_licences') ? DB::table('ra_website_licences')->where('source', 'free')->orWhere('note', 'Keep it free was on.')->count() : 0,
            'Theme designs' => $q('themes.free_while_testing'), 'Marketing items' => DB::table('ra_audit_logs')->where('action', 'marketing.free_while_testing')->count()]
            + (config('ra_trial.add_card_step') && Schema::hasTable('ra_shop_plans') ? ['Free signups that have since added a card' =>
                DB::table('ra_shop_plans')->whereIn('ra_shop_id', DB::table('ra_audit_logs')->where('action', 'plan.add_card_started')->select('ra_shop_id'))->whereNotNull('payment_method_ref')->count(),
                'Free signups still without a card' => DB::table('ra_shop_plans')->where('payment_gateway', 'free')->whereNull('cancelled_at')->whereNull('payment_method_ref')->count()] : []);
    }

    public static function audit(?int $shop, ?int $actor, string $action, array $details = []): void
    {
        DB::table('ra_audit_logs')->insert(['actor_id' => $actor, 'ra_shop_id' => $shop, 'action' => $action, 'details' => json_encode($details),
            'created_at' => now(), 'updated_at' => now()]);
    }
}
