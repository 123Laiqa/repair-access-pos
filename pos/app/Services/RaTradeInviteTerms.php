<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Super Admin pricing for invited shops (staging addendum 14 Dec).
 *
 * Super Admin decides per trader whether it may invite shops and the core POS monthly price its invites carry
 * (free, discounted, standard or custom), and may override the price on a single open invite. The trader sends
 * the offer but cannot change it. The owner sees the exact amount before accepting; the accepted price is kept on
 * the shop's trader link and is never changed afterwards. This only records the offer: it creates no plan row,
 * charges nobody and does not touch any existing plan or paid add-on.
 */
final class RaTradeInviteTerms
{
    public const PRESETS = [0 => 'Free (£0)', 1000 => 'Discounted £10/month', 1500 => 'Discounted £15/month', 2000 => 'Standard £20/month'];
    public const MAX_PENCE = 50000;   // £500/month ceiling for a custom price, against typing mistakes

    public static function available(): bool
    {
        return Schema::hasTable('ra_trade_invite_terms');
    }

    /**
     * ['invites_allowed' => bool, 'default_monthly_pence' => int, 'sponsored_transfers_allowed' => bool];
     * traders without a row may invite for free; sponsored transfers of existing shops are off unless Super Admin turns them on.
     */
    public static function forTrader(int $trader): array
    {
        $row = self::available() ? DB::table('ra_trade_invite_terms')->where('trader_shop_id', $trader)->first() : null;
        return ['invites_allowed' => $row ? (bool) $row->invites_allowed : true, 'default_monthly_pence' => $row ? (int) $row->default_monthly_pence : 0,
            'sponsored_transfers_allowed' => $row && property_exists($row, 'sponsored_transfers_allowed') ? (bool) $row->sponsored_transfers_allowed : false,
            // Brief 14 Dec (03:39): may this trader's managed shops switch themselves to direct management? Off unless Super Admin allows it.
            'direct_switch_allowed' => $row && property_exists($row, 'direct_switch_allowed') ? (bool) $row->direct_switch_allowed : false];
    }

    public static function label(?int $pence): string
    {
        $pence = (int) $pence;
        return $pence === 0 ? 'Free' : '£'.number_format($pence / 100, 2).' per month';
    }

    /** The plain-words terms the owner sees before accepting. */
    public static function terms(?int $pence): string
    {
        if ((int) $pence === 0) return 'The core Repair Access POS is free for your shop: no monthly charge.';
        return 'The core Repair Access POS costs '.self::label($pence).' for your shop, billed by Repair Access (not by your supplier). '
            .'No payment is taken when you sign up; Repair Access will arrange billing with you before any charge. '
            .'Optional website, marketing and app services are separate and only added if you choose them.';
    }

    /** Reads a price from a form: tier = 0|1000|1500|2000|custom, custom_pounds when tier is custom. */
    public static function pence(array $in): int
    {
        $d = Validator::make($in, ['tier' => 'required|string', 'custom_pounds' => 'nullable|numeric|min:0'])->validate();
        if ($d['tier'] === 'custom') {
            $pounds = $d['custom_pounds'] ?? null;
            if ($pounds === null || $pounds === '') throw ValidationException::withMessages(['custom_pounds' => 'Enter the custom monthly price.']);
            $pence = (int) round((float) $pounds * 100);
        } elseif (ctype_digit($d['tier']) && array_key_exists((int) $d['tier'], self::PRESETS)) {
            $pence = (int) $d['tier'];
        } else {
            throw ValidationException::withMessages(['tier' => 'Choose a price.']);
        }
        if ($pence > self::MAX_PENCE) throw ValidationException::withMessages(['custom_pounds' => 'A custom price can be at most £'.(self::MAX_PENCE / 100).' per month.']);
        return $pence;
    }

    public function setTrader(int $admin, int $trader, bool $allowed, int $pence, bool $sponsored = false, bool $directSwitch = false): void
    {
        abort_unless(DB::table('ra_shops')->where('id', $trader)->whereIn('business_mode', ['trade', 'both'])->exists(), 404);
        DB::transaction(function () use ($admin, $trader, $allowed, $pence, $sponsored, $directSwitch) {
            $before = self::forTrader($trader);
            $row = ['trader_shop_id' => $trader, 'invites_allowed' => $allowed, 'default_monthly_pence' => $pence, 'updated_by' => $admin, 'created_at' => now(), 'updated_at' => now()];
            $cols = ['invites_allowed', 'default_monthly_pence', 'updated_by', 'updated_at'];
            foreach (['sponsored_transfers_allowed' => $sponsored, 'direct_switch_allowed' => $directSwitch] as $col => $v) {
                if (Schema::hasColumn('ra_trade_invite_terms', $col)) { $row[$col] = $v; $cols[] = $col; }
            }
            DB::table('ra_trade_invite_terms')->upsert([$row], ['trader_shop_id'], $cols);
            self::audit($admin, $trader, 'trade_invite.terms_changed', ['before' => $before,
                'after' => ['invites_allowed' => $allowed, 'default_monthly_pence' => $pence, 'sponsored_transfers_allowed' => $sponsored, 'direct_switch_allowed' => $directSwitch]]);
        });
    }

    /** Super Admin only: change the price on one open invite, or put it back to the trader's default (null). */
    public function overrideInvite(int $admin, int $inviteId, ?int $pence): object
    {
        return DB::transaction(function () use ($admin, $inviteId, $pence) {
            $invite = DB::table('ra_trade_invites')->where('id', $inviteId)->lockForUpdate()->first();
            abort_unless($invite, 404);
            if ($invite->status !== 'sent') {
                throw ValidationException::withMessages(['tier' => 'Only an open invite can be repriced. An accepted offer is never changed here.']);
            }
            $source = $pence === null ? 'default' : 'override';
            $pence ??= self::forTrader((int) $invite->trader_shop_id)['default_monthly_pence'];
            DB::table('ra_trade_invites')->where('id', $inviteId)->update(['offer_monthly_pence' => $pence, 'offer_source' => $source,
                'offer_set_by' => $admin, 'offer_set_at' => now(), 'updated_at' => now()]);
            self::audit($admin, (int) $invite->trader_shop_id, 'trade_invite.offer_overridden',
                ['invite_id' => $inviteId, 'from' => $invite->offer_monthly_pence, 'to' => $pence, 'source' => $source]);
            return DB::table('ra_trade_invites')->find($inviteId);
        });
    }

    private static function audit(int $actor, int $shop, string $action, array $details): void
    {
        DB::table('ra_audit_logs')->insert(['actor_id' => $actor, 'ra_shop_id' => $shop, 'action' => $action,
            'details' => json_encode($details), 'created_at' => now(), 'updated_at' => now()]);
    }
}
