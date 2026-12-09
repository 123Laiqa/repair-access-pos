<?php

namespace App\Services\Accounting;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Retail-only daily summary per branch (Q-POSACC-3, Q-POSACC-5): sales by VAT rate, refund credit notes by VAT
 * rate, takings by payment method and refunds paid out, with the source ids behind each figure. Uses the stored
 * VAT on each sale line and credit note; tax treatment is never inferred. Trade and corporate invoices are
 * separate records and are not read. Voided sales are left out.
 */
class DailySummary
{
    /** @return array<int, array> summaries keyed by branch id for one business date */
    public function forDay(int $shopId, string $date): array
    {
        $tz = config('app.timezone');
        $from = CarbonImmutable::parse($date, $tz)->startOfDay();
        $to = $from->endOfDay();
        $voided = DB::table('ra_sale_voids')->whereNotIn('status', ['pending', 'rejected', 'declined', 'cancelled'])->pluck('ra_sale_id')->all();

        $sales = DB::table('ra_sales')->where('ra_shop_id', $shopId)->where('status', 'completed')->whereBetween('created_at', [$from, $to])
            ->when($voided, fn ($q) => $q->whereNotIn('id', $voided))->get(['id', 'ra_branch_id', 'payment_method', 'total_pence', 'change_pence']);
        $out = [];
        $blank = fn (int $branch) => ['branch_id' => $branch, 'date' => $from->toDateString(), 'sales' => [], 'credits' => [], 'payments' => [], 'refunds' => [],
            'sale_ids' => [], 'credit_note_ids' => [], 'refund_ids' => []];

        $lines = DB::table('ra_sale_lines')->whereIn('ra_sale_id', $sales->pluck('id'))->get(['ra_sale_id', 'line_pence', 'vat_bps', 'vat_pence'])->groupBy('ra_sale_id');
        $tenders = DB::table('ra_payments')->whereIn('ra_sale_id', $sales->pluck('id'))->get(['ra_sale_id', 'method', 'amount_pence'])->groupBy('ra_sale_id');
        foreach ($sales as $s) {
            $b = &$out[$s->ra_branch_id]; $b ??= $blank((int) $s->ra_branch_id);
            $b['sale_ids'][] = (int) $s->id;
            foreach ($lines[$s->id] ?? [] as $l) {
                $k = (int) $l->vat_bps; $b['sales'][$k] ??= ['net' => 0, 'vat' => 0];
                $b['sales'][$k]['net'] += (int) $l->line_pence - (int) $l->vat_pence;
                $b['sales'][$k]['vat'] += (int) $l->vat_pence;
            }
            $paid = $tenders[$s->id] ?? collect([(object) ['method' => $s->payment_method, 'amount_pence' => $s->total_pence]]);
            foreach ($paid as $p) $b['payments'][$p->method] = ($b['payments'][$p->method] ?? 0) + (int) $p->amount_pence;
            unset($b);
        }

        $notes = DB::table('ra_credit_notes')->where('ra_shop_id', $shopId)->whereBetween('issued_at', [$from, $to])->get(['id', 'ra_branch_id', 'ra_sale_return_id', 'total_pence', 'vat_pence']);
        $retLines = DB::table('ra_sale_return_lines as r')->join('ra_sale_lines as l', 'l.id', '=', 'r.ra_sale_line_id')
            ->whereIn('r.ra_sale_return_id', $notes->pluck('ra_sale_return_id'))->get(['r.ra_sale_return_id', 'r.amount_pence', 'r.vat_pence', 'l.vat_bps'])->groupBy('ra_sale_return_id');
        foreach ($notes as $n) {
            $b = &$out[$n->ra_branch_id]; $b ??= $blank((int) $n->ra_branch_id);
            $b['credit_note_ids'][] = (int) $n->id;
            $rows = $retLines[$n->ra_sale_return_id] ?? collect();
            if ($rows->isEmpty()) $rows = collect([(object) ['amount_pence' => $n->total_pence, 'vat_pence' => $n->vat_pence, 'vat_bps' => -1]]); // rate unknown: blocks sync until mapped
            foreach ($rows as $r) {
                $k = (int) $r->vat_bps; $b['credits'][$k] ??= ['net' => 0, 'vat' => 0];
                $b['credits'][$k]['net'] += (int) $r->amount_pence - (int) $r->vat_pence;
                $b['credits'][$k]['vat'] += (int) $r->vat_pence;
            }
            unset($b);
        }

        $refunds = DB::table('ra_sale_refunds')->where('ra_shop_id', $shopId)->where('status', 'completed')->whereBetween('completed_at', [$from, $to])->get(['id', 'ra_branch_id', 'method', 'amount_pence']);
        foreach ($refunds as $r) {
            $b = &$out[$r->ra_branch_id]; $b ??= $blank((int) $r->ra_branch_id);
            $b['refund_ids'][] = (int) $r->id;
            $b['refunds'][$r->method] = ($b['refunds'][$r->method] ?? 0) + (int) $r->amount_pence;
            unset($b);
        }

        foreach ($out as &$b) {
            ksort($b['sales']); ksort($b['credits']); ksort($b['payments']); ksort($b['refunds']);
            $gross = fn (array $rows) => array_sum(array_map(fn ($r) => $r['net'] + $r['vat'], $rows));
            $b['totals'] = ['sales_gross' => $gross($b['sales']), 'credits_gross' => $gross($b['credits']),
                'payments' => array_sum($b['payments']), 'refunds' => array_sum($b['refunds'])];
            // Takings should equal sales; refunds paid should equal credit notes. Differences are shown, not hidden.
            $b['totals']['unreconciled'] = ($b['totals']['sales_gross'] - $b['totals']['payments']) + ($b['totals']['credits_gross'] - $b['totals']['refunds']);
            $b['source_key'] = 'daily:' . $b['date'] . ':branch:' . $b['branch_id'];
        }
        ksort($out);

        return $out;
    }
}
