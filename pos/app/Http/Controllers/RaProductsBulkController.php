<?php

namespace App\Http\Controllers;

use App\Services\RaStockCount;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Stock > Products > Bulk edit (owner, 19 Dec call): every product column on one full-width, spreadsheet-style page,
 * with the price grid's narrow, resizable columns. This first step shows the columns; what can be changed in bulk
 * follows the owner's detailed instructions, still to come. Owners and managers of their own shop only.
 */
class RaProductsBulkController extends RaOperationsController
{
    /** Columns never shown (internal keys, or not useful in a sheet). */
    private const HIDDEN = ['id', 'ra_shop_id', 'created_at', 'updated_at', 'deleted_at'];
    private const LABELS = ['sku' => 'SKU', 'vat_bps' => 'VAT %', 'is_active' => 'Active', 'serialized' => 'Tracks IMEI/serial'];

    public function index(Request $r)
    {
        $shop = $this->member($r, ['owner', 'manager']);
        $branches = $this->branches($r, ['owner', 'manager']);
        $cols = array_values(array_diff(Schema::getColumnListing('ra_products'), self::HIDDEN));
        usort($cols, fn ($a, $b) => (array_search($a, ['sku', 'name', 'category', 'price_pence', 'cost_pence']) === false ? 99 : array_search($a, ['sku', 'name', 'category', 'price_pence', 'cost_pence']))
            <=> (array_search($b, ['sku', 'name', 'category', 'price_pence', 'cost_pence']) === false ? 99 : array_search($b, ['sku', 'name', 'category', 'price_pence', 'cost_pence'])));
        $q = mb_substr(trim((string) $r->query('q', '')), 0, 100);
        $category = mb_substr(trim((string) $r->query('category', '')), 0, 100);
        $query = DB::table('ra_products')->where('ra_shop_id', $shop)
            ->when($q !== '', fn ($w) => $w->where(fn ($s) => $s->where('name', 'like', "%$q%")->orWhere('sku', 'like', "%$q%")->orWhere('barcode', 'like', "%$q%")))
            ->when($category !== '', fn ($w) => $w->where('category', $category));
        \App\Support\RaProductDeviceFilter::apply($query, $shop, $r);
        $deviceFilter = \App\Support\RaProductDeviceFilter::options($shop);
        $products = $query->orderBy('id')->paginate(100)->withQueryString();
        $ids = collect($products->items())->pluck('id');
        $stock = DB::table('ra_stocks')->where('ra_shop_id', $shop)->whereIn('ra_product_id', $ids)->whereIn('ra_branch_id', $branches->pluck('id'))
            ->get(['ra_product_id', 'ra_branch_id', 'quantity'])->groupBy('ra_product_id');
        $categories = DB::table('ra_products')->where('ra_shop_id', $shop)->whereNotNull('category')->distinct()->orderBy('category')->pluck('category');
        if (config('ra_product_review.enabled')) {
            $history = RaProductReviewController::reviews($r, $shop)
                ->where(fn ($w) => $w->whereNull('branch_id')->orWhereIn('branch_id', $branches->pluck('id')))
                ->whereNotNull('applied_at')->latest('applied_at')->limit(10)->get();
            return view('ra.operations.product_selection', compact('products', 'branches', 'stock', 'categories', 'deviceFilter', 'q', 'category', 'history'));
        }
        $models = Schema::hasTable('ra_catalog_product_details') ? DB::table('ra_catalog_product_details as d')->leftJoin('ra_catalog_devices as c', 'c.id', '=', 'd.device_id')
            ->where('d.ra_shop_id', $shop)->whereIn('d.product_id', $ids)->get(['d.product_id', 'c.device_type', 'c.brand', 'c.model'])->keyBy('product_id') : collect();
        $label = fn (string $c) => self::LABELS[$c] ?? ucfirst(str_replace('_', ' ', preg_replace('/_(pence|bps)$/', '', $c)));
        $editable = array_values(array_intersect(self::EDIT, Schema::getColumnListing('ra_products')));
        $fillable = collect($editable)->mapWithKeys(fn ($c) => [$c => $label($c)])->all();
        $cell = fn (string $c, $v) => self::show($c, $v);
        return view('ra.operations.products_bulk', compact('products', 'cols', 'stock', 'models', 'branches', 'categories', 'q', 'category', 'label', 'deviceFilter', 'editable', 'fillable', 'cell'));
    }

    /** Columns that can be changed from the grid (owner, 19 Dec call: "editable. Bulk edit option."). */
    private const EDIT = ['name', 'sku', 'category', 'barcode', 'price_pence', 'cost_pence', 'is_active'];

    /** How a value appears in an editable cell; the same text comes back as "orig" to detect changes made meanwhile. */
    public static function show(string $col, $v): string
    {
        if ($v === null) return '';
        if (str_ends_with($col, '_pence')) return number_format(((int) $v) / 100, 2, '.', '');
        if ($col === 'is_active') return $v ? 'Yes' : 'No';
        return (string) $v;
    }

