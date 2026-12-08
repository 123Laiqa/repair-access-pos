<?php

namespace App\Http\Controllers;

use App\Services\RaRepairPickupCodes;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Issue and check repair pickup codes. JSON; screen design pending approval. */
class RaRepairPickupCodesController extends Controller
{
    public function __construct(private RaRepairPickupCodes $codes) {}

    private function ticket(Request $r, int $id): object
    {
        $u = $r->user();
        abort_unless($u && $u->ra_shop_id && $u->ra_status === 'active' && !$u->trashed() && in_array($u->ra_role, ['owner', 'manager', 'cashier'], true), 403);
        abort_unless(DB::table('ra_shops')->where('id', $u->ra_shop_id)->where('status', 'approved')->exists(), 403);
        $t = DB::table('ra_repairs')->where('id', $id)->where('ra_shop_id', $u->ra_shop_id)->first();
        abort_unless($t, 404);
        if ($u->ra_role !== 'owner') {
            abort_unless(DB::table('ra_branch_user')->where('ra_shop_id', $u->ra_shop_id)->where('ra_branch_id', $t->ra_branch_id)->where('user_id', $u->id)->exists(), 403);
        }
        return $t;
    }

    public function show(Request $r, int $id)
    {
        $t = $this->ticket($r, $id);
        return response()->json(['enabled' => $this->codes->enabled((int) $t->ra_shop_id), 'code' => $this->codes->status($t)]);
    }

    public function issue(Request $r, int $id)
    {
        $t = $this->ticket($r, $id);
        $d = $r->validate(['collector_name' => 'nullable|string|min:2|max:160', 'valid_hours' => 'nullable|integer|min:1|max:336']);
        $collector = $d['collector_name'] ?? (string) (DB::table('ra_customers')->where('id', $t->ra_customer_id ?? 0)->where('ra_shop_id', $t->ra_shop_id)->value('name') ?? '');
        abort_if(trim($collector) === '', 422, 'Enter the name of the person collecting.');
        return response()->json($this->codes->issue($t, (int) $r->user()->id, $collector, (int) ($d['valid_hours'] ?? RaRepairPickupCodes::DEFAULT_HOURS)), 201);
    }

    /** Checks without collecting. Wrong codes count towards the lock. */
    public function check(Request $r, int $id)
    {
        $t = $this->ticket($r, $id);
        abort_unless($this->codes->enabled((int) $t->ra_shop_id), 403, 'Repair pickup codes are switched off for this shop.');
        $d = $r->validate(['pickup_code' => 'required|string|max:12', 'receiver_name' => 'required|string|min:2|max:160']);
        $row = $this->codes->check($t, $d['pickup_code'], $d['receiver_name']);
        return response()->json(['valid' => true, 'collector_name' => $row->collector_name, 'expires_at' => (string) $row->expires_at]);
    }
}
