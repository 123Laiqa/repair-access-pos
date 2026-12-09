<?php

namespace App\Services;

use App\Support\RaShopFeatures;
use Illuminate\Support\Facades\{DB, Schema};

final class SupportReplyNotice
{
    public const TABLE = 'ra_support_reply_notices';

    private static function source(int $shop, int $message): ?object
    {
        if (!RaShopFeatures::allows($shop, 'retail-support')) {
            return null;
        }
        return DB::table('ra_customer_support_messages as m')
            ->join('ra_customer_support_tickets as t', 't.id', '=', 'm.ra_customer_support_ticket_id')
            ->join('ra_shops as s', 's.id', '=', 't.ra_shop_id')
            ->join('ra_storefront_accounts as a', function ($join) {
                $join->on('a.id', '=', 't.storefront_account_id')->on('a.ra_shop_id', '=', 't.ra_shop_id');
            })
            ->join('ra_branches as b', function ($join) {
                $join->on('b.id', '=', 't.ra_branch_id')->on('b.ra_shop_id', '=', 't.ra_shop_id');
            })
            ->where('t.ra_shop_id', $shop)->where('s.status', 'approved')
            ->where('m.id', $message)->where('m.author_type', 'staff')
            ->whereNotNull('a.verified_at')->where('b.is_active', true)->whereNull('b.deleted_at')
            ->first(['t.id as ticket_id', 'a.id as account_id', 'b.id as branch_id', 'a.email', 's.name']);
    }

    public static function queue(int $shop, int $message): void
    {
        if (!Schema::hasTable(self::TABLE)) {
            return;
        }
        $template = WebsiteReceiptPreferences::forDelivery($shop, 'support');
        if (!$template['enabled']) {
            return;
        }
        $source = self::source($shop, $message);
        if (!$source || !filter_var($source->email, FILTER_VALIDATE_EMAIL)) {
            return;
        }
        $reference = 'CS-'.$source->ticket_id;
        $body = "{$source->name} replied to support ticket {$reference}. Sign in to your shop account to read the reply.";
        if ($template['message'] !== '') {
            $body .= "\n\n".$template['message'];
        }
        // The caller holds the ticket lock and inserts this once per new staff message.
        DB::table(self::TABLE)->insert([
            'ra_shop_id'=>$shop, 'message_id'=>$message, 'ticket_id'=>$source->ticket_id,
            'account_id'=>$source->account_id, 'branch_id'=>$source->branch_id, 'recipient'=>$source->email,
            'subject'=>trim($template['subject_prefix'].' Support reply '.$reference), 'body'=>$body,
            'status'=>'pending', 'created_at'=>now(), 'updated_at'=>now(),
        ]);
    }

    public static function deliver(int $shop, int $message): string
    {
        $entry = DB::table(self::TABLE)->where('ra_shop_id', $shop)->where('message_id', $message);
        return StorefrontNoticeDelivery::deliver($entry, static function ($notice) use ($shop, $message) {
            if (!WebsiteReceiptPreferences::forDelivery($shop, 'support')['enabled']) {
                return false;
            }
            $source = self::source($shop, $message);
            return $source && $source->email === $notice->recipient
                && (int) $source->account_id === (int) $notice->account_id
                && (int) $source->branch_id === (int) $notice->branch_id
                && (int) $source->ticket_id === (int) $notice->ticket_id;
        });
    }
}
