<?php

namespace App\Services\Website;

use App\Services\{RaCustomerLinks, RaSms, RaWebsiteSettings};
use App\Support\RaPublicBranches;
use Illuminate\Support\Facades\{DB, Schema};
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * A booking form and repair tracker that shops paste into any website. The page runs on our domain inside an
 * iframe, may only be framed by the sites the owner lists, and never shows customer details it did not receive.
 */
final class RaWebsiteWidget
{
    public static function available(): bool
    {
        return (bool) config('ra_website_widget.widget_enabled') && Schema::hasTable('ra_website_widgets');
    }

    /** Clean a list of website addresses into https origins (scheme + host, optional port). */
    public static function origins(string $raw): array
    {
        $out = [];
        foreach (preg_split('/[\s,]+/', trim($raw)) as $line) {
            if ($line === '') continue;
            $p = parse_url($line);
            $host = strtolower($p['host'] ?? '');
            if (($p['scheme'] ?? '') !== 'https' || $host === '' || isset($p['user']) || isset($p['pass'])
                || filter_var($host, FILTER_VALIDATE_IP) || !str_contains($host, '.') || !preg_match('/^[a-z0-9.-]+$/', $host)) {
                throw ValidationException::withMessages(['allowed_origins' => "\"{$line}\" isn't a website address starting with https://."]);
            }
            $out[] = 'https://'.$host.(isset($p['port']) && (int) $p['port'] !== 443 ? ':'.(int) $p['port'] : '');
        }
        $out = array_values(array_unique($out));
        if (!$out) throw ValidationException::withMessages(['allowed_origins' => 'Add the website address the widget will sit on.']);
        if (count($out) > 10) throw ValidationException::withMessages(['allowed_origins' => 'Up to 10 websites per widget.']);
        return $out;
    }

    public static function save(int $shopId, ?int $id, array $d, int $actor): int
    {
        $branchId = $d['ra_branch_id'] ?? null;
        if ($branchId !== null) abort_unless(DB::table('ra_branches')->where('id', $branchId)->where('ra_shop_id', $shopId)->exists(), 422);
        $row = ['name' => trim($d['name']), 'allowed_origins' => json_encode(self::origins((string) $d['allowed_origins'])), 'ra_branch_id' => $branchId,
            'booking_enabled' => (bool) ($d['booking_enabled'] ?? false), 'tracker_enabled' => (bool) ($d['tracker_enabled'] ?? false),
            'accent' => preg_match('/^#[0-9a-fA-F]{6}$/', (string) ($d['accent'] ?? '')) ? strtolower($d['accent']) : '#1849a9', 'updated_at' => now()];
        if ($id) {
            abort_unless(DB::table('ra_website_widgets')->where('id', $id)->where('ra_shop_id', $shopId)->update($row) || DB::table('ra_website_widgets')->where('id', $id)->where('ra_shop_id', $shopId)->exists(), 404);
        } else {
            $id = DB::table('ra_website_widgets')->insertGetId($row + ['ra_shop_id' => $shopId, 'public_key' => Str::lower(Str::random(32)),
                'active' => true, 'created_by' => $actor, 'created_at' => now()]);
        }
        self::audit($shopId, $actor, 'website_widget.saved', ['widget_id' => $id, 'origins' => json_decode($row['allowed_origins'], true)]);
        return $id;
    }

    public static function setActive(int $shopId, int $id, bool $active, int $actor): void
    {
        abort_unless(DB::table('ra_website_widgets')->where('id', $id)->where('ra_shop_id', $shopId)->exists(), 404);
        DB::table('ra_website_widgets')->where('id', $id)->update(['active' => $active, 'updated_at' => now()]);
        self::audit($shopId, $actor, $active ? 'website_widget.resumed' : 'website_widget.paused', ['widget_id' => $id]);
    }

    /** Active widget of an approved shop, or null. */
    public static function resolve(string $key): ?object
    {
        if (!self::available() || !preg_match('/^[a-z0-9]{32}$/', $key)) return null;
        $w = DB::table('ra_website_widgets')->where('public_key', $key)->where('active', true)->first();
        if (!$w || !DB::table('ra_shops')->where('id', $w->ra_shop_id)->where('status', 'approved')->exists()) return null;
        $w->origins = json_decode($w->allowed_origins, true) ?: [];
        return $w;
    }

