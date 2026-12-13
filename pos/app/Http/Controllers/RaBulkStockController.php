<?php

namespace App\Http\Controllers;

use App\Services\RaBulkLines;
use App\Services\RaStockCount;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Trade POS Bulk Stock Add: paste "SKU, quantity" rows (and "SKU, IMEI" for each tracked device), see the preview,
 * then confirm. Confirm checks every row again under lock and adds all of them or none. A confirmed batch is
 * recorded once, so a repeated confirm (double click, network retry) never adds stock twice.
 * Stock is added on top of what the branch has; it never replaces a count.
 */
class RaBulkStockController extends RaOperationsController
{
    private const ROLES = ['owner', 'manager'];
    public const REASONS = ['purchase' => 'Stock received', 'opening_stock' => 'Opening stock', 'correction' => 'Correction'];

    public function index(Request $request)
    {
        $this->member($request, self::ROLES);
        return view('ra.inventory.bulk_add', ['branches' => $this->branches($request, self::ROLES), 'check' => null, 'reasons' => self::REASONS]);
    }

    private function fingerprint(int $branch, string $reason, array $rows): string
    {
        $norm = array_map(fn ($r) => [$r['product_id'], $r['serial'], $r['quantity']], $rows);
        return hash('sha256', json_encode([$branch, $reason, $norm]));
    }

    public function preview(Request $request)
    {
        $data = $request->validate(['branch_id' => 'required|integer|min:1', 'lines' => 'required|string|max:30000', 'reason' => ['required', Rule::in(array_keys(self::REASONS))]]);
        $branch = $this->branch($request, (int) $data['branch_id'], self::ROLES);
        $check = RaBulkLines::checkStock((int) $branch->ra_shop_id, (int) $branch->id, $data['lines']);
        if (isset($check['error'])) throw ValidationException::withMessages(['lines' => $check['error']]);
        if (!$check['rows']) throw ValidationException::withMessages(['lines' => 'Paste at least one row.']);
        $check['fingerprint'] = $this->fingerprint((int) $branch->id, $data['reason'], $check['rows']);
        $check['batch'] = (string) Str::uuid();
        $check['units'] = array_sum(array_column(array_filter($check['rows'], fn ($r) => $r['status'] === 'ok'), 'quantity'));
        return view('ra.inventory.bulk_add', ['branches' => $this->branches($request, self::ROLES), 'check' => $check, 'branch' => $branch,
            'lines' => $data['lines'], 'reason' => $data['reason'], 'reasons' => self::REASONS]);
    }

    public function confirm(Request $request)
    {
        $data = $request->validate(['branch_id' => 'required|integer|min:1', 'lines' => 'required|string|max:30000', 'reason' => ['required', Rule::in(array_keys(self::REASONS))],
            'batch' => 'required|uuid', 'fingerprint' => 'required|string|size:64']);
        $branch = $this->branch($request, (int) $data['branch_id'], self::ROLES);
        $shop = (int) $branch->ra_shop_id;
        $done = DB::transaction(function () use ($request, $data, $branch, $shop) {
            $prior = DB::table('ra_bulk_stock_batches')->where('id', $data['batch'])->lockForUpdate()->first();
            if ($prior) {
                abort_unless((int) $prior->ra_shop_id === $shop && (int) $prior->ra_branch_id === (int) $branch->id && hash_equals($prior->fingerprint, $data['fingerprint']), 409, 'This batch was already used for different stock.');
                return ['again' => true, 'units' => (int) $prior->unit_count];
            }
            $check = RaBulkLines::checkStock($shop, (int) $branch->id, $data['lines']);
            if (isset($check['error'])) throw ValidationException::withMessages(['lines' => $check['error']]);
            if (!hash_equals($this->fingerprint((int) $branch->id, $data['reason'], $check['rows']), $data['fingerprint'])) {
                throw ValidationException::withMessages(['lines' => 'Stock or products changed after the preview. Check the list again.']);
            }
            if ($check['problems'] > 0) throw ValidationException::withMessages(['lines' => 'Fix or remove the '.$check['problems'].' row(s) that need attention, then check again. Nothing was added.']);
            $ids = array_values(array_unique(array_column($check['rows'], 'product_id'))); sort($ids);
            DB::table('ra_products')->where('ra_shop_id', $shop)->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get();
            $units = 0;
            foreach ($check['rows'] as $row) {
                try {
                    RaStockCount::adjust($shop, (int) $branch->id, (int) $request->user()->id, ['product_id' => $row['product_id'], 'change' => $row['quantity'],
                        'serial' => $row['serial'], 'reason' => $data['reason']]);
                } catch (ValidationException $e) {
                    throw ValidationException::withMessages(['lines' => 'Row '.$row['line'].' ('.$row['sku'].'): '.collect($e->errors())->flatten()->first().' Nothing was added.']);
                }
                $units += $row['quantity'];
            }
            DB::table('ra_bulk_stock_batches')->insert(['id' => $data['batch'], 'ra_shop_id' => $shop, 'ra_branch_id' => $branch->id, 'actor_id' => $request->user()->id,
                'fingerprint' => $data['fingerprint'], 'reason' => $data['reason'], 'row_count' => count($check['rows']), 'unit_count' => $units,
                'rows' => json_encode(array_map(fn ($r) => ['sku' => $r['sku'], 'product_id' => $r['product_id'], 'serial' => $r['serial'], 'quantity' => $r['quantity']], $check['rows'])),
                'created_at' => now()]);
            DB::table('ra_audit_logs')->insert(['actor_id' => $request->user()->id, 'ra_shop_id' => $shop, 'action' => 'stock.bulk_added',
                'details' => json_encode(['batch' => $data['batch'], 'branch_id' => $branch->id, 'rows' => count($check['rows']), 'units' => $units, 'reason' => $data['reason']]),
                'created_at' => now(), 'updated_at' => now()]);
            return ['again' => false, 'units' => $units];
        }, 3);
        return redirect()->route('ra.stock.bulk-add')->with('message', $done['again']
            ? 'This list was already added. Nothing was added again.'
            : $done['units'].' '.($done['units'] === 1 ? 'unit' : 'units').' added to '.$branch->name.'. Reference '.$data['batch'].'.');
    }
}
