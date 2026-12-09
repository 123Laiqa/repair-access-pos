<?php

namespace App\Services;

use App\Models\{RaBranch, RaShop};
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Read-only purchase-order evidence. Never changes receipt or RMA eligibility. */
final class RaPurchaseOrderPresentation
{
    public function context(Request $request, int $id, bool $lock = false): array
    {
        $user = $request->user();
        abort_unless($user && $user->ra_shop_id && $user->ra_status === 'active' && !$user->trashed()
            && in_array($user->ra_role, ['owner', 'manager'], true), 403);
        // The PO is the first database read in a posting transaction, so waiting
        // for another dispatch cannot leave an earlier RR snapshot of attempts.
        $order = DB::table('ra_purchase_orders')->where('ra_shop_id', $user->ra_shop_id)->where('id', $id)
            ->when($lock, fn ($query) => $query->lockForUpdate())->first();
        abort_unless($order, 404);
        $shop = RaShop::whereKey($user->ra_shop_id)->where('status', 'approved')
            ->when($lock, fn ($query) => $query->sharedLock())->first();
        abort_unless($shop, 403);
        $branch = RaBranch::whereKey($order->ra_branch_id)->where('ra_shop_id', $shop->id)->where('is_active', true)
            ->when($lock, fn ($query) => $query->sharedLock())->first();
        abort_unless($branch, 403);
        if ($user->ra_role !== 'owner') {
            abort_unless(DB::table('ra_branch_user')->where('ra_shop_id', $shop->id)->where('ra_branch_id', $branch->id)->where('user_id', $user->id)
                ->when($lock, fn ($query) => $query->sharedLock())->first(), 403);
        }
        $supplier = DB::table('ra_po_suppliers')->where('id', $order->ra_po_supplier_id)->where('ra_shop_id', $shop->id)
            ->when($lock, fn ($query) => $query->sharedLock())->first();
        abort_unless($supplier, 404, 'Purchase-order supplier is unavailable in this shop.');
        $lines = DB::table('ra_purchase_order_lines')->where('ra_purchase_order_id', $order->id)->orderBy('id')
            ->when($lock, fn ($query) => $query->sharedLock())->get();
        return ['shop' => $shop, 'o' => $order, 'branch' => $branch, 'supplier' => $supplier, 'lines' => $lines, 'locked' => $lock];
    }

    public function fulfilment(int $shopId, Collection $orders): array
    {
        if ($orders->isEmpty()) return [];
        $ids = $orders->pluck('id')->all();
        $lines = DB::table('ra_purchase_order_lines')->whereIn('ra_purchase_order_id', $ids)->orderBy('id')->get();
        $gross = DB::table('ra_goods_receipts as g')->join('ra_purchase_order_lines as l', 'l.id', '=', 'g.ra_purchase_order_line_id')
            ->join('ra_purchase_orders as p', 'p.id', '=', 'l.ra_purchase_order_id')
            ->where('g.ra_shop_id', $shopId)->where('p.ra_shop_id', $shopId)->whereIn('p.id', $ids)
            ->whereColumn('g.ra_purchase_order_id', 'p.id')->whereColumn('g.ra_branch_id', 'p.ra_branch_id')
            ->whereColumn('g.ra_product_id', 'l.ra_product_id')->groupBy('l.id')
            ->selectRaw('l.id as line_id, SUM(g.quantity) as quantity')->pluck('quantity', 'line_id');
        $returns = DB::table('ra_supplier_rmas as r')->join('ra_purchase_order_lines as l', 'l.id', '=', 'r.ra_purchase_order_line_id')
            ->join('ra_purchase_orders as p', 'p.id', '=', 'l.ra_purchase_order_id')
            ->where('r.ra_shop_id', $shopId)->where('p.ra_shop_id', $shopId)->whereIn('p.id', $ids)
            ->whereColumn('r.ra_purchase_order_id', 'p.id')->whereColumn('r.ra_branch_id', 'p.ra_branch_id')
            ->whereColumn('r.ra_product_id', 'l.ra_product_id')->groupBy('l.id')
            ->selectRaw("l.id as line_id, SUM(CASE WHEN r.status = 'dispatched' THEN r.quantity ELSE 0 END) as returned, SUM(CASE WHEN r.status IN ('requested','approved') THEN r.quantity ELSE 0 END) as pending")
            ->get()->keyBy('line_id');
        $result = [];
        foreach ($orders as $order) {
            $summary = ['ordered' => 0, 'received' => 0, 'returned' => 0, 'net_received' => 0,
                'receipt_remaining' => 0, 'net_outstanding' => 0, 'pending_returns' => 0, 'lines' => [], 'needs_review' => false];
            foreach ($lines->where('ra_purchase_order_id', $order->id) as $line) {
                $row = ['ordered' => (int) $line->quantity, 'received' => (int) ($gross[$line->id] ?? 0),
                    'returned' => (int) ($returns->get($line->id)?->returned ?? 0),
                    'pending_returns' => (int) ($returns->get($line->id)?->pending ?? 0)];
                $row['net_received'] = $row['received'] - $row['returned'];
                $row['receipt_remaining'] = max(0, $row['ordered'] - $row['received']);
                $row['net_outstanding'] = max(0, $row['ordered'] - $row['net_received']);
                $row['needs_review'] = $row['ordered'] < 1 || $row['received'] > $row['ordered']
                    || $row['net_received'] < 0 || $row['returned'] + $row['pending_returns'] > $row['received'];
                $row += $this->status($row);
                foreach (['ordered', 'received', 'returned', 'net_received', 'receipt_remaining', 'net_outstanding', 'pending_returns'] as $key) {
                    $summary[$key] += $row[$key];
                }
                $summary['needs_review'] = $summary['needs_review'] || $row['needs_review'];
                $summary['lines'][$line->id] = $row;
            }
            $summary['needs_review'] = $summary['needs_review'] || !$summary['lines'];
            $result[(int) $order->id] = $summary + $this->status($summary);
        }
        return $result;
    }

