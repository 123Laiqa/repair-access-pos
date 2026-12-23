<?php

namespace App\Services;

use App\Models\RaBranch;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Compose email > "Choose a customer" (owner, 23 Dec call): find a saved customer and return the values the email
 * templates use, from that customer's own repairs, bookings, orders and device sales. Read-only. Always scoped to the
 * shop, and the records to the branches (and for technicians, the repairs) this person can already open in the POS.
 */
final class RaEmailCustomerFill
{
    private const ROLES = ['owner', 'manager', 'cashier', 'technician'];

    private static function customers($u)
    {
        abort_unless(RaBusinessEmail::member($u) && in_array($u->ra_role, self::ROLES, true), 403);
        return DB::table('ra_customers')->where('ra_shop_id', $u->ra_shop_id)->whereNull('erased_at')->whereNull('merged_into_id');
    }

    private static function row(object $c): array
    {
        $email = strtolower(trim((string) $c->email));
        return ['id' => (int) $c->id, 'name' => (string) $c->name, 'phone' => (string) ($c->mobile ?: $c->phone),
            'email' => filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : ''];
    }

    /** Newest customers first, or a search by name, phone or email. */
    public static function search($u, string $q): array
    {
        $q = trim(mb_substr($q, 0, 100));
        $rows = self::customers($u)->when($q !== '', function ($w) use ($q) {
            $term = '%'.addcslashes($q, '%_\\').'%';
            $w->where(fn ($s) => $s->where('name', 'like', $term)->orWhere('email', 'like', $term)->orWhere('phone', 'like', $term)->orWhere('mobile', 'like', $term));
        });
        return $rows->orderByDesc('id')->limit(20)->get(['id', 'name', 'email', 'phone', 'mobile'])->map(fn ($c) => self::row($c))->all();
    }

    /** The one saved customer with this address; null when there is none or more than one. */
    public static function byEmail($u, string $email): ?int
    {
        $ids = self::customers($u)->whereRaw('LOWER(TRIM(email)) = ?', [strtolower(trim($email))])->limit(2)->pluck('id');
        return count($ids) === 1 ? (int) $ids[0] : null;
    }

    /** @return array{customer:array, values:array, records:array<int,array{kind:string,label:string,values:array}>} */
    public static function details($u, int $id): array
    {
        $c = self::customers($u)->where('id', $id)->first();
        abort_unless($c, 404);
        $row = self::row($c);
        $records = array_merge(self::repairs($u, $id), $row['email'] !== '' ? self::bookings($u, $row['email']) : [], $row['email'] !== '' ? self::orders($u, $row['email']) : []);
        usort($records, fn ($a, $b) => strcmp($b['at'], $a['at']));
        return ['customer' => $row, 'values' => ['customer_name' => $row['name']],
            'records' => array_map(fn ($r) => ['kind' => str_starts_with($r['label'], 'Repair ') ? 'repair' : 'other', 'label' => $r['label'], 'values' => array_filter($r['values'], fn ($v) => $v !== '')], array_slice($records, 0, 20))];
    }

    private static function money($p): string
    {
        return $p === null ? '' : '£'.number_format(((int) $p) / 100, 2);
    }

    private static function day(?string $d): string
    {
        return $d ? Carbon::parse($d)->format('l j F Y') : '';
    }

    private static function record(string $at, string $label, array $values, int $branch): array
    {
        return ['at' => $at, 'label' => $label.' · '.Carbon::parse($at)->format('j M Y'), 'values' => $values + self::branch($branch)];
    }

    /** The branch the record belongs to. Only used for that record: other emails keep the shop's public details. */
    private static function branch(int $id): array
    {
        static $seen = [];
        $b = $seen[$id] ??= DB::table('ra_branches')->where('id', $id)->first();
        return $b ? ['branch_name' => (string) $b->name, 'branch_phone' => trim((string) $b->phone),
            'opening_hours' => mb_strlen((string) $b->opening_hours) <= 300 && !str_starts_with(trim((string) $b->opening_hours), '{') ? trim((string) $b->opening_hours) : '',
            'branch_address' => implode(', ', array_filter([trim((string) $b->address), trim((string) $b->city), trim((string) $b->postcode)]))] : [];
    }

