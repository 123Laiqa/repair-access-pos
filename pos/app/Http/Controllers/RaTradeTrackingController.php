<?php

namespace App\Http\Controllers;

use App\Services\RaTradeTracking;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Retail <-> trade tracking board and its actions. 404 while RA_TRADE_TRACKING_ENABLED is off. */
final class RaTradeTrackingController extends Controller
{
    private function shop(Request $r): array
    {
        abort_unless(RaTradeTracking::enabled(), 404);
        $u = $r->user();
        abort_unless($u && $u->ra_status === 'active' && !$u->trashed() && $u->ra_shop_id && in_array($u->ra_role, ['owner', 'manager'], true), 403);
        abort_unless(DB::table('ra_shops')->where('id', $u->ra_shop_id)->where('status', 'approved')->exists(), 403);
        return [$u, (int) $u->ra_shop_id];
    }

    /** The trade job, and whether this user is on the sending side or the provider side (owner only, as the job pages). */
    private function job(Request $r, int $id): array
    {
        [$u, $shop] = $this->shop($r);
        $job = DB::table('ra_trade_jobs')->where('id', $id)->first();
        abort_unless($job, 404);
        $sender = (int) $job->sender_shop_id === $shop;
        $provider = $u->ra_role === 'owner' && in_array((int) $job->provider_application_id, RaTradeTracking::providerIds($shop), true);
        abort_unless($sender || $provider, 403);
        return [$u, $job, $sender, $provider];
    }

    public function index(Request $r)
    {
        [, $shop] = $this->shop($r);
        $side = $r->query('side') === 'selling' ? 'selling' : 'buying';
        $type = array_key_exists((string) $r->query('type'), RaTradeTracking::TYPES) ? (string) $r->query('type') : 'all';
        $state = in_array($r->query('state'), ['closed', 'all'], true) ? (string) $r->query('state') : 'open';
        $rows = RaTradeTracking::board($shop, $side, $type, $state);
        $counts = RaTradeTracking::counts($shop);
        return view('ra.trade-tracking.index', compact('rows', 'side', 'type', 'state', 'counts'));
    }

    public function order(Request $r, int $id)
    {
        [, $shop] = $this->shop($r);
        abort_unless(RaTradeTracking::ordersInstalled(), 404);
        $order = RaTradeTracking::order($shop, $id);
        return view('ra.trade-tracking.order', compact('order'));
    }

    public function advanceOrder(Request $r, int $id)
    {
        [$u, $shop] = $this->shop($r);
        abort_unless(RaTradeTracking::ordersInstalled(), 404);
        $d = $r->validate(['stage' => 'required|in:packed,dispatched,delivered', 'courier' => 'nullable|string|max:40',
            'tracking_number' => 'nullable|string|max:60|regex:/^[A-Za-z0-9 \-]+$/', 'note' => 'nullable|string|max:1000']);
        RaTradeTracking::advanceOrder($shop, (int) $u->id, $id, $d);
        return redirect()->route('ra.trade.tracking.order', $id)->with('message', 'Order updated. The other shop can see it now.');
    }

    public function jobDetails(Request $r, int $id)
    {
        [$u, $job, $sender] = $this->job($r, $id);
        $d = $r->validate(['imei' => 'nullable|string|regex:/^\d{14,16}$/', 'courier' => 'nullable|string|max:40',
            'tracking_number' => 'nullable|string|max:60|regex:/^[A-Za-z0-9 \-]+$/', 'retail_repair_id' => 'nullable|integer|min:1'],
            ['imei.regex' => 'An IMEI is 14 to 16 digits.']);
        if (!$sender) unset($d['retail_repair_id']);
        RaTradeTracking::saveJobDetails($job, $sender, (int) $u->id, $d);
        return redirect()->route('ra.trade.jobs.show', $id)->with('message', 'Tracking details saved.');
    }

    public function customerUpdate(Request $r, int $id)
    {
        [$u, $job, $sender] = $this->job($r, $id);
        abort_unless($sender, 403);
        $d = $r->validate(['status' => 'required|string', 'note' => 'nullable|string|max:1000']);
        RaTradeTracking::updateCustomer($job, (int) $u->id, $d);
        return redirect()->route('ra.trade.jobs.show', $id)->with('message', 'Repair ticket updated. Your usual customer status messages apply.');
    }
}