    public static function frameAncestors(object $w): string
    {
        return "frame-ancestors 'self' ".implode(' ', $w->origins);
    }

    public static function branches(object $w)
    {
        return RaPublicBranches::only(DB::table('ra_branches')->where('ra_shop_id', $w->ra_shop_id)->where('is_active', 1)->whereNull('deleted_at'))
            ->when($w->ra_branch_id, fn ($q) => $q->where('id', $w->ra_branch_id))->orderBy('name')->get(['id', 'name', 'address', 'city', 'postcode', 'phone', 'hours_structured']);
    }

    /** A signed form token stands in for the session check, which browsers block inside another site's frame. */
    public static function formToken(object $w, ?int $at = null): string
    {
        $at ??= time();
        return $at.'.'.hash_hmac('sha256', $w->public_key.'|'.$at, (string) config('app.key'));
    }

    public static function checkToken(object $w, ?string $token): void
    {
        $bad = fn () => throw ValidationException::withMessages(['form' => 'This form has expired. Please reload the page and try again.']);
        if (!is_string($token) || !preg_match('/^(\d{10})\.([a-f0-9]{64})$/', $token, $m)) $bad();
        $age = time() - (int) $m[1];
        if ($age < (int) config('ra_website_widget.form_min_seconds', 3) || $age > 60 * (int) config('ra_website_widget.form_token_minutes', 120)) $bad();
        if (!hash_equals(hash_hmac('sha256', $w->public_key.'|'.$m[1], (string) config('app.key')), $m[2])) $bad();
    }

    /** Create a booking request in the shop's Online repair requests inbox. */
    public static function book(object $w, array $d): object
    {
        abort_unless($w->booking_enabled, 404);
        $branch = self::branches($w)->firstWhere('id', (int) $d['branch_id']);
        if (!$branch) throw ValidationException::withMessages(['branch_id' => 'Choose a branch.']);
        $slot = null;
        if (!empty($d['appointment_at'])) $slot = app(RaWebsiteSettings::class)->assertSlot((int) $w->ra_shop_id, (int) $branch->id, $d['appointment_at']);
        elseif ($branch->hours_structured) throw ValidationException::withMessages(['appointment_at' => 'Choose an appointment time.']);
        $row = DB::transaction(function () use ($w, $branch, $d, $slot) {
            if ($slot) {
                $b = DB::table('ra_branches')->where('id', $branch->id)->lockForUpdate()->first();
                $used = DB::table('ra_public_repair_requests')->where('ra_shop_id', $w->ra_shop_id)->where('ra_branch_id', $branch->id)
                    ->where('appointment_at', $slot->format('Y-m-d H:i:s'))->whereNotIn('status', \App\Services\RaWebsiteSettings::SLOT_FREE)->count();
                $london = $slot->copy()->setTimezone(RaAppointments::TZ)->format('Y-m-d');
                if ($used >= (int) $b->slot_capacity || RaAppointments::capReached((int) $w->ra_shop_id, (int) $branch->id, $london)
                    || RaAppointments::closedOn((int) $w->ra_shop_id, (int) $branch->id, $london)) {
                    throw ValidationException::withMessages(['appointment_at' => 'That time slot is no longer available. Please choose another.']);
                }
            }
            $reference = 'WEB-'.strtoupper(Str::random(12));
            $id = DB::table('ra_public_repair_requests')->insertGetId([
                'ra_shop_id' => $w->ra_shop_id, 'ra_branch_id' => $branch->id, 'reference' => $reference,
                'customer_name' => trim($d['customer_name']), 'customer_phone' => trim($d['customer_phone']),
                'customer_email' => isset($d['customer_email']) && $d['customer_email'] !== '' ? strtolower(trim($d['customer_email'])) : null,
                'device_brand' => trim($d['device_brand']), 'device_model' => trim($d['device_model']), 'issue' => trim($d['issue']),
                'status' => 'pending', 'service_method' => $slot ? 'in_store' : null, 'appointment_at' => $slot?->format('Y-m-d H:i:s'),
                'ra_website_widget_id' => $w->id, 'created_at' => now(), 'updated_at' => now(),
            ]);
            self::audit((int) $w->ra_shop_id, null, 'website_widget.booking', ['widget_id' => $w->id, 'request_id' => $id, 'reference' => $reference]);
            return DB::table('ra_public_repair_requests')->where('id', $id)->first();
        }, 3);
        try {
            app(\App\Services\RaBookingCopies::class)->send((int) $w->ra_shop_id, (int) $branch->id, 'widget', (int) $row->id, (string) $row->reference, 'repair', $row->customer_email,
                ['Customer' => $row->customer_name, 'Phone' => $row->customer_phone, 'Email' => $row->customer_email,
                 'Device' => trim($row->device_brand.' '.$row->device_model), 'Issue' => $row->issue, 'Appointment' => $row->appointment_at ?? '']);
        } catch (\Throwable $e) { report($e); }
        $row->branch = $branch;
        return $row;
    }

