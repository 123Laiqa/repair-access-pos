<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class StorefrontDispatchNotice
{
    public const TABLE = 'ra_storefront_dispatch_notices';

    public static function queue(int $shop, int $order): void
    {
        if (!Schema::hasTable(self::TABLE)) return;
        $template = WebsiteReceiptPreferences::forDelivery($shop, 'dispatch');
        if (!$template['enabled']) return;

        $source = self::source($shop, $order);
        if (!$source) return;
        $body = "{$source->shop_name} recorded dispatch of order {$source->reference}. Tracking reference: {$source->tracking}.";
        if ($template['message'] !== '') $body .= "\n\n".$template['message'];
        DB::table(self::TABLE)->insertOrIgnore([
            'ra_shop_id'=>$shop, 'request_id'=>$order, 'sale_id'=>$source->sale_id,
            'recipient'=>$source->customer_email, 'tracking'=>$source->tracking,
            'subject'=>trim($template['subject_prefix'].' Order dispatched '.$source->reference),
            'body'=>$body, 'status'=>'pending', 'created_at'=>now(), 'updated_at'=>now(),
        ]);
    }

    public static function deliver(int $shop, int $order): string
    {
        $entry = DB::table(self::TABLE)->where('ra_shop_id', $shop)->where('request_id', $order);
        return StorefrontNoticeDelivery::deliver($entry, function ($notice) use ($shop, $order) {
            if (!WebsiteReceiptPreferences::forDelivery($shop, 'dispatch')['enabled']) return false;
            $source = self::source($shop, $order);
            return $source && $source->customer_email === $notice->recipient
                && $source->tracking === $notice->tracking && $source->sale_id === (int)$notice->sale_id;
        });
    }

    private static function source(int $shop, int $order): ?object
    {
        $row = DB::table('ra_storefront_requests as r')
            ->join('ra_shops as s', 's.id', '=', 'r.ra_shop_id')->where('s.status', 'approved')
            ->where('r.ra_shop_id', $shop)->where('r.id', $order)->where('r.kind', 'buy')->where('r.status', 'dispatched')
            ->first(['r.reference', 'r.customer_email', 'r.details', 'r.ra_branch_id', 's.name as shop_name']);
        if (!$row || !filter_var($row->customer_email, FILTER_VALIDATE_EMAIL)) return null;
        $details = json_decode($row->details, true);
        $sale = $details['collection_sale_id'] ?? null;
        $tracking = $details['tracking_reference'] ?? null;
        if (($details['method'] ?? null) !== 'delivery' || !is_int($sale) || !is_string($tracking)
            || trim($tracking) === '' || mb_strlen($tracking) > 150 || preg_match('/[[:cntrl:]]/u', $tracking)) return null;
        if (!DB::table('ra_sales')->where('ra_shop_id', $shop)->where('ra_branch_id', $row->ra_branch_id)
            ->where('id', $sale)->exists()) return null;
        $row->tracking = trim($tracking);
        $row->sale_id = $sale;
        return $row;
    }
}
