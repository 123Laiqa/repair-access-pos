<?php

namespace App\Http\Controllers;

use App\Services\RaStockRequests;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Stock requests for the POS (session auth). Browsers get the Stock → Requests screens;
 * JSON callers get the same data as JSON. Access rules live in RaStockRequests.
 */
class RaStockRequestsController extends Controller
{
    public function __construct(private RaStockRequests $requests) {}

    /** JSON for API callers; otherwise back to the request page with a message. */
    private function done(Request $r, object $req, string $message, int $status = 200)
    {
        if ($r->expectsJson()) return response()->json(['request' => $req], $status);
        return redirect()->route('ra.stock-requests.show', $req->id)->with('message', $message);
    }

    private function names(int $shop): array
    {
        return [
            'branches' => DB::table('ra_branches')->where('ra_shop_id', $shop)->pluck('name', 'id')->all(),
            'people' => DB::table('users')->where('ra_shop_id', $shop)->pluck('name', 'id')->all(),
        ];
    }

    public function index(Request $r)
    {
        $inbox = $this->requests->inbox($r->user());
        [$shop, $mine] = $this->requests->actor($r->user());
        if ($r->expectsJson()) return response()->json($inbox + ['in_transit' => $this->requests->inTransit($shop)]);
        if (!$inbox['features']['requests']) abort(404);
        $products = DB::table('ra_products')->where('ra_shop_id', $shop)->where('is_active', true)->orderBy('name')->limit(1000)->get(['id', 'name', 'sku', 'serialized']);
        $sources = collect($mine)->mapWithKeys(fn ($b) => [$b => $this->requests->allowedSources($shop, $b)])->filter()->all();
        $warehouses = $r->user()->ra_role === 'owner' && $inbox['features']['warehouses']
            ? DB::table('ra_branches')->where('ra_shop_id', $shop)->where('is_active', true)->whereNull('deleted_at')->orderBy('name')->get(['id', 'name', 'is_warehouse']) : collect();
        $main = (int) DB::table('ra_shops')->where('id', $shop)->value('main_branch_id');

        return view('ra.stock-requests.index', $this->names($shop) + compact('inbox', 'products', 'sources', 'warehouses', 'main') + ['token' => (string) Str::uuid()]);
    }

    public function show(Request $r, int $id)
    {
        [$shop, $mine] = $this->requests->actor($r->user());
        $req = $this->requests->load($shop, $id);
        abort_unless($r->user()->ra_role === 'owner' || $mine->contains((int) $req->source_branch_id) || $mine->contains((int) $req->requesting_branch_id), 404);
        if ($r->expectsJson()) return response()->json(['request' => $req]);
        $can = $this->requests->abilities($r->user(), $req);
        $serials = [];
        if (in_array('dispatch', $can, true)) {
            foreach ($req->lines as $l) {
                if ($l->serialized && (int) $l->approved_qty > 0) {
                    $serials[$l->ra_product_id] = DB::table('ra_serial_units')->where('ra_shop_id', $shop)->where('ra_branch_id', $req->source_branch_id)
                        ->where('ra_product_id', $l->ra_product_id)->where('status', 'in_stock')->orderBy('serial')->limit(200)->pluck('serial')->all();
                }
            }
        }

        return view('ra.stock-requests.show', $this->names($shop) + compact('req', 'can', 'serials'));
    }

    public function sources(Request $r)
    {
        $d = $r->validate(['branch_id' => 'required|integer|min:1']);
        [$shop, $mine] = $this->requests->actor($r->user());
        abort_unless($mine->contains((int) $d['branch_id']), 403);
        return response()->json(['sources' => $this->requests->allowedSources($shop, (int) $d['branch_id'])]);
    }

    public function store(Request $r)
    {
        if (!$r->expectsJson()) { // the form always shows a few empty rows
            $r->merge(['lines' => array_values(array_filter((array) $r->input('lines', []), fn ($l) => is_array($l) && !empty($l['product_id']) && !empty($l['quantity'])))]);
        }
        $d = $r->validate([
            'token' => 'required|string|min:16|max:64', 'requesting_branch_id' => 'required|integer|min:1', 'source_branch_id' => 'required|integer|min:1',
            'note' => 'nullable|string|max:500', 'lines' => 'required|array|min:1|max:'.RaStockRequests::MAX_LINES,
            'lines.*.product_id' => 'required|integer|min:1', 'lines.*.quantity' => 'required|integer|min:1|max:100000',
        ]);
        return $this->done($r, $this->requests->create($r->user(), $d), 'Request sent to the other branch.', 201);
    }

    public function approve(Request $r, int $id)
    {
        $d = $r->validate(['approved' => 'sometimes|array', 'approved.*' => 'integer|min:0', 'reasons' => 'sometimes|array', 'reasons.*' => 'nullable|string|max:250']);
        return $this->done($r, $this->requests->approve($r->user(), $id, $d['approved'] ?? [], $d['reasons'] ?? []), 'Approved. The stock is held for this request until it is sent.');
    }

    public function reject(Request $r, int $id)
    {
        $d = $r->validate(['reason' => 'required|string|max:500']);
        return $this->done($r, $this->requests->reject($r->user(), $id, $d['reason']), 'Request rejected.');
    }

    public function cancel(Request $r, int $id)
    {
        $d = $r->validate(['reason' => 'nullable|string|max:500']);
        return $this->done($r, $this->requests->cancel($r->user(), $id, (string) ($d['reason'] ?? '')), 'Request cancelled.');
    }

    public function dispatch(Request $r, int $id)
    {
        $d = $r->validate(['serials' => 'sometimes|array', 'serials.*' => 'array', 'serials.*.*' => 'string|max:120']);
        return $this->done($r, $this->requests->dispatch($r->user(), $id, $d['serials'] ?? []), 'Sent. The stock has left this branch.');
    }

    public function receive(Request $r, int $id)
    {
        return $this->done($r, $this->requests->receive($r->user(), $id), 'Received. The stock is now in this branch.');
    }

    public function problem(Request $r, int $id)
    {
        $d = $r->validate(['note' => 'required|string|max:500']);
        return $this->done($r, $this->requests->reportProblem($r->user(), $id, $d['note']), 'Problem reported. The shop owner will settle it.');
    }

    public function resolve(Request $r, int $id)
    {
        $d = $r->validate(['arrived' => 'sometimes|array', 'arrived.*' => 'integer|min:0', 'remainder' => 'required|in:return,write_off', 'reason' => 'required|string|max:500']);
        return $this->done($r, $this->requests->resolve($r->user(), $id, $d['arrived'] ?? [], $d['remainder'], $d['reason']), 'Delivery settled.');
    }

    public function warehouse(Request $r, int $branch)
    {
        $d = $r->validate(['warehouse' => 'required|boolean']);
        $this->requests->setWarehouse($r->user(), $branch, (bool) $d['warehouse']);
        if (!$r->expectsJson()) return redirect()->route('ra.stock-requests.index')->with('message', 'Warehouse setting saved.');
        return response()->json(['ok' => true]);
    }
}