    private static function repairs($u, int $customer): array
    {
        $branches = RaBranch::availableTo($u)->pluck('id');
        $rows = DB::table('ra_repairs')->where('ra_shop_id', $u->ra_shop_id)->where('ra_customer_id', $customer)->whereIn('ra_branch_id', $branches)
            ->when($u->ra_role === 'technician', fn ($q) => $q->where('assigned_to', $u->id))->orderByDesc('id')->limit(10)->get();
        $lines = Schema::hasTable('ra_repair_booking_lines') && $rows->isNotEmpty()
            ? DB::table('ra_repair_booking_lines')->where('ra_shop_id', $u->ra_shop_id)->whereIn('ra_repair_id', $rows->pluck('id'))->orderBy('line_position')->get()->groupBy('ra_repair_id') : collect();
        return $rows->map(function ($r) use ($lines) {
            $names = ($lines[$r->id] ?? collect())->pluck('repair_name')->filter()->unique()->implode(', ');
            $device = trim($r->device_brand.' '.$r->device_model);
            $ends = app(RaWarrantyCoverage::class)->forRepair($r);
            return self::record((string) $r->created_at, 'Repair RA-R'.$r->id.' · '.$device, [
                'ticket_ref' => 'RA-R'.$r->id, 'device' => $device, 'repair' => $names !== '' ? $names : trim((string) $r->fault),
                'quote_total' => self::money($r->quote_pence), 'eta_date' => self::day($r->due_date),
                'warranty_end_date' => $ends['warranty_days'] > 0 ? self::day($ends['warranty_ends_on']) : '',
            ], (int) $r->ra_branch_id);
        })->all();
    }

    /** Website bookings and repair requests made with the customer's email address. */
    private static function bookings($u, string $email): array
    {
        if ($u->ra_role === 'technician' || !Schema::hasTable('ra_public_repair_requests')) return [];
        // A website booking keeps its chosen visit time on the website request until the shop sets an appointment.
        $visits = $u->ra_role !== 'cashier' && Schema::hasTable('ra_storefront_requests')
            ? StorefrontRequests::visibleTo($u)->where('kind', 'repair')->whereRaw('LOWER(TRIM(customer_email)) = ?', [$email])->orderByDesc('id')->limit(20)->pluck('details', 'reference')
                ->map(fn ($d) => (string) (json_decode((string) $d, true)['visit'] ?? '')) : collect();
        return DB::table('ra_public_repair_requests')->where('ra_shop_id', $u->ra_shop_id)->whereIn('ra_branch_id', RaBranch::availableTo($u)->pluck('id'))
            ->whereRaw('LOWER(TRIM(customer_email)) = ?', [$email])->orderByDesc('id')->limit(10)->get()->map(function ($r) use ($visits) {
                $device = trim($r->device_brand.' '.$r->device_model);
                $when = (string) ($r->appointment_at ?: ($visits[$r->reference] ?? ''));
                $at = preg_match('/^\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}/', $when) ? Carbon::parse($when) : null;
                // The website stores "service | add-ons | where | notes": only the service is wanted here.
                return self::record((string) $r->created_at, 'Booking '.$r->reference.' · '.$device, [
                    'ticket_ref' => (string) $r->reference, 'device' => $device, 'repair' => trim(explode(' | ', (string) $r->issue)[0]),
                    'booking_date' => $at ? $at->format('l j F Y') : '', 'booking_time' => $at ? $at->format('g:ia') : '',
                ], (int) $r->ra_branch_id);
            })->all();
    }

    /** Website orders and devices offered for sale. Access is StorefrontRequests::visibleTo, as in the website inbox. */
    private static function orders($u, string $email): array
    {
        if (!in_array($u->ra_role, ['owner', 'manager', 'cashier'], true) || !Schema::hasTable('ra_storefront_requests')) return [];
        return StorefrontRequests::visibleTo($u)->whereIn('kind', ['buy', 'sell'])->whereRaw('LOWER(TRIM(customer_email)) = ?', [$email])
            ->orderByDesc('id')->limit(10)->get()->map(function ($r) {
                $d = json_decode((string) $r->details, true) ?: [];
                $items = collect($d['items'] ?? [])->reject(fn ($i) => !empty($d['postage_product_id']) && (int) ($i['product_id'] ?? 0) === (int) $d['postage_product_id'])
                    ->map(fn ($i) => ((int) ($i['qty'] ?? 1)).' x '.($i['name'] ?? ''))->implode("\n");
                $values = $r->kind === 'buy'
                    ? ['order_ref' => (string) $r->reference, 'item_list' => $items, 'tracking_ref' => (string) ($d['tracking_reference'] ?? '')]
                    : ['device' => trim(($d['brand'] ?? '').' '.($d['model'] ?? '')), 'valuation_amount' => self::money($r->total_pence)];
                return self::record((string) $r->created_at, ($r->kind === 'buy' ? 'Order ' : 'Device sale ').$r->reference, $values, (int) $r->ra_branch_id);
            })->all();
    }
}
