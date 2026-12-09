<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

final class RaRepairStatusTemplate
{
    private const KIND = 'status';

    public static function current(int $shop): array
    {
        $row = DB::table(WebsiteReceiptPreferences::TABLE)->where('ra_shop_id', $shop)
            ->where('kind', self::KIND)->first();
        return [
            'enabled' => $row === null || (bool) $row->enabled,
            'subject_prefix' => (string) ($row->subject_prefix ?? ''),
            'message' => (string) ($row->message ?? ''),
            'revision' => (int) ($row->revision ?? 0),
            'event_floor' => (int) ($row->repair_status_event_floor ?? 0),
        ];
    }

    public static function save(int $shop, array $input): void
    {
        DB::transaction(function () use ($shop, $input) {
            DB::table('ra_shops')->where('id', $shop)->lockForUpdate()->firstOrFail();
            $previous = self::current($shop);
            WebsiteReceiptPreferences::save($shop, self::KIND, $input);
            if (!(bool) $input['enabled']) {
                DB::table('ra_repair_email_outbox')->where('ra_shop_id', $shop)
                    ->whereNull('booking_customer_id')->where('status', 'pending')->update(['status'=>'cancelled', 'updated_at'=>now()]);
            } elseif (!$previous['enabled']) {
                // Also skip events that the worker never scanned during the pause.
                $latest = (int) DB::table('ra_repair_events as e')
                    ->join('ra_repairs as r', 'r.id', '=', 'e.ra_repair_id')
                    ->where('r.ra_shop_id', $shop)->max('e.id');
                $floor = max($latest, $previous['event_floor']);
                DB::table(WebsiteReceiptPreferences::TABLE)->where('ra_shop_id', $shop)
                    ->where('kind', self::KIND)->update(['repair_status_event_floor'=>$floor]);
                DB::table('ra_repair_email_preferences')->where('ra_shop_id', $shop)
                    ->where('enabled', true)->where('last_event_id', '<', $floor)
                    ->update(['last_event_id'=>$floor, 'updated_at'=>now()]);
            }
        }, 3);
    }

    public static function canDeliver(object $row): bool
    {
        $settings = self::current((int) $row->ra_shop_id);
        return $settings['enabled'] && (int) $row->ra_repair_event_id > $settings['event_floor']
            && DB::table('ra_repair_email_preferences as p')
                ->join('ra_repairs as r', function ($join) {
                    $join->on('r.id', '=', 'p.ra_repair_id')->on('r.ra_shop_id', '=', 'p.ra_shop_id')
                        ->on('r.ra_branch_id', '=', 'p.ra_branch_id')->on('r.ra_customer_id', '=', 'p.ra_customer_id');
                })
                ->join('ra_customers as c', function ($join) {
                    $join->on('c.id', '=', 'p.ra_customer_id')->on('c.ra_shop_id', '=', 'p.ra_shop_id');
                })
                ->where('p.ra_shop_id', $row->ra_shop_id)->where('p.ra_branch_id', $row->ra_branch_id)
                ->where('p.ra_repair_id', $row->ra_repair_id)->where('p.enabled', true)
                ->where('p.recipient_email', $row->recipient_email)
                ->whereRaw('TRIM(c.email) = ?', [$row->recipient_email])->exists();
    }
}
