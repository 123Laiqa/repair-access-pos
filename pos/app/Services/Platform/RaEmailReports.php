<?php

namespace App\Services\Platform;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\{DB, Mail, Schema};

/**
 * Daily and weekly shop summaries by email. Owners and managers sign themselves up; the report goes only to the
 * email on their own staff account. `php artisan ra:email-reports` sends whatever is due (daily: yesterday;
 * weekly: last Monday to Sunday), once per person per period.
 */
final class RaEmailReports
{
    public const FREQUENCIES = ['daily' => 'Every morning (yesterday)', 'weekly' => 'Every Monday (last week)'];

    public static function available(): bool
    {
        return (bool) config('ra_platform_tools.email_reports_enabled') && Schema::hasTable('ra_email_report_subscriptions');
    }

    public static function subscribe(int $shop, int $user, string $freq, bool $on): void
    {
        abort_unless(isset(self::FREQUENCIES[$freq]), 422);
        DB::table('ra_email_report_subscriptions')->updateOrInsert(['ra_shop_id' => $shop, 'user_id' => $user, 'frequency' => $freq],
            ['active' => $on, 'updated_at' => now(), 'created_at' => now()]);
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable, 2: string} start, end (exclusive), period key, in London time */
    public static function period(string $freq, ?CarbonImmutable $now = null): array
    {
        $now = ($now ?? CarbonImmutable::now())->setTimezone('Europe/London');
        if ($freq === 'daily') {
            $end = $now->startOfDay(); $start = $end->subDay();
            return [$start, $end, 'd'.$start->format('Y-m-d')];
        }
        $end = $now->startOfWeek(); $start = $end->subWeek();
        return [$start, $end, 'w'.$start->format('Y-m-d')];
    }

    public static function build(int $shop, CarbonImmutable $start, CarbonImmutable $end): array
    {
        $from = $start->utc(); $to = $end->utc();
        $sales = DB::table('ra_sales')->where('ra_sales.ra_shop_id', $shop)->where('ra_sales.status', 'completed')->where('ra_sales.created_at', '>=', $from)->where('ra_sales.created_at', '<', $to);
        $refunds = Schema::hasTable('ra_sale_refunds') ? (int) DB::table('ra_sale_refunds')->where('ra_shop_id', $shop)->where('status', 'completed')
            ->where('created_at', '>=', $from)->where('created_at', '<', $to)->sum('amount_pence') : 0;
        $byBranch = (clone $sales)->join('ra_branches as b', 'b.id', '=', 'ra_sales.ra_branch_id')
            ->groupBy('b.name')->orderByDesc(DB::raw('SUM(ra_sales.total_pence)'))->get(['b.name', DB::raw('COUNT(*) as n'), DB::raw('SUM(ra_sales.total_pence) as total')]);
        $top = DB::table('ra_sale_lines as l')->join('ra_sales as s', 's.id', '=', 'l.ra_sale_id')->where('s.ra_shop_id', $shop)->where('s.status', 'completed')
            ->where('s.created_at', '>=', $from)->where('s.created_at', '<', $to)->groupBy('l.product_name')
            ->orderByDesc(DB::raw('SUM(l.quantity)'))->limit(5)->get(['l.product_name', DB::raw('SUM(l.quantity) as qty'), DB::raw('SUM(l.line_pence) as total')]);
        $repairs = DB::table('ra_repairs')->where('ra_shop_id', $shop);
        $collected = DB::table('ra_repair_events as e')->join('ra_repairs as r', 'r.id', '=', 'e.ra_repair_id')->where('r.ra_shop_id', $shop)
            ->where('e.new_status', 'collected')->where('e.created_at', '>=', $from)->where('e.created_at', '<', $to)->distinct()->count('e.ra_repair_id');
        return [
            'sales_count' => (clone $sales)->count(), 'takings_pence' => (int) (clone $sales)->sum('ra_sales.total_pence'), 'vat_pence' => (int) (clone $sales)->sum('ra_sales.vat_pence'),
            'refunds_pence' => $refunds, 'by_branch' => $byBranch, 'top' => $top,
            'repairs_booked' => (clone $repairs)->where('created_at', '>=', $from)->where('created_at', '<', $to)->count(),
            'repairs_collected' => $collected,
            'repairs_open' => (clone $repairs)->whereNotIn('status', ['collected', 'cancelled'])->count(),
            'repairs_overdue' => (clone $repairs)->whereNotIn('status', ['collected', 'cancelled'])->whereNotNull('due_date')->where('due_date', '<', $end->format('Y-m-d'))->count(),
        ];
    }