    /** One product cell: [new value, null] or [null, message]. */
    private static function parse(int $shop, int $id, string $col, string $value): array
    {
        $value = trim($value); $bad = fn (string $m) => [null, $m];
        switch ($col) {
            case 'name': return $value === '' ? $bad('A product needs a name.') : [mb_substr($value, 0, 180), null];
            case 'sku':
                if ($value === '') return $bad('A product needs a SKU.');
                if (mb_strlen($value) > 100) return $bad('SKU is too long.');
                return DB::table('ra_products')->where('ra_shop_id', $shop)->where('sku', $value)->where('id', '!=', $id)->exists() ? $bad('Another product already uses this SKU.') : [$value, null];
            case 'category': return [$value === '' ? null : mb_substr($value, 0, 100), null];
            case 'barcode': return [$value === '' ? null : mb_substr($value, 0, 120), null];
            case 'price_pence': case 'cost_pence':
                return preg_match('/^£?\d{1,7}(\.\d{1,2})?$/u', $value) ? [(int) round((float) ltrim($value, '£') * 100), null] : $bad('Enter an amount like 12.50.');
            case 'is_active':
                $l = mb_strtolower($value);
                return in_array($l, ['yes', 'y', '1', 'true', 'on'], true) ? [true, null] : (in_array($l, ['no', 'n', '0', 'false', 'off'], true) ? [false, null] : $bad('Enter Yes or No.'));
        }
        return $bad('This column cannot be changed here.');
    }

    private static function changes(Request $r): Collection
    {
        $d = $r->validate(['changes' => 'required|array|min:1|max:2000', 'changes.*.row' => 'required|string|max:40', 'changes.*.col' => 'required|string|max:40',
            'changes.*.value' => 'present|nullable|string|max:200', 'changes.*.orig' => 'present|nullable|string|max:200']);
        return collect($d['changes'])->map(fn ($c) => ['row' => (string) $c['row'], 'col' => (string) $c['col'], 'value' => (string) ($c['value'] ?? ''), 'orig' => (string) ($c['orig'] ?? '')]);
    }

    /** Saves product cells one by one; a cell someone else changed since the page loaded is not overwritten. */
    private function saveProductCell(int $shop, array $c, array &$saved, array &$errors): void
    {
        $id = (int) $c['row']; $col = $c['col'];
        if (!in_array($col, self::EDIT, true) || !Schema::hasColumn('ra_products', $col)) { $errors[] = $c + ['message' => 'This column cannot be changed here.']; return; }
        $p = DB::table('ra_products')->where('ra_shop_id', $shop)->where('id', $id)->first();
        if (!$p) { $errors[] = $c + ['message' => 'Product not found in your shop.']; return; }
        $now = self::show($col, $p->$col);
        if ($now !== $c['orig']) { $errors[] = $c + ['message' => 'Changed by someone else since you opened the page (now "'.$now.'"). Reload to see it.']; return; }
        [$v, $err] = self::parse($shop, $id, $col, $c['value']);
        if ($err !== null) { $errors[] = $c + ['message' => $err]; return; }
        DB::table('ra_products')->where('ra_shop_id', $shop)->where('id', $id)->update([$col => $v, 'updated_at' => now()]);
        $saved[] = ['row' => $c['row'], 'col' => $col];
    }

    private function auditBulk(Request $r, int $shop, string $what, array $saved): void
    {
        if ($saved && Schema::hasTable('ra_audit_logs')) DB::table('ra_audit_logs')->insert(['ra_shop_id' => $shop, 'actor_id' => $r->user()->id, 'action' => $what,
            'details' => json_encode(['cells' => count($saved), 'columns' => array_values(array_unique(array_column($saved, 'col')))]), 'created_at' => now(), 'updated_at' => now()]);
    }

    public function save(Request $r)
    {
        $shop = $this->member($r, ['owner', 'manager']);
        abort_if(config('ra_product_review.enabled'), 409, 'Reload Products to review changes first.');
        $saved = []; $errors = [];
        foreach (self::changes($r) as $c) $this->saveProductCell($shop, $c, $saved, $errors);
        $this->auditBulk($r, $shop, 'products.bulk_edit', $saved);
        return response()->json(['saved' => $saved, 'errors' => $errors], $saved || !$errors ? 200 : 422);
    }

