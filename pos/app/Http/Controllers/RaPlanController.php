<?php

namespace App\Http\Controllers;

use App\Services\RaTrialBilling;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

/** Plan and billing page for a self-service trial shop. Shop owner only. */
class RaPlanController extends Controller
{
    public function __construct(private RaTrialBilling $billing) {}

    private function owner(Request $r): array
    {
        $u = $r->user();
        $plan = $u && $u->ra_shop_id ? $this->billing->plan((int) $u->ra_shop_id) : null;
        abort_unless($plan, 404);
        abort_unless($u->ra_role === 'owner' && $u->ra_status === 'active' && !$u->ra_support_grant_id, 403, 'Only the shop owner can see the plan and billing.');
        return [$u, $plan];
    }

    public function index(Request $r)
    {
        [$u, $plan] = $this->owner($r);
        return response()->view('ra.settings.plan', ['plan' => $plan, 'charges' => $this->billing->charges((int) $u->ra_shop_id),
            'nextOn' => $plan->cancelled_at || \App\Services\RaShopDelivery::awaiting($plan) ? null : RaTrialBilling::dueOn($plan), 'trialEnds' => CarbonImmutable::parse($plan->trial_ends_on),
            'price' => '£'.number_format($plan->monthly_pence / 100, 2), 'canCard' => str_starts_with((string) $plan->payment_gateway, 'stripe_') && !$plan->cancelled_at,
            'canAddCard' => RaTrialBilling::canAddCard($plan), 'keepFree' => \App\Services\RaKeepFree::on(),
        ])->header('Cache-Control', 'no-store');
    }

    public function cancel(Request $r)
    {
        [$u] = $this->owner($r);
        $r->validate(['confirm' => 'accepted'], ['confirm.accepted' => 'Tick the box to confirm you want to cancel.']);
        $this->billing->cancel((int) $u->ra_shop_id, (int) $u->id);
        return redirect()->route('ra.plan.index')->with('message', 'Your plan is cancelled. No further payments will be taken.');
    }

    public function card(Request $r)
    {
        [$u, $plan] = $this->owner($r);
        if (RaTrialBilling::canAddCard($plan)) {
            return redirect()->away($this->billing->startAddCard((int) $u->ra_shop_id, (string) $u->email, (string) (\Illuminate\Support\Facades\DB::table('ra_shops')->where('id', $u->ra_shop_id)->value('name') ?? $u->name),
                route('ra.plan.card.done'), route('ra.plan.index')));
        }
        return redirect()->away($this->billing->startCardUpdate((int) $u->ra_shop_id, route('ra.plan.card.done'), route('ra.plan.index')));
    }

    public function cardDone(Request $r)
    {
        [$u] = $this->owner($r);
        $ok = $this->billing->finishCardUpdate((int) $u->ra_shop_id, (string) $r->query('ref', ''), (int) $u->id);
        return redirect()->route('ra.plan.index')->with('message', $ok ? 'Your card has been saved.' : 'The card was not saved. Please try again.');
    }
}
