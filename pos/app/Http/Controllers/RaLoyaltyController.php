<?php

namespace App\Http\Controllers;

use App\Services\RaGiftCards;
use App\Services\RaLoyalty;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Loyalty points: settings screen and JSON endpoints. */
class RaLoyaltyController extends Controller
{
    public function __construct(private RaLoyalty $loyalty, private RaGiftCards $access) {}

    public function settings(Request $r)
    {
        [$shop] = $this->access->actor($r->user(), ['owner', 'manager']);
        if (!$r->expectsJson()) {
            $this->loyalty->requireOn($shop);
            return view('ra.extras.loyalty', ['settings' => $this->loyalty->settings($shop), 'role' => $r->user()->ra_role,
                'customers' => DB::table('ra_customers')->where('ra_shop_id', $shop)->orderBy('name')->limit(500)->get(['id', 'name', 'phone'])]);
        }
        return response()->json(['enabled' => $this->loyalty->enabled($shop)] + $this->loyalty->settings($shop));
    }

    public function saveSettings(Request $r)
    {
        [$shop] = $this->access->actor($r->user(), ['owner']);
        $data = $r->validate(['points_per_pound' => 'required|integer|min:0|max:1000', 'point_value_pence' => 'required|integer|min:1|max:1000',
            'min_redeem_points' => 'required|integer|min:1|max:1000000']);
        return response()->json($this->loyalty->saveSettings($shop, (int) $r->user()->id, $data));
    }

    public function customer(Request $r, int $id)
    {
        [$shop] = $this->access->actor($r->user());
        $this->loyalty->requireOn($shop);
        abort_unless(DB::table('ra_customers')->where('ra_shop_id', $shop)->where('id', $id)->exists(), 404);
        $s = $this->loyalty->settings($shop);
        $points = $this->loyalty->balance($shop, $id);
        return response()->json(['customer_id' => $id, 'points' => $points, 'value_pence' => max(0, $points) * $s['point_value_pence'],
            'can_redeem' => $points >= $s['min_redeem_points'], 'entries' => $this->loyalty->history($shop, $id)]);
    }

    public function adjust(Request $r, int $id)
    {
        [$shop] = $this->access->actor($r->user(), ['owner']);
        $data = $r->validate(['points' => 'required|integer|not_in:0|min:-1000000|max:1000000', 'reason' => 'required|string|max:255',
            'idempotency_key' => 'required|uuid']);
        $this->loyalty->adjust($shop, $id, (int) $data['points'], $data['reason'], $data['idempotency_key'], (int) $r->user()->id);
        return response()->json(['customer_id' => $id, 'points' => $this->loyalty->balance($shop, $id)]);
    }
}
