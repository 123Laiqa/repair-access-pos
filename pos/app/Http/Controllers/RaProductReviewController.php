<?php

namespace App\Http\Controllers;

use App\Services\RaStockCount;
use App\Support\RaStockRequestHolds;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class RaProductReviewController extends RaOperationsController
{
    private const ROLES = ['owner', 'manager'];

    private function scopeShop(Request $request): int
    {
        abort_unless(config('ra_product_review.enabled'), 404);

        return $this->member($request, self::ROLES);
    }

    public static function reviews(Request $request, int $shop)
    {
        return DB::table('ra_product_reviews')->where('ra_shop_id', $shop)->where('actor_id', $request->user()->id);
    }

    private function check(bool $valid, string $message): void
    {
        if (! $valid) {
            throw ValidationException::withMessages(['review' => $message]);
        }
    }

    private function category(int $shop, string $value): string
    {
        $valid = DB::table('ra_products')->where('ra_shop_id', $shop)->where('category', $value)
            ->pluck('category')->containsStrict($value);
        $this->check($valid && ! preg_match('/[[:cntrl:]]/', $value), 'Choose an existing category in this shop.');

        return $value;
    }

    // Read the complete records under lock. Include the latest movement even when
    // two stock changes return to the same quantity within a single second.
    private function snapshot(int $shop, int $id, string $field, ?int $branch): array
    {
        $product = DB::table('ra_products')->where('ra_shop_id', $shop)->where('id', $id)->lockForUpdate()->first();
        $this->check($product && $product->is_active, 'Select active products from this shop.');
        $stock = $movement = null;
        if ($branch !== null) {
            $this->check(! $product->serialized, 'Adjust serialised products individually.');
            $scope = ['ra_shop_id' => $shop, 'ra_branch_id' => $branch, 'ra_product_id' => $id];
            $stock = DB::table('ra_stocks')->where($scope)->lockForUpdate()->first();
            $this->check($stock !== null, 'Select products with an existing stock record at this branch.');
            $movement = DB::table('ra_stock_movements')->where($scope)->latest('id')->lockForUpdate()->value('id');
        }

        return [
            'id' => $id, 'sku' => $product->sku, 'name' => $product->name,
            'old' => $stock ? (int) $stock->quantity : $product->$field,
            'version' => hash('sha256', json_encode([$product, $stock, $movement], JSON_THROW_ON_ERROR)),
        ];
    }

    public function preview(Request $request)
    {
        $shop = $this->scopeShop($request);
        $data = $request->validate([
            'ids' => 'required|array|list|min:1|max:100',
            'ids.*' => 'required|integer|min:1|distinct',
            'field' => 'required|in:price_pence,category,quantity',
            'price' => ['required_if:field,price_pence', 'nullable', 'string', 'regex:/^[0-9]{1,7}(\.[0-9]{1,2})?$/D'],
            'category' => 'required_if:field,category|nullable|string|max:100',
            'quantity' => ['required_if:field,quantity', 'nullable', 'regex:/^[0-9]{1,6}$/D'],
            'branch' => 'required_if:field,quantity|nullable|integer|min:1',
        ]);
        $field = $data['field'];
        $branch = $field === 'quantity' ? (int) $this->branch($request, (int) $data['branch'], self::ROLES)->id : null;
        $value = match ($field) {
            'price_pence' => (int) round((float) $data['price'] * 100),
            'quantity' => (int) $data['quantity'],
            'category' => $this->category($shop, $data['category']),
        };
        $ids = array_map('intval', $data['ids']);
        sort($ids, SORT_NUMERIC);
        $review = (string) Str::uuid();
        DB::transaction(function () use ($shop, $request, $review, $field, $branch, $ids, $value) {
            $changes = [];
            foreach ($ids as $id) {
                $row = $this->snapshot($shop, $id, $field, $branch);
                if ($branch && $value < $row['old']) {
                    $reserved = DB::table('ra_stripe_stock_reservations')->where([
                        'ra_shop_id' => $shop, 'ra_branch_id' => $branch, 'ra_product_id' => $id, 'status' => 'reserved',
                    ])->sum('quantity') + RaStockRequestHolds::held($shop, $branch, $id);
                    $this->check($value >= $reserved, 'The new quantity would remove reserved stock.');
                }
                if ((string) $row['old'] !== (string) $value) {
                    $changes[] = $row + ['new' => $value];
                }
            }
            $this->check(count($changes) > 0, 'The selected products already have this value.');
            DB::table('ra_product_reviews')->insert([
                'id' => $review, 'ra_shop_id' => $shop, 'actor_id' => $request->user()->id,
                'branch_id' => $branch, 'field' => $field, 'changes' => json_encode($changes, JSON_THROW_ON_ERROR),
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }, 3);

        return redirect()->route('ra.products.review.receipt', $review);
    }

    public function reviewReceipt(Request $request, string $review)
    {
        $shop = $this->scopeShop($request);
        $batch = self::reviews($request, $shop)->where('id', $review)->firstOrFail();
        $branch = $batch->branch_id ? $this->branch($request, $batch->branch_id, self::ROLES) : null;
        $changes = json_decode($batch->changes, true, flags: JSON_THROW_ON_ERROR);

        return view('ra.operations.product_receipt', compact('batch', 'branch', 'changes'));
    }

    public function commit(Request $request, string $review)
    {
        $shop = $this->scopeShop($request);
        $action = $request->validate(['action' => 'required|in:apply,undo', 'confirm' => 'accepted'])['action'];
        $undo = $action === 'undo';
        DB::transaction(function () use ($request, $review, $shop, $undo, $action) {
            $query = self::reviews($request, $shop)->where('id', $review);
            $batch = $query->lockForUpdate()->firstOrFail();
            $branch = $batch->branch_id;
            if ($branch) {
                $this->branch($request, $branch, self::ROLES);
            }
            if ($undo ? $batch->undone_at : $batch->applied_at) {
                return;
            }
            $this->check(! $undo || $batch->applied_at, 'This preview has not been applied.');
            $this->check($undo || now()->subMinutes(15)->lt($batch->created_at), 'Preview expired. Start again.');
            $changes = json_decode($batch->changes, true, flags: JSON_THROW_ON_ERROR);
            $field = $batch->field;
            if (! $undo && $field === 'category') {
                $this->category($shop, $changes[0]['new']);
            }
            $actor = (int) $request->user()->id;
            foreach ($changes as $i => $row) {
                $id = $row['id'];
                $current = $this->snapshot($shop, $id, $field, $branch);
                $this->check($current['version'] === $row[$undo ? 'after' : 'version'],
                    'A record changed. Nothing was saved. Start a fresh review.');
                $target = $row[$undo ? 'old' : 'new'];
                if ($branch) {
                    RaStockCount::adjust($shop, $branch, $actor, [
                        'product_id' => $id, 'change' => $target - $current['old'],
                        'expected_quantity' => $current['old'], 'reason' => 'correction',
                    ]);
                } else {
                    DB::table('ra_products')->where('ra_shop_id', $shop)->where('id', $id)
                        ->update([$field => $target, 'updated_at' => now()]);
                }
                if (! $undo) {
                    $changes[$i]['after'] = $this->snapshot($shop, $id, $field, $branch)['version'];
                }
            }
            $query->update([($undo ? 'undone_at' : 'applied_at') => now(), 'updated_at' => now(),
                'changes' => json_encode($changes, JSON_THROW_ON_ERROR)]);
            DB::table('ra_audit_logs')->insert([
                'ra_shop_id' => $shop, 'actor_id' => $actor, 'action' => 'products.review.'.$action,
                'details' => json_encode(['review' => $review, 'field' => $field, 'count' => count($changes)]),
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }, 3);

        return redirect()->route('ra.products.review.receipt', $review);
    }
}
