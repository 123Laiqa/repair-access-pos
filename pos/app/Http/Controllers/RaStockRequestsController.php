<?php

namespace App\Http\Controllers;

use App\Services\RaStockRequests;
use Illuminate\Http\Request;

/**
 * Stock requests API for the POS (session auth). Returns JSON; the screens are
 * added once their design is approved. Access rules live in RaStockRequests.
 */
class RaStockRequestsController extends Controller
{
    public function __construct(private RaStockRequests $requests) {}

    public function index(Request $r)
    {
        $inbox = $this->requests->inbox($r->user());
        [$shop] = $this->requests->actor($r->user());
        return response()->json($inbox + ['in_transit' => $this->requests->inTransit($shop)]);
    }

    public function show(Request $r, int $id)
    {
        [$shop, $mine] = $this->requests->actor($r->user());
        $req = $this->requests->load($shop, $id);
        abort_unless($r->user()->ra_role === 'owner' || $mine->contains((int) $req->source_branch_id) || $mine->contains((int) $req->requesting_branch_id), 404);
        return response()->json(['request' => $req]);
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
        $d = $r->validate([
            'token' => 'required|string|min:16|max:64', 'requesting_branch_id' => 'required|integer|min:1', 'source_branch_id' => 'required|integer|min:1',
            'note' => 'nullable|string|max:500', 'lines' => 'required|array|min:1|max:'.RaStockRequests::MAX_LINES,
            'lines.*.product_id' => 'required|integer|min:1', 'lines.*.quantity' => 'required|integer|min:1|max:100000',
        ]);
        return response()->json(['request' => $this->requests->create($r->user(), $d)], 201);
    }

    public function approve(Request $r, int $id)
    {
        $d = $r->validate(['approved' => 'sometimes|array', 'approved.*' => 'integer|min:0', 'reasons' => 'sometimes|array', 'reasons.*' => 'nullable|string|max:250']);
        return response()->json(['request' => $this->requests->approve($r->user(), $id, $d['approved'] ?? [], $d['reasons'] ?? [])]);
    }

    public function reject(Request $r, int $id)
    {
        $d = $r->validate(['reason' => 'required|string|max:500']);
        return response()->json(['request' => $this->requests->reject($r->user(), $id, $d['reason'])]);
    }

    public function cancel(Request $r, int $id)
    {
        $d = $r->validate(['reason' => 'nullable|string|max:500']);
        return response()->json(['request' => $this->requests->cancel($r->user(), $id, (string) ($d['reason'] ?? ''))]);
    }

    public function dispatch(Request $r, int $id)
    {
        $d = $r->validate(['serials' => 'sometimes|array', 'serials.*' => 'array', 'serials.*.*' => 'string|max:120']);
        return response()->json(['request' => $this->requests->dispatch($r->user(), $id, $d['serials'] ?? [])]);
    }

    public function receive(Request $r, int $id)
    {
        return response()->json(['request' => $this->requests->receive($r->user(), $id)]);
    }

    public function problem(Request $r, int $id)
    {
        $d = $r->validate(['note' => 'required|string|max:500']);
        return response()->json(['request' => $this->requests->reportProblem($r->user(), $id, $d['note'])]);
    }

    public function resolve(Request $r, int $id)
    {
        $d = $r->validate(['arrived' => 'sometimes|array', 'arrived.*' => 'integer|min:0', 'remainder' => 'required|in:return,write_off', 'reason' => 'required|string|max:500']);
        return response()->json(['request' => $this->requests->resolve($r->user(), $id, $d['arrived'] ?? [], $d['remainder'], $d['reason'])]);
    }

    public function warehouse(Request $r, int $branch)
    {
        $d = $r->validate(['warehouse' => 'required|boolean']);
        $this->requests->setWarehouse($r->user(), $branch, (bool) $d['warehouse']);
        return response()->json(['ok' => true]);
    }
}
