<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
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
        $products = $query->orderBy('id')->paginate(100)->withQueryString();
        $ids = collect($products->items())->pluck('id');
        $stock = DB::table('ra_stocks')->where('ra_shop_id', $shop)->whereIn('ra_product_id', $ids)->whereIn('ra_branch_id', $branches->pluck('id'))
            ->get(['ra_product_id', 'ra_branch_id', 'quantity'])->groupBy('ra_product_id');
        $models = Schema::hasTable('ra_catalog_product_details') ? DB::table('ra_catalog_product_details as d')->leftJoin('ra_catalog_devices as c', 'c.id', '=', 'd.device_id')
            ->where('d.ra_shop_id', $shop)->whereIn('d.product_id', $ids)->get(['d.product_id', 'c.device_type', 'c.brand', 'c.model'])->keyBy('product_id') : collect();
        $categories = DB::table('ra_products')->where('ra_shop_id', $shop)->whereNotNull('category')->distinct()->orderBy('category')->pluck('category');
        $label = fn (string $c) => self::LABELS[$c] ?? ucfirst(str_replace('_', ' ', preg_replace('/_(pence|bps)$/', '', $c)));
        return view('ra.operations.products_bulk', compact('products', 'cols', 'stock', 'models', 'branches', 'categories', 'q', 'category', 'label'));
    }
}
