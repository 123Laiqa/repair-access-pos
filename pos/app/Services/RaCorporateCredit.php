<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Q09 corporate credit. No credit by default; when a shop enables it for a
 * client the terms are 7/14/30/60 days (30 default) with an optional GBP limit.
 *
 * What is owed comes from prepared corporate invoices (ra_corporate_invoice_preparations)
 * that have no recorded payment. An invoice falls due "terms" days after it was
 * handed to finance, or after it was prepared when there is no handover yet.
 * Nothing here issues invoices, posts ledger entries or takes payments.
 */
class RaCorporateCredit
{
    public const TERMS = [7, 14, 30, 60];

    public static function installed(): bool
    {
        return Schema::hasTable('ra_corporate_accounts')
            && Schema::hasColumn('ra_corporate_accounts', 'credit_enabled')
            && Schema::hasTable('ra_corporate_credit_settlements');
    }

    /** @return array{enabled:bool,terms:int,limit:?int,outstanding:int,overdue:int,overdue_count:int,over_limit:bool,blocked:bool,invoices:array} */
    public function status(int $shop, object $account): array
    {
        $enabled = (bool) ($account->credit_enabled ?? false);
        $terms = (int) ($account->credit_terms_days ?? 30);
        if (!in_array($terms, self::TERMS, true)) $terms = 30;
        $limit = isset($account->credit_limit_minor) ? (int) $account->credit_limit_minor : null;

        $invoices = [];
        $outstanding = 0; $overdue = 0; $overdueCount = 0;
        if (self::installed() && Schema::hasTable('ra_corporate_invoice_preparations')) {
            $handover = Schema::hasTable('ra_corporate_finance_handovers');
            $q = DB::table('ra_corporate_invoice_preparations as p')
                ->join('ra_corporate_batches as b', function ($j) {
                    $j->on('b.id', '=', 'p.batch_id')->on('b.shop_id', '=', 'p.shop_id');
                })
                ->leftJoin('ra_corporate_credit_settlements as s', 's.preparation_id', '=', 'p.id')
                ->where('p.shop_id', $shop)->where('b.account_id', $account->id)
                ->orderBy('p.prepared_at')->orderBy('p.id')
                ->select('p.id', 'p.batch_id', 'p.internal_reference', 'p.customer_reference', 'p.gross_minor',
                    'p.currency', 'p.prepared_at', 's.paid_on', 's.reference as paid_reference');
            if ($handover) {
                $q->leftJoin('ra_corporate_finance_handovers as h', 'h.preparation_id', '=', 'p.id')->addSelect('h.handed_at');
            }
            $today = now()->startOfDay();
            foreach ($q->get() as $row) {
                $from = Carbon::parse($row->handed_at ?? $row->prepared_at);
                $due = $from->copy()->startOfDay()->addDays($terms);
                $paid = $row->paid_on !== null;
                $late = !$paid && $due->lt($today);
                if (!$paid) {
                    $outstanding += (int) $row->gross_minor;
                    if ($late) { $overdue += (int) $row->gross_minor; $overdueCount++; }
                }
                $invoices[] = [
                    'id' => (int) $row->id, 'batch_id' => (int) $row->batch_id,
                    'reference' => $row->internal_reference, 'customer_reference' => $row->customer_reference,
                    'gross_minor' => (int) $row->gross_minor, 'currency' => $row->currency,
                    'due_on' => $due->toDateString(), 'paid_on' => $row->paid_on,
                    'paid_reference' => $row->paid_reference,
                    'state' => $paid ? 'paid' : ($late ? 'overdue' : 'open'),
                ];
            }
        }
        $overLimit = $enabled && $limit !== null && $outstanding > $limit;
        return [
            'enabled' => $enabled, 'terms' => $terms, 'limit' => $limit,
            'outstanding' => $outstanding, 'overdue' => $overdue, 'overdue_count' => $overdueCount,
            'over_limit' => $overLimit,
            'blocked' => $enabled && ($overdue > 0 || $overLimit),
            'invoices' => $invoices,
        ];
    }

    /** Short reason a new booking needs an override, or null when it does not. */
    public function blockReason(array $status): ?string
    {
        if (!$status['blocked']) return null;
        $parts = [];
        if ($status['overdue'] > 0) $parts[] = 'has '.$status['overdue_count'].' overdue invoice'.($status['overdue_count'] === 1 ? '' : 's').' ('.self::money($status['overdue']).')';
        if ($status['over_limit']) $parts[] = 'is over the credit limit ('.self::money($status['outstanding']).' owed against '.self::money((int) $status['limit']).')';
        return implode(' and ', $parts);
    }

    public static function money(int $minor): string
    {
        return '£'.number_format($minor / 100, 2);
    }
}
