<?php

namespace App\Services\Website;

use Carbon\Carbon;
use Illuminate\Support\Facades\{DB, Mail, Schema};

/** Blocked dates, daily booking caps and email reminders for website booking appointments. */
final class RaAppointments
{
    public const TZ = 'Europe/London';
    public const OPEN = ['pending', 'accepted'];

    public static function available(): bool
    {
        return (bool) config('ra_website_widget.appointments_enabled') && Schema::hasTable('ra_branch_blocked_dates');
    }

    /** True when the shop closed this branch to bookings on this date (Y-m-d, London). */
    public static function closedOn(int $shopId, int $branchId, string $date): bool
    {
        if (!self::available()) return false;
        return DB::table('ra_branch_blocked_dates')->where('ra_shop_id', $shopId)->where('ra_branch_id', $branchId)->where('blocked_on', $date)->exists();
    }

    public static function dailyCap(int $shopId, int $branchId): ?int
    {
        if (!self::available()) return null;
        $cap = DB::table('ra_branch_booking_limits')->where('ra_shop_id', $shopId)->where('ra_branch_id', $branchId)->value('daily_cap');
        return $cap === null ? null : (int) $cap;
    }

    /** Bookings already taken on a London date for a branch. */
    public static function bookedOn(int $shopId, int $branchId, string $date): int
    {
        $start = Carbon::parse($date.' 00:00', self::TZ)->utc();
        return DB::table('ra_public_repair_requests')->where('ra_shop_id', $shopId)->where('ra_branch_id', $branchId)
            ->whereNotIn('status', \App\Services\RaWebsiteSettings::SLOT_FREE)->whereNotNull('appointment_at')
            ->where('appointment_at', '>=', $start)->where('appointment_at', '<', $start->copy()->addDay())->count();
    }

    public static function capReached(int $shopId, int $branchId, string $date): bool
    {
        $cap = self::dailyCap($shopId, $branchId);
        return $cap !== null && self::bookedOn($shopId, $branchId, $date) >= $cap;
    }

    public static function settings(int $shopId): object
    {
        return DB::table('ra_appointment_settings')->where('ra_shop_id', $shopId)->first()
            ?? (object) ['reminders_enabled' => false, 'reminder_hours' => (int) config('ra_website_widget.reminder_hours_default', 24), 'reminders_enabled_at' => null];
    }

