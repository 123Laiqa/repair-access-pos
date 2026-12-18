<?php

namespace App\Services;

use App\Services\Trial\PlanChargeGateway;
use App\Services\Trial\PlanRefundGateway;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Core POS subscriptions for new direct shops, schedule 'advance_v2' (brief 14 Dec, 03:39).
 *
 * Day 1 is the signup day. Days 1–30 are free.
 * - Cancel on days 1–7: nothing is charged.
 * - Day 8: £20 is collected in advance for days 31–60 (not for the trial).
 * - Cancel on days 8–30 after that payment: the £20 is refunded once, retries and renewals stop, and access lasts to day 30.
 * - Each later service period is collected 10 days before it starts; a failure is retried every 5 days while still due.
 * - After day 30, cancelling needs 30 days' notice: no period starting on or after the notice date is collected.
 *
 * Safety: one charge row per shop and service period (unique), claimed before the provider is called, with a fixed
 * idempotency key per attempt; one refund per charge, claimed the same way. The shop admin is emailed each result once.
 * Not decided, so not built: a retry limit, failed-payment grace or lock, and part-period amounts during notice.
 * Off unless ra_trial.billing_enabled; sandbox (simulated or Stripe test) payments only.
 */
final class RaSubscriptions
{
    public const SCHEDULE = 'advance_v2';
    public static ?\Closure $gatewayFactory = null;   // tests

    public static function available(): bool
    {
        return Schema::hasColumn('ra_shop_plans', 'schedule');
    }

    public static function isV2(?object $plan): bool
    {
        return $plan && ($plan->schedule ?? null) === self::SCHEDULE;
    }

    /** Schedule numbers a plan's terms are built from; a plan that accepted a snapshot keeps its own numbers. */
    public const TERM_KEYS = ['trial_days', 'no_charge_days', 'period_days', 'renewal_lead_days', 'retry_every_days', 'notice_days'];

    private static function c(string $k): int
    {
        return (int) config('ra_trial.'.$k);
    }

    /** The schedule numbers for $plan: its accepted snapshot when it has one, otherwise the configured schedule. */
    public static function terms(?object $plan = null): array
    {
        $out = [];
        foreach (self::TERM_KEYS as $k) $out[$k] = self::c($k);
        $snap = $plan ? self::accepted($plan) : null;
        foreach ((array) ($snap['schedule'] ?? []) as $k => $v) if (in_array($k, self::TERM_KEYS, true) && is_int($v) && $v > 0) $out[$k] = $v;
        return $out;
    }

    /** The accepted terms snapshot stored on a signup or a plan, or null. */
    public static function accepted(object $row): ?array
    {
        $raw = $row->accepted_terms ?? null;
        $d = is_string($raw) && $raw !== '' ? json_decode($raw, true) : null;
        return is_array($d) ? $d : null;
    }

    private static function k(?object $plan, string $k): int
    {
        return self::terms($plan)[$k];
    }

    /** The dates a shop starting on $start is shown before signing up, and the plan is built from. */
    public static function dates(CarbonImmutable $start, ?object $plan = null): array
    {
        $start = $start->startOfDay();
        $t = self::terms($plan);
        return ['start' => $start, 'no_charge_until' => $start->addDays($t['no_charge_days'] - 1), 'first_collect' => $start->addDays($t['no_charge_days']),
            'trial_end' => $start->addDays($t['trial_days'] - 1), 'first_period_start' => $start->addDays($t['trial_days']),
            'first_period_end' => $start->addDays($t['trial_days'] + $t['period_days'] - 1)];
    }