    /** Last 10 digits, so 07700 900123 and +44 7700 900123 match. */
    public static function phoneKey(?string $phone): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone);
        return strlen($digits) >= 9 ? substr($digits, -10) : null;
    }

    /**
     * Find a repair or booking by its reference and the phone number on it. Every miss gives the same answer,
     * so the form can't be used to find out which references exist.
     */
    public static function track(object $w, string $reference, string $phone): ?array
    {
        abort_unless($w->tracker_enabled, 404);
        $key = self::phoneKey($phone);
        $reference = strtoupper(trim($reference));
        if (!$key) return null;
        if (preg_match('/^RA-?R(\d{1,10})$/', $reference, $m)) {
            $repair = DB::table('ra_repairs')->where('id', (int) $m[1])->where('ra_shop_id', $w->ra_shop_id)
                ->when($w->ra_branch_id, fn ($q) => $q->where('ra_branch_id', $w->ra_branch_id))->first();
            $customer = $repair ? DB::table('ra_customers')->where('id', $repair->ra_customer_id)->where('ra_shop_id', $w->ra_shop_id)->whereNull('erased_at')->first() : null;
            if (!$customer || !hash_equals((string) self::phoneKey($customer->phone), $key)) return null;
            return ['kind' => 'repair', 'reference' => 'RA-R'.$repair->id, 'device' => trim($repair->device_brand.' '.$repair->device_model),
                'status' => ucfirst(RaSms::STATUS_LABELS[$repair->status] ?? str_replace('_', ' ', $repair->status)),
                'due_date' => $repair->due_date, 'url' => RaCustomerLinks::trackingUrl($repair, null)];
        }
        if (preg_match('/^WEB-[A-Z0-9]{12}$/', $reference)) {
            $req = DB::table('ra_public_repair_requests')->where('reference', $reference)->where('ra_shop_id', $w->ra_shop_id)
                ->when($w->ra_branch_id, fn ($q) => $q->where('ra_branch_id', $w->ra_branch_id))->first();
            if (!$req || !hash_equals((string) self::phoneKey($req->customer_phone), $key)) return null;
            $labels = ['pending' => 'Booking received', 'accepted' => 'Booking confirmed', 'declined' => 'Booking declined', 'cancelled' => 'Booking cancelled', 'rejected' => 'Booking declined'];
            return ['kind' => 'booking', 'reference' => $req->reference, 'device' => trim($req->device_brand.' '.$req->device_model),
                'status' => $labels[$req->status] ?? ucfirst($req->status), 'appointment_at' => $req->appointment_at, 'url' => null];
        }
        return null;
    }

    private static function audit(int $shopId, ?int $actor, string $action, array $details): void
    {
        DB::table('ra_audit_logs')->insert(['ra_shop_id' => $shopId, 'actor_id' => $actor, 'action' => $action,
            'details' => json_encode($details), 'created_at' => now(), 'updated_at' => now()]);
    }
}
