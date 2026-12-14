<?php

namespace App\Http\Controllers;

use App\Services\RaCompanyVat;
use App\Services\RaSubscriptions;
use App\Services\RaTrialBilling;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Manage Subscriptions: core POS and paid add-ons, with prices, dates, plan changes and cancellations. Owner only. */
final class RaSubscriptionsController extends Controller
{
    private function owner(Request $r): int
    {
        $u = $r->user();
        abort_unless(RaSubscriptions::available() && $u && $u->ra_shop_id, 404);
        abort_unless($u->ra_role === 'owner' && $u->ra_status === 'active' && !$u->trashed() && !$u->ra_support_grant_id, 403, 'Only the shop owner can manage subscriptions.');
        return (int) $u->ra_shop_id;
    }

    public function index(Request $r)
    {
        $shop = $this->owner($r);
        $plan = DB::table('ra_shop_plans')->where('ra_shop_id', $shop)->first();
        $v2 = RaSubscriptions::isV2($plan);
        $next = $v2 ? RaSubscriptions::nextCollection($plan) : null;
        $addons = DB::table('ra_platform_subscriptions as s')->join('ra_platform_products as p', 'p.id', '=', 's.ra_platform_product_id')
            ->where('s.ra_shop_id', $shop)->whereIn('s.status', ['active', 'past_due'])->orderBy('p.sort')->get(['s.*', 'p.name', 'p.code']);
        return response()->view('ra.subscriptions.index', [
            'plan' => $plan, 'v2' => $v2, 'next' => $next, 'charges' => $plan ? app(RaTrialBilling::class)->charges($shop) : [],
            'outcome' => $v2 && !$plan->cancel_requested_at && !$plan->cancelled_at ? RaSubscriptions::cancelOutcome($plan) : null,
            'corePlans' => (array) config('ra_trial.core_plans'), 'addons' => $addons, 'notice' => (int) config('ra_trial.notice_days'),
            'today' => RaTrialBilling::today(), 'vat' => RaCompanyVat::available() ? RaCompanyVat::settings() : null,
        ])->header('Cache-Control', 'no-store');
    }

    public function change(Request $r)
    {
        $shop = $this->owner($r);
        $d = $r->validate(['plan' => 'required|string|max:30']);
        $plan = app(RaSubscriptions::class)->changeCore($shop, (int) $r->user()->id, $d['plan']);
        return redirect()->route('ra.subscriptions.index')->with('message', $plan->pending_plan
            ? 'Plan change saved. It starts on '.\Carbon\Carbon::parse($plan->pending_plan_from)->format('j F Y').'.' : 'You are staying on your current plan.');
    }

    public function cancel(Request $r)
    {
        $shop = $this->owner($r);
        $r->validate(['confirm' => 'accepted'], ['confirm.accepted' => 'Tick the box to confirm you want to cancel.']);
        $o = app(RaSubscriptions::class)->cancel($shop, (int) $r->user()->id);
        return redirect()->route('ra.subscriptions.index')->with('message', 'Cancelled. '.$o['text']);
    }

    public function cancelAddOn(Request $r, int $id)
    {
        $shop = $this->owner($r);
        $r->validate(['confirm' => 'accepted'], ['confirm.accepted' => 'Tick the box to confirm you want to cancel this service.']);
        $s = app(RaSubscriptions::class)->cancelAddOn($shop, (int) $r->user()->id, $id);
        return redirect()->route('ra.subscriptions.index')->with('message', 'Cancellation requested. The service ends on '
            .\Carbon\Carbon::parse($s->cancel_effective_on)->subDay()->format('j F Y').' after '.(int) config('ra_trial.notice_days').' days\' notice.');
    }
}