    private function status(array $amounts): array
    {
        if ($amounts['needs_review']) return ['status' => 'needs_review', 'label' => 'Needs review'];
        if ($amounts['net_outstanding'] === 0) return ['status' => 'received', 'label' => 'Received in full'];
        if ($amounts['received'] === 0) return ['status' => 'awaiting', 'label' => 'Awaiting delivery'];
        if ($amounts['net_received'] === 0 && $amounts['returned'] > 0) return ['status' => 'returned', 'label' => 'Returned to supplier'];
        return ['status' => 'partial', 'label' => 'Part received'];
    }

    /** Normalise a per-message supplier note: trimmed, LF line ends, at most 1000 characters. */
    public static function coverNote(?string $note): ?string
    {
        $note = trim(str_replace(["\r\n", "\r", "\0"], ["\n", "\n", ''], (string) $note));
        return $note === '' ? null : mb_substr($note, 0, 1000);
    }

    public function snapshot(array $context, ?string $coverNote = null): array
    {
        ['shop' => $shop, 'o' => $order, 'branch' => $branch, 'supplier' => $supplier, 'lines' => $lines] = $context;
        $productIds = $lines->pluck('ra_product_id')->map(fn ($id) => (int) $id)->unique()->values();
        $owned = DB::table('ra_products')->where('ra_shop_id', $shop->id)->whereIn('id', $productIds)
            ->when($context['locked'] ?? false, fn ($query) => $query->sharedLock())->pluck('id');
        abort_unless($lines->isNotEmpty() && $lines->count() <= 50 && $owned->count() === $productIds->count()
            && $lines->every(fn ($line) => (int) $line->quantity >= 1 && (int) $line->quantity <= 100000
                && (int) $line->unit_cost_pence >= 0 && (int) $line->unit_cost_pence <= 9999999999),
            409, 'Purchase-order items need an integrity review before a supplier document is prepared.');
        $items = $lines->map(fn ($line) => ['line_id' => (int) $line->id, 'product_id' => (int) $line->ra_product_id,
            'name' => (string) $line->product_name, 'sku' => (string) $line->sku, 'quantity' => (int) $line->quantity,
            'unit_cost_pence' => (int) $line->unit_cost_pence, 'net_pence' => (int) $line->quantity * (int) $line->unit_cost_pence,
            'vat_bps' => (int) $line->vat_bps])->all();
        // Optional keys are added only when set, so earlier saved copies keep their hashes.
        $optional = [];
        if (!empty($order->expected_delivery_on)) $optional['expected_delivery_on'] = substr((string) $order->expected_delivery_on, 0, 10);
        if (($note = self::coverNote($coverNote)) !== null) $optional['cover_note'] = $note;
        return $optional + ['version' => 1, 'shop_id' => (int) $shop->id, 'branch_id' => (int) $branch->id,
            'purchase_order_id' => (int) $order->id, 'reference' => (string) $order->reference,
            'order_date' => (string) ($order->submitted_at ?? $order->created_at), 'submission_status' => (string) $order->status,
            'shop_name' => (string) $shop->name, 'branch_name' => (string) $branch->name,
            'branch_address' => trim(implode(', ', array_filter([$branch->address, $branch->city, $branch->postcode]))),
            'supplier' => ['id' => (int) $supplier->id, 'name' => (string) $supplier->name,
                'email' => trim((string) $supplier->email)],
            'notes' => (string) ($order->notes ?? ''), 'lines' => $items,
            'net_total_pence' => array_sum(array_column($items, 'net_pence')), 'currency' => 'GBP'];
    }

