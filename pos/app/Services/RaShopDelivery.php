<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Trial starts on delivery (owner's request, 18 Dec 2026): "hold the payment until we deliver it to the customer and he
 * start using it. Then the trial will start the very first day we deliver to the customer."
 *
 * - With ra_trial.start_on_delivery on, every new shop's plan is created waiting for delivery.
 * - A Super Admin can also put an existing plan on hold, as long as nothing has been paid on it yet.
 * - While a plan waits: no collection, no retry, no trial countdown, and the shop's website is never taken offline
 *   for payment. The owner sees that the trial starts on delivery.
 * - A Super Admin records the delivered date (today or earlier). That date becomes day 1, and every date in the plan
 *   (trial end, first collection, first service period) is counted from it, using the numbers the owner accepted.
 * - The existing flows are unchanged after delivery: failed payments, retries, Paid offline, cancelling and refunds.
 * - A held plan keeps waiting even if the switch is later turned off, so turning it off never charges by surprise.
 */
final class RaShopDelivery
{
    public static function available(): bool
    {
        return Schema::hasTable('ra_shop_plans') && Schema::hasColumn('ra_shop_plans', 'awaiting_delivery');
    }

    /** New plans wait for delivery. */
    public static function enabled(): bool
    {
        return (bool) config('ra_trial.start_on_delivery') && self::available();
    }

    public static function awaiting(?object $plan): bool
    {
        return $plan !== null && (bool) ($plan->awaiting_delivery ?? false);
    }

    /** True when the shop's plan is still waiting to be delivered. */
    public static function shopAwaiting(int $shop): bool
    {
        if (!self::available()) return false;
        return DB::table('ra_shop_plans')->where('ra_shop_id', $shop)->where('awaiting_delivery', true)->exists();
    }

    /** Super Admin pages are shown while the switch is on, or while any plan still waits. */
    public static function adminVisible(): bool
    {
        return self::available() && (self::enabled() || DB::table('ra_shop_plans')->where('awaiting_delivery', true)->exists());
    }

    /** Plans for the Super Admin page, waiting ones first. */
    public function rows(): array
    {
        if (!self::available()) return [];
        return DB::table('ra_shop_plans as p')->join('ra_shops as s', 's.id', '=', 'p.ra_shop_id')
            ->select('p.*', 's.name as shop_name', 's.slug as shop_slug')
            ->selectSub(DB::table('ra_shop_plan_charges as c')->whereColumn('c.ra_shop_id', 'p.ra_shop_id')->where('c.status', 'succeeded')->selectRaw('count(*)'), 'paid_count')
            ->orderByDesc('p.awaiting_delivery')->orderBy('s.name')->get()->all();
    }

    /** Super Admin: hold an existing plan until its shop is delivered. Refused once anything has been paid or is being collected. */
    public function hold(int $shop, int $actor): object
    {
        abort_unless(self::available(), 404);
        return DB::transaction(function () use ($shop, $actor) {
            $plan = DB::table('ra_shop_plans')->where('ra_shop_id', $shop)->lockForUpdate()->first();
            abort_unless($plan, 404);
            if (self::awaiting($plan)) return $plan;
            if ($plan->cancelled_at || $plan->cancel_requested_at) throw ValidationException::withMessages(['plan' => 'This plan is cancelled, so it cannot be held.']);
            $charges = DB::table('ra_shop_plan_charges')->where('ra_shop_id', $shop);
            if ((clone $charges)->where('status', 'succeeded')->exists()) {
                throw ValidationException::withMessages(['plan' => 'This shop has already paid, so its trial has started and cannot be held.']);
            }
            if ((clone $charges)->where('status', 'processing')->exists()) {
                throw ValidationException::withMessages(['plan' => 'A payment for this shop is being collected right now. Try again in a few minutes.']);
            }
            // Open payment rows for the old dates are stopped; new rows are made from the delivered date.
            (clone $charges)->whereIn('status', ['pending', 'failed', 'requires_action'])->update(['status' => 'abandoned', 'next_retry_on' => null, 'updated_at' => now()]);
            DB::table('ra_shop_plans')->where('ra_shop_id', $shop)->update(['awaiting_delivery' => true, 'delivered_on' => null, 'delivered_at' => null,
                'delivered_by' => null, 'status' => 'trialing', 'past_due_since' => null, 'updated_at' => now()]);
            $this->audit($shop, 'plan.held_for_delivery', [], $actor);
            return DB::table('ra_shop_plans')->where('ra_shop_id', $shop)->first();
        });
    }

    /** Super Admin: the shop was delivered on $on. Starts the trial and billing clock from that day. */
    public function markDelivered(int $shop, CarbonImmutable $on, int $actor, ?CarbonImmutable $today = null): object
    {
        abort_unless(self::available(), 404);
        $today ??= RaTrialBilling::today();
        $on = $on->startOfDay();
        if ($on->gt($today)) throw ValidationException::withMessages(['delivered_on' => 'The delivered date cannot be in the future. Set it on the day the shop is delivered.']);
        return DB::transaction(function () use ($shop, $on, $actor) {
            $plan = DB::table('ra_shop_plans')->where('ra_shop_id', $shop)->lockForUpdate()->first();
            abort_unless($plan, 404);
            if (!self::awaiting($plan)) throw ValidationException::withMessages(['delivered_on' => 'This shop is not waiting for delivery.']);
            if ($plan->cancelled_at) throw ValidationException::withMessages(['delivered_on' => 'This plan is cancelled.']);
            $created = $plan->created_at ? CarbonImmutable::parse($plan->created_at, 'Europe/London')->startOfDay() : null;
            if ($created && $on->lt($created)) throw ValidationException::withMessages(['delivered_on' => 'The delivered date cannot be before the shop was created ('.$created->format('j F Y').').']);
            if (RaSubscriptions::isV2($plan)) {
                // Counted with the plan's own accepted numbers (30 free days, collection on day 8, and so on).
                $set = RaSubscriptions::planColumns($on, $plan);
            } else {
                $first = $on->addMonthsNoOverflow((int) config('ra_trial.free_months', 1));
                $set = ['first_charge_on' => $first->toDateString(), 'trial_ends_on' => $first->subDay()->toDateString(), 'next_charge_on' => null];
            }
            DB::table('ra_shop_plans')->where('ra_shop_id', $shop)->update($set + ['awaiting_delivery' => false, 'delivered_on' => $on->toDateString(),
                'delivered_at' => now(), 'delivered_by' => $actor, 'status' => 'trialing', 'past_due_since' => null, 'updated_at' => now()]);
            $this->audit($shop, 'plan.delivered', ['delivered_on' => $on->toDateString(), 'trial_ends_on' => $set['trial_ends_on'], 'first_charge_on' => $set['first_charge_on']], $actor);
            return DB::table('ra_shop_plans')->where('ra_shop_id', $shop)->first();
        });
    }

    private function audit(int $shop, string $action, array $details, ?int $actor = null): void
    {
        if (!Schema::hasTable('ra_audit_logs')) return;
        DB::table('ra_audit_logs')->insert(['actor_id' => $actor, 'ra_shop_id' => $shop, 'action' => $action,
            'details' => json_encode($details), 'created_at' => now(), 'updated_at' => now()]);
    }
}
