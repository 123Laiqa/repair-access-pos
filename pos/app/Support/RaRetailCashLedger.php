<?php

namespace App\Support;

use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use LogicException;

/** Records cash already received/paid; it never initiates a transfer of funds. */
final class RaRetailCashLedger
{
    /**
     * Serialize a branch's cash session boundary without upgrading the branch
     * foreign-key shared locks already held by sale/refund transactions.
     * The upsert takes an exclusive mutex-row lock directly, including when
     * two first-time writers race; insertOrIgnore followed by an upgrade does not.
     */
    public static function lockBranch(int $shopId, int $branchId): object
    {
        self::requireTransaction();
        DB::table('ra_cash_branch_locks')->upsert([
            ['ra_branch_id' => $branchId, 'ra_shop_id' => $shopId],
        ], ['ra_branch_id'], ['ra_branch_id']);
        $guard = DB::table('ra_cash_branch_locks')->where('ra_branch_id', $branchId)
            ->where('ra_shop_id', $shopId)->lockForUpdate()->first();
        abort_unless($guard, 409, 'Cash branch scope differs from the recorded branch.');
        $branch = DB::table('ra_branches')->where('ra_shop_id', $shopId)->where('id', $branchId)
            ->where('is_active', true)->whereNull('deleted_at')->sharedLock()->first();
        abort_unless($branch, 409, 'Cash source branch is unavailable.');
        return $branch;
    }

    /** Call within the same transaction that creates the completed sale. */
    public static function recordSale(int $shopId, int $saleId, ?int $actorId = null): ?int
    {
        self::requireTransaction();
        $sale = DB::table('ra_sales')->where('ra_shop_id', $shopId)->where('id', $saleId)->first();
        abort_unless($sale, 404);
        // Tagged sales post each actual cash allocation through recordPayment.
        // Even a damaged legacy-looking header must not post the whole sale again.
        if ($sale->payment_method === 'split_recorded'
            || DB::table('ra_retail_payment_accounts')->where('ra_sale_id', $saleId)->exists()) {
            return null;
        }
        if ($sale->payment_method !== 'cash') {
            return null;
        }
        abort_unless($sale->status === 'completed' && (int) $sale->paid_pence >= 0, 409, 'Cash sale is not completed.');
        if ((int) $sale->paid_pence === 0) {
            return null;
        }

        return self::recordSource($shopId, (int) $sale->ra_branch_id, 'cash_sale', $saleId,
            (int) $sale->paid_pence, $actorId ?? $sale->user_id, 'Cash sale', 'RA-'.str_pad((string) $saleId, 6, '0', STR_PAD_LEFT));
    }

