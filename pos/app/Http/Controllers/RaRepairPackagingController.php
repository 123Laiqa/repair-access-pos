<?php

namespace App\Http\Controllers;

use App\Support\RaRepairSlug;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final class RaRepairPackagingController extends RaOperationsController
{
    private function tickets(Request $request)
    {
        $branches = $this->branches($request, ['owner', 'manager']);
        return DB::table('ra_repairs as r')
            ->where('r.ra_shop_id', $request->user()->ra_shop_id)
            ->whereIn('r.ra_branch_id', $branches->pluck('id'))
            ->where('r.fulfilment_mode', 'postal_repair');
    }

    public function index(Request $request)
    {
        $stage = $request->validate(['stage' => ['nullable', Rule::in(['requested', 'packed', 'dispatched'])]])['stage'] ?? 'requested';
        $packages = $this->tickets($request)
            ->join('ra_repair_packaging as p', 'p.ra_repair_id', '=', 'r.id')
            ->join('ra_branches as b', 'b.id', '=', 'r.ra_branch_id')
            ->when($stage !== 'dispatched', fn ($q) => $q->where('r.status', 'pending'))
            ->where('p.status', $stage)->orderBy('p.updated_at')->orderBy('r.id')
            ->paginate(30, ['r.id', 'r.device_model', 'b.name as branch', 'p.package_type', 'p.updated_at'])->withQueryString();
        return view('ra.operations.postal_packaging_queue', compact('packages', 'stage'));
    }

    public function show(Request $request, int $id)
    {
        $repair = $this->tickets($request)->where('r.id', $id)->first();
        abort_unless($repair, 404);
        $package = DB::table('ra_repair_packaging')->where('ra_repair_id', $id)->first();
        return view('ra.operations.postal_packaging', compact('repair', 'package'));
    }

    public function update(Request $request, int $id)
    {
        $tickets = $this->tickets($request)->where('r.id', $id);
        $input = $request->validate([
            'action' => ['required', Rule::in(['request', 'pack', 'dispatch'])],
            'package_type' => ['required_if:action,request', Rule::in(['box', 'envelope'])],
            'postal_address' => ['required_if:action,request', 'string', 'min:8', 'max:500'],
            'customer_requested' => 'accepted_if:action,request',
            'handed_to_carrier' => 'accepted_if:action,dispatch',
            'posting_reference' => ['required_if:action,dispatch', 'string', 'max:100'],
        ]);
        $actor = $request->user()->id;
        DB::transaction(function () use ($tickets, $id, $input, $actor) {
            $repair = $tickets->lockForUpdate()->first();
            abort_unless($repair, 404);
            $packages = DB::table('ra_repair_packaging')->where('ra_repair_id', $id);
            $package = $packages->lockForUpdate()->first();
            $now = now();

            if ($input['action'] === 'request') {
                if ($package) {
                    abort_unless($input['package_type'] === $package->package_type && $input['postal_address'] === $package->postal_address, 409, 'A different packaging request already exists for this repair.');
                    return;
                }
                abort_unless($repair->status === 'pending', 409, 'Packaging can only be requested while the repair is pending.');
                DB::table('ra_repair_packaging')->insert([
                    'ra_repair_id' => $id, 'package_type' => $input['package_type'], 'postal_address' => $input['postal_address'],
                    'status' => 'requested', 'requested_by' => $actor, 'created_at' => $now, 'updated_at' => $now,
                ]);
                return;
            }

            abort_unless($package, 409, 'Record the customer request first.');
            if ($input['action'] === 'pack') {
                if ($package->packed_at) return;
                abort_unless($repair->status === 'pending' && $package->status === 'requested', 409, 'This repair is no longer awaiting packaging.');
                $packages->update(['status' => 'packed', 'packed_at' => $now, 'packed_by' => $actor, 'updated_at' => $now]);
                return;
            }
            if ($package->status === 'dispatched') {
                abort_unless($package->posting_reference === $input['posting_reference'], 409, 'Dispatch already has a different posting reference.');
                return;
            }
            abort_unless($repair->status === 'pending' && $package->status === 'packed', 409, 'Pack the parcel for a pending repair before recording dispatch.');
            $packages->update(['status' => 'dispatched', 'dispatched_at' => $now, 'dispatched_by' => $actor,
                'posting_reference' => $input['posting_reference'], 'updated_at' => $now]);
        }, 3);
        return redirect()->route('ra.packaging.show', RaRepairSlug::key($id))->with('message', 'Packaging record saved.');
    }
}
