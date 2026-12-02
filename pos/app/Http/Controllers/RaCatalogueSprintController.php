<?php
namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

/** Read-only inspection of existing K01–K10 catalogue features. Never changes data. */
final class RaCatalogueSprintController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        abort_unless($user && $user->ra_status === 'active' && !$user->trashed()
            && $user->ra_shop_id && in_array($user->ra_role, ['owner','manager'], true), 403);
        $shopId = (int) $user->ra_shop_id;
        abort_unless(DB::table('ra_shops')->where('id', $shopId)->where('status', 'approved')->exists(), 403);

        $definitions = [
            ['id'=>'K01','name'=>'Shared categories and subcategories','route'=>'ra.category.manager','table'=>'ra_catalog_categories','acceptance'=>'Create and reuse a same-shop category without cross-tenant access'],
            ['id'=>'K02','name'=>'Category name and parent editing','route'=>'ra.category.manager','table'=>'ra_catalog_categories','acceptance'=>'Edit both fields safely; reject circular/self-parent links'],
            ['id'=>'K03','name'=>'Category Junk / restore / protected delete','route'=>'ra.category.manager','table'=>'ra_category_junk','acceptance'=>'Restore and dependency-safe owner-only purge'],
            ['id'=>'K04','name'=>'Unified All Junk','route'=>'ra.junk.index','table'=>'ra_category_junk','acceptance'=>'All five module junk types filter and restore correctly'],
            ['id'=>'K05','name'=>'Device Type / Brand / Model library','route'=>'ra.catalog2.library','table'=>'ra_catalog_devices','acceptance'=>'Shared hierarchy, same-shop model links, no duplicates'],
            ['id'=>'K06','name'=>'Catalogue images / media','route'=>'ra.catalog2.category.images','table'=>'ra_catalog_media','acceptance'=>'Image upload, private tenant-only delivery, safe deletion'],
            ['id'=>'K07','name'=>'Buy From Us & retail junk','route'=>'ra.retail.index','table'=>'ra_catalog_product_details','acceptance'=>'Product create/edit, stock and trash/restore with correct shop'],
            ['id'=>'K08','name'=>'Sell To Us valuations & junk','route'=>'ra.sell.index','table'=>'ra_sell_valuations','acceptance'=>'Device valuation create/edit and separate junk/restore'],
            ['id'=>'K09','name'=>'Repair services / junk','route'=>'ra.catalog2.repairs','table'=>'ra_repair_services','acceptance'=>'Repair type and model prices, inactive/junk/restore'],
            ['id'=>'K10','name'=>'Accessories management & junk','route'=>'ra.accessory.manage','table'=>'ra_accessory_junk','acceptance'=>'Accessories create/edit and safe junk/restore'],
        ];
        $rows = [];
        foreach ($definitions as $module) {
            $exists = Schema::hasTable($module['table']);
            $hasScope = $exists && Schema::hasColumn($module['table'], 'ra_shop_id');
            $registered = Route::has($module['route']);
            $count = null;
            if ($hasScope) {
                try { $count = DB::table($module['table'])->where('ra_shop_id', $shopId)->count(); }
                catch (\Throwable $e) { $count = null; }
            }
            $rows[] = array_merge($module, [
                'route_ready'=>$registered,
                'table_ready'=>$exists,
                'tenant_column'=>$hasScope,
                'row_count'=>$count,
                'href'=>$registered ? route($module['route']) : null,
            ]);
        }
        return view('ra.catalog.k_sprint_review', ['rows'=>$rows]);
    }
}