    /** Call inside the transaction that records a tagged sale's payment allocation. */
    public static function recordPayment(int $shopId, int $paymentId, ?int $actorId = null): ?int
    {
        self::requireTransaction();
        // Discover immutable references only; every financial proof below is a
        // current locking read. The sale remains the first serialization lock.
        $reference = DB::table('ra_payments')->where('id', $paymentId)->first(['ra_sale_id']);
        abort_unless($reference, 404);
        $sale = DB::table('ra_sales')->where('ra_shop_id', $shopId)
            ->where('id', $reference->ra_sale_id)->lockForUpdate()->first();
        abort_unless($sale, 404);
        abort_unless($sale->status === 'completed' && $sale->payment_method === 'split_recorded',
            409, 'The payment does not belong to a completed recorded-tender sale.');

        $account = DB::table('ra_retail_payment_accounts')->where('ra_sale_id', $sale->id)
            ->lockForUpdate()->first();
        abort_unless($account && (int) $account->ra_shop_id === $shopId
            && (int) $account->ra_branch_id === (int) $sale->ra_branch_id
            && (int) $account->version === 1
            && self::wholePence($account->original_total_pence) && self::wholePence($account->original_vat_pence)
            && (int) $account->original_total_pence === (int) $sale->total_pence
            && (int) $account->original_vat_pence === (int) $sale->vat_pence,
            409, 'Recorded payment account scope is invalid.');

        $lineReference = DB::table('ra_retail_payment_event_lines')->where('ra_payment_id', $paymentId)
            ->first(['ra_retail_payment_event_id']);
        abort_unless($lineReference, 409, 'The recorded payment allocation is missing.');
        $event = DB::table('ra_retail_payment_events')->where('id', $lineReference->ra_retail_payment_event_id)
            ->lockForUpdate()->first();
        abort_unless($event && (int) $event->ra_retail_payment_account_id === (int) $account->id
            && (int) $event->ra_shop_id === $shopId
            && (int) $event->ra_branch_id === (int) $sale->ra_branch_id
            && (int) $event->ra_sale_id === (int) $sale->id
            && $event->status === 'recorded' && in_array($event->event_kind, ['checkout', 'collection'], true),
            409, 'Recorded payment event scope or status is invalid.');
        abort_unless($actorId === null || $event->created_by === null || $actorId === (int) $event->created_by,
            409, 'Recorded payment actor differs from its event.');

        $line = DB::table('ra_retail_payment_event_lines')->where('ra_payment_id', $paymentId)
            ->where('ra_retail_payment_event_id', $event->id)->lockForUpdate()->first();
        $payment = DB::table('ra_payments')->where('id', $paymentId)
            ->where('ra_sale_id', $sale->id)->lockForUpdate()->first();
        abort_unless($line && $payment && in_array($payment->method, ['cash', 'card_recorded', 'bank_transfer_recorded'], true)
            && $line->method === $payment->method
            && self::wholePence($payment->amount_pence) && (int) $payment->amount_pence > 0
            && self::wholePence($line->amount_pence) && (int) $line->amount_pence === (int) $payment->amount_pence
            && self::wholePence($line->received_pence) && self::wholePence($line->change_pence)
            && (int) $line->received_pence - (int) $line->change_pence === (int) $line->amount_pence
            && ($payment->method === 'cash' || (int) $line->change_pence === 0),
            409, 'Recorded payment allocation differs from its payment evidence.');
        abort_unless(self::wholePence($sale->paid_pence) && self::wholePence($sale->total_pence)
            // The sale header freezes its initial receipt. Later collections
            // can exceed that initial amount without changing the original.
            && (int) $payment->amount_pence <= (int) $sale->total_pence
            && (int) $sale->paid_pence <= (int) $sale->total_pence,
            409, 'Recorded payment exceeds the sale payment evidence.');

        $receivedAt = self::receiptTime($event->received_at);
        abort_unless((string) $line->received_at === $receivedAt, 409, 'Recorded payment receipt times differ.');
        self::verifyPaymentSnapshot($event, $line, $payment);
        if ($payment->method !== 'cash') {
            return null;
        }

        return self::recordSource($shopId, (int) $sale->ra_branch_id, 'cash_payment', $paymentId,
            (int) $payment->amount_pence, $event->created_by === null ? null : (int) $event->created_by,
            'Recorded cash payment', 'RA-'.str_pad((string) $sale->id, 6, '0', STR_PAD_LEFT).' / payment #'.$paymentId,
            $receivedAt);
    }