    /** The words the owner ticks on the payment step; the same words are stored with the signup. */
    public static function termsText(array $d, int $pence, ?object $plan = null): string
    {
        $t = self::terms($plan);
        $gbp = '£'.number_format($pence / 100, 2);
        if ($plan === null && RaShopDelivery::enabled()) {
            // Trial starts on delivery (owner, 18 Dec 2026): the same schedule, counted from the delivery day.
            return 'I agree to the trial terms: my '.$t['trial_days'].'-day free trial starts on the day Repair Access delivers my shop to me, '
                .'and nothing is charged before then. If I cancel within the first '.$t['no_charge_days'].' days of the trial I pay nothing. '
                .'Otherwise '.$gbp.' is collected on day '.($t['no_charge_days'] + 1).' of the trial in advance for days '.($t['trial_days'] + 1).' to '
                .($t['trial_days'] + $t['period_days']).', and refunded if I cancel by day '.$t['trial_days'].'. After that, '.$gbp.' is collected for each following '
                .$t['period_days'].' days, '.$t['renewal_lead_days'].' days before each period starts, until I cancel with '.$t['notice_days'].' days\' notice.';
        }
        return 'I agree to the trial terms: free from '.$d['start']->format('j F Y').' to '.$d['trial_end']->format('j F Y').'. '
            .'If I cancel by '.$d['no_charge_until']->format('j F Y').' I pay nothing. Otherwise '.$gbp.' is collected on '.$d['first_collect']->format('j F Y')
            .' in advance for '.$d['first_period_start']->format('j F Y').' to '.$d['first_period_end']->format('j F Y').', and refunded if I cancel by '
            .$d['trial_end']->format('j F Y').'. After that, '.$gbp.' is collected for each following '.$t['period_days'].' days, '
            .$t['renewal_lead_days'].' days before each period starts, until I cancel with '.$t['notice_days'].' days\' notice.';
    }

    /** The snapshot stored when the owner accepts the terms on the payment step. Dates never change after this. */
    public static function snapshot(CarbonImmutable $start, int $pence): array
    {
        $d = self::dates($start);
        $fmt = fn (CarbonImmutable $x) => $x->toDateString();
        $onDelivery = RaShopDelivery::enabled();
        return ['version' => (string) ($onDelivery ? config('ra_trial.terms_version_delivery') : config('ra_trial.terms_version_advance', config('ra_trial.terms_version'))),
            'schedule_name' => self::SCHEDULE, 'starts_on_delivery' => $onDelivery,
            'amount_pence' => $pence, 'currency' => 'GBP', 'schedule' => self::terms(),
            'dates' => array_map($fmt, $d), 'text' => self::termsText($d, $pence), 'accepted_at' => now()->toIso8601String()];
    }

    /** Plan columns for a new advance_v2 plan. */
    public static function planColumns(CarbonImmutable $start, ?object $snapshotRow = null): array
    {
        $d = self::dates($start, $snapshotRow);
        return ['schedule' => self::SCHEDULE, 'started_on' => $d['start']->toDateString(), 'trial_ends_on' => $d['trial_end']->toDateString(),
            'first_charge_on' => $d['first_collect']->toDateString(), 'next_period_start' => $d['first_period_start']->toDateString()];
    }

    public static function collectOn(object $plan, CarbonImmutable $periodStart): CarbonImmutable
    {
        $first = CarbonImmutable::parse($plan->started_on, 'Europe/London')->addDays(self::k($plan, 'trial_days'));
        return $periodStart->equalTo($first) ? CarbonImmutable::parse($plan->first_charge_on, 'Europe/London') : $periodStart->subDays(self::k($plan, 'renewal_lead_days'));
    }

    public static function periodEnd(CarbonImmutable $periodStart, ?object $plan = null): CarbonImmutable
    {
        return $periodStart->addDays(self::k($plan, 'period_days') - 1);
    }

    /** The next collection: [period start, collect on] or null when nothing more will be collected. */
    public static function nextCollection(object $plan): ?array
    {
        if (!self::isV2($plan) || !$plan->next_period_start || $plan->cancelled_at) return null;
        if (RaShopDelivery::awaiting($plan)) return null;   // not delivered yet: nothing is collected and the trial has not started
        $p = CarbonImmutable::parse($plan->next_period_start, 'Europe/London');
        if ($plan->cancel_effective_on && $p->toDateString() >= $plan->cancel_effective_on) return null;
        return [$p, self::collectOn($plan, $p)];
    }

    /** Price for the period starting on $p, taking a scheduled core plan change into account. */
    public static function priceFor(object $plan, CarbonImmutable $p): int
    {
        if ($plan->pending_plan && $plan->pending_plan_from && $p->toDateString() >= $plan->pending_plan_from) {
            return (int) (config('ra_trial.core_plans')[$plan->pending_plan]['monthly_pence'] ?? $plan->monthly_pence);
        }
        return (int) $plan->monthly_pence;
    }

