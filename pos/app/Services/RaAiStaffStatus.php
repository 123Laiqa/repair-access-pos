<?php

namespace App\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Read-only job status for the staff helper on the VPS (22 Dec). One job, one shop, and only the fields below:
 * nothing typed by staff or customers is returned, because fault text and notes can hold names, numbers and passcodes.
 */
final class RaAiStaffStatus
{
    /** POS status => [contract status, label]. 'completed' is finished work whose handover has not been recorded. */
    private const STATUS = [
        'pending' => ['booked', 'Booked in'],
        'diagnosing' => ['awaiting_diagnosis', 'Being checked'],
        'waiting_approval' => ['awaiting_customer_approval', 'Waiting for the customer to approve'],
        'awaiting_approval' => ['awaiting_customer_approval', 'Waiting for the customer to approve'],
        'waiting_parts' => ['awaiting_parts', 'Waiting for parts'],
        'in_progress' => ['in_repair', 'Being repaired'],
        'in-progress' => ['in_repair', 'Being repaired'],
        'ready' => ['ready_for_collection', 'Ready to collect'],
        'ready_for_collection' => ['ready_for_collection', 'Ready to collect'],
        'completed' => ['ready_for_collection', 'Repair finished, collection not recorded'],
        'collected' => ['collected', 'Collected'],
        'cancelled' => ['cancelled', 'Cancelled'],
    ];

    public static function settings(): ?object
    {
        return Schema::hasTable('ra_ai_staff_settings') ? DB::table('ra_ai_staff_settings')->orderBy('id')->first() : null;
    }

    public static function save(array $values, int $user): void
    {
        $id = self::settings()?->id;
        $row = $values + ['updated_by' => $user, 'updated_at' => now()];
        $id ? DB::table('ra_ai_staff_settings')->where('id', $id)->update($row) : DB::table('ra_ai_staff_settings')->insert($row + ['created_at' => now()]);
    }

    /** null = no such job in this shop; false = the job has a status this contract does not cover. */
    public static function job(string $ref): array|false|null
    {
        if (!preg_match('/^(?:RA-R|#)?([1-9][0-9]{0,17})$/iD', trim($ref), $m)) return null;
        $shop = (int) config('ra_ai_staff.shop_id');
        $r = DB::table('ra_repairs')->where('ra_shop_id', $shop)->where('id', (int) $m[1])
            ->first(['id', 'status', 'due_date', 'device_brand', 'device_model', 'ra_repair_service_id', 'created_at']);
        if (!$r) return null;
        if (!isset(self::STATUS[$r->status])) return false;
        [$status, $label] = self::STATUS[$r->status];
        // Technician changes are logged as events too, with the same status before and after; those are not status changes.
        $since = DB::table('ra_repair_events')->where('ra_repair_id', $r->id)->where('new_status', $r->status)
            ->where(fn ($q) => $q->whereNull('old_status')->orWhereColumn('old_status', '!=', 'new_status'))->max('created_at')
            ?? ($r->status === 'pending' ? $r->created_at : null);
        $names = DB::table('ra_repair_booking_lines')->where('ra_shop_id', $shop)->where('ra_repair_id', $r->id)->orderBy('line_position')->pluck('repair_name')->all();
        if (!$names && $r->ra_repair_service_id) $names = DB::table('ra_repair_services')->where('ra_shop_id', $shop)->where('id', $r->ra_repair_service_id)->pluck('repair_name')->all();
        return [
            'job_ref' => 'RA-R'.$r->id,
            'shop_id' => $shop,
            'status' => $status,
            'status_label' => $label,
            'status_updated_at' => $since ? Carbon::parse($since)->utc()->toIso8601ZuluString() : null,
            // The POS keeps a due date without a time, so no time is invented.
            'estimated_ready_at' => $r->due_date && !in_array($status, ['ready_for_collection', 'collected', 'cancelled'], true) ? Carbon::parse($r->due_date)->toDateString() : null,
            'device_label' => self::safe(trim($r->device_brand.' '.$r->device_model)),
            'repair_summary' => self::safe(implode(', ', array_unique(array_filter(array_map('trim', $names))))),
        ];
    }

    /** Last guard: a device or repair name holding an email address or a long number (phone, IMEI) is dropped whole. */
    private static function safe(string $text): ?string
    {
        return $text === '' || str_contains($text, '@') || preg_match('/\d(?:[\s().-]*\d){6,}/', $text) ? null : mb_substr($text, 0, 200);
    }
}
