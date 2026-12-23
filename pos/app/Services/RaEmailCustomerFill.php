<?php

namespace App\Services;

use App\Models\RaBranch;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Compose email > "Choose a customer" (owner, 23 Dec call): find a saved customer and return the values the email
 * templates use, from that customer's own repairs, bookings, orders, till sales, returns and devices sold to the shop
 * (and, for the supplier templates, a supplier's purchase orders and returns). Read-only. Always scoped to the
 * shop, and the records to the branches (and for technicians, the repairs) this person can already open in the POS.
 */
final class RaEmailCustomerFill
{
    private const ROLES = ['owner', 'manager', 'cashier', 'technician'];

    private static function customers($u)
    {
        abort_unless(RaBusinessEmail::member($u) && in_array($u->ra_role, self::ROLES, true), 403);
        return DB::table('ra_customers')->where('ra_shop_id', $u->ra_shop_id)->whereNull('erased_at')->whereNull('merged_into_id')
            // The shared "walk-in" record belongs to many different people: never offer it.
            ->when(Schema::hasTable('ra_counter_walk_in_customers'), fn ($q) => $q->whereNotIn('id',
                DB::table('ra_counter_walk_in_customers')->where('ra_shop_id', $u->ra_shop_id)->whereNotNull('ra_customer_id')->select('ra_customer_id')));
    }

    /** Suppliers, for the supplier templates: owners and managers only, as on Purchase orders. */
    private static function suppliers($u)
    {
        abort_unless(RaBusinessEmail::member($u) && in_array($u->ra_role, ['owner', 'manager'], true) && Schema::hasTable('ra_po_suppliers'), 403);
        return DB::table('ra_po_suppliers')->where('ra_shop_id', $u->ra_shop_id);
    }

    public static function searchSuppliers($u, string $q): array
    {
        if (!in_array($u->ra_role, ['owner', 'manager'], true) || !Schema::hasTable('ra_po_suppliers')) return [];
        $q = trim(mb_substr($q, 0, 100));
        $term = '%'.addcslashes($q, '%_\\').'%';
        return self::suppliers($u)->when($q !== '', fn ($w) => $w->where(fn ($s) => $s->where('name', 'like', $term)->orWhere('email', 'like', $term)->orWhere('phone', 'like', $term)))
            ->orderBy('name')->limit(10)->get(['id', 'name', 'email', 'phone'])->map(fn ($c) => ['supplier' => true] + self::row($c))->all();
    }

    /** A supplier with their purchase orders and returns. */
    public static function supplier($u, int $id): array
    {
        $c = self::suppliers($u)->where('id', $id)->first();
        abort_unless($c, 404);
        $orders = DB::table('ra_purchase_orders')->where('ra_shop_id', $u->ra_shop_id)->where('ra_po_supplier_id', $id)
            ->whereIn('ra_branch_id', RaBranch::availableTo($u)->pluck('id'))->orderByDesc('id')->limit(10)->get();
        $lines = DB::table('ra_purchase_order_lines')->whereIn('ra_purchase_order_id', $orders->pluck('id'))->orderBy('id')->get()->groupBy('ra_purchase_order_id');
        $records = [];
        foreach ($orders as $o) {
            $ref = trim((string) $o->reference) !== '' ? (string) $o->reference : 'PO-'.$o->id;
            $values = ['po_ref' => $ref, 'eta_date' => self::day($o->expected_delivery_on ?? null), 'item_list' => self::items($lines[$o->id] ?? [], 'product_name')];
            $records[] = self::record((string) $o->created_at, 'suppliers', 'Purchase order '.$ref, $values, (int) $o->ra_branch_id);
            if (!Schema::hasTable('ra_supplier_rmas')) continue;
            foreach (DB::table('ra_supplier_rmas as r')->leftJoin('ra_products as p', 'p.id', '=', 'r.ra_product_id')->where('r.ra_shop_id', $u->ra_shop_id)
                ->where('r.ra_purchase_order_id', $o->id)->orderByDesc('r.id')->limit(5)->get(['r.id', 'r.quantity', 'r.created_at', 'p.name']) as $m) {
                $records[] = self::record((string) $m->created_at, 'suppliers', 'Return RMA-'.$m->id.' for '.$ref,
                    ['return_ref' => 'RMA-'.$m->id, 'item_list' => $m->quantity.' x '.$m->name] + $values, (int) $o->ra_branch_id);
            }
        }
        return self::result(['supplier' => true] + self::row($c), ['supplier_name' => (string) $c->name], $records);
    }

    private static function items(iterable $lines, string $name): string
    {
        $out = [];
        foreach ($lines as $l) $out[] = ((int) $l->quantity).' x '.$l->{$name};
        return implode("\n", $out);
    }

    private static function row(object $c): array
    {
        $email = strtolower(trim((string) $c->email));
        return ['id' => (int) $c->id, 'name' => (string) $c->name, 'phone' => (string) (($c->mobile ?? null) ?: $c->phone),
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
        $online = $row['email'] !== '' ? array_merge(self::bookings($u, $row['email']), self::orders($u, $row['email'])) : [];
        return self::result($row, ['customer_name' => $row['name']], array_merge(self::repairs($u, $id), $online, self::sales($u, $id, array_column($online, 'sale')), self::bought($u, $id)));
    }

    /** Newest records first. `kind` is the template category a record suits best. */
    private static function result(array $row, array $values, array $records): array
    {
        usort($records, fn ($a, $b) => strcmp($b['at'], $a['at']));
        return ['customer' => $row, 'values' => $values, 'records' => array_map(fn ($r) => ['kind' => $r['kind'], 'label' => $r['label'],
            'values' => array_filter($r['values'], fn ($v) => $v !== '')], array_slice($records, 0, 25))];
    }

    private static function money($p): string
    {
        return $p === null ? '' : '£'.number_format(((int) $p) / 100, 2);
    }

    private static function day(?string $d): string
    {
        return $d ? Carbon::parse($d)->format('l j F Y') : '';
    }

    private static function record(string $at, string $kind, string $label, array $values, int $branch, ?int $sale = null): array
    {
        return ['at' => $at, 'kind' => $kind, 'sale' => $sale, 'label' => $label.' · '.Carbon::parse($at)->format('j M Y'), 'values' => $values + self::branch($branch)];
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
            return self::record((string) $r->created_at, 'repairs', 'Repair RA-R'.$r->id.' · '.$device, [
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
                return self::record((string) $r->created_at, 'repairs', 'Booking '.$r->reference.' · '.$device, [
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
                return self::record((string) $r->created_at, $r->kind === 'buy' ? 'sales' : 'buyback', ($r->kind === 'buy' ? 'Order ' : 'Device offered to you ').$r->reference, $values, (int) $r->ra_branch_id,
                    isset($d['collection_sale_id']) ? (int) $d['collection_sale_id'] : null);
            })->all();
    }

    /** Sales at the till and their returns. A sale made by collecting a website order is already listed as that order. */
    private static function sales($u, int $customer, array $skip): array
    {
        if (!in_array($u->ra_role, ['owner', 'manager', 'cashier'], true)) return [];
        $sales = DB::table('ra_sales')->where('ra_shop_id', $u->ra_shop_id)->where('ra_customer_id', $customer)->where('status', 'completed')
            ->whereIn('ra_branch_id', RaBranch::availableTo($u)->pluck('id'))->whereNotIn('id', array_filter($skip))->orderByDesc('id')->limit(10)->get();
        if ($sales->isEmpty()) return [];
        $ids = $sales->pluck('id');
        $lines = DB::table('ra_sale_lines')->whereIn('ra_sale_id', $ids)->orderBy('id')->get()->groupBy('ra_sale_id');
        $post = Schema::hasTable('ra_royal_mail_sale_shipments') ? DB::table('ra_royal_mail_sale_shipments')->whereIn('ra_sale_id', $ids)->pluck('tracking_number', 'ra_sale_id') : collect();
        $returns = DB::table('ra_sale_returns')->where('ra_shop_id', $u->ra_shop_id)->whereIn('ra_sale_id', $ids)->where('status', '!=', 'rejected')->orderByDesc('id')->get();
        $back = DB::table('ra_sale_return_lines as r')->join('ra_sale_lines as l', 'l.id', '=', 'r.ra_sale_line_id')->whereIn('r.ra_sale_return_id', $returns->pluck('id'))
            ->get(['r.ra_sale_return_id', 'r.quantity', 'l.product_name'])->groupBy('ra_sale_return_id');
        $out = $values = [];
        foreach ($sales as $s) {
            $l = $lines[$s->id] ?? collect();
            $ref = \App\Support\RaReturnsNavigation::receipt((int) $s->id);
            $values[$s->id] = ['order_ref' => $ref, 'item_list' => self::items($l, 'product_name'), 'tracking_ref' => (string) ($post[$s->id] ?? ''),
                'device' => count($l) === 1 ? (string) $l[0]->product_name : ''];
            $out[] = self::record((string) $s->created_at, 'sales', 'Sale '.$ref, $values[$s->id], (int) $s->ra_branch_id);
        }
        foreach ($returns as $r) {
            $out[] = self::record((string) $r->created_at, 'sales', 'Return #'.$r->id.' for '.$values[$r->ra_sale_id]['order_ref'],
                ['return_ref' => '#'.$r->id, 'item_list' => self::items($back[$r->id] ?? [], 'product_name')] + $values[$r->ra_sale_id], (int) $r->ra_branch_id);
        }
        return $out;
    }

    /** Devices the shop bought from this customer over the counter. */
    private static function bought($u, int $customer): array
    {
        if (!in_array($u->ra_role, ['owner', 'manager', 'cashier'], true) || !Schema::hasTable('ra_catalog_buy_intakes')) return [];
        return DB::table('ra_catalog_buy_intakes as b')->join('ra_products as p', 'p.id', '=', 'b.product_id')->where('b.ra_shop_id', $u->ra_shop_id)->where('b.customer_id', $customer)
            ->whereIn('b.ra_branch_id', RaBranch::availableTo($u)->pluck('id'))->orderByDesc('b.id')->limit(10)->get(['b.id', 'b.created_at', 'b.acquisition_pence', 'b.ra_branch_id', 'p.name'])
            ->map(fn ($b) => self::record((string) $b->created_at, 'buyback', 'Bought from customer · '.$b->name,
                ['device' => (string) $b->name, 'valuation_amount' => self::money($b->acquisition_pence)], (int) $b->ra_branch_id))->all();
    }
}