    private function gateway(object $plan): PlanChargeGateway&PlanRefundGateway
    {
        if (self::$gatewayFactory) return (self::$gatewayFactory)($plan);
        $g = app(RaTrialBilling::class)->charger($plan);
        abort_unless($g instanceof PlanRefundGateway, 500);
        return $g;
    }

    // ---- collection --------------------------------------------------------------------------------------------------

    public function due(CarbonImmutable $day): array
    {
        if (!self::available()) return [];
        if (RaKeepFree::on()) return [];   // Keep it free: nothing is collected
        $out = [];
        // A shop still waiting for approval (for example, verification not passed) is never collected from.
        $plans = DB::table('ra_shop_plans')->where('schedule', self::SCHEDULE)->whereIn('status', ['trialing', 'active', 'past_due'])->whereNull('cancelled_at')
            ->whereNotIn('ra_shop_id', DB::table('ra_shops')->where('status', 'pending')->select('id'))
            // Paid offline (set in Super Admin): Repair Access collects outside the system, so never charged here.
            ->when(Schema::hasColumn('ra_shop_plans', 'paid_offline'), fn ($q) => $q->where('paid_offline', false))
            // Not delivered to the customer yet (owner, 18 Dec 2026): never collected until a Super Admin sets the delivered date.
            // Signed up while Keep it free was on: no card on file, so nothing to charge until the shop adds one.
            ->where(fn ($q) => $q->whereNull('payment_gateway')->orWhere('payment_gateway', '!=', 'free'))
            ->when(RaShopDelivery::available(), fn ($q) => $q->where('awaiting_delivery', false))->orderBy('id')->get();
        foreach ($plans as $plan) {
            $next = self::nextCollection($plan);
            if (!$next || $next[1]->gt($day)) continue;
            $c = DB::table('ra_shop_plan_charges')->where('ra_shop_id', $plan->ra_shop_id)->where('period_start', $next[0]->toDateString())->first();
            if ($c && $c->status === 'succeeded') continue;
            if ($c && in_array($c->status, ['failed', 'requires_action'], true) && (!$c->next_retry_on || $c->next_retry_on > $day->toDateString())) continue;
            if ($c && $c->status === 'processing' && $c->processing_at > now()->subHour()) continue;
            $out[] = $plan;
        }
        return $out;
    }

    public function run(CarbonImmutable $day, bool $dryRun = false): array
    {
        $out = [];
        foreach ($this->due($day) as $plan) {
            $out[] = $dryRun ? ['shop' => (int) $plan->ra_shop_id, 'period' => $plan->next_period_start, 'status' => 'due', 'error' => null] : $this->collect((int) $plan->ra_shop_id, $day);
        }
        return $out;
    }