    private static function verifyPaymentSnapshot(object $event, object $line, object $payment): void
    {
        $snapshot = is_array($event->snapshot) ? $event->snapshot : json_decode((string) $event->snapshot, true);
        abort_unless(is_array($snapshot), 409, 'Recorded payment snapshot is unavailable.');
        $canonical = function (array $value) use (&$canonical): array {
            if (!array_is_list($value)) {
                ksort($value);
            }
            foreach ($value as $key => $item) {
                if (is_array($item)) {
                    $value[$key] = $canonical($item);
                }
            }
            return $value;
        };
        $json = json_encode($canonical($snapshot), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        abort_unless(is_string($event->snapshot_sha256) && hash_equals($event->snapshot_sha256, hash('sha256', $json)),
            409, 'Recorded payment snapshot does not match its hash.');
        foreach (['version' => 1, 'kind' => 'payment', 'source' => 'issued_snapshot', 'currency' => 'GBP',
            'event_id' => (int) $event->id, 'account_id' => (int) $event->ra_retail_payment_account_id,
            'shop_id' => (int) $event->ra_shop_id, 'branch_id' => (int) $event->ra_branch_id,
            'sale_id' => (int) $event->ra_sale_id, 'status' => 'recorded',
            'event_kind' => $event->event_kind, 'received_at' => (string) $event->received_at] as $key => $expected) {
            abort_unless(($snapshot[$key] ?? null) === $expected, 409, 'Recorded payment snapshot scope is invalid.');
        }
        abort_unless(array_key_exists('created_by', $snapshot)
            && ($snapshot['created_by'] === null || is_int($snapshot['created_by']))
            && ($event->created_by === null || $snapshot['created_by'] === (int) $event->created_by),
            409, 'Recorded payment snapshot actor is invalid.');
        foreach (['received_pence', 'applied_pence', 'change_pence'] as $key) {
            abort_unless(self::wholePence($event->{$key}) && is_int($snapshot['totals'][$key] ?? null)
                && $snapshot['totals'][$key] === (int) $event->{$key},
                409, 'Recorded payment snapshot totals differ.');
        }
        abort_unless(is_array($snapshot['tenders'] ?? null) && array_is_list($snapshot['tenders'])
            && count($snapshot['tenders']) <= 10, 409, 'Recorded payment snapshot tenders are invalid.');
        $matches = array_values(array_filter($snapshot['tenders'], fn ($tender) => is_array($tender)
            && ($tender['payment_id'] ?? null) === (int) $payment->id));
        abort_unless(count($matches) === 1, 409, 'Recorded payment is missing or repeated in its snapshot.');
        foreach (['method' => $line->method, 'amount_pence' => (int) $line->amount_pence,
            'received_pence' => (int) $line->received_pence, 'change_pence' => (int) $line->change_pence,
            'reference' => $line->reference] as $key => $expected) {
            abort_unless(array_key_exists($key, $matches[0]) && $matches[0][$key] === $expected,
                409, 'Recorded payment differs from its immutable tender snapshot.');
        }
    }

    private static function wholePence(mixed $amount): bool
    {
        return (is_int($amount) && $amount >= 0)
            || (is_string($amount) && preg_match('/\A(?:0|[1-9][0-9]*)\z/D', $amount)
                && strlen($amount) <= strlen((string) PHP_INT_MAX)
                && (strlen($amount) < strlen((string) PHP_INT_MAX) || strcmp($amount, (string) PHP_INT_MAX) <= 0));
    }

    private static function receiptTime(mixed $value): string
    {
        abort_unless(is_string($value) && preg_match('/\A[0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}\z/D', $value),
            409, 'Recorded payment receipt time is missing or invalid.');
        $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $value, new \DateTimeZone(config('app.timezone', 'UTC')));
        abort_unless($parsed && $parsed->format('Y-m-d H:i:s') === $value && $parsed->getTimestamp() <= now()->getTimestamp(),
            409, 'Recorded payment receipt time is missing or invalid.');
        return $value;
    }

    /** Call after completing the refund, inside that same transaction. */
    public static function recordRefund(int $shopId, int $refundId, ?int $actorId = null): ?int
    {
        self::requireTransaction();
        $refund = DB::table('ra_sale_refunds')->where('ra_shop_id', $shopId)->where('id', $refundId)->first();
        abort_unless($refund, 404);
        if ($refund->method !== 'cash') {
            return null;
        }
        abort_unless($refund->status === 'completed' && $refund->completed_at && (int) $refund->amount_pence > 0,
            409, 'Cash refund is not completed.');

        return self::recordSource($shopId, (int) $refund->ra_branch_id, 'cash_refund', $refundId,
            -(int) $refund->amount_pence, $actorId ?? $refund->completed_by, 'Cash refund', 'Refund #'.$refundId);
    }

    /** Cash taken for a gift card issue or reload (source = gift card entry id). */
    public static function recordGiftCardCash(int $shopId, int $branchId, int $entryId, int $amount, ?int $actorId, string $reference): int
    {
        self::requireTransaction();
        abort_unless($amount > 0, 409, 'Gift card cash must be positive.');
        return self::recordSource($shopId, $branchId, 'gift_card_cash', $entryId, $amount, $actorId, 'Gift card sold or reloaded', $reference);
    }

    /** The cash part of a sale that a gift card paid only partly. */
    public static function recordSaleRemainderCash(int $shopId, int $saleId, int $amount, ?int $actorId = null): ?int
    {
        self::requireTransaction();
        $sale = DB::table('ra_sales')->where('ra_shop_id', $shopId)->where('id', $saleId)->first();
        abort_unless($sale && in_array($sale->payment_method, ['gift_card', 'loyalty_points'], true) && $sale->status === 'completed', 409, 'Gift card sale is not completed.');
        if ($amount <= 0) return null;
        abort_unless($amount <= (int) $sale->paid_pence, 409, 'Cash part exceeds the sale.');
        return self::recordSource($shopId, (int) $sale->ra_branch_id, 'cash_sale', $saleId, $amount, $actorId ?? $sale->user_id,
            'Cash sale (rest after gift card)', 'RA-'.str_pad((string) $saleId, 6, '0', STR_PAD_LEFT));
    }

