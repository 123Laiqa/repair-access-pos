<?php

namespace App\Services;

use App\Models\User;
use App\Support\RaShopFeatures;
use Illuminate\Support\Facades\DB;

/**
 * POS staff mobile pilot (Q-MOB-1 to Q-MOB-3): the read screens and the one write
 * (repair status) behind the staff app. Everything is scoped to the session's shop and
 * its active branch, which must be one of the person's assigned branches. One shop per
 * staff account in the pilot, so there is no shop switcher. No offline writes.
 */
class RaMobileStaffPilot
{
    public const STATUS_LABELS = ['pending' => 'Booked in', 'diagnosing' => 'Diagnosing', 'awaiting_approval' => 'Awaiting approval',
        'waiting_approval' => 'Awaiting approval', 'waiting_parts' => 'Waiting for parts', 'in_progress' => 'In progress', 'ready' => 'Ready',
        'completed' => 'Completed', 'collected' => 'Collected', 'cancelled' => 'Cancelled'];
    /** Statuses the phone may set. Collection keeps its verified handover on the web (W84). */
    public const SETTABLE = ['pending', 'diagnosing', 'waiting_approval', 'waiting_parts', 'in_progress', 'ready', 'completed', 'cancelled'];
    private const OPEN = ['pending', 'diagnosing', 'awaiting_approval', 'waiting_approval', 'waiting_parts', 'in_progress'];

    public function __construct(private RaMobileStaff $staff) {}

    /** The active branch id, or null when none is chosen or it is no longer assigned. */
    public function branch(User $u, object $s): ?int
    {
        $id = (int) $s->active_branch_id;
        return $id && in_array($id, array_column($this->staff->branches($u), 'id'), true) ? $id : null;
    }

    public function repairsEnabled(User $u): bool
    {
        return (bool) (RaShopFeatures::states((int) $u->ra_shop_id)['retail-repairs']['enabled'] ?? true);
    }

    /** Home figures for the active branch. Money only for owners and managers; the app hides it until tapped. */
    public function home(User $u, int $branchId): array
    {
        $shop = (int) $u->ra_shop_id;
        $today = now()->startOfDay();
        $repairs = DB::table('ra_repairs')->where('ra_shop_id', $shop)->where('ra_branch_id', $branchId);
        if ($u->ra_role === 'technician') $repairs->where('assigned_to', $u->id);
        $open = (clone $repairs)->whereIn('status', self::OPEN)->count();
        $out = [
            'branch_id' => $branchId,
            'repairs' => [
                'open' => $open,
                'ready' => (clone $repairs)->where('status', 'ready')->count(),
                'waiting_parts' => (clone $repairs)->where('status', 'waiting_parts')->count(),
                'due_today' => (clone $repairs)->whereIn('status', self::OPEN)->whereDate('due_date', '<=', $today->toDateString())->count(),
            ],
        ];
        if ($u->ra_role !== 'technician') {
            $sales = DB::table('ra_sales')->where('ra_shop_id', $shop)->where('ra_branch_id', $branchId)->where('created_at', '>=', $today)->where('status', 'completed');
            $out['sales_today'] = ['count' => (clone $sales)->count()];
            if (in_array($u->ra_role, ['owner', 'manager'], true)) $out['sales_today']['total_pence'] = (int) (clone $sales)->sum('total_pence');
            $out['low_stock'] = DB::table('ra_stocks as s')->join('ra_products as p', 'p.id', '=', 's.ra_product_id')
                ->where('s.ra_shop_id', $shop)->where('s.ra_branch_id', $branchId)->where('p.is_active', true)->where('s.quantity', '<=', 2)->count();
        }
        return $out;
    }

