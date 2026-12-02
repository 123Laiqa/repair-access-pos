<?php
namespace App\Http\Controllers;

use App\Models\RaShop;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** W77: Owner clean-sale VOID request workflow. NO reversal or settlement. */
final class RaW77CleanVoidController extends Controller
{
    private function permitted(Request $request): int
    {
        $u = $request->user();
        abort_unless($u && $u->ra_shop_id && $u->ra_status === 'active' && !$u->trashed() && $u->ra_role === 'owner', 403);
        $shop = (int) $u->ra_shop_id;
        abort_unless(RaShop::whereKey($shop)->where('status', 'approved')->exists(), 403);
        return $shop;
    }

    private function stage(): bool
    {
        // Positive staging allowlist. Production source install cannot enable POST by config/env alone.
        $root = realpath(base_path()) ?: '';
        return $root === '/home/phonelabs/ra-v195s-stage/isolated-laravel';
    }

    private function inspect(int $shop, int $id): array
    {
        foreach (['ra_sales','ra_branches','ra_sale_lines','ra_sale_voids','ra_sale_returns','ra_sale_refunds','ra_stock_movements','ra_serial_units'] as $table) {
            abort_unless(Schema::hasTable($table), 503);
        }
        $sale = DB::table('ra_sales')->where('id', $id)->where('ra_shop_id', $shop)->first();
        abort_unless($sale, 404);
        abort_unless(DB::table('ra_branches')->where('id',$sale->ra_branch_id)->where('ra_shop_id',$shop)->where('is_active',true)->exists(), 403);
        $reasons = [];
        if ($sale->status !== 'completed') $reasons[] = 'Sale is not completed';
        if (DB::table('ra_sale_returns')->where('ra_shop_id',$shop)->where('ra_sale_id',$id)->whereNotIn('status',['rejected'])->exists()) $reasons[] = 'Return history exists';
        if (DB::table('ra_sale_refunds')->where('ra_shop_id',$shop)->where('ra_sale_id',$id)->exists()) $reasons[] = 'Refund history exists';
        if (DB::table('ra_sale_voids')->where('ra_shop_id',$shop)->where('ra_sale_id',$id)->exists()) $reasons[] = 'VOID request already exists';
        $lines = DB::table('ra_sale_lines')->where('ra_sale_id',$id)->get();
        if ($lines->isEmpty()) $reasons[] = 'Sale lines missing';
        $expected = [];
        foreach ($lines as $line) {
            $product = (int)$line->ra_product_id;
            $expected[$product] = ($expected[$product] ?? 0) + (int)$line->quantity;
            if ($line->ra_serial_unit_id) {
                $serial = DB::table('ra_serial_units')->where('id',$line->ra_serial_unit_id)->where('ra_shop_id',$shop)->where('ra_branch_id',$sale->ra_branch_id)->first();
                if (!$serial || $serial->status !== 'sold' || (int)$serial->ra_sale_id !== $id || (int)$line->quantity !== 1) $reasons[] = 'Serial state mismatch on line #'.$line->id;
            }
        }
        foreach ($expected as $product=>$quantity) {
            $movement=(int)DB::table('ra_stock_movements')->where('ra_shop_id',$shop)->where('ra_branch_id',$sale->ra_branch_id)->where('ra_sale_id',$id)->where('ra_product_id',$product)->where('reason','sale')->sum('quantity_change');
            if ($movement !== -$quantity) $reasons[] = 'Stock sale movement mismatch for product #'.$product;
            if (DB::table('ra_stock_movements')->where('ra_shop_id',$shop)->where('ra_branch_id',$sale->ra_branch_id)->where('ra_sale_id',$id)->where('ra_product_id',$product)->whereIn('reason',['sale_void','void','sale_reversal'])->exists()) $reasons[] = 'Reversal movement already exists for product #'.$product;
        }
        return [$sale, $reasons];
    }

    public function show(Request $request, int $id)
    {
        $shop=$this->permitted($request);
        [$sale,$reasons]=$this->inspect($shop,$id);
        return view('ra.financial.w77-clean-void', ['sale'=>$sale,'reasons'=>$reasons,'canStagePost'=>$this->stage() && !$reasons]);
    }

    public function request(Request $request, int $id)
    {
        $shop=$this->permitted($request);
        abort_unless($this->stage(), 403, 'VOID request UI writes are restricted to isolated staging.');
        $request->validate(['reason'=>'required|string|min:10|max:1000']);
        [$sale,$reasons]=$this->inspect($shop,$id);
        abort_if(count($reasons)>0,409,'This sale has conflicts. VOID request blocked.');
        // Existing transactional core locks sale and checks returns/refunds and duplicate requests again.
        // FinancialController::requestVoid does NOT reverse stock, serials, VAT, payments or sale status.
        return app(RaFinancialController::class)->requestVoid($request,$id);
    }
}