    /** Stock > Inventory as a grid (owner, 19 Dec call): sale price, then quantity, box and row per branch, all editable. */
    public function inventory(Request $r)
    {
        $shop = $this->member($r, ['owner', 'manager']);
        $branches = $this->branches($r, ['owner', 'manager']);
        $q = mb_substr(trim((string) $r->query('q', '')), 0, 100);
        $query = DB::table('ra_products')->where('ra_shop_id', $shop)
            ->when($q !== '', fn ($w) => $w->where(fn ($s) => $s->where('name', 'like', "%$q%")->orWhere('sku', 'like', "%$q%")->orWhere('barcode', 'like', "%$q%")));
        \App\Support\RaProductDeviceFilter::apply($query, $shop, $r);
        $deviceFilter = \App\Support\RaProductDeviceFilter::options($shop);
        $products = $query->orderBy('name')->orderBy('id')->paginate(100)->withQueryString();
        $ids = collect($products->items())->pluck('id');
        $stock = DB::table('ra_stocks')->where('ra_shop_id', $shop)->whereIn('ra_product_id', $ids)->whereIn('ra_branch_id', $branches->pluck('id'))
            ->get(['ra_product_id', 'ra_branch_id', 'quantity', 'box_number', 'row_number'])->groupBy('ra_product_id')->map(fn ($g) => $g->keyBy('ra_branch_id'));
        $models = Schema::hasTable('ra_catalog_product_details') ? DB::table('ra_catalog_product_details as d')->leftJoin('ra_catalog_devices as c', 'c.id', '=', 'd.device_id')
            ->where('d.ra_shop_id', $shop)->whereIn('d.product_id', $ids)->get(['d.product_id', 'c.device_type', 'c.brand', 'c.model'])->keyBy('product_id') : collect();
        $fillable = ['price_pence' => 'Sale price'];
        foreach ($branches as $b) { $fillable['q:'.$b->id] = 'Quantity: '.$b->name; $fillable['box:'.$b->id] = 'Box: '.$b->name; $fillable['row:'.$b->id] = 'Row: '.$b->name; }
        return view('ra.operations.inventory_grid', compact('products', 'branches', 'stock', 'models', 'q', 'deviceFilter', 'fillable'));
    }

    public function inventorySave(Request $r)
    {
        $shop = $this->member($r, ['owner', 'manager']);
        $branches = $this->branches($r, ['owner', 'manager'])->keyBy('id');
        $saved = []; $errors = [];
        foreach (self::changes($r) as $c) {
            if ($c['col'] === 'price_pence') { $this->saveProductCell($shop, $c, $saved, $errors); continue; }
            if (!preg_match('/^(q|box|row):(\d{1,10})$/', $c['col'], $m)) { $errors[] = $c + ['message' => 'This column cannot be changed here.']; continue; }
            $branch = (int) $m[2]; $id = (int) $c['row'];
            if (!$branches->has($branch)) { $errors[] = $c + ['message' => 'Branch is unavailable or not assigned to you.']; continue; }
            $p = DB::table('ra_products')->where('ra_shop_id', $shop)->where('id', $id)->first();
            if (!$p) { $errors[] = $c + ['message' => 'Product not found in your shop.']; continue; }
            $row = DB::table('ra_stocks')->where('ra_shop_id', $shop)->where('ra_branch_id', $branch)->where('ra_product_id', $id)->first();
            if ($m[1] === 'q') {
                if ($p->serialized) { $errors[] = $c + ['message' => 'Tracks IMEI/serial: change it one unit at a time on the Inventory page.']; continue; }
                $value = trim($c['value']);
                if (!preg_match('/^\d{1,6}$/', $value)) { $errors[] = $c + ['message' => 'Enter a whole number, 0 or more.']; continue; }
                $old = (int) ($row->quantity ?? 0);
                if ((string) $old !== trim($c['orig'])) { $errors[] = $c + ['message' => 'Stock changed since you opened the page (now '.$old.'). Reload to see it.']; continue; }
                if ((int) $value === $old) { $saved[] = ['row' => $c['row'], 'col' => $c['col']]; continue; }
                try {
                    RaStockCount::adjust($shop, $branch, (int) $r->user()->id, ['product_id' => $id, 'change' => (int) $value - $old, 'reason' => 'correction', 'expected_quantity' => $old]);
                    $saved[] = ['row' => $c['row'], 'col' => $c['col']];
                } catch (ValidationException $e) { $errors[] = $c + ['message' => collect($e->errors())->flatten()->first() ?: 'Not saved.']; }
                continue;
            }
            $field = $m[1] === 'box' ? 'box_number' : 'row_number';
            if ((string) ($row->$field ?? '') !== $c['orig']) { $errors[] = $c + ['message' => 'Changed since you opened the page (now "'.($row->$field ?? '').'"). Reload to see it.']; continue; }
            $v = mb_substr(trim($c['value']), 0, 40);
            DB::table('ra_stocks')->insertOrIgnore(['ra_shop_id' => $shop, 'ra_branch_id' => $branch, 'ra_product_id' => $id, 'quantity' => 0, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('ra_stocks')->where('ra_shop_id', $shop)->where('ra_branch_id', $branch)->where('ra_product_id', $id)->update([$field => $v === '' ? null : $v, 'updated_at' => now()]);
            $saved[] = ['row' => $c['row'], 'col' => $c['col']];
        }
        $this->auditBulk($r, $shop, 'inventory.bulk_edit', $saved);
        return response()->json(['saved' => $saved, 'errors' => $errors], $saved || !$errors ? 200 : 422);
    }
}
