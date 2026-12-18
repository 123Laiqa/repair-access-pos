<?php

namespace App\Http\Controllers;

use App\Services\RaShopDelivery;
use App\Services\RaTrialBilling;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

/** Super Admin → Shop delivery and trial start: which shops are waiting to be delivered, and the day each was delivered. */
class RaShopDeliveryController extends Controller
{
    public function __construct(private RaShopDelivery $delivery) {}

    private function admin(Request $r): int
    {
        $u = $r->user();
        abort_unless($u && $u->ra_role === 'super_admin' && $u->ra_status === 'active' && !$u->trashed(), 403);
        abort_unless(RaShopDelivery::adminVisible(), 404);
        return (int) $u->id;
    }

    public function index(Request $r)
    {
        $this->admin($r);
        return view('ra.admin_shop_delivery', ['rows' => $this->delivery->rows(), 'switchOn' => RaShopDelivery::enabled(),
            'today' => RaTrialBilling::today()]);
    }

    public function delivered(Request $r, int $shop)
    {
        $actor = $this->admin($r);
        $d = $r->validate(['delivered_on' => 'required|date_format:Y-m-d']);
        $plan = $this->delivery->markDelivered($shop, CarbonImmutable::parse($d['delivered_on'], 'Europe/London'), $actor);
        $fmt = fn ($x) => CarbonImmutable::parse($x)->format('j F Y');
        return redirect()->route('ra.admin.billing.delivery')->with('message',
            'Delivered on '.$fmt($plan->delivered_on).'. The free trial runs to '.$fmt($plan->trial_ends_on).', and the first payment is due on '.$fmt($plan->first_charge_on).'.');
    }

    public function hold(Request $r, int $shop)
    {
        $actor = $this->admin($r);
        $this->delivery->hold($shop, $actor);
        return redirect()->route('ra.admin.billing.delivery')->with('message', 'That shop now waits for delivery. Nothing is charged until you set its delivered date.');
    }
}
