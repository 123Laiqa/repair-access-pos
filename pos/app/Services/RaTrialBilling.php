<?php

namespace App\Services;

use App\Services\Trial\PlanChargeGateway;
use App\Services\Trial\SimulatedPlanCharger;
use App\Services\Trial\StripePlanCharger;
use App\Services\Trial\StripeTrialGateway;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Monthly plan payments for self-service trial shops: when the free month ends the saved
 * card is charged, then on the same day each month (calendar months from the first charge,
 * so dates never drift). Product owner request 13 Dec 2026; off until
 * ra_trial.billing_enabled is on.
 *
 * Safety rules
 * - One payment row per shop per period (unique key), so a repeated or overlapping run
 *   never charges twice. A row is claimed (pending/failed -> processing) before the
 *   provider is called, and the idempotency key is fixed per attempt, so a crash
 *   mid-call is retried with the same key.
 * - Only the plan's own mode is ever charged: a test plan never reaches live Stripe.
 * - Failed payments are retried after ra_trial.retry_days, then the plan is marked unpaid.
 *   Nothing is locked or deleted; the shop keeps working and Super Admin decides.
 * - Cancelled plans are never charged. Owners can cancel at any time.
 */
final class RaTrialBilling
{
    public static ?\Closure $chargerFactory = null; // tests

    public static function enabled(): bool
    {
        return (bool) config('ra_trial.billing_enabled') && Schema::hasTable('ra_shop_plan_charges');
    }

    public function charger(object $plan): PlanChargeGateway
    {
        if (self::$chargerFactory) return (self::$chargerFactory)($plan);
        return $plan->payment_mode === 'simulated' ? new SimulatedPlanCharger() : new StripePlanCharger(app(RaPlatformBilling::class));
    }

    public static function today(): CarbonImmutable
    {
        return CarbonImmutable::now('Europe/London')->startOfDay();
    }

    public static function dueOn(object $plan): CarbonImmutable
    {
        return CarbonImmutable::parse($plan->next_charge_on ?: $plan->first_charge_on, 'Europe/London')->startOfDay();
    }

    /** Plans with a payment to take or retry on $day. */
    public function due(?CarbonImmutable $day = null): array
    {
        if (RaKeepFree::on()) return [];   // Keep it free: nothing is collected
        $day ??= self::today();
        $out = [];
        $plans = DB::table('ra_shop_plans')->whereIn('status', ['trialing', 'active', 'past_due'])->whereNull('cancelled_at')
            ->when(RaSubscriptions::available(), fn ($q) => $q->where('schedule', '!=', RaSubscriptions::SCHEDULE))   // advance_v2 plans: RaSubscriptions
            ->when(Schema::hasColumn('ra_shop_plans', 'paid_offline'), fn ($q) => $q->where('paid_offline', false))   // Paid offline: never charged here
            // Signed up while Keep it free was on: no card on file, so nothing to charge until the shop adds one.
            ->where(fn ($q) => $q->whereNull('payment_gateway')->orWhere('payment_gateway', '!=', 'free'))
            ->when(RaShopDelivery::available(), fn ($q) => $q->where('awaiting_delivery', false))   // not delivered yet: never charged
            ->whereRaw('coalesce(next_charge_on, first_charge_on) <= ?', [$day->toDateString()])->orderBy('id')->get();
        foreach ($plans as $plan) {
            $c = DB::table('ra_shop_plan_charges')->where('ra_shop_id', $plan->ra_shop_id)->where('period_start', self::dueOn($plan)->toDateString())->first();
            if ($c && in_array($c->status, ['failed', 'requires_action'], true) && (!$c->next_retry_on || $c->next_retry_on > $day->toDateString())) continue;
            if ($c && $c->status === 'processing' && $c->processing_at > now()->subHour()) continue;
            $out[] = $plan;
        }
        return $out;
    }

    /** @return array<int,array{shop:int,period:string,status:string,error:?string}> */
    public function run(?CarbonImmutable $day = null, bool $dryRun = false): array
    {
        $day ??= self::today();
        $report = [];
        foreach ($this->due($day) as $plan) {
            if ($dryRun) { $report[] = ['shop' => $plan->ra_shop_id, 'period' => self::dueOn($plan)->toDateString(), 'status' => 'due', 'error' => null]; continue; }
            $report[] = $this->chargePlan((int) $plan->ra_shop_id, $day);
        }
        return $report;
    }