    /** Cash in or out for an account payment. Call inside its transaction. Minus means out. */
    public static function accountCash(int $shopId, int $branchId, int $pence, int $actorId, string $reason, string $reference): void
    {
        self::requireTransaction();
        self::lockBranch($shopId, $branchId);
        $session = DB::table('ra_cash_sessions')->where('ra_shop_id', $shopId)->where('ra_branch_id', $branchId)->where('status', 'open')->orderBy('id')->lockForUpdate()->first();
        DB::table('ra_cash_entries')->insert(['ra_shop_id' => $shopId, 'ra_branch_id' => $branchId, 'cash_session_id' => $session?->id, 'type' => $pence > 0 ? 'cash_in' : 'cash_out', 'amount_pence' => $pence,
            'actor_id' => $actorId, 'reason' => mb_substr($reason, 0, 500), 'reference' => mb_substr($reference, 0, 160), 'created_at' => now(), 'updated_at' => now()]);
    }

    private static function recordSource(int $shopId, int $branchId, string $type, int $sourceId,
        int $amount, ?int $actorId, string $reason, string $reference, ?string $receivedAt = null): int
    {
        // Open/close and manual movements use the same cash mutex, then session.
        self::lockBranch($shopId, $branchId);
        $sessions = DB::table('ra_cash_sessions')->where('ra_shop_id', $shopId)->where('ra_branch_id', $branchId)
            ->where('status', 'open')->orderBy('id')->limit(2)->lockForUpdate()->get();
        abort_unless($sessions->count() <= 1, 409, 'More than one cash session is open for this branch.');

        $existing = DB::table('ra_cash_entries')->where('ra_shop_id', $shopId)->where('type', $type)
            ->where('source_id', $sourceId)->lockForUpdate()->first();
        if ($existing) {
            abort_unless((int) $existing->ra_branch_id === $branchId && (int) $existing->amount_pence === $amount,
                409, 'Recorded cash source differs from this request.');
            abort_unless($receivedAt === null || (string) $existing->created_at === $receivedAt,
                409, 'Recorded cash receipt time differs from this request.');
            // A replay must never move an old entry into a newly opened session.
            return (int) $existing->id;
        }

        return (int) DB::table('ra_cash_entries')->insertGetId([
            'ra_shop_id' => $shopId, 'ra_branch_id' => $branchId,
            'cash_session_id' => $sessions->first()?->id, 'type' => $type, 'source_id' => $sourceId,
            'amount_pence' => $amount, 'actor_id' => $actorId,
            'reason' => $reason, 'reference' => $reference, 'created_at' => $receivedAt ?? now(), 'updated_at' => now(),
        ]);
    }

