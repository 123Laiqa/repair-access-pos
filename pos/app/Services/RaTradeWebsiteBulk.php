<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Trade website, 18 Dec: what an approved trade account sees and does beyond the price list.
 * Its own orders (with lines) and an invoice for each accepted order; bulk repair bookings that land in
 * the shop's existing website booking queue (ra_public_repair_requests), one row per device, under one
 * batch reference. Nothing is charged; staff review the bookings exactly as other website bookings.
 */
final class RaTradeWebsiteBulk
{
    public const BOOKING_LABELS = ['pending' => 'Booking received', 'accepted' => 'Booking confirmed', 'declined' => 'Booking declined',
        'cancelled' => 'Booking cancelled', 'rejected' => 'Booking declined'];

    public static function enabled(): bool
    {
        return RaTradeWebsite::accountsEnabled() && (bool) config('ra_trade_website.bulk_enabled')
            && Schema::hasColumn('ra_public_repair_requests', 'trade_buyer_id');
    }

    private static function approvedBuyer(int $shop, ?object $buyer): object
    {
        RaTradeWebsite::approvedList($shop, $buyer);   // 403 unless approved with an active list
        return $buyer;
    }

    public function orders(int $shop, ?object $buyer): array
    {
        $buyer = self::approvedBuyer($shop, $buyer);
        $orders = DB::table('ra_trade_web_orders')->where('ra_shop_id', $shop)->where('trade_buyer_id', $buyer->id)
            ->orderByDesc('id')->limit(100)->get();
        $lines = DB::table('ra_trade_web_order_lines')->where('ra_shop_id', $shop)->whereIn('ra_trade_web_order_id', $orders->pluck('id'))
            ->get()->groupBy('ra_trade_web_order_id');
        $label = ['new' => 'Waiting for the shop', 'accepted' => 'Accepted', 'cancelled' => 'Cancelled'];
        return ['orders' => $orders->map(fn ($o) => [
            'reference' => $o->reference, 'date' => (string) $o->created_at, 'status' => $o->status, 'statusLabel' => $label[$o->status] ?? ucfirst($o->status),
            'po' => $o->po_reference, 'subtotalExVat' => $o->subtotal_ex_vat_pence / 100, 'vat' => $o->vat_pence / 100, 'total' => $o->total_pence / 100,
            'invoice' => $o->status === 'accepted',
            'lines' => $lines->get($o->id, collect())->map(fn ($l) => ['name' => $l->name, 'quantity' => (int) $l->quantity, 'unitExVat' => $l->unit_ex_vat_pence / 100,
                'lineExVat' => $l->line_ex_vat_pence / 100])->values()->all(),
        ])->values()->all()];
    }

    /** Invoice data for an accepted order of this buyer; null when there is none to show. */
    public function invoice(int $shop, ?object $buyer, string $reference): ?array
    {
        $buyer = self::approvedBuyer($shop, $buyer);
        $o = DB::table('ra_trade_web_orders')->where('ra_shop_id', $shop)->where('trade_buyer_id', $buyer->id)
            ->where('reference', strtoupper($reference))->where('status', 'accepted')->first();
        if (!$o) return null;
        $shopRow = DB::table('ra_shops')->where('id', $shop)->first();
        $branch = DB::table('ra_branches')->where('id', $o->ra_branch_id)->where('ra_shop_id', $shop)->first();
        $lines = DB::table('ra_trade_web_order_lines')->where('ra_shop_id', $shop)->where('ra_trade_web_order_id', $o->id)->orderBy('id')->get();
        return ['order' => $o, 'lines' => $lines, 'shop' => $shopRow, 'branch' => $branch, 'buyer' => $buyer,
            'number' => 'INV-'.$o->reference, 'date' => \Illuminate\Support\Carbon::parse($o->reviewed_at ?? $o->created_at)->timezone('Europe/London')];
    }

    /** Book several devices in at once. Each becomes a website booking the shop reviews as usual. */
    public function bookRepairs(int $shop, int $branch, ?object $buyer, object $account, array $devices, ?string $note): array
    {
        $buyer = self::approvedBuyer($shop, $buyer);
        $max = (int) config('ra_trade_website.bulk_repairs_max', 50);
        if (count($devices) > $max) throw ValidationException::withMessages(['devices' => "Book up to $max devices at a time."]);
        $branchOk = DB::table('ra_branches')->where('id', $branch)->where('ra_shop_id', $shop)->exists();
        if (!$branchOk) throw ValidationException::withMessages(['devices' => 'This shop is not taking bookings online right now.']);
        $batch = 'TR-'.strtoupper(Str::random(8));
        $phone = trim((string) ($buyer->phone ?? ''));
        return DB::transaction(function () use ($shop, $branch, $buyer, $account, $devices, $note, $batch, $phone) {
            $refs = [];
            foreach ($devices as $d) {
                $reference = 'WEB-'.strtoupper(Str::random(12));
                $issue = trim($d['fault']).($note ? "\n\nNote from ".($buyer->company_name ?: 'the trade account').': '.trim($note) : '');
                DB::table('ra_public_repair_requests')->insert([
                    'ra_shop_id' => $shop, 'ra_branch_id' => $branch, 'reference' => $reference,
                    'customer_name' => mb_substr(trim(($buyer->company_name ?: '').($buyer->contact_name ? ' · '.$buyer->contact_name : '')) ?: 'Trade account', 0, 160),
                    'customer_phone' => mb_substr($phone, 0, 40), 'customer_email' => strtolower((string) $account->email),
                    'device_brand' => trim($d['brand']), 'device_model' => trim($d['model']), 'issue' => mb_substr($issue, 0, 3000),
                    'device_identifier' => isset($d['identifier']) && trim((string) $d['identifier']) !== '' ? mb_substr(trim($d['identifier']), 0, 40) : null,
                    'status' => 'pending', 'trade_buyer_id' => $buyer->id, 'batch_reference' => $batch,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
                $refs[] = $reference;
            }
            if (Schema::hasTable('ra_audit_logs')) {
                DB::table('ra_audit_logs')->insert(['actor_id' => null, 'ra_shop_id' => $shop, 'action' => 'trade_website.bulk_repairs',
                    'details' => json_encode(['buyer' => $buyer->id, 'batch' => $batch, 'count' => count($refs)]), 'created_at' => now(), 'updated_at' => now()]);
            }
            return ['batch' => $batch, 'references' => $refs];
        });
    }

    public function repairs(int $shop, ?object $buyer): array
    {
        $buyer = self::approvedBuyer($shop, $buyer);
        $rows = DB::table('ra_public_repair_requests')->where('ra_shop_id', $shop)->where('trade_buyer_id', $buyer->id)
            ->orderByDesc('id')->limit(300)->get(['reference', 'batch_reference', 'device_brand', 'device_model', 'device_identifier', 'status', 'created_at']);
        return ['repairs' => $rows->map(fn ($r) => ['reference' => $r->reference, 'batch' => $r->batch_reference,
            'device' => trim($r->device_brand.' '.$r->device_model), 'identifier' => $r->device_identifier,
            'status' => $r->status, 'statusLabel' => self::BOOKING_LABELS[$r->status] ?? ucfirst((string) $r->status), 'date' => (string) $r->created_at])->values()->all()];
    }
}
