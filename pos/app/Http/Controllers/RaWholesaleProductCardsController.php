<?php
namespace App\Http\Controllers;

use App\Models\RaShop;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** W67 / W07: read-only, approved and active buyer-visible product detail. */
class RaWholesaleProductCardsController extends Controller
{
    public function show(Request $request, int $id)
    {
        $user = $request->user();
        abort_unless($user && $user->ra_role === 'owner' && $user->ra_status === 'active'
            && !$user->trashed() && $user->ra_shop_id, 403);
        $buyerShop = (int) $user->ra_shop_id;
        abort_unless(RaShop::whereKey($buyerShop)->where('status', 'approved')->exists(), 403);
        foreach (['ra_wholesale_products', 'ra_wholesale_supplier_applications', 'ra_shops'] as $table) {
            abort_unless(Schema::hasTable($table), 503, 'Marketplace dependencies are unavailable.');
        }
        $product = DB::table('ra_wholesale_products as p')
            ->join('ra_wholesale_supplier_applications as a', 'a.ra_shop_id', '=', 'p.ra_shop_id')
            ->join('ra_shops as s', 's.id', '=', 'p.ra_shop_id')
            ->where('p.id', $id)
            ->where('p.ra_shop_id', '!=', $buyerShop)
            ->where('p.status', 'approved')
            ->where('a.status', 'approved')
            ->where('s.status', 'approved')
            ->select('p.id', 'p.ra_shop_id', 'p.name', 'p.sku', 'p.category', 'p.description',
                'p.unit_price', 'p.min_order_quantity', 'p.available_quantity', 'p.lead_time_days',
                's.name as supplier_name')
            ->first();
        abort_unless($product, 404);

        $details = null;
        if (Schema::hasTable('ra_wholesale_product_details')) {
            $details = DB::table('ra_wholesale_product_details')
                ->where('ra_wholesale_product_id', $product->id)
                ->where('ra_shop_id', $product->ra_shop_id)
                ->where('status', 'approved')
                ->first(['compatible_devices', 'condition_grade', 'warranty_days',
                    'warranty_terms', 'technical_notes']);
        }
        // There is no verified product image or VAT tax source in the W27 base schema.
        return view('ra.wholesale.w67-product-details', compact('product', 'details'));
    }
}
