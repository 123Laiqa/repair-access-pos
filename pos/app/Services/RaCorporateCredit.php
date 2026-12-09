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
 *
 * Q09-a/b: only unpaid prepared invoices count towards the block. Work that is
 * completed (closed out) but not yet prepared as an invoice is listed as
 * information only, with the billing draft amount when one exists, and never
 * blocks a booking. Unpriced intake is not counted at all.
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
        [$unbilled, $unbilledTotal, $unpriced] = $this->unbilled($shop, (int) $account->id);
        $overLimit = $enabled && $limit !== null && $outstanding > $limit;
        return [
            'enabled' => $enabled, 'terms' => $terms, 'limit' => $limit,
            'outstanding' => $outstanding, 'overdue' => $overdue, 'overdue_count' => $overdueCount,
            'over_limit' => $overLimit,
            'blocked' => $enabled && ($overdue > 0 || $overLimit),
            'invoices' => $invoices,
            'unbilled' => $unbilled, 'unbilled_minor' => $unbilledTotal, 'unbilled_unpriced' => $unpriced,
        ];
    }

    /** Closed-out batches with no prepared invoice: information only, never part of the block. */
    private function unbilled(int $shop, int $accountId): array
    {
        if (!Schema::hasTable('ra_corporate_closeouts') || !Schema::hasTable('ra_corporate_batches')) return [[], 0, 0];
        $q = DB::table('ra_corporate_closeouts as c')
            ->join('ra_corporate_batches as b', function ($j) {
                $j->on('b.id', '=', 'c.batch_id')->on('b.shop_id', '=', 'c.shop_id');
            })
            ->where('c.shop_id', $shop)->where('b.account_id', $accountId)
            ->orderBy('c.closed_at')->orderBy('c.id')
            ->select('b.id as batch_id', 'b.reference', 'c.closed_at');
        if (Schema::hasTable('ra_corporate_invoice_preparations')) {
            $q->whereNotExists(function ($w) {
                $w->from('ra_corporate_invoice_preparations as p')->whereColumn('p.batch_id', 'b.id')->whereColumn('p.shop_id', 'b.shop_id');
            });
        }
        $drafts = Schema::hasTable('ra_corporate_billing_drafts');
        if ($drafts) {
            $q->leftJoin('ra_corporate_billing_drafts as d', function ($j) {
                $j->on('d.batch_id', '=', 'b.id')->on('d.shop_id', '=', 'b.shop_id');
            })->addSelect('d.amount_ex_vat', 'd.vat_rate', 'd.status as draft_status');
        }
        $rows = []; $total = 0; $unpriced = 0;
        foreach ($q->get() as $row) {
            $gross = null;
            if ($drafts && $row->amount_ex_vat !== null) {
                $net = (int) round(((float) $row->amount_ex_vat) * 100);
                $gross = $net + (int) round($net * ((float) $row->vat_rate) / 100);
                $total += $gross;
            } else {
                $unpriced++;
            }
            $rows[] = [
                'batch_id' => (int) $row->batch_id, 'reference' => $row->reference,
                'closed_on' => Carbon::parse($row->closed_at)->toDateString(),
                'gross_minor' => $gross, 'draft_status' => $drafts ? $row->draft_status : null,
            ];
        }
        return [$rows, $total, $unpriced];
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
