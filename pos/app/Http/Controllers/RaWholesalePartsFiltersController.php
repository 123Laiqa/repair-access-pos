<?php
namespace App\Http\Controllers;

use App\Models\RaShop;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

/** W65 / W05: safe read-only Parts discovery. Search terms are NOT verified device-fit metadata. */
class RaWholesalePartsFiltersController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        abort_unless($user && $user->ra_role === 'owner' && $user->ra_status === 'active'
            && !$user->trashed() && $user->ra_shop_id, 403);
        $shop = (int) $user->ra_shop_id;
        abort_unless(RaShop::whereKey($shop)->where('status', 'approved')->exists(), 403);
        foreach (['ra_wholesale_products', 'ra_wholesale_supplier_applications', 'ra_shops'] as $table) {
            abort_unless(Schema::hasTable($table), 503, 'Wholesale prerequisites missing');
        }

        $data = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'brand' => ['nullable', 'string', 'max:60'],
            'model' => ['nullable', 'string', 'max:80'],
            'part_type' => ['nullable', 'string', 'max:80'],
            'grade' => ['nullable', Rule::in(['new', 'a', 'b', 'c', 'refurbished', 'used', 'not_applicable'])],
            'min_price' => ['nullable', 'numeric', 'min:0', 'max:999999.99'],
            'max_price' => ['nullable', 'numeric', 'min:0', 'max:999999.99'],
            'available' => ['nullable', Rule::in(['1'])],
            'sort' => ['nullable', Rule::in(['newest', 'price_low', 'price_high', 'stock_high', 'name'])],
            'page' => ['nullable', 'integer', 'min:1', 'max:100000'],
        ]);
        if (isset($data['min_price'], $data['max_price']) && (float) $data['min_price'] > (float) $data['max_price']) {
            return back()->withInput()->withErrors(['max_price' => 'Maximum price must not be below minimum price.']);
        }
        $hasDetails = Schema::hasTable('ra_wholesale_product_details');
        $query = DB::table('ra_wholesale_products as p')
            ->join('ra_wholesale_supplier_applications as a', 'a.ra_shop_id', '=', 'p.ra_shop_id')
            ->join('ra_shops as s', 's.id', '=', 'p.ra_shop_id')
            ->where('p.status', 'approved')
            ->where('p.category', 'parts')
            ->where('a.status', 'approved')
            ->where('s.status', 'approved')
            ->where('p.ra_shop_id', '!=', $shop);
        if ($hasDetails) {
            $query->leftJoin('ra_wholesale_product_details as d', function ($join) {
                $join->on('d.ra_wholesale_product_id', '=', 'p.id')->where('d.status', '=', 'approved');
            });
        }
        $like = static function ($value) { return '%'.str_replace(['%', '_', '\\'], ['\\%', '\\_', '\\\\'], trim((string) $value)).'%'; };
        if (!empty($data['q'])) {
            $needle = $like($data['q']);
            $query->where(function ($sub) use ($needle) {
                $sub->where('p.name', 'like', $needle)->orWhere('p.sku', 'like', $needle)->orWhere('s.name', 'like', $needle);
            });
        }
        foreach (['brand', 'model'] as $field) {
            if (!empty($data[$field])) {
                $needle = $like($data[$field]);
                $query->where(function ($sub) use ($needle, $hasDetails) {
                    $sub->where('p.name', 'like', $needle)->orWhere('p.description', 'like', $needle);
                    if ($hasDetails) $sub->orWhere('d.compatible_devices', 'like', $needle);
                });
            }
        }
        if (!empty($data['part_type'])) {
            $needle = $like($data['part_type']);
            $query->where(function ($sub) use ($needle) {
                $sub->where('p.name', 'like', $needle)->orWhere('p.description', 'like', $needle);
            });
        }
        if (!empty($data['grade'])) {
            if ($hasDetails) $query->whereRaw('LOWER(d.condition_grade) = ?', [$data['grade']]);
            else $query->whereRaw('1=0'); // Grade is never inferred from unverified text.
        }
        if (isset($data['min_price'])) $query->where('p.unit_price', '>=', $data['min_price']);
        if (isset($data['max_price'])) $query->where('p.unit_price', '<=', $data['max_price']);
        if (($data['available'] ?? null) === '1') $query->where('p.available_quantity', '>', 0);
        $query->select('p.id', 'p.name', 'p.sku', 'p.description', 'p.unit_price', 'p.available_quantity',
            'p.min_order_quantity', 'p.lead_time_days', 's.name as supplier_name');
        if ($hasDetails) $query->addSelect('d.condition_grade', 'd.compatible_devices');
        else $query->selectRaw('NULL as condition_grade, NULL as compatible_devices');
        switch ($data['sort'] ?? 'newest') {
            case 'price_low': $query->orderBy('p.unit_price')->orderBy('p.id'); break;
            case 'price_high': $query->orderByDesc('p.unit_price')->orderByDesc('p.id'); break;
            case 'stock_high': $query->orderByDesc('p.available_quantity')->orderByDesc('p.id'); break;
            case 'name': $query->orderBy('p.name')->orderBy('p.id'); break;
            default: $query->orderByDesc('p.id');
        }
        $products = $query->paginate(18)->withQueryString();
        $filters = array_merge(['q'=>'', 'brand'=>'', 'model'=>'', 'part_type'=>'', 'grade'=>'',
            'min_price'=>'', 'max_price'=>'', 'available'=>'', 'sort'=>'newest'], $data);
        return view('ra.wholesale.w65-parts-filters', compact('products', 'filters', 'hasDetails'));
    }
}