    /**
     * Open: live figures. At close: pass the counted amount and persist this
     * complete array in closing_summary within the branch/session transaction.
     * Closed: return the saved snapshot, never a recalculated breakdown.
     */
    public static function summary(object $session, ?CarbonInterface $asOf = null, ?int $countedPence = null): array
    {
        if ($session->status === 'closed' && !empty($session->closing_summary)) {
            $saved = is_array($session->closing_summary) ? $session->closing_summary : json_decode($session->closing_summary, true);
            abort_unless(is_array($saved) && (int) ($saved['session_id'] ?? 0) === (int) $session->id
                && (int) ($saved['shop_id'] ?? 0) === (int) $session->ra_shop_id
                && (int) ($saved['branch_id'] ?? 0) === (int) $session->ra_branch_id
                && ($saved['status'] ?? null) === 'closed', 409, 'Saved cash report is unavailable.');
            foreach (['opening_pence', 'expected_pence', 'counted_pence', 'variance_pence', 'cash_sales_pence',
                'cash_refunds_pence', 'cash_in_pence', 'cash_out_pence', 'breakdown_available'] as $key) {
                abort_unless(array_key_exists($key, $saved), 409, 'Saved cash report is incomplete.');
            }
            return $saved;
        }

        $asOf ??= now();
        $closed = $session->status === 'closed';
        $version = (int) ($session->ledger_version ?? 1);
        abort_unless(!$closed || $version < 2, 409, 'The saved closing report is missing; it cannot be recalculated.');
        $base = [
            'snapshot_version' => 1, 'ledger_version' => $version, 'currency' => 'GBP',
            'session_id' => (int) $session->id, 'shop_id' => (int) $session->ra_shop_id,
            'branch_id' => (int) $session->ra_branch_id,
            'shop_name' => DB::table('ra_shops')->where('id', $session->ra_shop_id)->value('name'),
            'branch_name' => DB::table('ra_branches')->where('id', $session->ra_branch_id)
                ->where('ra_shop_id', $session->ra_shop_id)->value('name'),
            'status' => $closed || $countedPence !== null ? 'closed' : 'open',
            'opened_at' => (string) $session->opened_at,
            'closed_at' => $closed ? $session->closed_at : ($countedPence !== null ? $asOf->toDateTimeString() : null),
            'as_of' => $closed ? $session->closed_at : $asOf->toDateTimeString(),
            'opening_pence' => (int) $session->opening_pence,
            'closing_notes' => $session->closing_notes ?? null,
        ];

        if ($closed) {
            // The old close operation saved totals, not a detailed snapshot.
            return $base + [
                'basis' => 'saved_totals_only', 'breakdown_available' => false, 'entry_count' => null,
                'cash_sales_pence' => null, 'cash_refunds_pence' => null, 'cash_in_pence' => null, 'cash_out_pence' => null,
                'expected_pence' => $session->expected_pence === null ? null : (int) $session->expected_pence,
                'counted_pence' => $session->counted_pence === null ? null : (int) $session->counted_pence,
                'variance_pence' => $session->variance_pence === null ? null : (int) $session->variance_pence,
            ];
        }

        $groups = DB::table('ra_cash_entries')->where('ra_shop_id', $session->ra_shop_id)
            ->where('ra_branch_id', $session->ra_branch_id)->where('cash_session_id', $session->id)
            ->select('type')->selectRaw('SUM(amount_pence) AS total, COUNT(*) AS entries')->groupBy('type')->get()->keyBy('type');
        $total = fn (string $type): int => (int) ($groups->get($type)?->total ?? 0);
        $sales = $total('cash_sale') + $total('cash_payment') + $total('gift_card_cash');
        $refunds = -$total('cash_refund');
        if ($version < 2) {
            // Retain the original basis for sessions that were already open at upgrade.
            $sales = (int) DB::table('ra_sales')->where('ra_shop_id', $session->ra_shop_id)
                ->where('ra_branch_id', $session->ra_branch_id)->where('payment_method', 'cash')->where('status', 'completed')
                ->whereNotExists(function ($query) {
                    $query->selectRaw('1')->from('ra_retail_payment_accounts as cash_account')
                        ->whereColumn('cash_account.ra_sale_id', 'ra_sales.id');
                })
                ->whereBetween('created_at', [$session->opened_at, $asOf])->sum('paid_pence');
            // New allocations carry their actual receipt time in the ledger.
            // A later collection belongs to today, regardless of the sale date.
            $sales += (int) DB::table('ra_cash_entries')->where('ra_shop_id', $session->ra_shop_id)
                ->where('ra_branch_id', $session->ra_branch_id)->whereIn('type', ['cash_payment', 'gift_card_cash'])
                ->whereBetween('created_at', [$session->opened_at, $asOf])->sum('amount_pence');
            $refunds = (int) DB::table('ra_sale_refunds')->where('ra_shop_id', $session->ra_shop_id)
                ->where('ra_branch_id', $session->ra_branch_id)->where('method', 'cash')->where('status', 'completed')
                ->whereBetween('completed_at', [$session->opened_at, $asOf])->sum('amount_pence');
        }
        $cashIn = $total('cash_in');
        $cashOut = -$total('cash_out');
        $expected = (int) $session->opening_pence + $sales - $refunds + $cashIn - $cashOut;

        return $base + [
            'basis' => $version >= 2 ? 'session_entries' : 'legacy_timestamps_with_session_movements',
            'breakdown_available' => true, 'entry_count' => (int) $groups->sum('entries'),
            'cash_sales_pence' => $sales, 'cash_refunds_pence' => $refunds,
            'cash_in_pence' => $cashIn, 'cash_out_pence' => $cashOut,
            'expected_pence' => $expected, 'counted_pence' => $countedPence,
            'variance_pence' => $countedPence === null ? null : $countedPence - $expected,
        ];
    }

    private static function requireTransaction(): void
    {
        if (DB::transactionLevel() < 1) {
            throw new LogicException('Cash source entries must be written in the source transaction.');
        }
    }
}
