<?php

namespace App\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * POS-06 / POS-07: today's sales and bookings for the user's branches, using the shop's local calendar day.
 * Each sale appears once with its source. A web order paid at the till shows as Website (linked to its order).
 * Marketplace orders are de-duplicated by platform + external order ID. Bookings are never revenue.
 */
class RaTodayActivity
{
    public const SOURCES = ['all' => 'All', 'in_store' => 'In-store', 'website' => 'Website', 'app' => 'Mobile App', 'backmarket' => 'Back Market', 'ebay' => 'eBay', 'amazon' => 'Amazon', 'other' => 'Other'];
    public const TZ = 'Europe/London';

    public static function bounds(?Carbon $at = null): array
    {
        $local = ($at ?? now())->copy()->setTimezone(self::TZ);
        return [$local->copy()->startOfDay()->utc(), $local->copy()->endOfDay()->utc(), $local->toDateString()];
    }

    public function build(int $shopId, array $branchIds, string $source = 'all', ?Carbon $at = null): array
    {
        [$from, $to, $date] = self::bounds($at);
        $branchNames = DB::table('ra_branches')->whereIn('id', $branchIds)->pluck('name', 'id');
        $rows = collect();

        // Sales recorded in the POS (counter or web orders paid at the till).
        $sales = DB::table('ra_sales')->where('ra_shop_id', $shopId)->whereIn('ra_branch_id', $branchIds)->whereBetween('created_at', [$from, $to])->get();
        $webLinks = DB::table('ra_storefront_invoice_notices as n')->join('ra_storefront_requests as r', 'r.id', '=', 'n.request_id')
            ->whereIn('n.sale_id', $sales->pluck('id'))->pluck('r.reference', 'n.sale_id');
        $linkedRequests = DB::table('ra_storefront_invoice_notices')->whereIn('sale_id', $sales->pluck('id'))->pluck('request_id')->all();
        foreach ($sales as $s) {
            $web = $webLinks[$s->id] ?? null;
            $rows->push(['source' => $web ? 'website' : 'in_store', 'reference' => $web ? $web . ' · Sale #' . $s->id : 'Sale #' . $s->id,
                'branch' => $branchNames[$s->ra_branch_id] ?? '—', 'time' => Carbon::parse($s->created_at, 'UTC')->setTimezone(self::TZ)->format('H:i'),
                'status' => ucfirst(str_replace('_', ' ', $s->status)), 'amount_pence' => (int) $s->total_pence, 'revenue' => $s->status === 'completed',
                'url' => route('ra.sales.show', $s->id)]);
        }
        // Website orders placed today that have not been paid at the till yet (not revenue until a sale exists).
        foreach (DB::table('ra_storefront_requests')->where('ra_shop_id', $shopId)->where('kind', 'buy')
            ->where(fn ($q) => $q->whereIn('ra_branch_id', $branchIds)->orWhereNull('ra_branch_id'))
            ->whereBetween('created_at', [$from, $to])->whereNotIn('id', $linkedRequests)->whereNotIn('status', ['rejected', 'cancelled'])->get() as $r) {
            $rows->push(['source' => 'website', 'reference' => $r->reference, 'branch' => $branchNames[$r->ra_branch_id] ?? 'UK delivery',
                'time' => Carbon::parse($r->created_at, 'UTC')->setTimezone(self::TZ)->format('H:i'), 'status' => 'Order ' . $r->status . ' (not yet a sale)',
                'amount_pence' => (int) $r->total_pence, 'revenue' => false, 'url' => route('ra.storefront.inbox')]);
        }
        // Refunds completed today: a minus row under the original sale's source, so totals are net, as in the till reports.
        $refunds = DB::table('ra_sale_refunds')->where('ra_shop_id', $shopId)->whereIn('ra_branch_id', $branchIds)->where('status', 'completed')
            ->whereBetween('completed_at', [$from, $to])->get();
        $refundWeb = DB::table('ra_storefront_invoice_notices')->whereIn('sale_id', $refunds->pluck('ra_sale_id'))->pluck('sale_id')->flip();
        foreach ($refunds as $f) {
            $rows->push(['source' => $refundWeb->has($f->ra_sale_id) ? 'website' : 'in_store', 'reference' => 'Refund ' . ($f->reference ?: '#' . $f->id) . ' · Sale #' . $f->ra_sale_id,
                'branch' => $branchNames[$f->ra_branch_id] ?? '—', 'time' => Carbon::parse($f->completed_at, 'UTC')->setTimezone(self::TZ)->format('H:i'),
                'status' => 'Refund', 'amount_pence' => -(int) $f->amount_pence, 'revenue' => true, 'refund' => true, 'url' => route('ra.sales.show', $f->ra_sale_id)]);
        }
        // Marketplace orders, once each.
        foreach (DB::table('ra_marketplace_orders')->where('ra_shop_id', $shopId)->whereBetween('ordered_at', [$from, $to])->orderBy('id')->get()
            ->unique(fn ($o) => $o->platform . '|' . $o->external_order_id) as $o) {
            $src = in_array($o->platform, ['backmarket', 'ebay', 'amazon'], true) ? $o->platform : 'other';
            $rows->push(['source' => $src, 'reference' => strtoupper($o->platform) . ' ' . $o->external_order_id, 'branch' => '—',
                'time' => Carbon::parse($o->ordered_at, 'UTC')->setTimezone(self::TZ)->format('H:i'), 'status' => ucfirst((string) $o->status),
                'amount_pence' => (int) $o->total_pence, 'revenue' => !in_array($o->status, ['cancelled', 'refunded'], true), 'url' => null]);
        }
        $rows = $rows->sortByDesc('time')->values();
        $counts = collect(self::SOURCES)->map(fn ($l, $k) => $k === 'all' ? $rows->count() : $rows->where('source', $k)->count());
        $shown = $source === 'all' ? $rows : $rows->where('source', $source)->values();

        // Bookings by scheduled date (website appointments) and repairs booked at the counter today.
        $bookings = collect();
        foreach (DB::table('ra_public_repair_requests')->where('ra_shop_id', $shopId)->whereIn('ra_branch_id', $branchIds)
            ->where(fn ($q) => $q->whereBetween('appointment_at', [$from, $to])->orWhere(fn ($w) => $w->whereNull('appointment_at')->whereBetween('created_at', [$from, $to])))
            ->whereNotIn('status', ['cancelled', 'rejected'])->get() as $b) {
            $bookings->push(['source' => 'Website', 'reference' => $b->reference ?? ('Request #' . $b->id), 'customer' => $b->customer_name,
                'device' => trim($b->device_brand . ' ' . $b->device_model), 'branch' => $branchNames[$b->ra_branch_id] ?? '—',
                'time' => $b->appointment_at ? Carbon::parse($b->appointment_at, 'UTC')->setTimezone(self::TZ)->format('H:i') : 'No time', 'status' => ucfirst($b->status)]);
        }
        foreach (DB::table('ra_repairs')->where('ra_shop_id', $shopId)->whereIn('ra_branch_id', $branchIds)->whereBetween('created_at', [$from, $to])->get() as $rp) {
            $bookings->push(['source' => 'In-store', 'reference' => 'Repair #' . $rp->id, 'customer' => null, 'device' => trim($rp->device_brand . ' ' . $rp->device_model),
                'branch' => $branchNames[$rp->ra_branch_id] ?? '—', 'time' => Carbon::parse($rp->created_at, 'UTC')->setTimezone(self::TZ)->format('H:i'), 'status' => ucfirst(str_replace('_', ' ', $rp->status))]);
        }
        $connections = DB::table('ra_marketplace_connections')->where('ra_shop_id', $shopId)->where('enabled', 1)->pluck('platform')->all();
        return [
            'date' => $date, 'source' => $source, 'rows' => $shown, 'counts' => $counts,
            'total_pence' => (int) $rows->where('revenue', true)->sum('amount_pence'), 'sales_count' => $rows->where('revenue', true)->where('refund', '!=', true)->count(),
            'shown_total_pence' => (int) $shown->where('revenue', true)->sum('amount_pence'),
            'refunds_pence' => (int) -$rows->where('refund', true)->sum('amount_pence'),
            'bookings' => $bookings->sortBy('time')->values(),
            'status' => ['website' => DB::table('ra_storefront_domains')->where('ra_shop_id', $shopId)->exists() ? 'connected' : 'not connected',
                'app' => 'not connected', 'backmarket' => in_array('backmarket', $connections, true) ? 'connected' : 'not connected',
                'ebay' => in_array('ebay', $connections, true) ? 'connected' : 'not connected', 'amazon' => in_array('amazon', $connections, true) ? 'connected' : 'not connected'],
        ];
    }
}
