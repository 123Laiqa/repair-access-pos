<?php

namespace App\Services;

use App\Models\User;
use App\Support\RaShopFeatures;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Damaged and expired stock (SPT Manchester's request, 22 Dec 2026).
 *
 * An item here is kept on record against its supplier and is never stock the shop can sell:
 * - "customer": brought back by a customer. The sale stays as it was and stock isn't touched.
 * - "shelf": found in the shop's own stock. It comes out of sellable stock once, through the normal stock adjustment.
 * - "return": added by the Returns page when a damaged or faulty item isn't put back into stock.
 * No status puts an item back into stock. Refunds stay on the Returns page.
 */
final class RaDamagedStock
{
    public const FEATURE = 'damaged-stock';
    public const MANAGERS = ['owner', 'manager'];
    private const STAFF = ['owner', 'manager', 'cashier', 'technician', 'staff'];
    public const KINDS = ['damaged' => 'Damaged', 'faulty' => 'Faulty', 'expired' => 'Expired'];
    public const SOURCES = ['customer' => 'Customer brought it back', 'shelf' => 'Our own stock', 'return' => 'Returns page'];
    public const OPEN = ['with_us', 'sent'];
    public const STATUSES = ['with_us' => 'With us', 'sent' => 'Sent to supplier', 'credited' => 'Supplier gave credit', 'replaced' => 'Supplier replaced it',
        'written_off' => 'Written off', 'mistake' => 'Logged by mistake'];

    public function on(int $shop): bool
    {
        return Schema::hasTable('ra_damaged_stock') && RaShopFeatures::allows($shop, self::FEATURE);
    }

    /** @return array{0:int,1:\Illuminate\Support\Collection<int,object>} shop id and the active branches this person works at */
    public function actor(?User $u): array
    {
        if (!$u || !$u->ra_shop_id || $u->ra_status !== 'active' || $u->trashed() || !in_array($u->ra_role, self::STAFF, true)
            || !DB::table('ra_shops')->where('id', $u->ra_shop_id)->where('status', 'approved')->exists()) throw new HttpException(403, 'Not allowed.');
        $shop = (int) $u->ra_shop_id;
        if (!$this->on($shop)) throw new HttpException(403, 'Damaged stock is switched off for this shop.');
        $q = DB::table('ra_branches')->where('ra_shop_id', $shop)->where('is_active', true)->whereNull('deleted_at');
        if ($u->ra_role !== 'owner') $q->whereIn('id', DB::table('ra_branch_user')->where('ra_shop_id', $shop)->where('user_id', $u->id)->select('ra_branch_id'));
        return [$shop, $q->orderBy('name')->get(['id', 'name'])];
    }

    public static function rules(): array
    {
        return ['branch_id' => 'required|integer|min:1', 'product_id' => 'required|integer|min:1', 'quantity' => 'required|integer|min:1|max:10000',
            'kind' => 'required|in:'.implode(',', array_keys(self::KINDS)), 'source' => 'required|in:customer,shelf', 'serial' => 'nullable|string|max:120',
            'supplier_id' => 'nullable|integer|min:1', 'new_supplier' => 'nullable|string|max:180', 'receipt' => 'nullable|string|max:20',
            'note' => 'nullable|string|max:1000', 'request_key' => 'required|uuid'];
    }

    /** Logs one item. Sending the same request twice returns the first record and changes nothing. */
    public function log(User $u, array $d): int
    {
        [$shop, $branches] = $this->actor($u);
        $branch = (int) $d['branch_id'];
        if (!$branches->contains('id', $branch)) throw new HttpException(403, 'You are not assigned to that branch.');
        $manager = in_array($u->ra_role, self::MANAGERS, true);
        if ($d['source'] === 'shelf' && !$manager) throw ValidationException::withMessages(['source' => 'Only an owner or manager can take items out of stock.']);

        return DB::transaction(function () use ($u, $d, $shop, $branch, $manager) {
            // Locking the product first keeps the same order as checkout and makes a double click wait its turn.
            $p = DB::table('ra_products')->where('ra_shop_id', $shop)->where('id', $d['product_id'])->lockForUpdate()->first();
            if (!$p) throw ValidationException::withMessages(['product_id' => 'Choose a product from your shop.']);
            $prior = DB::table('ra_damaged_stock')->where('ra_shop_id', $shop)->where('request_key', $d['request_key'])->first();
            if ($prior) return (int) $prior->id;

            $serial = trim((string) ($d['serial'] ?? '')) ?: null;
            $qty = (int) $d['quantity'];
            if ($p->serialized && ($qty !== 1 || !$serial)) throw ValidationException::withMessages(['serial' => 'Enter the IMEI or serial number, one unit at a time.']);
            if (!$p->serialized) $serial = null;
            if ($serial && self::holdsSerial($shop, $serial)) throw ValidationException::withMessages(['serial' => 'This IMEI or serial number is already on the damaged stock list.']);

            $sale = $d['source'] === 'customer' ? $this->sale($shop, (int) $p->id, (string) ($d['receipt'] ?? ''), $qty, $serial, $branch) : null;
            if ($d['source'] === 'customer' && $serial && DB::table('ra_serial_units')->where('ra_shop_id', $shop)->where('serial', $serial)->where('status', 'in_stock')->exists()) {
                throw ValidationException::withMessages(['serial' => 'This unit is still in your stock. Choose "Our own stock" instead.']);
            }
            if ($d['source'] === 'shelf') {
                try {
                    RaStockCount::adjust($shop, $branch, (int) $u->id, ['product_id' => (int) $p->id, 'change' => -$qty, 'serial' => $serial, 'reason' => 'damage']);
                } catch (ValidationException $e) {
                    throw ValidationException::withMessages([$serial ? 'serial' : 'quantity' => collect($e->errors())->flatten()->first()]);
                }
            }
            $id = DB::table('ra_damaged_stock')->insertGetId(['ra_shop_id' => $shop, 'ra_branch_id' => $branch, 'ra_product_id' => (int) $p->id,
                'ra_po_supplier_id' => $this->supplier($shop, $d['supplier_id'] ?? null, $manager ? ($d['new_supplier'] ?? null) : null),
                'ra_sale_id' => $sale, 'product_name' => $p->name, 'sku' => $p->sku, 'quantity' => $qty, 'serial' => $serial, 'kind' => $d['kind'], 'source' => $d['source'],
                'unit_cost_pence' => (int) $p->cost_pence, 'note' => trim((string) ($d['note'] ?? '')) ?: null, 'request_key' => $d['request_key'],
                'created_by' => $u->id, 'created_at' => now(), 'updated_at' => now()]);
            $this->audit($shop, (int) $u->id, 'damaged_stock.logged', ['id' => $id, 'product_id' => (int) $p->id, 'quantity' => $qty, 'source' => $d['source'], 'branch_id' => $branch]);
            return $id;
        }, 3);
    }

    /** Called inside the Returns page's own transaction. Does nothing while the shop has this switched off. */
    public function fromReturn(User $u, int $shop, int $returnLine, int $branch, int $sale, object $line, int $qty, string $condition, ?string $note): void
    {
        if (!in_array($condition, ['damaged', 'faulty'], true) || !$this->on($shop)) return;
        $serial = $line->ra_serial_unit_id ? DB::table('ra_serial_units')->where('id', $line->ra_serial_unit_id)->where('ra_shop_id', $shop)->value('serial') : null;
        // Already logged at the counter for this sale: link that record instead of counting the item twice.
        $logged = DB::table('ra_damaged_stock')->where('ra_shop_id', $shop)->where('ra_product_id', $line->ra_product_id)->where('source', 'customer')
            ->whereNull('ra_sale_return_line_id')->where('status', '!=', 'mistake')->where('quantity', $qty)
            ->where(fn ($q) => $q->where('ra_sale_id', $sale)->when($serial, fn ($w) => $w->orWhere('serial', $serial)))->lockForUpdate()->value('id');
        if ($logged) {
            DB::table('ra_damaged_stock')->where('id', $logged)->update(['ra_sale_return_line_id' => $returnLine, 'ra_sale_id' => $sale, 'updated_at' => now()]);
            return;
        }
        $id = DB::table('ra_damaged_stock')->insertGetId(['ra_shop_id' => $shop, 'ra_branch_id' => $branch, 'ra_product_id' => (int) $line->ra_product_id,
            'ra_po_supplier_id' => $this->suggestSupplier($shop, (int) $line->ra_product_id, $serial), 'ra_sale_id' => $sale, 'ra_sale_return_line_id' => $returnLine,
            'product_name' => $line->product_name, 'sku' => $line->sku, 'quantity' => $qty, 'serial' => $serial, 'kind' => $condition, 'source' => 'return',
            'unit_cost_pence' => (int) DB::table('ra_products')->where('ra_shop_id', $shop)->where('id', $line->ra_product_id)->value('cost_pence'),
            'note' => $note, 'request_key' => 'return-line-'.$returnLine, 'created_by' => $u->id, 'created_at' => now(), 'updated_at' => now()]);
        $this->audit($shop, (int) $u->id, 'damaged_stock.logged', ['id' => $id, 'product_id' => (int) $line->ra_product_id, 'quantity' => $qty, 'source' => 'return', 'branch_id' => $branch]);
    }

    /** Owners and managers move items along or set their supplier. Never changes stock. Returns how many records changed. */
    public function update(User $u, array $ids, ?string $status, ?int $supplierId, ?string $newSupplier): int
    {
        [$shop, $branches] = $this->actor($u);
        if (!in_array($u->ra_role, self::MANAGERS, true)) throw new HttpException(403, 'Only an owner or manager can change this list.');
        return DB::transaction(function () use ($u, $ids, $status, $supplierId, $newSupplier, $shop, $branches) {
            $set = array_filter(['status' => $status, 'ra_po_supplier_id' => $this->supplier($shop, $supplierId, $newSupplier)]);
            if (!$set) throw ValidationException::withMessages(['status' => 'Choose what to change.']);
            $rows = DB::table('ra_damaged_stock')->where('ra_shop_id', $shop)->whereIn('ra_branch_id', $branches->pluck('id'))->whereIn('id', $ids)->lockForUpdate()->get();
            if ($rows->count() !== count(array_unique($ids))) throw new HttpException(404, 'Not found.');
            // Bringing back a record made by mistake must not list the same unit twice.
            if ($status && $status !== 'mistake') foreach ($rows->where('status', 'mistake')->whereNotNull('serial') as $r) {
                if (self::holdsSerial($shop, $r->serial)) throw ValidationException::withMessages(['status' => $r->serial.' is already on the list in another record.']);
            }
            DB::table('ra_damaged_stock')->whereIn('id', $rows->pluck('id'))->update($set + ['updated_by' => $u->id, 'updated_at' => now()]);
            foreach ($rows as $r) $this->audit($shop, (int) $u->id, 'damaged_stock.updated', ['id' => (int) $r->id, 'from' => ['status' => $r->status, 'ra_po_supplier_id' => $r->ra_po_supplier_id], 'to' => $set]);
            return $rows->count();
        }, 3);
    }

    /** True while a unit is on the list, so the Returns page can't put it back on sale. */
    public static function holdsSerial(int $shop, ?string $serial): bool
    {
        return $serial && Schema::hasTable('ra_damaged_stock')
            && DB::table('ra_damaged_stock')->where('ra_shop_id', $shop)->where('serial', $serial)->where('status', '!=', 'mistake')->exists();
    }

    public function suppliers(int $shop)
    {
        return DB::table('ra_po_suppliers')->where('ra_shop_id', $shop)->orderBy('name')->limit(1000)->get(['id', 'name', 'email', 'phone']);
    }

    /** The supplier this product (or this exact unit) last arrived from on a purchase order, else the one it was last logged against. */
    public function suggestSupplier(int $shop, int $product, ?string $serial = null): ?int
    {
        $q = fn () => DB::table('ra_goods_receipts as g')->join('ra_purchase_orders as o', 'o.id', '=', 'g.ra_purchase_order_id')
            ->where('g.ra_shop_id', $shop)->where('o.ra_shop_id', $shop)->where('g.ra_product_id', $product)->orderByDesc('g.id');
        $id = ($serial ? $q()->where('g.serial', $serial)->value('o.ra_po_supplier_id') : null) ?? $q()->value('o.ra_po_supplier_id')
            ?? DB::table('ra_damaged_stock')->where('ra_shop_id', $shop)->where('ra_product_id', $product)->whereNotNull('ra_po_supplier_id')->orderByDesc('id')->value('ra_po_supplier_id');
        return $id ? (int) $id : null;
    }

    public function products(User $u, string $q): array
    {
        [$shop] = $this->actor($u);
        $like = '%'.addcslashes($q, '%_\\').'%';
        return DB::table('ra_products')->where('ra_shop_id', $shop)
            ->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('sku', 'like', $like)->orWhere('barcode', $q))
            ->orderByDesc('is_active')->orderBy('name')->limit(12)->get(['id', 'name', 'sku', 'serialized'])
            ->map(fn ($p) => ['id' => (int) $p->id, 'name' => $p->name, 'sku' => $p->sku, 'tracked' => (bool) $p->serialized, 'supplier_id' => $this->suggestSupplier($shop, (int) $p->id)])->all();
    }

    /** Records this person may see. $supplier: null = all, 0 = supplier not set. $status: 'open', 'all' or one status. */
    public function query(User $u, ?int $supplier = null, string $status = 'open')
    {
        [$shop, $branches] = $this->actor($u);
        return DB::table('ra_damaged_stock as d')->leftJoin('ra_po_suppliers as s', fn ($j) => $j->on('s.id', '=', 'd.ra_po_supplier_id')->where('s.ra_shop_id', $shop))
            ->join('ra_branches as b', 'b.id', '=', 'd.ra_branch_id')->leftJoin('users as u', 'u.id', '=', 'd.created_by')
            ->where('d.ra_shop_id', $shop)->whereIn('d.ra_branch_id', $branches->pluck('id'))
            ->when($supplier !== null, fn ($q) => $supplier ? $q->where('d.ra_po_supplier_id', $supplier) : $q->whereNull('d.ra_po_supplier_id'))
            ->when($status === 'open', fn ($q) => $q->whereIn('d.status', self::OPEN))->when(isset(self::STATUSES[$status]), fn ($q) => $q->where('d.status', $status))
            ->select('d.*', 's.name as supplier', 'b.name as branch', 'u.name as logged_by');
    }

    /** Open items per supplier: how many units, and their cost for owners and managers. */
    public function bySupplier(User $u)
    {
        return $this->query($u)->reorder()->select('d.ra_po_supplier_id', 's.name as supplier', 's.email', 's.phone')
            ->selectRaw('SUM(d.quantity) as units, SUM(d.quantity * d.unit_cost_pence) as cost_pence, MIN(d.created_at) as oldest')
            ->selectRaw("SUM(CASE WHEN d.status = 'sent' THEN d.quantity ELSE 0 END) as sent")
            ->groupBy('d.ra_po_supplier_id', 's.name', 's.email', 's.phone')->orderByDesc('units')->get();
    }

    public function forApp(User $u, int $branch): array
    {
        return $this->query($u)->where('d.ra_branch_id', $branch)->orderByDesc('d.id')->limit(100)->get()->map(fn ($r) => ['id' => (int) $r->id, 'name' => $r->product_name,
            'sku' => $r->sku, 'quantity' => (int) $r->quantity, 'serial' => $r->serial, 'kind' => self::KINDS[$r->kind] ?? $r->kind, 'supplier' => $r->supplier,
            'status' => self::STATUSES[$r->status] ?? $r->status, 'note' => $r->note, 'logged_at' => \Illuminate\Support\Carbon::parse($r->created_at)->toIso8601String()])->all();
    }

    private function supplier(int $shop, $id, ?string $new): ?int
    {
        if ($new = trim((string) $new)) {
            $found = DB::table('ra_po_suppliers')->where('ra_shop_id', $shop)->whereRaw('LOWER(name) = ?', [mb_strtolower($new)])->value('id');
            return (int) ($found ?: DB::table('ra_po_suppliers')->insertGetId(['ra_shop_id' => $shop, 'name' => $new, 'created_at' => now(), 'updated_at' => now()]));
        }
        if (!$id) return null;
        if (!DB::table('ra_po_suppliers')->where('ra_shop_id', $shop)->where('id', $id)->exists()) throw ValidationException::withMessages(['supplier_id' => 'Choose one of your suppliers.']);
        return (int) $id;
    }

    /** Optional receipt number: it must be this shop's sale of this product, and no more than was sold on it. */
    private function sale(int $shop, int $product, string $receipt, int $qty, ?string $serial, int $branch): ?int
    {
        $receipt = trim($receipt);
        if ($receipt === '') {
            return $serial ? (DB::table('ra_serial_units')->where('ra_shop_id', $shop)->where('ra_product_id', $product)->where('serial', $serial)->value('ra_sale_id') ?: null) : null;
        }
        $id = preg_match('/^(?:RA-)?0*(\d{1,10})$/i', $receipt, $m) ? (int) $m[1] : 0;
        $sold = $id ? (int) DB::table('ra_sale_lines as l')->join('ra_sales as s', 's.id', '=', 'l.ra_sale_id')->where('s.ra_shop_id', $shop)->where('s.id', $id)
            ->where('s.ra_branch_id', $branch)->where('l.ra_product_id', $product)->sum('l.quantity') : 0;
        if (!$sold) throw ValidationException::withMessages(['receipt' => 'That receipt at this branch doesn\'t have this product on it. Check the number, or leave it empty.']);
        $already = (int) DB::table('ra_damaged_stock')->where('ra_shop_id', $shop)->where('ra_sale_id', $id)->where('ra_product_id', $product)->where('status', '!=', 'mistake')->sum('quantity');
        if ($already + $qty > $sold) throw ValidationException::withMessages(['quantity' => "Only $sold sold on that receipt".($already ? ", and $already already logged." : '.')]);
        return $id;
    }

    private function audit(int $shop, int $user, string $action, array $details): void
    {
        DB::table('ra_audit_logs')->insert(['ra_shop_id' => $shop, 'actor_id' => $user, 'action' => $action, 'details' => json_encode($details), 'created_at' => now(), 'updated_at' => now()]);
    }
}