    public function chargePlan(int $shop, ?CarbonImmutable $day = null): array
    {
        if (RaKeepFree::on()) return ['shop' => $shop, 'period' => null, 'status' => 'skipped', 'error' => 'Keep it free is on'];
        $day ??= self::today();
        // 1. Claim this period's payment row (only one process can).
        $claim = DB::transaction(function () use ($shop, $day) {
            $plan = DB::table('ra_shop_plans')->where('ra_shop_id', $shop)->lockForUpdate()->first();
            if (!$plan || $plan->cancelled_at || !in_array($plan->status, ['trialing', 'active', 'past_due'], true) || RaSubscriptions::isV2($plan)) return null;
            if (RaShopDelivery::awaiting($plan)) return null;
            $period = self::dueOn($plan);
            if ($period->gt($day)) return null;
            DB::table('ra_shop_plan_charges')->insertOrIgnore(['ra_shop_id' => $shop, 'period_start' => $period->toDateString(),
                'amount_pence' => $plan->monthly_pence, 'mode' => $plan->payment_mode, 'status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);
            $c = DB::table('ra_shop_plan_charges')->where('ra_shop_id', $shop)->where('period_start', $period->toDateString())->lockForUpdate()->first();
            if ($c->status === 'succeeded') { $this->advance($plan, $period); return null; }
            $stale = $c->status === 'processing' && $c->processing_at <= now()->subHour();
            $retry = in_array($c->status, ['failed', 'requires_action'], true) && $c->next_retry_on && $c->next_retry_on <= $day->toDateString();
            if ($c->status !== 'pending' && !$stale && !$retry) return null;
            $attempt = $stale ? max(1, (int) $c->attempts) : (int) $c->attempts + 1;
            DB::table('ra_shop_plan_charges')->where('id', $c->id)->update(['status' => 'processing', 'attempts' => $attempt, 'processing_at' => now(), 'updated_at' => now()]);
            return [$plan, $c->id, $period, $attempt, (int) $c->amount_pence];
        });
        if (!$claim) return ['shop' => $shop, 'period' => null, 'status' => 'skipped', 'error' => null];
        [$plan, $chargeId, $period, $attempt, $pence] = $claim;

        // 2. Ask the provider (outside the transaction). Same key for the same attempt.
        $key = 'ra-plan-'.$shop.'-'.$period->format('Ymd').'-a'.$attempt;
        try {
            $r = $this->charger($plan)->charge($plan, $pence, $key);
        } catch (\Throwable $e) {
            $r = ['status' => 'failed', 'ref' => null, 'error' => 'Unexpected error: '.class_basename($e)];
        }

        // 3. Record the result.
        DB::transaction(function () use ($plan, $chargeId, $period, $attempt, $r, $day, $shop) {
            if ($r['status'] === 'succeeded') {
                DB::table('ra_shop_plan_charges')->where('id', $chargeId)->update(['status' => 'succeeded', 'provider_ref' => $r['ref'],
                    'last_error' => null, 'next_retry_on' => null, 'paid_at' => now(), 'updated_at' => now()]);
                $this->advance($plan, $period);
                $this->audit($shop, 'plan.charge_succeeded', ['period' => $period->toDateString(), 'attempt' => $attempt, 'ref' => $r['ref']]);
                return;
            }
            $retryDays = array_values((array) config('ra_trial.retry_days', [3, 4]));
            $next = $retryDays[$attempt - 1] ?? null;
            DB::table('ra_shop_plan_charges')->where('id', $chargeId)->update(['status' => $r['status'], 'provider_ref' => $r['ref'],
                'last_error' => mb_substr((string) $r['error'], 0, 255), 'next_retry_on' => $next ? $day->addDays((int) $next)->toDateString() : null, 'updated_at' => now()]);
            DB::table('ra_shop_plans')->where('ra_shop_id', $shop)->update(['status' => $next ? 'past_due' : 'unpaid',
                'past_due_since' => $plan->past_due_since ?: $day->toDateString(), 'updated_at' => now()]);
            $this->audit($shop, 'plan.charge_failed', ['period' => $period->toDateString(), 'attempt' => $attempt, 'status' => $r['status'], 'final' => !$next]);
        });
        return ['shop' => $shop, 'period' => $period->toDateString(), 'status' => $r['status'], 'error' => $r['error']];
    }

    /** After a paid period: next charge one calendar month on from the first charge date. */
    private function advance(object $plan, CarbonImmutable $period): void
    {
        $paid = DB::table('ra_shop_plan_charges')->where('ra_shop_id', $plan->ra_shop_id)->where('status', 'succeeded')->count();
        $next = CarbonImmutable::parse($plan->first_charge_on, 'Europe/London')->addMonthsNoOverflow($paid);
        if ($next->lte($period)) $next = $period->addMonthNoOverflow();
        DB::table('ra_shop_plans')->where('ra_shop_id', $plan->ra_shop_id)->update(['status' => 'active', 'next_charge_on' => $next->toDateString(),
            'past_due_since' => null, 'updated_at' => now()]);
    }

    /** For the Account menu: does this owner's shop have a self-service plan? */
    public static function ownerHasPlan(?object $u): bool
    {
        if (!$u || $u->ra_role !== 'owner' || !$u->ra_shop_id || $u->ra_support_grant_id || !Schema::hasTable('ra_shop_plans')) return false;
        return DB::table('ra_shop_plans')->where('ra_shop_id', $u->ra_shop_id)->exists();
    }

    public function plan(int $shop): ?object
    {
        return Schema::hasTable('ra_shop_plans') ? DB::table('ra_shop_plans')->where('ra_shop_id', $shop)->first() : null;
    }

    public function charges(int $shop): array
    {
        return Schema::hasTable('ra_shop_plan_charges')
            ? DB::table('ra_shop_plan_charges')->where('ra_shop_id', $shop)->orderByDesc('period_start')->limit(24)->get()->all() : [];
    }

    public function cancel(int $shop, int $actor): void
    {
        if (RaSubscriptions::isV2($this->plan($shop))) { app(RaSubscriptions::class)->cancel($shop, $actor); return; }
        $n = DB::table('ra_shop_plans')->where('ra_shop_id', $shop)->whereNull('cancelled_at')
            ->update(['status' => 'cancelled', 'cancelled_at' => now(), 'cancelled_by' => $actor, 'updated_at' => now()]);
        if (!$n) throw ValidationException::withMessages(['plan' => 'This plan is already cancelled.']);
        // A payment that has not been taken yet is dropped.
        DB::table('ra_shop_plan_charges')->where('ra_shop_id', $shop)->whereIn('status', ['pending', 'failed', 'requires_action'])
            ->update(['status' => 'abandoned', 'next_retry_on' => null, 'updated_at' => now()]);
        $this->audit($shop, 'plan.cancelled', [], $actor);
    }

    /** Card update for a Stripe plan: returns the Checkout URL. */
    public function startCardUpdate(int $shop, string $returnUrl, string $cancelUrl): string
    {
        $plan = $this->plan($shop);
        if (!$plan || $plan->cancelled_at || !str_starts_with((string) $plan->payment_gateway, 'stripe_')) {
            throw ValidationException::withMessages(['card' => 'Card details can’t be changed for this plan.']);
        }
        if (StripeTrialGateway::mode(app(RaPlatformBilling::class)) !== $plan->payment_mode) {
            throw ValidationException::withMessages(['card' => 'Card payments are not available right now. Please try again later.']);
        }
        $out = (new StripeTrialGateway(app(RaPlatformBilling::class)))->startCardUpdate($plan, $returnUrl, $cancelUrl);
        DB::table('ra_shop_plans')->where('ra_shop_id', $shop)->update(['card_ref' => $out['ref'], 'updated_at' => now()]);
        return $out['url'];
    }

    /** Item 10: a shop that signed up free (no card yet) may save one now, ready for when Keep it free ends. */
    public static function canAddCard(?object $plan): bool
    {
        return (bool) config('ra_trial.add_card_step') && $plan && !$plan->cancelled_at && $plan->payment_gateway === 'free' && empty($plan->payment_method_ref);
    }

    public function startAddCard(int $shop, string $email, string $name, string $returnUrl, string $cancelUrl): string
    {
        $plan = $this->plan($shop);
        if (!self::canAddCard($plan)) throw ValidationException::withMessages(['card' => 'There is no card step for this plan.']);
        $out = (new StripeTrialGateway(app(RaPlatformBilling::class)))->startAddCard($plan, $email, $name, $returnUrl, $cancelUrl);
        DB::table('ra_shop_plans')->where('ra_shop_id', $shop)->update(['card_ref' => $out['ref'], 'payment_customer_ref' => $out['customer'], 'updated_at' => now()]);
        $this->audit($shop, 'plan.add_card_started', []);
        return $out['url'];
    }

    /** Stores the new card, and lets a failed payment be tried again straight away. */
    public function finishCardUpdate(int $shop, string $ref, int $actor): bool
    {
        $plan = $this->plan($shop);
        if (!$plan || $plan->cancelled_at) return false;
        $r = (new StripeTrialGateway(app(RaPlatformBilling::class)))->confirmCardUpdate($plan, $ref);
        if (!$r) return false;
        // A free signup's first card moves the plan onto Stripe; Keep it free still stops every charge while it is on.
        $first = $plan->payment_gateway === 'free' && ($mode = StripeTrialGateway::mode(app(RaPlatformBilling::class)))
            ? ['payment_gateway' => 'stripe_'.$mode, 'payment_mode' => $mode, 'payment_customer_ref' => $r['customer'] ?? $plan->payment_customer_ref] : [];
        DB::table('ra_shop_plans')->where('ra_shop_id', $shop)->update($first + ['payment_method_ref' => $r['method'], 'payment_method_label' => $r['label'],
            'card_ref' => null, 'status' => $plan->status === 'unpaid' ? 'past_due' : $plan->status, 'updated_at' => now()]);
        DB::table('ra_shop_plan_charges')->where('ra_shop_id', $shop)->whereIn('status', ['failed', 'requires_action'])
            ->update(['next_retry_on' => self::today()->toDateString(), 'updated_at' => now()]);
        $this->audit($shop, 'plan.card_updated', ['label' => $r['label']], $actor);
        if (self::enabled() && in_array($plan->status, ['past_due', 'unpaid'], true)) $this->chargePlan($shop);
        return true;
    }

    private function audit(int $shop, string $action, array $details, ?int $actor = null): void
    {
        if (!Schema::hasTable('ra_audit_logs')) return;
        DB::table('ra_audit_logs')->insert(['actor_id' => $actor, 'ra_shop_id' => $shop, 'action' => $action,
            'details' => json_encode($details), 'created_at' => now(), 'updated_at' => now()]);
    }
}