    public function encode(array $snapshot): string
    {
        $canonical = function (array $value) use (&$canonical): array {
            if (!array_is_list($value)) ksort($value);
            foreach ($value as $key => $child) {
                if (is_array($child)) $value[$key] = $canonical($child);
            }
            return $value;
        };
        return json_encode($canonical($snapshot), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    public function hash(array $snapshot): string
    {
        return hash('sha256', $this->encode($snapshot));
    }

    public function validSavedSnapshot(array $snapshot): bool
    {
        foreach (['shop_id', 'branch_id', 'purchase_order_id'] as $key) {
            if (!is_int($snapshot[$key] ?? null) || $snapshot[$key] < 1) return false;
        }
        foreach (['reference' => 50, 'order_date' => 60, 'shop_name' => 255, 'branch_name' => 255,
            'branch_address' => 2000, 'notes' => 2000] as $key => $max) {
            if (!is_string($snapshot[$key] ?? null) || mb_strlen($snapshot[$key]) > $max) return false;
        }
        if (($snapshot['version'] ?? null) !== 1 || ($snapshot['currency'] ?? null) !== 'GBP'
            || ($snapshot['submission_status'] ?? null) !== 'submitted'
            || preg_match('/[\r\n\x00]/', $snapshot['reference'].$snapshot['shop_name'])) return false;
        $supplier = $snapshot['supplier'] ?? null;
        if (!is_array($supplier) || !is_int($supplier['id'] ?? null) || $supplier['id'] < 1
            || !is_string($supplier['name'] ?? null) || mb_strlen($supplier['name']) > 180
            || !is_string($supplier['email'] ?? null) || strlen($supplier['email']) > 255
            || preg_match('/[\r\n\x00]/', $supplier['email']) || !filter_var($supplier['email'], FILTER_VALIDATE_EMAIL)) return false;
        $lines = $snapshot['lines'] ?? null;
        if (!is_array($lines) || !array_is_list($lines) || count($lines) < 1 || count($lines) > 50) return false;
        $total = 0;
        $ids = [];
        foreach ($lines as $line) {
            if (!is_array($line)) return false;
            foreach (['line_id', 'product_id', 'quantity', 'unit_cost_pence', 'net_pence', 'vat_bps'] as $key) {
                if (!is_int($line[$key] ?? null)) return false;
            }
            if ($line['line_id'] < 1 || $line['product_id'] < 1 || isset($ids[$line['line_id']])
                || $line['quantity'] < 1 || $line['quantity'] > 100000 || $line['unit_cost_pence'] < 0
                || $line['unit_cost_pence'] > 9999999999 || $line['vat_bps'] < 0 || $line['vat_bps'] > 65535
                || $line['net_pence'] !== $line['quantity'] * $line['unit_cost_pence']
                || !is_string($line['name'] ?? null) || mb_strlen($line['name']) > 180
                || !is_string($line['sku'] ?? null) || mb_strlen($line['sku']) > 100) return false;
            $ids[$line['line_id']] = true;
            $total += $line['net_pence'];
        }
        if (array_key_exists('expected_delivery_on', $snapshot)
            && (!is_string($snapshot['expected_delivery_on']) || !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $snapshot['expected_delivery_on']))) return false;
        if (array_key_exists('cover_note', $snapshot) && (!is_string($snapshot['cover_note']) || $snapshot['cover_note'] === ''
            || mb_strlen($snapshot['cover_note']) > 1000 || str_contains($snapshot['cover_note'], "\0"))) return false;
        return is_int($snapshot['net_total_pence'] ?? null) && $snapshot['net_total_pence'] === $total;
    }
}