    public function collect(int $shop, CarbonImmutable $day): array
    {
        if (RaKeepFree::on()) return ['shop' => $shop, 'period' => null, 'status' => 'skipped', 'error' => 'Keep it free is on'];
        $claim = DB::transaction(function () use ($shop, $day) {
            $plan = DB::table('ra_shop_plans')->where('ra_shop_id', $shop)->lockForUpdate()->first();
            if (!self::isV2($plan) || $plan->cancelled_at || !in_array($plan->status, ['trialing', 'active', 'past_due'], true)) return null;
            $next = self::nextCollection($plan);
            if (!$next || $next[1]->gt($day)) return null;
            [$p, $on] = $next;
            DB::table('ra_shop_plan_charges')->insertOrIgnore(['ra_shop_id' => $shop, 'period_start' => $p->toDateString(), 'period_end' => self::periodEnd($p, $plan)->toDateString(),
                'collect_on' => $on->toDateString(), 'amount_pence' => self::priceFor($plan, $p), 'mode' => $plan->payment_mode, 'status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);
            $c = DB::table('ra_shop_plan_charges')->where('ra_shop_id', $shop)->where('period_start', $p->toDateString())->lockForUpdate()->first();
            if ($c->status === 'succeeded') { $this->advance($plan, $p); return null; }
            $stale = $c->status === 'processing' && $c->processing_at <= now()->subHour();
            $retry = in_array($c->status, ['failed', 'requires_action'], true) && $c->next_retry_on && $c->next_retry_on <= $day->toDateString();
            if ($c->status !== 'pending' && !$stale && !$retry) return null;
            $attempt = $stale ? max(1, (int) $c->attempts) : (int) $c->attempts + 1;
            DB::table('ra_shop_plan_charges')->where('id', $c->id)->update(['status' => 'processing', 'attempts' => $attempt, 'processing_at' => now(), 'updated_at' => now()]);
            return [$plan, $c->id, $p, $attempt, (int) $c->amount_pence];
        });
        if (!$claim) return ['shop' => $shop, 'period' => null, 'status' => 'skipped', 'error' => null];
        [$plan, $chargeId, $p, $attempt, $pence] = $claim;
        $key = 'ra-sub-'.$shop.'-'.$p->format('Ymd').'-a'.$attempt;
        try {
            $r = $this->gateway($plan)->charge($plan, $pence, $key);
        } catch (\Throwable $e) {
            $r = ['status' => 'failed', 'ref' => null, 'error' => 'Unexpected error: '.class_basename($e)];
        }
        $this->record($shop, $chargeId, $r, $day, $attempt);
        return ['shop' => $shop, 'period' => $p->toDateString(), 'status' => $r['status'], 'error' => $r['error']];
    }

    /** Stores a provider result once; used for the direct answer and for later callbacks. */
    private function record(int $shop, int $chargeId, array $r, CarbonImmutable $day, int $attempt): void
    {
        $mail = null;
        DB::transaction(function () use ($shop, $chargeId, $r, $day, $attempt, &$mail) {
            $c = DB::table('ra_shop_plan_charges')->where('id', $chargeId)->lockForUpdate()->first();
            $plan = DB::table('ra_shop_plans')->where('ra_shop_id', $shop)->lockForUpdate()->first();
            if ($c->status === 'succeeded') return;   // a repeated answer or callback changes nothing
            // A failure is recorded once per attempt: from the direct answer (processing) or a later bank answer (requires_action).
            // A repeated or late failure callback, or a direct answer arriving after the callback, changes nothing and sends no second email.
            if ($r['status'] !== 'succeeded' && ($c->status !== 'processing' && !($c->status === 'requires_action' && $r['status'] === 'failed'))) return;
            $p = CarbonImmutable::parse($c->period_start, 'Europe/London');
            if ($r['status'] === 'succeeded') {
                DB::table('ra_shop_plan_charges')->where('id', $chargeId)->update(['status' => 'succeeded', 'provider_ref' => $r['ref'] ?? $c->provider_ref,
                    'last_error' => null, 'next_retry_on' => null, 'paid_at' => now(), 'updated_at' => now()]);
                // Paid for a period the shop has already cancelled (a late bank confirmation, or a payment in flight
                // while the owner cancelled during the trial): keep the plan as it is and refund it once.
                $wasAbandoned = $c->status === 'abandoned' || ($plan->cancel_effective_on && $c->period_start >= $plan->cancel_effective_on);
                if (!$wasAbandoned) $this->advance($plan, $p);
                $this->audit($shop, 'subscription.collected', ['period' => $c->period_start, 'attempt' => $attempt, 'ref' => $r['ref'] ?? null]);
                $mail = ['Payment received', '£'.number_format($c->amount_pence / 100, 2).' was collected for your Repair Access POS service from '
                    .$p->format('j F Y').' to '.self::periodEnd($p, $plan)->format('j F Y').'.'];
                if ($wasAbandoned) DB::afterCommit(fn () => $this->refund($chargeId));
                return;
            }
            if ($c->status === 'abandoned') return;   // cancelled meanwhile: nothing more to try
            $retry = $day->addDays(self::k($plan, 'retry_every_days'));
            DB::table('ra_shop_plan_charges')->where('id', $chargeId)->update(['status' => $r['status'], 'provider_ref' => $r['ref'] ?? $c->provider_ref,
                'last_error' => mb_substr((string) ($r['error'] ?? ''), 0, 255), 'next_retry_on' => $retry->toDateString(), 'updated_at' => now()]);
            DB::table('ra_shop_plans')->where('ra_shop_id', $shop)->update(['status' => 'past_due', 'past_due_since' => $plan->past_due_since ?: $day->toDateString(), 'updated_at' => now()]);
            $this->audit($shop, 'subscription.collection_failed', ['period' => $c->period_start, 'attempt' => $attempt, 'status' => $r['status']]);
            $mail = ['Payment not collected', 'We could not collect £'.number_format($c->amount_pence / 100, 2).' for your Repair Access POS service from '
                .$p->format('j F Y').'. We will try again on '.$retry->format('j F Y').'. You can update your card in Plan and billing.'];
        });
        if ($mail) $this->mailAdmin($shop, ...$mail);
    }

    private function advance(object $plan, CarbonImmutable $p): void
    {
        $next = $p->addDays(self::k($plan, 'period_days'));
        $set = ['status' => 'active', 'next_period_start' => $next->toDateString(), 'past_due_since' => null, 'updated_at' => now()];
        if ($plan->pending_plan && $plan->pending_plan_from && $p->toDateString() >= $plan->pending_plan_from) {
            $set += ['plan' => $plan->pending_plan, 'monthly_pence' => self::priceFor($plan, $p), 'pending_plan' => null, 'pending_plan_from' => null];
        }
        DB::table('ra_shop_plans')->where('ra_shop_id', $plan->ra_shop_id)->update($set);
    }

    /** Provider callback for a plan payment (for example a bank confirmation after requires_action). Safe to repeat. */
    public function callback(string $paymentRef, string $status): bool
    {
        $c = DB::table('ra_shop_plan_charges')->where('provider_ref', $paymentRef)->first();
        if (!$c) return false;
        $plan = DB::table('ra_shop_plans')->where('ra_shop_id', $c->ra_shop_id)->first();
        if (!self::isV2($plan)) return false;
        $this->record((int) $c->ra_shop_id, (int) $c->id, ['status' => $status === 'succeeded' ? 'succeeded' : 'failed', 'ref' => $paymentRef,
            'error' => $status === 'succeeded' ? null : 'The bank did not confirm the payment.'], RaTrialBilling::today(), (int) $c->attempts);
        return true;
    }

    // ---- cancellation and refunds -----------------------------------------------------------------------------------

    /** What cancelling today would do, in words and dates, before the owner confirms. */
    public static function cancelOutcome(object $plan, ?CarbonImmutable $day = null): array
    {
        $day ??= RaTrialBilling::today();
        if (RaShopDelivery::awaiting($plan)) {
            return ['kind' => 'trial', 'access_until' => $day, 'effective' => $day, 'refund_pence' => 0,
                'text' => 'Your shop has not been delivered yet, so your free trial has not started. Nothing will be charged.'];
        }
        $d = self::dates(CarbonImmutable::parse($plan->started_on, 'Europe/London'), $plan);
        if ($day->lte($d['trial_end'])) {
            $paid = DB::table('ra_shop_plan_charges')->where('ra_shop_id', $plan->ra_shop_id)->where('period_start', $d['first_period_start']->toDateString())
                ->where('status', 'succeeded')->whereNull('refund_status')->first();
            return ['kind' => 'trial', 'access_until' => $d['trial_end'], 'effective' => $d['first_period_start'], 'refund_pence' => $paid ? (int) $paid->amount_pence : 0,
                'text' => ($paid ? 'Your £'.number_format($paid->amount_pence / 100, 2).' advance payment will be refunded.' : 'Nothing will be charged.')
                    .' Your POS stays available until the end of your free trial on '.$d['trial_end']->format('j F Y').'.'];
        }
        $notice = self::k($plan, 'notice_days');
        $eff = $day->addDays($notice);
        $due = DB::table('ra_shop_plan_charges')->where('ra_shop_id', $plan->ra_shop_id)->where('status', '!=', 'succeeded')->where('period_start', '<', $eff->toDateString())->exists()
            || (($n = self::nextCollection($plan)) && $n[0]->lt($eff));
        return ['kind' => 'notice', 'access_until' => $eff->subDay(), 'effective' => $eff, 'refund_pence' => 0,
            'text' => $notice.' days\' notice applies: your service ends on '.$eff->subDay()->format('j F Y').'. '
                .($due ? 'A service period that starts before then is still collected.' : 'Nothing more will be collected.')];
    }

    public function cancel(int $shop, int $actor, ?CarbonImmutable $day = null): array
    {
        $day ??= RaTrialBilling::today();
        $refund = null;
        $out = DB::transaction(function () use ($shop, $actor, $day, &$refund) {
            $plan = DB::table('ra_shop_plans')->where('ra_shop_id', $shop)->lockForUpdate()->first();
            abort_unless(self::isV2($plan), 404);
            if ($plan->cancelled_at || $plan->cancel_requested_at) throw ValidationException::withMessages(['plan' => 'This plan is already cancelled.']);
            $o = self::cancelOutcome($plan, $day);
            $set = ['cancel_requested_at' => now(), 'cancel_effective_on' => $o['effective']->toDateString(), 'access_until' => $o['access_until']->toDateString(),
                'cancelled_by' => $actor, 'updated_at' => now()];
            if ($o['kind'] === 'trial') {
                $set += ['status' => 'cancelled', 'cancelled_at' => now()];
                // Stop collection and retries for the advance period; a payment already taken is refunded once.
                DB::table('ra_shop_plan_charges')->where('ra_shop_id', $shop)->whereIn('status', ['pending', 'failed', 'requires_action'])
                    ->update(['status' => 'abandoned', 'next_retry_on' => null, 'updated_at' => now()]);
                $refund = DB::table('ra_shop_plan_charges')->where('ra_shop_id', $shop)->where('status', 'succeeded')->whereNull('refund_status')->value('id');
            } else {
                // Notice: periods starting on or after the effective date are never collected; their open rows stop retrying.
                DB::table('ra_shop_plan_charges')->where('ra_shop_id', $shop)->where('period_start', '>=', $o['effective']->toDateString())
                    ->whereIn('status', ['pending', 'failed', 'requires_action'])->update(['status' => 'abandoned', 'next_retry_on' => null, 'updated_at' => now()]);
            }
            DB::table('ra_shop_plans')->where('ra_shop_id', $shop)->update($set);
            $this->audit($shop, 'subscription.cancelled', ['kind' => $o['kind'], 'effective' => $o['effective']->toDateString(), 'refund_pence' => $o['refund_pence']], $actor);
            return $o;
        });
        if ($refund) $this->refund((int) $refund);
        $this->mailAdmin($shop, 'Cancellation confirmed', $out['text']);
        return $out;
    }

    /** Refunds a charge once. Repeating (or a retry after a failure) uses the same key and never refunds twice. */
    public function refund(int $chargeId): ?string
    {
        $claim = DB::transaction(function () use ($chargeId) {
            $c = DB::table('ra_shop_plan_charges')->where('id', $chargeId)->lockForUpdate()->first();
            if (!$c || $c->status !== 'succeeded' || !in_array($c->refund_status, [null, 'failed'], true) || !$c->provider_ref) return null;
            DB::table('ra_shop_plan_charges')->where('id', $chargeId)->update(['refund_status' => 'pending', 'updated_at' => now()]);
            return [$c, DB::table('ra_shop_plans')->where('ra_shop_id', $c->ra_shop_id)->first()];
        });
        if (!$claim) return null;
        [$c, $plan] = $claim;
        try {
            $r = $this->gateway($plan)->refund($plan, $c->provider_ref, (int) $c->amount_pence, 'ra-refund-'.$c->id);
        } catch (\Throwable $e) {
            $r = ['status' => 'failed', 'ref' => null, 'error' => class_basename($e)];
        }
        $ok = $r['status'] === 'succeeded';
        DB::table('ra_shop_plan_charges')->where('id', $c->id)->where('refund_status', 'pending')->update(['refund_status' => $ok ? 'succeeded' : 'failed',
            'refund_ref' => $r['ref'], 'refund_pence' => $ok ? (int) $c->amount_pence : null, 'refunded_at' => $ok ? now() : null, 'updated_at' => now()]);
        $this->audit((int) $c->ra_shop_id, $ok ? 'subscription.refunded' : 'subscription.refund_failed', ['charge_id' => $c->id, 'pence' => (int) $c->amount_pence]);
        $this->mailAdmin((int) $c->ra_shop_id, $ok ? 'Refund issued' : 'Refund delayed', $ok
            ? 'We have refunded £'.number_format($c->amount_pence / 100, 2).' to your card. It can take a few days to appear.'
            : 'We could not refund £'.number_format($c->amount_pence / 100, 2).' yet. Repair Access will retry and contact you.');
        return $r['status'];
    }

    // ---- plan changes and add-ons -----------------------------------------------------------------------------------

    /** Core plan change: takes effect from the next service period at that plan's price. */
    public function changeCore(int $shop, int $actor, string $code): object
    {
        $plans = (array) config('ra_trial.core_plans');
        if (!isset($plans[$code])) throw ValidationException::withMessages(['plan' => 'Choose one of the available plans.']);
        return DB::transaction(function () use ($shop, $actor, $code, $plans) {
            $plan = DB::table('ra_shop_plans')->where('ra_shop_id', $shop)->lockForUpdate()->first();
            abort_unless(self::isV2($plan), 404);
            if (RaShopDelivery::awaiting($plan)) throw ValidationException::withMessages(['plan' => 'Your plan starts when your shop is delivered. You can change it after that.']);
            $next = self::nextCollection($plan);
            if (!$next) throw ValidationException::withMessages(['plan' => 'This plan is cancelled, so it cannot be changed.']);
            $from = $next[0]->toDateString();
            $set = $code === $plan->plan ? ['pending_plan' => null, 'pending_plan_from' => null] : ['pending_plan' => $code, 'pending_plan_from' => $from];
            DB::table('ra_shop_plans')->where('ra_shop_id', $shop)->update($set + ['updated_at' => now()]);
            $this->audit($shop, 'subscription.plan_change', ['from' => $plan->plan, 'to' => $code, 'effective' => $from, 'monthly_pence' => $plans[$code]['monthly_pence']], $actor);
            return DB::table('ra_shop_plans')->where('ra_shop_id', $shop)->first();
        });
    }

    /** Paid add-on cancellation with 30 days' notice. Recorded for Repair Access to apply; no provider call is made here. */
    public function cancelAddOn(int $shop, int $actor, int $subscriptionId, ?CarbonImmutable $day = null): object
    {
        $day ??= RaTrialBilling::today();
        return DB::transaction(function () use ($shop, $actor, $subscriptionId, $day) {
            $s = DB::table('ra_platform_subscriptions')->where('id', $subscriptionId)->where('ra_shop_id', $shop)->lockForUpdate()->first();
            abort_unless($s, 404);
            if (!in_array($s->status, ['active', 'past_due'], true) || $s->cancel_requested_at) throw ValidationException::withMessages(['addon' => 'This service is not active or is already being cancelled.']);
            $eff = $day->addDays(self::c('notice_days'));
            DB::table('ra_platform_subscriptions')->where('id', $s->id)->update(['cancel_requested_at' => now(), 'cancel_effective_on' => $eff->toDateString(),
                'cancel_requested_by' => $actor, 'updated_at' => now()]);
            $this->audit($shop, 'addon.cancel_requested', ['subscription_id' => $s->id, 'effective' => $eff->toDateString()], $actor);
            return DB::table('ra_platform_subscriptions')->find($s->id);
        });
    }

    // ---- helpers ---------------------------------------------------------------------------------------------------

    private function mailAdmin(int $shop, string $subject, string $text): void
    {
        $owner = DB::table('users')->where('ra_shop_id', $shop)->where('ra_role', 'owner')->where('ra_status', 'active')->whereNull('deleted_at')->orderBy('id')->first();
        if (!$owner) return;
        try {
            $mailer = config('ra_trial.mailer');
            ($mailer ? Mail::mailer($mailer) : Mail::mailer())->raw("Hello {$owner->name},\n\n{$text}\n\nRepair Access", fn ($m) => $m->to($owner->email)->subject('Repair Access: '.$subject));
        } catch (\Throwable $e) {
            Log::warning('ra_subscriptions mail failed', ['error' => class_basename($e)]);
        }
    }

    private function audit(int $shop, string $action, array $details, ?int $actor = null): void
    {
        DB::table('ra_audit_logs')->insert(['actor_id' => $actor, 'ra_shop_id' => $shop, 'action' => $action, 'details' => json_encode($details), 'created_at' => now(), 'updated_at' => now()]);
    }
}