    public static function text(string $shopName, string $freq, CarbonImmutable $start, CarbonImmutable $end, array $r): string
    {
        $gbp = fn ($p) => '£'.number_format(((int) $p) / 100, 2);
        $label = $freq === 'daily' ? $start->format('l j F Y') : $start->format('j M').' to '.$end->subDay()->format('j M Y');
        $lines = ["{$shopName}: ".($freq === 'daily' ? 'daily' : 'weekly')." summary for {$label}", '',
            "Takings: {$gbp($r['takings_pence'])} from {$r['sales_count']} sale(s), including {$gbp($r['vat_pence'])} VAT.",
            "Refunds: {$gbp($r['refunds_pence'])}.",
            "Repairs: {$r['repairs_booked']} booked in, {$r['repairs_collected']} collected, {$r['repairs_open']} still open"
                .($r['repairs_overdue'] ? ", {$r['repairs_overdue']} past their due date." : '.')];
        if (count($r['by_branch']) > 1) {
            $lines[] = ''; $lines[] = 'By branch:';
            foreach ($r['by_branch'] as $b) $lines[] = "- {$b->name}: {$gbp($b->total)} from {$b->n} sale(s)";
        }
        if (count($r['top'])) {
            $lines[] = ''; $lines[] = 'Best sellers:';
            foreach ($r['top'] as $t) $lines[] = "- {$t->product_name}: {$t->qty} sold, {$gbp($t->total)}";
        }
        $lines[] = ''; $lines[] = 'You get this because you turned on email reports in Repair Access. Turn them off under Email reports in the POS.';
        return implode("\n", $lines);
    }

    /** Send every report that is due now. Returns how many were sent. */
    public static function sendDue(?CarbonImmutable $now = null): int
    {
        if (!self::available()) return 0;
        $now = $now ?? CarbonImmutable::now();
        if ($now->setTimezone('Europe/London')->hour < (int) config('ra_platform_tools.report_hour', 7)) return 0;
        $sent = 0;
        $subs = DB::table('ra_email_report_subscriptions as s')->join('users as u', 'u.id', '=', 's.user_id')->join('ra_shops as sh', 'sh.id', '=', 's.ra_shop_id')
            ->where('s.active', true)->where('sh.status', 'approved')->whereColumn('u.ra_shop_id', 's.ra_shop_id')
            ->whereIn('u.ra_role', ['owner', 'manager'])->where('u.ra_status', 'active')->whereNull('u.deleted_at')
            ->get(['s.*', 'u.email', 'sh.name as shop_name']);
        foreach ($subs as $s) {
            [$start, $end, $key] = self::period($s->frequency, $now);
            $runId = DB::table('ra_email_report_runs')->insertOrIgnore(['subscription_id' => $s->id, 'period_key' => $key, 'status' => 'sending', 'created_at' => now(), 'updated_at' => now()]);
            if (!$runId) continue; // already sent or being sent
            try {
                $body = self::text($s->shop_name, $s->frequency, $start, $end, self::build((int) $s->ra_shop_id, $start, $end));
                $subject = $s->shop_name.' '.($s->frequency === 'daily' ? 'daily' : 'weekly').' summary';
                Mail::raw($body, fn ($m) => $m->to($s->email)->subject($subject));
                DB::table('ra_email_report_runs')->where('subscription_id', $s->id)->where('period_key', $key)->update(['status' => 'sent', 'sent_at' => now(), 'updated_at' => now()]);
                $sent++;
            } catch (\Throwable $e) {
                DB::table('ra_email_report_runs')->where('subscription_id', $s->id)->where('period_key', $key)
                    ->update(['status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 250), 'updated_at' => now()]);
            }
        }
        return $sent;
    }
}
