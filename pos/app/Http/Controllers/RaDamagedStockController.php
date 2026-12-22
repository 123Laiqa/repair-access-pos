<?php

namespace App\Http\Controllers;

use App\Services\RaDamagedStock;
use App\Support\RaReturnsNavigation;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** Damaged and expired stock per supplier. Access and stock rules live in RaDamagedStock. */
class RaDamagedStockController extends Controller
{
    public function __construct(private RaDamagedStock $damaged) {}

    /** @return array{0:?int,1:string} supplier filter and status filter */
    private function filters(Request $r): array
    {
        $d = $r->validate(['supplier' => 'nullable|integer|min:0', 'status' => 'nullable|in:open,all,'.implode(',', array_keys(RaDamagedStock::STATUSES))]);
        return [isset($d['supplier']) ? (int) $d['supplier'] : null, $d['status'] ?? 'open'];
    }

    public function index(Request $r)
    {
        [$shop, $branches] = $this->damaged->actor($r->user());
        [$supplier, $status] = $this->filters($r);
        return view('ra.damaged-stock.index', ['branches' => $branches, 'suppliers' => $this->damaged->suppliers($shop), 'summary' => $this->damaged->bySupplier($r->user()),
            'items' => $this->damaged->query($r->user(), $supplier, $status)->orderByDesc('d.id')->paginate(50)->withQueryString(),
            'supplier' => $supplier, 'status' => $status, 'manager' => in_array($r->user()->ra_role, RaDamagedStock::MANAGERS, true), 'token' => (string) Str::uuid()]);
    }

    public function products(Request $r)
    {
        return response()->json(['products' => $this->damaged->products($r->user(), trim($r->validate(['q' => 'required|string|min:2|max:120'])['q']))]);
    }

    public function store(Request $r)
    {
        $this->damaged->actor($r->user());
        $this->damaged->log($r->user(), $r->validate(RaDamagedStock::rules(), ['product_id.required' => 'Search for the product, then choose it from the list.']));
        return redirect()->route('ra.damaged-stock.index')->with('message', 'Logged as damaged stock. It can\'t be sold.');
    }

    public function update(Request $r)
    {
        $this->damaged->actor($r->user());
        $d = $r->validate(['ids' => 'required|array|min:1|max:100', 'ids.*' => 'integer|min:1|distinct', 'status' => 'nullable|in:'.implode(',', array_keys(RaDamagedStock::STATUSES)),
            'supplier_id' => 'nullable|integer|min:1', 'new_supplier' => 'nullable|string|max:180'], ['ids.required' => 'Tick at least one item first.']);
        $n = $this->damaged->update($r->user(), array_map('intval', $d['ids']), $d['status'] ?? null, isset($d['supplier_id']) ? (int) $d['supplier_id'] : null, $d['new_supplier'] ?? null);
        return back()->with('message', $n === 1 ? '1 item updated.' : "$n items updated.");
    }

    /** The list to send to a supplier. Costs only for owners and managers. */
    public function export(Request $r)
    {
        [$supplier, $status] = $this->filters($r);
        $manager = in_array($r->user()->ra_role, RaDamagedStock::MANAGERS, true);
        $rows = [array_merge(['Date', 'Supplier', 'Product', 'SKU', 'IMEI or serial', 'Quantity', 'Problem', 'Note', 'Status', 'Branch', 'Receipt'], $manager ? ['Unit cost'] : [])];
        foreach ($this->damaged->query($r->user(), $supplier, $status)->orderBy('s.name')->orderBy('d.id')->limit(10000)->get() as $i) {
            $rows[] = array_merge([substr($i->created_at, 0, 10), $i->supplier ?? 'Not set', $i->product_name, $i->sku, (string) $i->serial, (int) $i->quantity, RaDamagedStock::KINDS[$i->kind] ?? $i->kind,
                (string) $i->note, RaDamagedStock::STATUSES[$i->status] ?? $i->status, $i->branch, $i->ra_sale_id ? RaReturnsNavigation::receipt((int) $i->ra_sale_id) : ''],
                $manager ? [number_format($i->unit_cost_pence / 100, 2, '.', '')] : []);
        }
        return response()->streamDownload(function () use ($rows) {
            $h = fopen('php://output', 'w');
            // Cells that start with a formula character are prefixed so spreadsheets show them as text.
            foreach ($rows as $row) fputcsv($h, array_map(fn ($v) => is_string($v) && preg_match('/^[=+\-@\t\r]/', $v) ? "'".$v : $v, $row));
            fclose($h);
        }, 'damaged-stock-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv']);
    }
}
