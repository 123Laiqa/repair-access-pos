<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

final class StorefrontRefundNotice
{
    public const TABLE = 'ra_storefront_refund_notices';

    public static function queue(int $shop, int $credit): void
    {
        if (!\Illuminate\Support\Facades\Schema::hasTable(self::TABLE)
            || !WebsiteReceiptPreferences::forDelivery($shop, 'refund')['enabled']) return;
        $notice = self::preview($shop, $credit);
        if (!$notice) return;
        DB::table(self::TABLE)->insertOrIgnore($notice + ['ra_shop_id'=>$shop, 'credit_note_id'=>$credit,
            'status'=>'pending', 'created_at'=>now(), 'updated_at'=>now()]);
    }

    public static function deliver(int $shop, int $credit): string
    {
        $entry = DB::table(self::TABLE)->where('ra_shop_id', $shop)->where('credit_note_id', $credit);
        return StorefrontNoticeDelivery::deliver($entry, function ($record) use ($shop, $credit) {
            $current = self::preview($shop, $credit);
            return $current && WebsiteReceiptPreferences::forDelivery($shop, 'refund')['enabled']
                && $record->recipient === $current['recipient'] && (int)$record->request_id === (int)$current['request_id'];
        });
    }

    public static function preview(int $shop, int $credit): ?array
    {
        $note = DB::table('ra_credit_notes as n')
            ->join('ra_sale_refunds as f', function ($join) {
                $join->on('f.id', '=', 'n.ra_sale_refund_id')
                    ->on('f.ra_sale_id', '=', 'n.ra_sale_id')->on('f.ra_shop_id', '=', 'n.ra_shop_id')->on('f.ra_branch_id', '=', 'n.ra_branch_id')
                    ->on('f.ra_sale_return_id', '=', 'n.ra_sale_return_id')->on('f.amount_pence', '=', 'n.total_pence');
            })
            ->join('ra_sale_returns as t', function ($join) {
                $join->on('t.id', '=', 'n.ra_sale_return_id')->on('t.ra_sale_id', '=', 'n.ra_sale_id')
                    ->on('t.ra_shop_id', '=', 'n.ra_shop_id')->on('t.ra_branch_id', '=', 'n.ra_branch_id');
            })
            ->join('ra_shops as s', 's.id', '=', 'n.ra_shop_id')
            ->where('s.status', 'approved')->where('n.ra_shop_id', $shop)->where('n.id', $credit)
            ->where('f.status', 'completed')->first(['n.*', 's.name as shop_name']);
        if (!$note) return null;

        $matches = DB::table('ra_storefront_requests')->where('ra_shop_id', $shop)
            ->where('ra_branch_id', $note->ra_branch_id)->where('kind', 'buy')
            ->where('status', 'collected')
            ->where('details->collection_sale_id', (int)$note->ra_sale_id)->limit(2)
            ->get(['id','reference','customer_email','details']);
        if ($matches->count() !== 1) return null;
        $receipt = $matches->first();
        if ((json_decode($receipt->details, true)['collection_sale_id'] ?? null) !== (int)$note->ra_sale_id
            || !filter_var($receipt->customer_email, FILTER_VALIDATE_EMAIL)) return null;

        $settings = WebsiteReceiptPreferences::row($shop, 'refund');
        $pence = (int)$note->total_pence;
        $amount = sprintf('£%d.%02d', intdiv($pence, 100), $pence % 100);
        $subject = trim($settings['subject_prefix'].' Refund for '.$receipt->reference);
        $body = "{$note->shop_name} recorded a refund of {$amount} for order {$receipt->reference}.";
        if ($settings['message'] !== '') $body .= "\n\n".$settings['message'];
        return ['subject'=>$subject, 'body'=>$body, 'recipient'=>$receipt->customer_email, 'request_id'=>$receipt->id];
    }
}
