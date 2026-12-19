<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Repair Access's 1% trade commission (19 Dec call). Each accepted trade order accrues the trader's commission into
 * a running wallet; it is collected by Direct Debit once it reaches the threshold (£200 by default) or at month end.
 * Orders paid through the Repair Access wallet already had commission taken there and are not charged twice.
 * If commission stays unpaid past the pause period, or (while Super Admin keep "needs Direct Debit" ticked) the
 * trader has no active mandate, new trade orders to that trader pause until it is settled.
 */
final class RaTradeCommission
{
    public static function enabled(): bool
    {
        return RaDirectDebit::enabled() && (bool) config('ra_direct_debit.trade_commission') && Schema::hasTable('ra_trade_order_commissions');
    }

    public static function accrue(object $order): void
    {
        if (!self::enabled() || $order->status !== 'accepted') return;
        $bps = max(0, min(10000, (int) RaCommercialSettings::get('trade_commission_bps')));
        if ($bps === 0 || (int) $order->total_pence <= 0) return;
        DB::table('ra_trade_order_commissions')->insertOrIgnore(['trader_shop_id' => $order->trader_shop_id, 'trade_order_id' => $order->id,
            'base_pence' => (int) $order->total_pence, 'rate_bps' => $bps, 'amount_pence' => intdiv((int) $order->total_pence * $bps + 5000, 10000),
            'status' => 'accrued', 'created_at' => now(), 'updated_at' => now()]);
    }

    /** Commission already taken through a paid Repair Access wallet payment is waived here, never charged twice. */
    private static function waivePaidThroughWallet(): void
    {
        if (!Schema::hasTable('ra_trade_payments')) return;
        $ids = DB::table('ra_trade_order_commissions as c')->join('ra_trade_payments as p', 'p.trade_order_id', '=', 'c.trade_order_id')
            ->where('c.status', 'accrued')->where('p.status', 'paid')->pluck('c.id');
        if ($ids->isNotEmpty()) DB::table('ra_trade_order_commissions')->whereIn('id', $ids)->update(['status' => 'waived', 'updated_at' => now()]);
    }

    /** What the trader owes: wallet balance, the oldest unpaid month, and whether new orders are paused. */
    public static function position(int $trader): array
    {
        $open = DB::table('ra_trade_order_commissions')->where('trader_shop_id', $trader)->whereIn('status', ['accrued', 'collecting']);
        $owed = (int) (clone $open)->sum('amount_pence');
        $oldest = (clone $open)->min('created_at');
        return ['owed_pence' => $owed, 'threshold_pence' => (int) RaCommercialSettings::get('trade_commission_collect_at_pence'),
            'oldest' => $oldest, 'paused' => self::pauseReason($trader)];
    }

    /** Null when orders may be placed with this trader, otherwise why not (shown to the trader, not the buyer). */
    public static function pauseReason(int $trader): ?string
    {
        if (!self::enabled()) return null;
        if (RaCommercialSettings::get('commission_needs_direct_debit') && !RaDirectDebit::active($trader)) {
            return 'Set up Direct Debit to keep taking trade orders.';
        }
        $oldest = DB::table('ra_trade_order_commissions')->where('trader_shop_id', $trader)->whereIn('status', ['accrued', 'collecting'])->min('created_at');
        if (!$oldest) return null;
        $due = Carbon::parse($oldest)->endOfMonth();
        $days = max(1, (int) RaCommercialSettings::get('trade_commission_pause_days'));
        return now()->greaterThan($due->copy()->addDays($days)) ? 'Your Repair Access trade commission is overdue. New trade orders resume once it is paid.' : null;
    }

    public static function assertOpen(int $trader): void
    {
        if (self::pauseReason($trader)) {
            throw ValidationException::withMessages(['qty' => 'Your supplier is not taking trade orders at the moment. No order was sent.']);
        }
    }

    /** Starts collections for traders at the threshold or with commission from a finished month. Returns how many started. */
    public function collectDue(): int
    {
        if (!self::enabled()) return 0;
        self::waivePaidThroughWallet();
        $threshold = max(100, (int) RaCommercialSettings::get('trade_commission_collect_at_pence'));
        $monthStart = now()->startOfMonth();
        $n = 0;
        $rows = DB::table('ra_trade_order_commissions')->where('status', 'accrued')->groupBy('trader_shop_id')
            ->selectRaw('trader_shop_id, SUM(amount_pence) as owed, MIN(created_at) as oldest')->get();
        foreach ($rows as $r) {
            if ((int) $r->owed < $threshold && Carbon::parse($r->oldest)->greaterThanOrEqualTo($monthStart)) continue;
            if (!RaDirectDebit::active((int) $r->trader_shop_id)) continue;
            $n += DB::transaction(function () use ($r) {
                $ids = DB::table('ra_trade_order_commissions')->where('trader_shop_id', $r->trader_shop_id)->where('status', 'accrued')->lockForUpdate()->pluck('id');
                $amount = (int) DB::table('ra_trade_order_commissions')->whereIn('id', $ids)->sum('amount_pence');
                if ($amount < 1) return 0;
                $attempt = DB::table('ra_dd_collections')->where('ra_shop_id', $r->trader_shop_id)->where('kind', 'commission')->where('method', 'bacs_debit')->count() + 1;
                $cid = app(RaDirectDebit::class)->collect((int) $r->trader_shop_id, 'commission', $r->trader_shop_id.'-'.$attempt, $amount);
                if (!$cid) return 0;
                DB::table('ra_trade_order_commissions')->whereIn('id', $ids)->update(['status' => 'collecting', 'ra_dd_collection_id' => $cid, 'updated_at' => now()]);
                return 1;
            });
        }
        return $n;
    }

    /** A collection (and any card backup) failed for good: the commission goes back in the wallet. */
    public static function released(int $originCollectionId): void
    {
        DB::table('ra_trade_order_commissions')->where('ra_dd_collection_id', $originCollectionId)->where('status', 'collecting')
            ->update(['status' => 'accrued', 'ra_dd_collection_id' => null, 'updated_at' => now()]);
    }
}