    public static function saveSettings(int $shopId, bool $reminders, int $hours, int $actor): void
    {
        $hours = max(3, min(72, $hours));
        $old = self::settings($shopId);
        DB::table('ra_appointment_settings')->updateOrInsert(['ra_shop_id' => $shopId], [
            'reminders_enabled' => $reminders, 'reminder_hours' => $hours,
            // Bookings made before reminders were switched on are not reminded, so nobody gets a surprise email.
            'reminders_enabled_at' => $reminders ? ($old->reminders_enabled ? $old->reminders_enabled_at : now()) : null,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        self::audit($shopId, $actor, 'appointments.settings', ['reminders' => $reminders, 'hours' => $hours]);
    }

    public static function saveCap(int $shopId, int $branchId, ?int $cap, int $actor): void
    {
        DB::table('ra_branch_booking_limits')->updateOrInsert(['ra_branch_id' => $branchId], [
            'ra_shop_id' => $shopId, 'daily_cap' => $cap, 'created_at' => now(), 'updated_at' => now()]);
        self::audit($shopId, $actor, 'appointments.daily_cap', ['branch_id' => $branchId, 'cap' => $cap]);
    }

    public static function block(int $shopId, int $branchId, string $date, ?string $reason, int $actor): void
    {
        DB::table('ra_branch_blocked_dates')->insertOrIgnore(['ra_shop_id' => $shopId, 'ra_branch_id' => $branchId, 'blocked_on' => $date,
            'reason' => $reason, 'created_by' => $actor, 'created_at' => now(), 'updated_at' => now()]);
        self::audit($shopId, $actor, 'appointments.blocked_date', ['branch_id' => $branchId, 'date' => $date, 'reason' => $reason]);
    }

    public static function unblock(int $shopId, int $id, int $actor): void
    {
        $row = DB::table('ra_branch_blocked_dates')->where('ra_shop_id', $shopId)->where('id', $id)->first();
        abort_unless($row, 404);
        DB::table('ra_branch_blocked_dates')->where('id', $id)->delete();
        self::audit($shopId, $actor, 'appointments.unblocked_date', ['branch_id' => $row->ra_branch_id, 'date' => $row->blocked_on]);
    }

    /** Bookings already in place on a date the shop has now blocked: staff should call these customers. */
    public static function clashes(int $shopId): array
    {
        if (!self::available()) return [];
        $out = [];
        foreach (DB::table('ra_branch_blocked_dates')->where('ra_shop_id', $shopId)->where('blocked_on', '>=', now(self::TZ)->toDateString())->get() as $b) {
            $start = Carbon::parse($b->blocked_on.' 00:00', self::TZ)->utc();
            $rows = DB::table('ra_public_repair_requests')->where('ra_shop_id', $shopId)->where('ra_branch_id', $b->ra_branch_id)
                ->whereIn('status', self::OPEN)->where('appointment_at', '>=', $start)->where('appointment_at', '<', $start->copy()->addDay())
                ->orderBy('appointment_at')->get(['reference', 'customer_name', 'appointment_at']);
            foreach ($rows as $r) $out[] = ['date' => $b->blocked_on, 'reference' => $r->reference, 'customer' => $r->customer_name,
                'time' => Carbon::parse($r->appointment_at, 'UTC')->setTimezone(self::TZ)->format('H:i')];
        }
        return $out;
    }

    /** Send due reminder emails. One reminder per booking and appointment time, claimed before sending. */
    public static function sendReminders(?Carbon $now = null): array
    {
        $counts = ['sent' => 0, 'failed' => 0];
        if (!self::available()) return $counts;
        $now = ($now ?? now())->copy()->utc();
        $shops = DB::table('ra_appointment_settings as s')->join('ra_shops as sh', 'sh.id', '=', 's.ra_shop_id')
            ->where('s.reminders_enabled', true)->where('sh.status', 'approved')->whereNotIn('sh.id', \App\Support\TestCopy::ids())->get(['s.*', 'sh.name as shop_name']);
        foreach ($shops as $s) {
            $rows = DB::table('ra_public_repair_requests')->where('ra_shop_id', $s->ra_shop_id)->whereIn('status', self::OPEN)
                ->whereNotNull('customer_email')->whereNotNull('appointment_at')
                ->where('appointment_at', '>', $now->copy()->addHours(2))->where('appointment_at', '<=', $now->copy()->addHours((int) $s->reminder_hours))
                ->when($s->reminders_enabled_at, fn ($q) => $q->where('created_at', '>=', $s->reminders_enabled_at))
                ->orderBy('appointment_at')->limit((int) config('ra_website_widget.reminder_batch', 200))->get();
            foreach ($rows as $r) {
                $claimed = DB::table('ra_appointment_reminders')->insertOrIgnore(['ra_shop_id' => $s->ra_shop_id, 'ra_public_repair_request_id' => $r->id,
                    'appointment_at' => $r->appointment_at, 'channel' => 'email', 'status' => 'sending', 'created_at' => now(), 'updated_at' => now()]);
                if (!$claimed) continue;
                $branch = DB::table('ra_branches')->where('id', $r->ra_branch_id)->first(['name', 'address', 'city', 'postcode', 'phone']);
                $when = Carbon::parse($r->appointment_at, 'UTC')->setTimezone(self::TZ);
                $body = "Hello {$r->customer_name},\n\nThis is a reminder of your repair appointment at {$s->shop_name}"
                    .($branch ? ", {$branch->name}" : '').' on '.$when->format('l j F').' at '.$when->format('H:i').".\n\n"
                    .'Device: '.trim($r->device_brand.' '.$r->device_model)."\nBooking reference: {$r->reference}\n"
                    .($branch ? "\nAddress: ".trim($branch->address.' '.$branch->city.' '.$branch->postcode)."\n" : '')
                    .($branch && $branch->phone ? "If you need to change the time, please call us on {$branch->phone}.\n" : "If you need to change the time, please reply to this email.\n")
                    ."\n{$s->shop_name}";
                try {
                    Mail::raw($body, fn ($m) => $m->to($r->customer_email)->subject('Your repair appointment '.$when->format('D j M').' at '.$when->format('H:i')));
                    DB::table('ra_appointment_reminders')->where('ra_public_repair_request_id', $r->id)->where('appointment_at', $r->appointment_at)->where('channel', 'email')
                        ->update(['status' => 'sent', 'sent_at' => now(), 'updated_at' => now()]);
                    $counts['sent']++;
                } catch (\Throwable $e) {
                    report($e);
                    DB::table('ra_appointment_reminders')->where('ra_public_repair_request_id', $r->id)->where('appointment_at', $r->appointment_at)->where('channel', 'email')
                        ->update(['status' => 'failed', 'error' => mb_substr(get_class($e), 0, 200), 'updated_at' => now()]);
                    $counts['failed']++;
                }
            }
        }
        return $counts;
    }

    private static function audit(int $shopId, int $actor, string $action, array $details): void
    {
        DB::table('ra_audit_logs')->insert(['ra_shop_id' => $shopId, 'actor_id' => $actor, 'action' => $action,
            'details' => json_encode($details), 'created_at' => now(), 'updated_at' => now()]);
    }
}
