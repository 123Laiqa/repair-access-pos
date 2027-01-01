<?php

namespace App\Http\Controllers;

use App\Models\{RaBranch, RaShop};
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class RaRetailCartLookupController extends Controller
{
    private const LIMIT = 20;

    public function __invoke(Request $request)
    {
        $data = $request->validate([
            'branch_id' => 'required|integer|min:1',
            'q' => ['required', 'string', 'max:180', 'regex:/\A[^\x00-\x1F\x7F]+\z/u'],
            'mode' => ['sometimes', 'string', Rule::in(['search', 'scan'])],
            'channel' => ['nullable', 'string', Rule::in(['buy', 'accessories'])],
        ]);
        $term = trim($data['q']);
        validator(['q' => $term], ['q' => 'required|string|max:180'])->validate();
        $branchId = (int) $data['branch_id'];
        $mode = $data['mode'] ?? 'search';
        $channel = $data['channel'] ?? null;

        // One read snapshot keeps displayed stock and reservations consistent.
        // This lookup never reserves stock or authorizes the eventual sale.
        $payload = DB::transaction(function () use ($request, $branchId, $term, $mode, $channel) {
            $shopId = $this->access($request, $branchId);
            // A phone with two IMEIs is found by either; the reply still carries what was typed.
            $serial = \App\Services\RaScanStock::serial($shopId, $term);
            $base = $this->products($shopId, $branchId, $channel)
                ->selectRaw('CASE WHEN p.sku = ? THEN 1 ELSE 0 END AS matches_sku', [$term])
                ->selectRaw('CASE WHEN p.barcode = ? THEN 1 ELSE 0 END AS matches_barcode', [$term]);

            // Identifiers use the same whole-field equality as existing stock
            // and scanner routes. Never normalize away leading zeros or guess
            // an identifier from a partial product-name match.
            $exactProducts = (clone $base)
                ->where(fn ($query) => $query->where('p.sku', $term)->orWhere('p.barcode', $term))
                ->orderBy('p.name')->orderBy('p.id')->limit(self::LIMIT + 1)->get()->keyBy('id');
            $exactSerials = (clone $base)
                ->join('ra_serial_units as u', function ($join) use ($shopId, $branchId) {
                    $join->on('u.ra_product_id', '=', 'p.id')
                        ->where('u.ra_shop_id', $shopId)->where('u.ra_branch_id', $branchId);
                })
                ->where('p.serialized', true)->where('u.serial', $serial)
                ->addSelect('u.id as matched_serial_id', 'u.serial as matched_serial', 'u.status as matched_serial_status')
                ->orderBy('p.name')->orderBy('p.id')->limit(self::LIMIT + 1)->get();
            foreach ($exactSerials as $row) {
                // A SKU/barcode and serial identifying the same product are
                // one choice, with the exact unit's availability retained.
                $exactProducts->put($row->id, $row);
            }
            $exact = $exactProducts->isNotEmpty();
            $candidates = $exactProducts->values();
            if (!$exact && $mode === 'search' && mb_strlen($term) >= 2) {
                // An explicit non-backslash escape works on SQLite and MariaDB
                // without treating percent/underscore in input as wildcards.
                $literal = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $term);
                $pattern = '%'.$literal.'%';
                $candidates = (clone $base)->where(function ($query) use ($pattern) {
                    $query->whereRaw("p.name LIKE ? ESCAPE '!'", [$pattern])
                        ->orWhereRaw("p.sku LIKE ? ESCAPE '!'", [$pattern])
                        ->orWhereRaw("p.barcode LIKE ? ESCAPE '!'", [$pattern]);
                })->orderBy('p.name')->orderBy('p.id')->limit(self::LIMIT + 1)->get();
            }
            $count = $candidates->count();
            $candidates = $candidates->sortBy([
                ['name', 'asc'], ['id', 'asc'],
            ])->take(self::LIMIT)->values();
            $items = $this->items($candidates, $shopId, $branchId, $exact);

            return [
                'branch_id' => $branchId, 'query' => $term, 'channel' => $channel, 'mode' => $mode,
                'result' => $count === 0 ? 'none' : ($exact ? ($count === 1 ? 'exact' : 'ambiguous') : 'results'),
                'has_more' => $count > self::LIMIT, 'items' => $items,
            ];
        });

        return response()->json($payload)->header('Cache-Control', 'private, no-store');
    }

    private function access(Request $request, int $branchId): int
    {
        $user = $request->user();
        abort_unless($user && $user->ra_shop_id && $user->ra_status === 'active' && !$user->trashed()
            && in_array($user->ra_role, ['owner', 'manager', 'cashier'], true), 403);
        $shopId = (int) $user->ra_shop_id;
        abort_unless(RaShop::whereKey($shopId)->where('status', 'approved')->exists(), 403);
        $branch = RaBranch::where('ra_shop_id', $shopId)->whereKey($branchId)->where('is_active', true);
        if ($user->ra_role !== 'owner') {
            $branch->whereHas('employees', fn ($query) => $query->where('users.id', $user->id)
                ->where('ra_branch_user.ra_shop_id', $shopId));
        }
        abort_unless($branch->exists(), 403, 'Branch is unavailable or not assigned to you.');
        return $shopId;
    }

    private function products(int $shopId, int $branchId, ?string $channel): Builder
    {
        $query = DB::table('ra_products as p')->leftJoin('ra_stocks as s', function ($join) use ($shopId, $branchId) {
            $join->on('s.ra_product_id', '=', 'p.id')->where('s.ra_shop_id', $shopId)->where('s.ra_branch_id', $branchId);
        })->where('p.ra_shop_id', $shopId)->where('p.is_active', true)
            ->select('p.id', 'p.name', 'p.sku', 'p.price_pence', 'p.serialized')
            ->selectRaw('COALESCE(s.quantity, 0) AS physical_quantity');
        if ($channel !== null) {
            $query->whereExists(function ($details) use ($shopId, $channel) {
                $details->selectRaw('1')->from('ra_catalog_product_details as d')
                    ->whereColumn('d.product_id', 'p.id')->where('d.ra_shop_id', $shopId)->where('d.channel', $channel);
            });
        }
        return $query;
    }

    private function items($candidates, int $shopId, int $branchId, bool $exact): array
    {
        if ($candidates->isEmpty()) return [];
        $productIds = $candidates->pluck('id')->all();
        // Retain holds until their existing workflow releases them. A GET does
        // not expire reservations merely because their timestamp has elapsed.
        $holds = DB::table('ra_stripe_stock_reservations')->where('ra_shop_id', $shopId)
            ->where('ra_branch_id', $branchId)->whereIn('ra_product_id', $productIds)->where('status', 'reserved')
            ->select('ra_product_id')->selectRaw('SUM(quantity) AS held')->groupBy('ra_product_id')->get()->keyBy('ra_product_id');
        $serializedIds = $candidates->filter(fn ($row) => (bool) $row->serialized)->pluck('id')->all();
        $serialCounts = collect();
        if ($serializedIds) {
            $serialCounts = DB::table('ra_serial_units as u')->where('u.ra_shop_id', $shopId)
                ->where('u.ra_branch_id', $branchId)->whereIn('u.ra_product_id', $serializedIds)->where('u.status', 'in_stock')
                ->whereNotExists(function ($reserved) {
                    $reserved->selectRaw('1')->from('ra_stripe_stock_reservations as r')
                        ->whereColumn('r.ra_shop_id', 'u.ra_shop_id')->whereColumn('r.ra_branch_id', 'u.ra_branch_id')
                        ->whereColumn('r.ra_product_id', 'u.ra_product_id')->whereColumn('r.serial', 'u.serial')
                        ->where('r.status', 'reserved');
                })->select('u.ra_product_id')->selectRaw('COUNT(*) AS available')
                ->groupBy('u.ra_product_id')->get()->keyBy('ra_product_id');
        }
        $matchedSerialIds = $candidates->pluck('matched_serial_id')->filter()->values()->all();
        $heldSerialIds = [];
        if ($matchedSerialIds) {
            $heldSerialIds = DB::table('ra_serial_units as u')->join('ra_stripe_stock_reservations as r', function ($join) {
                $join->on('r.ra_shop_id', '=', 'u.ra_shop_id')->on('r.ra_branch_id', '=', 'u.ra_branch_id')
                    ->on('r.ra_product_id', '=', 'u.ra_product_id')->on('r.serial', '=', 'u.serial');
            })->where('u.ra_shop_id', $shopId)->where('u.ra_branch_id', $branchId)->whereIn('u.id', $matchedSerialIds)
                ->where('r.status', 'reserved')->distinct()->pluck('u.id')->map(fn ($id) => (int) $id)->all();
        }

        $serials = $candidates->pluck('matched_serial')->filter()->all();
        $own = $serials && \App\Services\Phones\GridPhones::on($shopId) ? \App\Services\Phones\PhoneTill::prices($shopId, $serials) : [];
        $requestHolds = \App\Support\RaStockRequestHolds::byProductBranch((int) $shopId, [(int) $branchId], $productIds);
        return $candidates->map(function ($row) use ($holds, $requestHolds, $branchId, $serialCounts, $heldSerialIds, $exact, $own) {
            $physical = max(0, (int) $row->physical_quantity);
            $held = max(0, (int) ($holds->get($row->id)->held ?? 0) + ($requestHolds[$row->id.':'.$branchId] ?? 0));
            $available = max(0, $physical - $held);
            $reason = $available < 1 ? ($physical > 0 && $held >= $physical ? 'reserved' : 'no_stock') : null;
            if ((bool) $row->serialized) {
                $available = min($available, (int) ($serialCounts->get($row->id)->available ?? 0));
                if ($available < 1 && $reason === null) $reason = 'serial_unavailable';
            }
            if (isset($row->matched_serial_id)) {
                if ($row->matched_serial_status !== 'in_stock') $reason = 'serial_unavailable';
                elseif (in_array((int) $row->matched_serial_id, $heldSerialIds, true)) $reason = 'reserved';
            }
            $matches = [];
            if ($exact) {
                if ($row->matches_sku) $matches[] = 'sku';
                if ($row->matches_barcode) $matches[] = 'barcode';
                if (isset($row->matched_serial_id)) $matches[] = 'serial';
            } else $matches[] = 'text';
            return [
                'product_id' => (int) $row->id, 'name' => $row->name, 'sku' => $row->sku,
                'price_pence' => (int) $row->price_pence, 'serialized' => (bool) $row->serialized,
                'serial' => $row->matched_serial ?? null, 'available_quantity' => $available,
                'can_add' => $reason === null, 'unavailable_reason' => $reason, 'match_types' => $matches,
            ] + (($mine = $own[mb_strtoupper(trim((string) ($row->matched_serial ?? '')))] ?? null) && $mine['i'] === (int) $row->id ? ['unit_pence' => $mine['p']] : []);
        })->all();
    }
}
