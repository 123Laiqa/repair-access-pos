<?php

namespace App\Services;

use App\Support\RaShopFeatures;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/** Estimates and leads (switch estimates). Prices include VAT, like the till. Nothing is sent to the customer from here. */
final class RaEstimates
{
    public const STATUSES = ['draft' => 'Draft', 'sent' => 'Given to customer', 'accepted' => 'Accepted', 'declined' => 'Declined', 'converted' => 'Booked in'];
    public const LEADS = ['new' => 'New', 'contacted' => 'Contacted', 'quoted' => 'Price given', 'won' => 'Won', 'lost' => 'Lost'];

    public static function enabled(int $shop): bool
    {
        return Schema::hasTable('ra_estimates') && RaShopFeatures::allows($shop, 'estimates');
    }

    public static function sources(): array
    {
        return \App\Services\Customers\RaCustomerSources::choices() + ['website' => 'Website'];
    }

    public static function today(): string
    {
        return CarbonImmutable::now(RaStaffHours::TZ)->toDateString();
    }

    public static function expired(object $e): bool
    {
        return in_array($e->status, ['draft', 'sent'], true) && $e->valid_until && substr((string) $e->valid_until, 0, 10) < self::today();
    }

    public static function pence(?string $v): int
    {
        return (int) round((float) $v * 100);
    }

    /**
     * Totals from priced lines. The discount is shared across the lines by value, so VAT is worked out on what is really paid.
     * @param list<array{quantity: int, unit_pence: int, vat_bps: int}> $lines
     * @return array{total: int, vat: int, discount: int}
     */
    public static function totals(array $lines, int $discount): array
    {
        $sum = array_sum(array_map(fn ($l) => $l['quantity'] * $l['unit_pence'], $lines));
        if ($discount > $sum) throw ValidationException::withMessages(['discount' => 'The discount is more than the estimate.']);
        $left = $discount; $rest = $sum; $vat = 0;
        foreach ($lines as $l) {
            $line = $l['quantity'] * $l['unit_pence'];
            $share = $rest > 0 ? intdiv($left * $line, $rest) : 0;
            $left -= $share; $rest -= $line;
            $vat += (int) round(($line - $share) * $l['vat_bps'] / (10000 + $l['vat_bps']));
        }
        return ['total' => $sum - $discount, 'vat' => $vat, 'discount' => $discount];
    }

    /** Create or change. An agreed estimate that is changed goes back to draft, because the customer agreed to the old one. */
    public static function save(int $shop, int $user, ?int $id, array $fields, array $lines, int $discount): int
    {
        return DB::transaction(function () use ($shop, $user, $id, $fields, $lines, $discount) {
            $t = self::totals($lines, $discount);
            $row = $fields + ['discount_pence' => $t['discount'], 'vat_pence' => $t['vat'], 'total_pence' => $t['total'], 'updated_at' => now()];
            if ($id) {
                $now = DB::table('ra_estimates')->where('ra_shop_id', $shop)->where('id', $id)->lockForUpdate()->first();
                if ($now->ra_repair_id) throw ValidationException::withMessages(['status' => 'This estimate is already booked in.']);
                DB::table('ra_estimates')->where('id', $id)->update($row + ['status' => 'draft', 'sent_at' => null, 'decided_at' => null]);
                DB::table('ra_estimate_lines')->where('ra_estimate_id', $id)->delete();
            } else $id = DB::table('ra_estimates')->insertGetId($row + ['ra_shop_id' => $shop, 'created_by' => $user, 'created_at' => now()]);
            DB::table('ra_estimate_lines')->insert(array_map(fn ($l) => $l + ['ra_estimate_id' => $id, 'line_pence' => $l['quantity'] * $l['unit_pence']], $lines));
            if (!empty($fields['ra_lead_id'])) DB::table('ra_leads')->where('ra_shop_id', $shop)->where('id', $fields['ra_lead_id'])->whereIn('status', ['new', 'contacted'])->update(['status' => 'quoted', 'updated_at' => now()]);
            self::log($shop, $user, 'estimate.saved', ['estimate_id' => $id, 'total_pence' => $t['total']]);
            return $id;
        }, 3);
    }

    /** Book the repair once. A second press returns the same ticket. */
    public static function book(int $shop, int $user, int $id, int $customer): int
    {
        return DB::transaction(function () use ($shop, $user, $id, $customer) {
            $e = DB::table('ra_estimates')->where('ra_shop_id', $shop)->where('id', $id)->lockForUpdate()->first();
            if ($e->ra_repair_id) return (int) $e->ra_repair_id;
            if ($e->status === 'declined') throw ValidationException::withMessages(['status' => 'The customer declined this estimate. Mark it accepted first.']);
            if (!$e->device_brand || !$e->device_model) throw ValidationException::withMessages(['device_model' => 'Add the device make and model before booking it in.']);
            $lines = DB::table('ra_estimate_lines')->where('ra_estimate_id', $id)->orderBy('id')->get();
            $ticket = DB::table('ra_repairs')->insertGetId(['ra_shop_id' => $shop, 'ra_branch_id' => $e->ra_branch_id, 'ra_customer_id' => $customer, 'created_by' => $user, 'device_brand' => $e->device_brand, 'device_model' => $e->device_model,
                'imei_serial' => $e->imei, 'fault' => mb_substr($lines->map(fn ($l) => ($l->quantity > 1 ? $l->quantity.' x ' : '').$l->name)->implode(' + '), 0, 3000), 'notes' => mb_substr(trim('From estimate '.self::number($id).'. '.$e->notes), 0, 3000), 'quote_pence' => $e->total_pence, 'status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);
            DB::table('ra_repair_events')->insert(['ra_repair_id' => $ticket, 'user_id' => $user, 'old_status' => null, 'new_status' => 'pending', 'note' => 'Booked from estimate '.self::number($id), 'created_at' => now(), 'updated_at' => now()]);
            DB::table('ra_estimates')->where('id', $id)->update(['status' => 'converted', 'ra_repair_id' => $ticket, 'ra_customer_id' => $customer, 'decided_at' => $e->decided_at ?? now(), 'updated_at' => now()]);
            if ($e->ra_lead_id) DB::table('ra_leads')->where('ra_shop_id', $shop)->where('id', $e->ra_lead_id)->where('status', '!=', 'won')->update(['status' => 'won', 'closed_at' => now(), 'ra_customer_id' => $customer, 'updated_at' => now()]);
            self::log($shop, $user, 'estimate.booked', ['estimate_id' => $id, 'repair_id' => $ticket]);
            return $ticket;
        }, 3);
    }

    public static function number(int $id): string
    {
        return 'E-'.str_pad((string) $id, 5, '0', STR_PAD_LEFT);
    }

    public static function log(int $shop, int $user, string $action, array $details): void
    {
        DB::table('ra_audit_logs')->insert(['ra_shop_id' => $shop, 'actor_id' => $user, 'action' => $action, 'details' => json_encode($details), 'created_at' => now(), 'updated_at' => now()]);
    }
}
