<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Browser-first, vendor-neutral hardware preferences. Never sends raw hardware commands. */
final class RaUniversalHardwareController extends Controller
{
    private function branches(Request $request): array
    {
        $u = $request->user();
        abort_unless($u && $u->ra_shop_id && $u->ra_status === 'active' && !$u->trashed()
            && in_array($u->ra_role, ['owner','manager'], true), 403);
        $shop = (int) $u->ra_shop_id;
        abort_unless(DB::table('ra_shops')->where('id', $shop)->where('status', 'approved')->exists(), 403);
        $q = DB::table('ra_branches')->where('ra_shop_id', $shop)->where('is_active', 1)->whereNull('deleted_at');
        if ($u->ra_role !== 'owner') {
            $q->whereIn('id', DB::table('ra_branch_user')->where('ra_shop_id', $shop)
                ->where('user_id', $u->id)->select('ra_branch_id'));
        }
        return [$shop, $q->orderBy('name')->get(['id','name'])];
    }

    private function branch(Request $request): array
    {
        [$shop, $branches] = $this->branches($request);
        abort_if($branches->isEmpty(), 403, 'No active assigned branch.');
        $branchId = (int) ($request->input('branch_id') ?: $branches->first()->id);
        abort_unless($branches->contains(fn ($b) => (int) $b->id === $branchId), 403);
        return [$shop, $branches, $branchId];
    }

    public function index(Request $request)
    {
        [$shop, $branches, $branchId] = $this->branch($request);
        $profile = DB::table('ra_universal_hardware_profiles')->where('ra_shop_id', $shop)
            ->where('ra_branch_id', $branchId)->first();
        return response()->view('ra.operations.universal_hardware', compact('branches','branchId','profile'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function save(Request $request)
    {
        [$shop, , $branchId] = $this->branch($request);
        $v = $request->validate([
            'branch_id' => ['required','integer'],
            'receipt_paper' => ['required',Rule::in(['58mm','80mm','A4'])],
            'receipt_transport' => ['required',Rule::in(['browser','local_bridge'])],
            'receipt_connection' => ['required',Rule::in(['usb','bluetooth','wifi','ethernet'])],
            'receipt_model' => ['nullable','string','max:120'],
            'label_connection' => ['required',Rule::in(['usb','bluetooth','wifi','ethernet'])],
            'label_model' => ['nullable','string','max:120'],
            'scanner_connection' => ['required',Rule::in(['usb_hid','bluetooth_hid','other'])],
            'scanner_model' => ['nullable','string','max:120'],
            'scanner_suffix' => ['required',Rule::in(['enter','tab','none'])],
            'scanner_format' => ['required',Rule::in(['auto','code39','code128','ean_upc','qr'])],
            'drawer_mode' => ['required',Rule::in(['manual','printer_driver','local_bridge'])],
            'drawer_model' => ['nullable','string','max:120'],
            'workstation_os' => ['required',Rule::in(['windows','macos','android','ipados','linux'])],
            'notes' => ['nullable','string','max:2000'],
        ]);
        abort_unless((int) $v['branch_id'] === $branchId, 403);
        // The bridge options are intentionally configuration descriptors, not a claim that any bridge is installed.
        DB::transaction(function () use ($shop, $branchId, $v, $request) {
            $fields = array_diff_key($v, array_flip(['branch_id']));
            $fields['updated_by'] = $request->user()->id;
            $fields['updated_at'] = now();
            if (!DB::table('ra_universal_hardware_profiles')->where('ra_shop_id', $shop)
                ->where('ra_branch_id', $branchId)->exists()) $fields['created_at'] = now();
            DB::table('ra_universal_hardware_profiles')->updateOrInsert(
                ['ra_shop_id' => $shop, 'ra_branch_id' => $branchId], $fields
            );
            DB::table('ra_audit_logs')->insert([
                'ra_shop_id' => $shop, 'actor_id' => $request->user()->id,
                'action' => 'hardware.profile_saved',
                'details' => json_encode(['branch_id' => $branchId,'paper' => $v['receipt_paper'],
                    'transport' => $v['receipt_transport'],'drawer_mode' => $v['drawer_mode']]),
                'created_at' => now(), 'updated_at' => now(),
            ]);
        });
        return redirect()->route('ra.hardware.universal.index', ['branch_id' => $branchId])
            ->with('message', 'Hardware preferences saved; actual device acceptance is still required.');
    }

    public function sample(Request $request)
    {
        [$shop, $branches, $branchId] = $this->branch($request);
        $paper = $request->validate(['paper' => ['required', Rule::in(['58mm','80mm','A4'])]])['paper'];
        return response()->view('ra.operations.universal_hardware_sample', compact('paper','branchId'))
            ->header('Cache-Control', 'private, no-store');
    }
}