    public function repairs(User $u, int $branchId, ?string $q, ?string $filter): array
    {
        $rows = DB::table('ra_repairs as r')->leftJoin('ra_customers as c', 'c.id', '=', 'r.ra_customer_id')->leftJoin('users as a', 'a.id', '=', 'r.assigned_to')
            ->where('r.ra_shop_id', $u->ra_shop_id)->where('r.ra_branch_id', $branchId);
        if ($u->ra_role === 'technician') $rows->where('r.assigned_to', $u->id);
        if ($filter === 'open') $rows->whereIn('r.status', self::OPEN);
        elseif ($filter === 'ready') $rows->where('r.status', 'ready');
        elseif ($filter === 'all') { /* everything */ }
        else $rows->whereNotIn('r.status', ['collected', 'cancelled']);
        if ($q = trim((string) $q)) {
            $like = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $q).'%';
            $rows->where(fn ($w) => $w->where('r.device_model', 'like', $like)->orWhere('r.device_brand', 'like', $like)->orWhere('r.imei_serial', 'like', $like)
                ->orWhere('c.name', 'like', $like)->orWhere('r.slug', 'like', $like)->orWhere('r.id', ctype_digit(ltrim($q, '#')) ? (int) ltrim($q, '#') : 0));
        }
        return $rows->orderByRaw("CASE r.status WHEN 'ready' THEN 0 ELSE 1 END")->orderByDesc('r.id')->limit(50)
            ->get(['r.id', 'r.device_brand', 'r.device_model', 'r.status', 'r.due_date', 'r.created_at', 'c.name as customer', 'a.name as assignee'])
            ->map(fn ($r) => ['id' => (int) $r->id, 'ticket' => '#'.$r->id, 'device' => trim($r->device_brand.' '.$r->device_model), 'status' => $r->status,
                'status_label' => self::STATUS_LABELS[$r->status] ?? $r->status, 'due_date' => $r->due_date, 'customer' => $this->firstName($r->customer),
                'assignee' => $r->assignee, 'booked_at' => \Illuminate\Support\Carbon::parse($r->created_at)->toIso8601String()])->all();
    }

    public function repair(User $u, int $branchId, int $id): ?array
    {
        $r = DB::table('ra_repairs as r')->leftJoin('ra_customers as c', 'c.id', '=', 'r.ra_customer_id')->leftJoin('users as a', 'a.id', '=', 'r.assigned_to')
            ->where('r.ra_shop_id', $u->ra_shop_id)->where('r.ra_branch_id', $branchId)->where('r.id', $id)
            ->first(['r.*', 'c.name as customer', 'a.name as assignee']);
        if (!$r || ($u->ra_role === 'technician' && (int) $r->assigned_to !== (int) $u->id)) return null;
        $events = DB::table('ra_repair_events as e')->leftJoin('users as u', 'u.id', '=', 'e.user_id')->where('e.ra_repair_id', $r->id)
            ->orderByDesc('e.id')->limit(30)->get(['e.old_status', 'e.new_status', 'e.note', 'e.created_at', 'u.name'])
            ->map(fn ($e) => ['from' => $e->old_status, 'to' => $e->new_status, 'to_label' => self::STATUS_LABELS[$e->new_status] ?? $e->new_status,
                'note' => $e->note, 'by' => $e->name, 'at' => \Illuminate\Support\Carbon::parse($e->created_at)->toIso8601String()])->all();
        $canChange = $u->ra_role !== 'technician' || (int) $r->assigned_to === (int) $u->id;
        return ['id' => (int) $r->id, 'ticket' => '#'.$r->id, 'device' => trim($r->device_brand.' '.$r->device_model), 'imei_serial' => $r->imei_serial,
            'fault' => $r->fault, 'status' => $r->status, 'status_label' => self::STATUS_LABELS[$r->status] ?? $r->status, 'due_date' => $r->due_date,
            'customer' => $this->firstName($r->customer), 'assignee' => $r->assignee,
            'quote_pence' => in_array($u->ra_role, ['owner', 'manager', 'cashier'], true) ? (int) $r->quote_pence : null,
            'next_statuses' => $canChange ? array_values(array_diff(self::SETTABLE, [$r->status])) : [], 'events' => $events];
    }

    /** Stock lookup at the active branch by name, SKU, barcode, or an IMEI/serial on a repair is not included: products only. */
    public function stock(User $u, int $branchId, string $q): array
    {
        $q = trim($q);
        if (mb_strlen($q) < 2) return [];
        $like = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $q).'%';
        $qty = DB::table('ra_stocks')->where('ra_shop_id', $u->ra_shop_id)->where('ra_branch_id', $branchId)->pluck('quantity', 'ra_product_id');
        $showCost = in_array($u->ra_role, ['owner', 'manager'], true);
        return DB::table('ra_products')->where('ra_shop_id', $u->ra_shop_id)->where('is_active', true)
            ->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('sku', 'like', $like)->orWhere('barcode', $q))
            ->orderBy('name')->limit(40)->get(['id', 'name', 'sku', 'barcode', 'price_pence', 'cost_pence', 'serialized', 'category'])
            ->map(fn ($p) => array_filter(['id' => (int) $p->id, 'name' => $p->name, 'sku' => $p->sku, 'barcode' => $p->barcode, 'category' => $p->category,
                'price_pence' => (int) $p->price_pence, 'cost_pence' => $showCost ? (int) $p->cost_pence : null, 'tracked' => (bool) $p->serialized,
                'branch_quantity' => (int) ($qty[$p->id] ?? 0)], fn ($v) => $v !== null))->all();
    }

    /** Why the till would refuse this basket, or null. Read before a card is charged; the till checks everything again when the sale is recorded. */
    public function cannotSell(User $u, int $branchId, array $items, int $amount): ?string
    {
        $shop = (int) $u->ra_shop_id;
        $products = DB::table('ra_products')->where('ra_shop_id', $shop)->where('is_active', true)->whereIn('id', array_column($items, 'product_id'))->get()->keyBy('id');
        $total = 0; $seen = []; $want = []; $own = Phones\PhoneTill::own($shop, $items);
        foreach ($items as $n => $i) {
            if (!$p = $products->get($i['product_id'])) return 'An item is no longer for sale.';
            if (isset($own[$n]) && $own[$n] !== (int) $p->price_pence) return trim((string) $i['serial']).' has its own price, £'.number_format($own[$n] / 100, 2).'. Sell it on the till.';
            $total += (int) $p->price_pence * (int) $i['quantity'];
            $want[$p->id] = ($want[$p->id] ?? 0) + (int) $i['quantity'];
            if (!$p->serialized) continue;
            $serial = trim((string) ($i['serial'] ?? ''));
            if ($serial === '') return 'Enter the IMEI or serial number for '.$p->name.'.';
            if ((int) $i['quantity'] !== 1 || isset($seen[mb_strtoupper($serial)])) return 'Each phone needs its own line and IMEI.';
            $seen[mb_strtoupper($serial)] = true;
            if (!DB::table('ra_serial_units')->where('ra_shop_id', $shop)->where('ra_branch_id', $branchId)->where('ra_product_id', $p->id)->where('serial', $serial)->where('status', 'in_stock')->exists()) return $serial.' is not in stock at this branch.';
        }
        foreach ($want as $id => $n) {
            $have = (int) DB::table('ra_stocks')->where('ra_shop_id', $shop)->where('ra_branch_id', $branchId)->where('ra_product_id', $id)->sum('quantity');
            if ($have < $n) return 'Only '.$have.' of '.$products[$id]->name.' at this branch.';
        }
        try { RaTradeLines::assertAllowed($shop, $products->values()); } catch (\Illuminate\Validation\ValidationException $e) { return $e->getMessage(); }
        return $total === $amount ? null : 'A price has changed. Take the items out and add them again.';
    }

    /** Staff see the customer's first name only on the phone; the full record stays on the web POS. */
    private function firstName(?string $name): ?string
    {
        return $name ? strtok(trim($name), ' ') : null;
    }
}
